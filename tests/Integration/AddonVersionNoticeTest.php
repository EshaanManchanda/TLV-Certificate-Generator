<?php
/**
 * Notice for a Pro add-on older than 2.0.0 (includes/Admin/addon-version-notice.php).
 */
class AddonVersionNoticeTest extends WP_UnitTestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new RuntimeException( 'redirect:' . $location );
			}
		);
	}

	public function tear_down(): void {
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	public function test_hidden_without_pro_or_with_current_pro(): void {
		$this->assertSame( '', certificate_generator_addon_version_notice_html( null ) );
		$this->assertSame( '', certificate_generator_addon_version_notice_html( '2.0.0' ) );
		$this->assertSame( '', certificate_generator_addon_version_notice_html( '2.1.3' ) );
	}

	public function test_old_pro_shows_dismissible_notice_to_admins(): void {
		$html = certificate_generator_addon_version_notice_html( '1.9.0' );
		$this->assertStringContainsString( 'notice-warning is-dismissible', $html );
		$this->assertStringContainsString( 'Certificate Generator Pro 1.9.0 is installed', $html );
		$this->assertStringContainsString( 'Pro 2.0.0 or later', $html );
		$this->assertStringContainsString( 'action=certificate_generator_dismiss_addon_notice', $html );
		$this->assertStringContainsString( '_wpnonce=', $html );
	}

	public function test_hidden_for_users_without_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', certificate_generator_addon_version_notice_html( '1.9.0' ) );
	}

	public function test_dismissal_applies_to_that_version_only(): void {
		update_user_meta( $this->admin, 'certificate_generator_addon_notice_dismissed', '1.9.0' );
		$this->assertSame( '', certificate_generator_addon_version_notice_html( '1.9.0' ) );
		$this->assertNotSame( '', certificate_generator_addon_version_notice_html( '1.8.0' ) );
	}

	public function test_version_string_is_escaped(): void {
		$html = certificate_generator_addon_version_notice_html( '<script>alert(1)</script>' );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_dismiss_stores_version_for_current_user(): void {
		$this->request( '1.9.0', wp_create_nonce( 'certificate_generator_dismiss_addon_notice' ) );
		try {
			certificate_generator_dismiss_addon_notice();
			$this->fail( 'expected a redirect' );
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'redirect:', $e->getMessage() );
		}
		$this->assertSame( '1.9.0', get_user_meta( $this->admin, 'certificate_generator_addon_notice_dismissed', true ) );
	}

	public function test_dismiss_ignores_a_value_that_is_not_a_version(): void {
		$this->request( '1.9.0"><x', wp_create_nonce( 'certificate_generator_dismiss_addon_notice' ) );
		try {
			certificate_generator_dismiss_addon_notice();
		} catch ( RuntimeException $e ) {
			unset( $e ); // the redirect
		}
		$this->assertSame( '', get_user_meta( $this->admin, 'certificate_generator_addon_notice_dismissed', true ) );
	}

	public function test_dismiss_rejects_a_bad_nonce(): void {
		$this->request( '1.9.0', 'bad' );
		$this->expectException( WPDieException::class );
		try {
			certificate_generator_dismiss_addon_notice();
		} finally {
			$this->assertSame( '', get_user_meta( $this->admin, 'certificate_generator_addon_notice_dismissed', true ) );
		}
	}

	public function test_dismiss_rejects_users_without_manage_options(): void {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->request( '1.9.0', wp_create_nonce( 'certificate_generator_dismiss_addon_notice' ) );
		$this->expectException( WPDieException::class );
		try {
			certificate_generator_dismiss_addon_notice();
		} finally {
			$this->assertSame( '', get_user_meta( $editor, 'certificate_generator_addon_notice_dismissed', true ) );
		}
	}

	private function request( string $version, string $nonce ): void {
		$_GET['version']      = $version;
		$_GET['_wpnonce']     = $nonce;
		$_REQUEST['_wpnonce'] = $nonce;
	}
}
