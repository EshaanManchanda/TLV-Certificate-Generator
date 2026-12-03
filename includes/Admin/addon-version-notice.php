<?php
/**
 * Notice when an installed Certificate Generator Pro add-on is older than 2.0.0.
 *
 * 8.0.0 moved four features (email templates per type, scheduled templates, shortcode text,
 * recipient filters) to Pro 2.0.0. An older Pro still loads but no longer shows them, so
 * administrators are told to update it. Only the add-on's version constant is read.
 *
 * @package CertificateGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Pro version that brings the moved features back. */
const CERTIFICATE_GENERATOR_ADDON_MIN_VERSION = '2.0.0';

/**
 * Notice markup for the current user, or '' when it shouldn't show.
 *
 * @param string|null $addon_version Installed Pro version, or null when Pro isn't active.
 */
function certificate_generator_addon_version_notice_html( ?string $addon_version ): string {
	if ( null === $addon_version || version_compare( $addon_version, CERTIFICATE_GENERATOR_ADDON_MIN_VERSION, '>=' ) ) {
		return '';
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	// Dismissed for this add-on version: a later old version shows it again.
	if ( get_user_meta( get_current_user_id(), 'certificate_generator_addon_notice_dismissed', true ) === $addon_version ) {
		return '';
	}
	$dismiss = wp_nonce_url(
		add_query_arg(
			array(
				'action'  => 'certificate_generator_dismiss_addon_notice',
				'version' => rawurlencode( $addon_version ),
			),
			admin_url( 'admin-post.php' )
		),
		'certificate_generator_dismiss_addon_notice'
	);
	$text = sprintf(
		/* translators: 1: installed add-on version, 2: required add-on version */
		__( 'Certificate Generator Pro %1$s is installed. Email templates per recipient and certificate type, scheduled templates, shortcode text and recipient filters now come from Pro %2$s or later. Update the Pro add-on to use them again; your saved settings are kept.', 'certificate-generator' ),
		$addon_version,
		CERTIFICATE_GENERATOR_ADDON_MIN_VERSION
	);
	return '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $text ) . '</p><p><a href="' . esc_url( $dismiss ) . '">' . esc_html__( "Don't show this again", 'certificate-generator' ) . '</a></p></div>';
}

add_action(
	'admin_notices',
	static function () {
		echo certificate_generator_addon_version_notice_html( defined( 'CG_PRO_VERSION' ) ? (string) CG_PRO_VERSION : null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	}
);

/** Remembers the dismissal per user and add-on version. */
function certificate_generator_dismiss_addon_notice(): void {
	check_admin_referer( 'certificate_generator_dismiss_addon_notice' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'certificate-generator' ), '', array( 'response' => 403 ) );
	}
	$version = isset( $_GET['version'] ) ? sanitize_text_field( wp_unslash( $_GET['version'] ) ) : '';
	if ( 1 === preg_match( '/^\d+(\.\d+){0,3}$/', $version ) ) {
		update_user_meta( get_current_user_id(), 'certificate_generator_addon_notice_dismissed', $version );
	}
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
}
add_action( 'admin_post_certificate_generator_dismiss_addon_notice', 'certificate_generator_dismiss_addon_notice' );
