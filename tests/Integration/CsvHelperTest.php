<?php
/**
 * certificate_generator_fputcsv() (includes/Core/security-helper.php): the writer behind every CSV the plugin
 * exports. It neutralises spreadsheet formulas and must not raise PHP's "$escape parameter must be provided"
 * deprecation (8.4+), which used to be logged for every row of every export. (CsvEscapeArgumentTest guards the
 * source on any PHP version; this one fails on 8.4+ if the notice comes back.)
 */
class CsvHelperTest extends WP_UnitTestCase {

	/** @return array{0: string, 1: string[]} The CSV written and any deprecations raised while writing it. */
	private function write( array $rows ): array {
		$deprecations = array();
		set_error_handler(
			static function ( int $no, string $message ) use ( &$deprecations ): bool {
				if ( E_DEPRECATED === $no || E_USER_DEPRECATED === $no ) {
					$deprecations[] = $message;
				}
				return true;
			}
		);
		try {
			$handle = fopen( 'php://memory', 'w+' );
			foreach ( $rows as $row ) {
				certificate_generator_fputcsv( $handle, $row );
			}
			rewind( $handle );
			$csv = (string) stream_get_contents( $handle );
			fclose( $handle );
		} finally {
			restore_error_handler();
		}
		return array( $csv, $deprecations );
	}

	public function test_writing_rows_raises_no_deprecation(): void {
		[ , $deprecations ] = $this->write( array( array( 'Name', 'Email' ), array( 'Jane', 'jane@example.test' ) ) );

		$this->assertSame( array(), $deprecations );
	}

	public function test_output_is_standard_csv(): void {
		[ $csv ] = $this->write( array( array( 'plain', 'with, comma', 'with "quote"', 'two' . "\n" . 'lines' ) ) );

		$this->assertSame( "plain,\"with, comma\",\"with \"\"quote\"\"\",\"two\nlines\"\n", $csv );
	}

	public function test_the_escape_character_is_still_the_backslash_php_has_always_used(): void {
		// A field holding the escape character is quoted, exactly as with PHP's default, so existing files read back the same.
		[ $csv ] = $this->write( array( array( 'C:\\path\\', 'x' ) ) );

		$this->assertSame( "\"C:\\path\\\",x\n", $csv );
	}

	/** @dataProvider formula_cells */
	public function test_cells_that_could_run_as_formulas_are_prefixed(string $cell, string $expected): void {
		[ $csv ] = $this->write( array( array( $cell ) ) );

		$this->assertSame( $expected . "\n", $csv );
	}

	/** @return array<string, array{0: string, 1: string}> */
	public static function formula_cells(): array {
		return array(
			'equals' => array( '=SUM(A1)', "'=SUM(A1)" ),
			'plus'   => array( '+1', "'+1" ),
			'minus'  => array( '-1', "'-1" ),
			'at'     => array( '@cmd', "'@cmd" ),
			'a name' => array( 'Jane', 'Jane' ),
		);
	}
}
