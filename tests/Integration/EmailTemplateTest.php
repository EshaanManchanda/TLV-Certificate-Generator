<?php
/**
 * The email template certificate_generator_send_email() uses (includes/Email/functions.php).
 *
 * The free plugin sends one template: the global one from Settings → Email Templates. Per-recipient-type and
 * per-certificate-type templates are the Pro add-on's (its own EmailTemplateMappingTest); it reaches the send
 * through the certificate_generator_email_template filter, which these tests exercise without loading Pro.
 */
class EmailTemplateTest extends WP_UnitTestCase {

	private static string $template_image;
	private static string $template_url;

	/** @var callable|null */
	private $filter = null;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		$upload_dir = wp_upload_dir();
		$dir        = $upload_dir['basedir'] . '/cg-phpunit-email-template-test';
		wp_mkdir_p( $dir );
		self::$template_image = $dir . '/template.png';
		self::$template_url   = $upload_dir['baseurl'] . '/cg-phpunit-email-template-test/template.png';

		$im    = imagecreatetruecolor( 800, 600 );
		$white = imagecolorallocate( $im, 255, 255, 255 );
		imagefill( $im, 0, 0, $white );
		imagepng( $im, self::$template_image );
		imagedestroy( $im );
	}

	public static function tear_down_after_class(): void {
		if ( self::$template_image && file_exists( self::$template_image ) ) {
			unlink( self::$template_image );
			@rmdir( dirname( self::$template_image ) );
		}
		parent::tear_down_after_class();
	}

	public function tear_down(): void {
		if ( null !== $this->filter ) {
			remove_filter( 'certificate_generator_email_template', $this->filter, 10 );
			$this->filter = null;
		}
		parent::tear_down();
	}

	private function add_template_filter( callable $callback ): void {
		$this->filter = $callback;
		add_filter( 'certificate_generator_email_template', $callback, 10, 2 );
	}

	private function seed_student( string $cert_type, string $email, string $name ): void {
		global $wpdb;
		$tables = \CertificateGenerator\Database\CustomTables::instance();

		$wpdb->insert(
			$tables->get_table( 'certificate_templates' ),
			array(
				'template_name'    => 'Email Template Test',
				'certificate_type' => $cert_type,
				'template_url'     => self::$template_url,
				'orientation'      => 'landscape',
				'status'           => 'published',
				'extra_fields'     => wp_json_encode( array( '1_position_x' => 50, '1_position_y' => 50 ) ),
				'created_at'       => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			)
		);
		$wpdb->insert(
			$tables->get_table( 'students' ),
			array(
				'wp_post_id'       => null,
				'student_name'     => $name,
				'email'            => $email,
				'certificate_type' => $cert_type,
				'issue_date'       => current_time( 'Y-m-d' ),
				'created_at'       => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			)
		);
		$wpdb->insert(
			$wpdb->prefix . 'certificate_generator',
			array(
				'student_name'     => $name,
				'email'            => $email,
				'certificate_type' => $cert_type,
				'certificate_data' => wp_json_encode( array() ),
				'pdf_path'         => '',
				'generated_via'    => 'bulk',
			)
		);
	}

	/** Sends the certificate email for $email through wp_mail (stubbed) and returns what wp_mail got. */
	private function capture_send( string $email ): ?array {
		$captured = null;
		add_filter(
			'wp_mail',
			function ( $args ) use ( &$captured ) {
				$captured = $args;
				return $args;
			}
		);
		add_filter( 'pre_wp_mail', '__return_true' );

		global $wpdb;
		$cg_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}certificate_generator WHERE email = %s ORDER BY id DESC LIMIT 1", $email ) );
		certificate_generator_send_email( $cg_id, false );

		return $captured;
	}

	// ── What the free plugin sends on its own ──────────────────────────────

	public function test_the_global_template_is_the_one_sent(): void {
		update_option( 'certificate_generator_email_subject', 'Global subject for {certificate_title}' );
		update_option( 'certificate_generator_email_body', '<p>Global body for {name}</p>' );
		$this->seed_student( 'GlobalType', 'global@example.test', 'Global Student' );

		$captured = $this->capture_send( 'global@example.test' );

		$this->assertNotNull( $captured, 'wp_mail should have been called' );
		$this->assertSame( 'Global subject for GlobalType', $captured['subject'] );
		$this->assertStringContainsString( 'Global body for Global Student', $captured['message'] );
	}

	public function test_the_attachment_is_on_by_default(): void {
		$this->seed_student( 'AttachType', 'attach@example.test', 'Attach Student' );

		$captured = $this->capture_send( 'attach@example.test' );

		$this->assertNotEmpty( $captured['attachments'], 'a single certificate PDF is attached by default' );
	}

	/**
	 * Per-recipient-type options and per-certificate-type rows are saved data the free plugin leaves alone
	 * but no longer applies: they are the Pro add-on's templates.
	 */
	public function test_saved_per_type_and_certificate_type_templates_are_not_applied_without_the_add_on(): void {
		global $wpdb;
		update_option( 'certificate_generator_email_subject', 'Global subject' );
		update_option(
			'certificate_generator_settings_email',
			array(
				'students_email_subject' => 'Per-type subject',
				'students_email_message' => '<p>Per-type body</p>',
			)
		);
		$wpdb->insert(
			\CertificateGenerator\Database\CustomTables::instance()->get_table( 'email_templates' ),
			array(
				'name'               => 'Mapped Template',
				'certificate_type'   => 'MappedType',
				'subject'            => 'Certificate-type subject',
				'message'            => '<p>Certificate-type body</p>',
				'attach_certificate' => 0,
				'created_at'         => current_time( 'mysql' ),
				'updated_at'         => current_time( 'mysql' ),
			)
		);
		$this->seed_student( 'MappedType', 'mapped@example.test', 'Mapped Student' );

		$captured = $this->capture_send( 'mapped@example.test' );

		$this->assertSame( 'Global subject', $captured['subject'] );
		$this->assertStringNotContainsString( 'Per-type body', $captured['message'] );
		$this->assertStringNotContainsString( 'Certificate-type body', $captured['message'] );
		$this->assertNotEmpty( $captured['attachments'], "the row's attach_certificate = 0 is not applied either" );
		$this->assertSame( 'Per-type subject', get_option( 'certificate_generator_settings_email' )['students_email_subject'], 'and the saved data is untouched' );
		$this->assertSame( 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}cg_email_templates WHERE certificate_type = 'MappedType'" ) );
	}

	// ── The extension point ────────────────────────────────────────────────

	public function test_the_filter_can_replace_template_fields_and_receives_the_context(): void {
		update_option( 'certificate_generator_email_subject', 'Global subject' );
		$this->seed_student( 'FilterType', 'filter@example.test', 'Filter Student' );
		$seen = null;
		$this->add_template_filter(
			static function ( array $template, array $context ) use ( &$seen ): array {
				$seen                = array(
					'template' => $template,
					'context'  => $context,
				);
				$template['subject'] = 'Filtered for {certificate_title}';
				$template['title']   = 'Filtered title';
				$template['message'] = '<p>Filtered body for {name}</p>';
				return $template;
			}
		);

		$captured = $this->capture_send( 'filter@example.test' );

		$this->assertSame( 'Filtered for FilterType', $captured['subject'], 'placeholders are still filled in after the filter' );
		$this->assertStringContainsString( 'Filtered body for Filter Student', $captured['message'] );
		$this->assertSame( 'Global subject', $seen['template']['subject'], 'the filter starts from the global template' );
		$this->assertSame( '1', $seen['template']['attach_certificate'] );
		$this->assertSame( 'students', $seen['context']['entity_type'] );
		$this->assertSame( 'FilterType', $seen['context']['certificate_type'] );
		$this->assertGreaterThan( 0, $seen['context']['cg_id'] );
	}

	public function test_the_filter_can_switch_the_attachment_off(): void {
		$this->seed_student( 'NoAttachType', 'noattach@example.test', 'No Attach Student' );
		$this->add_template_filter(
			static function ( array $template ): array {
				$template['attach_certificate'] = '0';
				return $template;
			}
		);

		$captured = $this->capture_send( 'noattach@example.test' );

		$this->assertEmpty( $captured['attachments'] );
	}

	public function test_the_filter_can_add_reply_to_cc_and_bcc(): void {
		$this->seed_student( 'HeaderType', 'headers@example.test', 'Header Student' );
		$this->add_template_filter(
			static function ( array $template ): array {
				$template['reply_to'] = 'reply@example.test';
				$template['cc']       = 'cc1@example.test, cc2@example.test';
				$template['bcc']      = 'bcc@example.test';
				return $template;
			}
		);

		$captured = $this->capture_send( 'headers@example.test' );
		$headers  = implode( "\n", (array) $captured['headers'] );

		$this->assertStringContainsString( 'Reply-To: reply@example.test', $headers );
		$this->assertStringContainsString( 'Cc: cc1@example.test', $headers );
		$this->assertStringContainsString( 'Cc: cc2@example.test', $headers );
		$this->assertStringContainsString( 'Bcc: bcc@example.test', $headers );
	}

	public function test_a_filter_that_returns_something_other_than_an_array_keeps_the_global_template(): void {
		update_option( 'certificate_generator_email_subject', 'Global subject' );
		$this->seed_student( 'BrokenFilterType', 'broken@example.test', 'Broken Student' );
		$this->add_template_filter( static fn( $template ) => 'not a template' );

		$captured = $this->capture_send( 'broken@example.test' );

		$this->assertNotNull( $captured, 'the email is still sent' );
		$this->assertSame( 'Global subject', $captured['subject'] );
	}
}
