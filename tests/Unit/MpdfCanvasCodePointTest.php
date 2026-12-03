<?php
/**
 * MpdfCanvas::code_point() replaces mb_ord(), which WordPress only polyfills from 7.1 while the plugin supports 6.0
 * (Plugin Check: wp_function_not_compatible_with_requires_wp). It picks the script font for every character of
 * a Unicode certificate, so it must agree with mb_ord() everywhere and reject what mb_ord() rejects.
 */

use CertificateGenerator\Services\MpdfCanvas;
use PHPUnit\Framework\TestCase;

class MpdfCanvasCodePointTest extends TestCase {

	private function code_point( string $char ): int {
		$method = new ReflectionMethod( MpdfCanvas::class, 'code_point' );
		return $method->invoke( null, $char );
	}

	public function test_matches_mb_ord_for_every_code_point(): void {
		$this->assertTrue( function_exists( 'mb_chr' ), 'mbstring is needed as the reference' );
		$mismatches = array();
		for ( $cp = 0; $cp <= 0x10FFFF; $cp++ ) {
			if ( $cp >= 0xD800 && $cp <= 0xDFFF ) {
				continue; // surrogates have no UTF-8 form
			}
			$char = mb_chr( $cp, 'UTF-8' );
			if ( $this->code_point( $char ) !== mb_ord( $char, 'UTF-8' ) ) {
				$mismatches[] = sprintf( 'U+%04X', $cp );
				if ( count( $mismatches ) >= 20 ) {
					break;
				}
			}
		}
		$this->assertSame( array(), $mismatches );
	}

	public function test_one_to_four_byte_examples(): void {
		$this->assertSame( 0x41, $this->code_point( 'A' ) );
		$this->assertSame( 0xE9, $this->code_point( 'é' ) );
		$this->assertSame( 0x0915, $this->code_point( 'क' ) );
		$this->assertSame( 0x1F600, $this->code_point( '😀' ) );
	}

	/** @dataProvider invalid_input */
	public function test_rejects_invalid_input( string $input ): void {
		$this->assertSame( -1, $this->code_point( $input ) );
	}

	public static function invalid_input(): array {
		return array(
			'empty'               => array( '' ),
			'two characters'      => array( 'ab' ),
			'stray continuation'  => array( "\x80" ),
			'invalid lead byte'   => array( "\xFF" ),
			'truncated 3-byte'    => array( "\xE0\xA4" ),
			'overlong slash'      => array( "\xC0\xAF" ),
			'encoded surrogate'   => array( "\xED\xA0\x80" ),
			'above U+10FFFF'      => array( "\xF4\x90\x80\x80" ),
		);
	}
}
