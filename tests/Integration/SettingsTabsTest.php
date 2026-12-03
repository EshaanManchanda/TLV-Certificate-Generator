<?php
/**
 * Settings → Certificate Generator (certificate_generator_settings_page(), includes/Admin/settings.php).
 *
 * Shortcode Text moved to the Pro add-on: without it the free plugin shows no such tab, and a link to the
 * old ?tab=shortcode_text falls back to General. The add-on's tabs arrive only through the
 * certificate_generator_settings_tabs filter, which these tests exercise without loading Pro.
 */
class SettingsTabsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	private function render( string $tab ): string {
		$_GET['tab'] = $tab;
		ob_start();
		certificate_generator_settings_page();
		return (string) ob_get_clean();
	}

	public function test_free_alone_has_no_shortcode_text_tab(): void {
		$html = $this->render( 'general' );

		$this->assertStringContainsString( 'Email Templates', $html, 'the free tabs are there' );
		$this->assertStringNotContainsString( 'Shortcode Text', $html );
		$this->assertStringNotContainsString( 'tab=shortcode_text', $html );
	}

	public function test_a_link_to_the_old_shortcode_text_tab_falls_back_to_general(): void {
		$html = $this->render( 'shortcode_text' );

		$this->assertStringContainsString( 'General Settings', $html, 'General tab content is shown' );
		$this->assertStringNotContainsString( 'certificate_generator_shortcode_text[', $html, 'no shortcode-text form' );
	}

	// ── Email Templates tab ─────────────────────────────────────────────────

	public function test_email_templates_tab_shows_one_email_template_and_no_priority_wording(): void {
		$html = $this->render( 'templates' );

		$this->assertStringContainsString( 'Email Sending', $html, 'Auto-Send, logo and rate limits' );
		$this->assertStringContainsString( 'Email Template', $html, 'the one template Free sends' );
		$this->assertStringContainsString( 'name="certificate_generator_email_subject"', $html );
		$this->assertStringContainsString( 'Send Test Email', $html );
		foreach ( array( 'Per-Type Email Templates', 'Email Templates by Certificate Type', 'Template Priority', 'Priority 0', 'Priority 1', 'Priority 2', 'Global Fallback Template' ) as $removed ) {
			$this->assertStringNotContainsString( $removed, $html, "$removed belongs to the Pro add-on now" );
		}
		$this->assertStringNotContainsString( 'certificate_generator_settings_email[students_email_', $html, 'no recipient-type fields' );
		$this->assertStringNotContainsString( 'name="cg_et_save"', $html, 'no certificate-type form' );
	}

	public function test_email_templates_tab_fires_the_hook_for_add_ons(): void {
		$tabs = array();
		$spy  = static function ( $tab ) use ( &$tabs ): void {
			$tabs[] = $tab;
			echo '<p id="addon-card">add-on card</p>';
		};
		add_action( 'certificate_generator_settings_tab_content_after', $spy );

		$html = $this->render( 'templates' );
		$this->render( 'tools' );

		remove_action( 'certificate_generator_settings_tab_content_after', $spy );
		$this->assertSame( array( 'templates' ), $tabs, 'fires once, for the Email Templates tab' );
		$this->assertStringContainsString( 'id="addon-card"', $html );
	}

	public function test_an_add_on_tab_added_through_the_filter_is_listed_and_rendered(): void {
		$add_tab = static function ( array $tabs ): array {
			$tabs['shortcode_text'] = 'Shortcode Text';
			return $tabs;
		};
		add_filter( 'certificate_generator_settings_tabs', $add_tab );
		add_action(
			'certificate_generator_settings_tab_shortcode_text',
			$render = static function (): void {
				echo '<p id="addon-tab-body">from the add-on</p>';
			}
		);

		$html = $this->render( 'shortcode_text' );

		remove_filter( 'certificate_generator_settings_tabs', $add_tab );
		remove_action( 'certificate_generator_settings_tab_shortcode_text', $render );

		$this->assertStringContainsString( 'tab=shortcode_text', $html, 'the add-on tab is in the tab bar' );
		$this->assertStringContainsString( 'id="addon-tab-body"', $html, 'and its content is rendered' );
	}
}
