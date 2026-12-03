<?php
/**
 * The search shortcodes ([certificate_generator_student_search], _teacher_search, _school_search) print their
 * title, subtitle, button and help text from shortcode attributes, which anyone who can edit a page controls.
 * certificate_generator_get_shortcode_text() (includes/Services/certificate-search.php) must escape every one
 * of them, and must let an extension supply sitewide wording through the certificate_generator_shortcode_text
 * filter without bypassing that escaping.
 */
class ShortcodeTextEscapingTest extends WP_UnitTestCase {

	private const PAYLOAD = '<script>alert(1)</script>';
	private const ESCAPED = '&lt;script&gt;alert(1)&lt;/script&gt;';

	/** @var callable|null */
	private $filter = null;

	public function tear_down(): void {
		$_GET = array();
		if ( null !== $this->filter ) {
			remove_filter( 'certificate_generator_shortcode_text', $this->filter, 10 );
			$this->filter = null;
		}
		parent::tear_down();
	}

	private function add_text_filter( callable $callback ): void {
		$this->filter = $callback;
		add_filter( 'certificate_generator_shortcode_text', $callback, 10, 3 );
	}

	// ── The resolver ────────────────────────────────────────────────────────

	public function test_resolver_returns_the_default_when_no_attribute_is_given(): void {
		$this->assertSame( 'Default title', certificate_generator_get_shortcode_text( 'student_title', '', 'Default title' ) );
	}

	public function test_resolver_prefers_a_non_empty_attribute_over_the_default(): void {
		$this->assertSame( 'My title', certificate_generator_get_shortcode_text( 'student_title', 'My title', 'Default title' ) );
	}

	public function test_resolver_escapes_the_attribute(): void {
		$this->assertSame( self::ESCAPED, certificate_generator_get_shortcode_text( 'student_title', self::PAYLOAD, 'Default' ) );
	}

	public function test_resolver_escapes_text_supplied_by_the_filter(): void {
		$this->add_text_filter( static fn( string $text ): string => '<img src=x onerror=alert(1)>' );

		$out = certificate_generator_get_shortcode_text( 'student_title', '', 'Default' );

		$this->assertStringNotContainsString( '<img', $out );
		$this->assertStringContainsString( '&lt;img', $out );
	}

	public function test_filter_receives_the_text_slot_and_the_attribute(): void {
		$seen = array();
		$this->add_text_filter(
			static function ( string $text, string $key, string $atts_value ) use ( &$seen ): string {
				$seen = array( $text, $key, $atts_value );
				return $text;
			}
		);

		certificate_generator_get_shortcode_text( 'school_button', '', 'Search Certificates' );
		$this->assertSame( array( 'Search Certificates', 'school_button', '' ), $seen, 'no attribute: default text, empty attribute' );

		certificate_generator_get_shortcode_text( 'school_button', 'Go', 'Search Certificates' );
		$this->assertSame( array( 'Go', 'school_button', 'Go' ), $seen, 'attribute given: attribute text and value' );
	}

	public function test_filter_can_supply_sitewide_wording(): void {
		$this->add_text_filter( static fn( string $text, string $key ): string => 'student_title' === $key ? 'Sitewide title' : $text );

		$this->assertSame( 'Sitewide title', certificate_generator_get_shortcode_text( 'student_title', '', 'Default' ) );
		$this->assertSame( 'Default', certificate_generator_get_shortcode_text( 'student_subtitle', '', 'Default' ), 'other slots untouched' );
	}

	// ── The three shortcodes, end to end ────────────────────────────────────

	/**
	 * @return array<string, array{0: callable-string}>
	 */
	public static function shortcodes(): array {
		return array(
			'student' => array( 'certificate_generator_student_search_shortcode' ),
			'teacher' => array( 'certificate_generator_teacher_search_shortcode' ),
			'school'  => array( 'certificate_generator_school_search_shortcode' ),
		);
	}

	/**
	 * @dataProvider shortcodes
	 */
	public function test_every_text_attribute_is_escaped_in_the_rendered_form( string $shortcode ): void {
		$_GET = array(); // no query parameters, so the form renders rather than the results.

		$html = $shortcode(
			array(
				'title'       => self::PAYLOAD,
				'subtitle'    => self::PAYLOAD,
				'button_text' => self::PAYLOAD,
				'help_text'   => self::PAYLOAD,
			)
		);

		$this->assertStringNotContainsString( self::PAYLOAD, $html, 'an attribute reached the page as live markup' );
		$this->assertSame( 4, substr_count( $html, self::ESCAPED ), 'title, subtitle, button and help must each print once, escaped' );
	}

	/**
	 * @dataProvider shortcodes
	 */
	public function test_default_wording_renders_without_attributes( string $shortcode ): void {
		$_GET = array();

		$html = $shortcode( array() );

		$this->assertStringContainsString( 'Search Certificates', $html );
		$this->assertStringNotContainsString( '&lt;', $html, 'default wording has nothing to escape' );
	}
}
