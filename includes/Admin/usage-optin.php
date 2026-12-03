<?php
/**
 * Opt-in "this site uses Certificate Generator" ping (WordPress.org guideline 7).
 *
 * Nothing leaves the site until an administrator clicks "Allow" (or ticks the box under
 * Settings → General). Then a small, documented set of site details goes to the Tech Love V
 * site registry on activation, weekly, and on deactivation. Unticking it sends a last
 * "opt out" ping so the registry deletes the record. The data list lives in
 * certificate_generator_usage_data() and readme.txt (== External services ==); keep both in sync.
 *
 * @package CertificateGenerator
 */

defined( 'ABSPATH' ) || exit;

const CERTIFICATE_GENERATOR_USAGE_ENDPOINT = 'https://tlvapi.techlovev.in/api/sites/ping';

/** True only after an explicit "Allow". */
function certificate_generator_usage_allowed(): bool {
	return 'yes' === get_option( 'certificate_generator_usage_optin', '' );
}

/**
 * The exact payload. Site-level details only: no recipient, student or certificate data.
 *
 * @param string $event activated | ping | deactivated | optout.
 */
function certificate_generator_usage_data( string $event ): array {
	global $wpdb;

	$count = 0;
	foreach ( array( $wpdb->prefix . 'cg_certificates', $wpdb->prefix . 'certificate_generator' ) as $table ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$count += (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix
		}
	}

	return array(
		'event'             => $event,
		'site_url'          => home_url(),
		'site_name'         => get_bloginfo( 'name' ),
		'admin_email'       => get_option( 'admin_email' ),
		'plugin_version'    => CERTIFICATE_GENERATOR_VERSION,
		'wp_version'        => get_bloginfo( 'version' ),
		'php_version'       => PHP_VERSION,
		'locale'            => get_locale(),
		'timezone'          => wp_timezone_string(),
		'multisite'         => is_multisite(),
		'pro_active'        => defined( 'CG_PRO_VERSION' ),
		'certificate_count' => $count,
		// Yes/no for the plugins we integrate with (or plan to), never the full plugin list.
		'integrations'      => array(
			'tutor'        => defined( 'TUTOR_VERSION' ),
			'learndash'    => defined( 'LEARNDASH_VERSION' ),
			'lifterlms'    => class_exists( 'LifterLMS' ),
			'learnpress'   => defined( 'LEARNPRESS_VERSION' ),
			'sensei'       => class_exists( 'Sensei_Main' ),
			'woocommerce'  => class_exists( 'WooCommerce' ),
			'cf7'          => defined( 'WPCF7_VERSION' ),
			'wpforms'      => defined( 'WPFORMS_VERSION' ),
			'fluentforms'  => defined( 'FLUENTFORM_VERSION' ),
			'gravityforms' => class_exists( 'GFForms' ),
			'forminator'   => defined( 'FORMINATOR_VERSION' ),
		),
	);
}

/** Send one ping. $force skips the opt-in check (used only for the final "optout" ping). */
function certificate_generator_usage_send( string $event, bool $force = false ): void {
	if ( ! $force && ! certificate_generator_usage_allowed() ) {
		return;
	}
	wp_remote_post(
		(string) apply_filters( 'certificate_generator_usage_endpoint', CERTIFICATE_GENERATOR_USAGE_ENDPOINT ),
		array(
			'blocking' => false,
			'timeout'  => 5,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode( certificate_generator_usage_data( $event ) ),
		)
	);
}

// Re-activated after a "deactivated" ping: say so now rather than at the next weekly ping.
register_activation_hook( CERTIFICATE_GENERATOR_PATH . 'certificate-generator.php', static fn() => certificate_generator_usage_send( 'activated' ) );

// Suggested text for the site's own privacy policy (Settings → Privacy → Policy Guide).
add_action(
	'admin_init',
	static function () {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'Certificate Generator',
				wp_kses_post( wpautop( __( 'If an administrator turned on "Usage data" in Certificate Generator, this site sends Tech Love V (techlovev.in) its URL and name, the admin email address, software versions, language, time zone, the number of certificates issued and which LMS, form or WooCommerce plugins are active, once a week. No visitor or certificate recipient data is sent.', 'certificate-generator' ) ) )
			);
		}
	}
);

// Weekly ping while opted in.
add_action( 'certificate_generator_usage_ping', static fn() => certificate_generator_usage_send( 'ping' ) );
add_action(
	'admin_init',
	static function () {
		if ( certificate_generator_usage_allowed() && ! wp_next_scheduled( 'certificate_generator_usage_ping' ) ) {
			wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', 'certificate_generator_usage_ping' );
		}
	}
);

// Choice changed (notice button or settings checkbox): first ping on "yes", delete-me ping on "yes" → "no".
add_action(
	'update_option_certificate_generator_usage_optin',
	static function ( $old, $new ) {
		if ( 'yes' === $new && 'yes' !== $old ) {
			certificate_generator_usage_send( 'activated' );
		} elseif ( 'yes' === $old && 'yes' !== $new ) {
			wp_clear_scheduled_hook( 'certificate_generator_usage_ping' );
			certificate_generator_usage_send( 'optout', true );
		}
	},
	10,
	2
);
add_action(
	'add_option_certificate_generator_usage_optin',
	static function ( $option, $value ) {
		if ( 'yes' === $value ) {
			certificate_generator_usage_send( 'activated' );
		}
	},
	10,
	2
);

add_action(
	'admin_init',
	static function () {
		register_setting(
			'certificate_generator_usage',
			'certificate_generator_usage_optin',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => static fn( $v ) => 'yes' === (string) $v ? 'yes' : 'no',
			)
		);
	}
);

/** What is sent, in plain words (notice + settings). */
function certificate_generator_usage_description(): string {
	return __( 'Let Tech Love V know this site uses Certificate Generator, so we can tell you about important updates. If you allow it, we receive your site URL and name, the admin email, your WordPress, PHP and plugin versions, language, time zone, the number of certificates, and which LMS, form or WooCommerce plugins are active. No recipient or certificate data is ever sent. You can turn this off any time under Settings → General.', 'certificate-generator' );
}

// One-time notice on the plugin's own screens until the admin chooses.
add_action(
	'admin_notices',
	static function () {
		if ( '' !== get_option( 'certificate_generator_usage_optin', '' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( false === strpos( (string) $screen->id, 'cg-' ) && 'certificates' !== $screen->post_type ) ) {
			return;
		}
		$url = static fn( string $choice ) => wp_nonce_url( admin_url( 'admin-post.php?action=certificate_generator_usage_optin&choice=' . $choice ), 'certificate_generator_usage_optin' );
		?>
		<div class="notice notice-info">
			<p><strong><?php esc_html_e( 'Help improve Certificate Generator', 'certificate-generator' ); ?></strong></p>
			<p><?php echo esc_html( certificate_generator_usage_description() ); ?>
				<a href="https://techlovev.in/privacy" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'certificate-generator' ); ?></a></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $url( 'yes' ) ); ?>"><?php esc_html_e( 'Allow', 'certificate-generator' ); ?></a>
				<a class="button" href="<?php echo esc_url( $url( 'no' ) ); ?>"><?php esc_html_e( 'No thanks', 'certificate-generator' ); ?></a>
			</p>
		</div>
		<?php
	}
);

add_action(
	'admin_post_certificate_generator_usage_optin',
	static function () {
		check_admin_referer( 'certificate_generator_usage_optin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'certificate-generator' ), '', array( 'response' => 403 ) );
		}
		$choice = isset( $_GET['choice'] ) && 'yes' === sanitize_key( wp_unslash( $_GET['choice'] ) ) ? 'yes' : 'no';
		update_option( 'certificate_generator_usage_optin', $choice );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=cg-dashboard' ) );
		exit;
	}
);

/** Settings → General card. */
function certificate_generator_usage_settings_card(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	certificate_generator_ui_card_open( __( 'Usage data', 'certificate-generator' ), array( 'icon' => 'chart-bar' ) );
	?>
	<form action="options.php" method="post">
		<?php settings_fields( 'certificate_generator_usage' ); ?>
		<input type="hidden" name="certificate_generator_usage_optin" value="no">
		<label><input type="checkbox" name="certificate_generator_usage_optin" value="yes" <?php checked( certificate_generator_usage_allowed() ); ?>>
			<?php esc_html_e( 'Share basic site details with Tech Love V', 'certificate-generator' ); ?></label>
		<p class="description"><?php echo esc_html( certificate_generator_usage_description() ); ?></p>
		<?php submit_button(); ?>
	</form>
	<?php
	certificate_generator_ui_card_close();
}
