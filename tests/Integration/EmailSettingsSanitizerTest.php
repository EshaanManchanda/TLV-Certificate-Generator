<?php
/**
 * certificate_generator_sanitize_settings() (includes/Admin/settings.php): the sanitizer behind the option
 * `certificate_generator_settings_email`, which several forms post into.
 *
 * Per-recipient-type email templates used to be saved here too (students_email_*, …). They are the Pro add-on's
 * now, but they live in this option, so the free plugin's forms must leave them exactly as they are.
 */
class EmailSettingsSanitizerTest extends WP_UnitTestCase {

	/** What an install with per-type templates saved (by Pro, or by free before 8.0.0) holds. */
	private function saved_option(): array {
		return array(
			'email'                             => 'contact@example.test',
			'students_email_subject'            => 'Students subject',
			'students_email_message'            => '<p>Students body</p>',
			'students_email_attach_certificate' => '1',
			'teachers_email_attach_certificate' => '1',
			'schools_email_attach_certificate'  => '0',
			'schools_email_cc'                  => 'cc@example.test',
		);
	}

	/**
	 * Saving the Email Sending form (it carries auto_send_enabled and email_logo) used to rewrite every
	 * {type}_email_attach_certificate to "off" because the form had no such checkboxes. That would switch off
	 * attachments in Pro's templates on any save of the free plugin's form.
	 */
	public function test_saving_the_email_sending_form_does_not_touch_recipient_type_templates(): void {
		update_option( 'certificate_generator_settings_email', $this->saved_option() );

		$out = certificate_generator_sanitize_settings(
			array(
				'auto_send_enabled' => '1',
				'email_logo'        => 'https://example.test/logo.png',
			)
		);

		$this->assertTrue( $out['auto_send_enabled'] );
		$this->assertSame( 'https://example.test/logo.png', $out['email_logo'] );
		foreach ( $this->saved_option() as $key => $value ) {
			$this->assertSame( $value, $out[ $key ], "$key must be left as saved" );
		}
	}

	public function test_saving_the_general_form_does_not_touch_recipient_type_templates(): void {
		update_option( 'certificate_generator_settings_email', $this->saved_option() );

		$out = certificate_generator_sanitize_settings(
			array(
				'email'       => 'new-contact@example.test',
				'title_color' => '#112233',
			)
		);

		$this->assertSame( 'new-contact@example.test', $out['email'] );
		$this->assertSame( '#112233', $out['title_color'] );
		$this->assertSame( 'Students subject', $out['students_email_subject'] );
		$this->assertSame( '1', $out['students_email_attach_certificate'] );
		$this->assertSame( '0', $out['schools_email_attach_certificate'] );
	}

	public function test_recipient_type_fields_in_a_free_form_submission_are_not_saved(): void {
		update_option( 'certificate_generator_settings_email', $this->saved_option() );

		$out = certificate_generator_sanitize_settings(
			array(
				'auto_send_enabled'      => '1',
				'students_email_subject' => 'Injected by a crafted request',
			)
		);

		$this->assertSame( 'Students subject', $out['students_email_subject'], 'only the Pro add-on saves these fields' );
	}

	public function test_a_fresh_install_gets_no_recipient_type_defaults(): void {
		delete_option( 'certificate_generator_settings_email' );

		\CertificateGenerator\Services\SettingsService::seed_defaults();

		$this->assertSame( array(), (array) get_option( 'certificate_generator_settings_email', array() ), 'activation no longer seeds per-type templates' );
		$this->assertNotSame( '', get_option( 'certificate_generator_email_subject' ), 'the global template is still seeded' );
	}

	public function test_activating_again_leaves_saved_recipient_type_templates_as_they_are(): void {
		update_option( 'certificate_generator_settings_email', $this->saved_option() );

		\CertificateGenerator\Services\SettingsService::seed_defaults();

		$this->assertSame( $this->saved_option(), get_option( 'certificate_generator_settings_email' ) );
	}
}
