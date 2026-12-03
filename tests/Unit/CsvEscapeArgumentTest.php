<?php
/**
 * PHP 8.4 deprecates calling fputcsv(), fgetcsv() and str_getcsv() without the $escape argument ("the $escape
 * parameter must be provided as its default value will change"). The notice fired for every row of every export and
 * import, and PHP 8.5 keeps it. This guards the plugin source on any PHP version, including the 8.2 the unit suite
 * runs on: every direct call must spell out separator, enclosure and escape. Exports go through
 * certificate_generator_fputcsv() (includes/Core/security-helper.php), the one place that calls fputcsv().
 */

use PHPUnit\Framework\TestCase;

class CsvEscapeArgumentTest extends TestCase {

	/** Smallest argument count that includes $escape. */
	private const NEEDS = array(
		'fputcsv'    => 5, // $stream, $fields, $separator, $enclosure, $escape
		'fgetcsv'    => 5, // $stream, $length, $separator, $enclosure, $escape
		'str_getcsv' => 4, // $string, $separator, $enclosure, $escape
	);

	/**
	 * Direct calls to the functions above in $source, as [name, line, argument count].
	 * Method calls (->fgetcsv), static calls, declarations and look-alike names (my_fputcsv) are not direct calls.
	 *
	 * @return array<int, array{0: string, 1: int, 2: int}>
	 */
	private function csv_calls( string $source ): array {
		$tokens = token_get_all( $source );
		$count  = count( $tokens );
		$skip   = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$open   = array( '(', '[', '{' );
		$close  = array( ')', ']', '}' );
		$found  = array();

		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] || ! isset( self::NEEDS[ strtolower( $tokens[ $i ][1] ) ] ) ) {
				continue;
			}
			$prev = $i - 1;
			while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], $skip, true ) ) {
				--$prev;
			}
			if ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true ) ) {
				continue;
			}
			$next = $i + 1;
			while ( isset( $tokens[ $next ] ) && is_array( $tokens[ $next ] ) && in_array( $tokens[ $next ][0], $skip, true ) ) {
				++$next;
			}
			if ( ! isset( $tokens[ $next ] ) || '(' !== $tokens[ $next ] ) {
				continue;
			}

			$depth = 0;
			$args  = 0;
			$any   = false;
			for ( $j = $next; $j < $count; $j++ ) {
				$token = $tokens[ $j ];
				$text  = is_array( $token ) ? $token[1] : $token;
				$id    = is_array( $token ) ? $token[0] : null;
				if ( in_array( $text, $open, true ) || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
					++$depth;
					if ( 1 === $depth ) {
						continue;
					}
				} elseif ( in_array( $text, $close, true ) ) {
					--$depth;
					if ( 0 === $depth ) {
						break;
					}
				} elseif ( ',' === $text && 1 === $depth ) {
					++$args;
					continue;
				}
				if ( null !== $id && in_array( $id, $skip, true ) ) {
					continue;
				}
				$any = true;
			}
			$found[] = array( strtolower( $tokens[ $i ][1] ), $tokens[ $i ][2], $any ? $args + 1 : 0 );
		}
		return $found;
	}

	// ── The scanner itself ─────────────────────────────────────────────────

	public function test_the_scanner_counts_arguments_and_ignores_things_that_are_not_direct_calls(): void {
		$source = <<<'PHP'
<?php
fputcsv( $h, $row );
fputcsv( $h, array( 'a', 'b' ), ',', '"', '\\' );
$x = fgetcsv( $h, 0, $delim );
$y = fgetcsv( $h, 0, ',', '"', '\\' );
$z = str_getcsv( $line, ',' );
$this->fgetcsv( $a );
Foo::fputcsv( $a );
function fputcsv( $a, $b ) {}
my_fputcsv( $a, $b );
// fputcsv( $in, $a, $comment );
$s = "fgetcsv( \$in, \$a, \$string )";
PHP;

		$this->assertSame(
			array(
				array( 'fputcsv', 2, 2 ),
				array( 'fputcsv', 3, 5 ),
				array( 'fgetcsv', 4, 3 ),
				array( 'fgetcsv', 5, 5 ),
				array( 'str_getcsv', 6, 2 ),
			),
			$this->csv_calls( $source )
		);
	}

	public function test_the_scanner_counts_nested_commas_as_one_argument(): void {
		$source = '<?php fputcsv( $h, array( 1, 2, array( 3, 4 ) ), fn( $a, $b ) => $a, \'"\', \'\\\\\' );';

		$this->assertSame( array( array( 'fputcsv', 1, 5 ) ), $this->csv_calls( $source ) );
	}

	// ── The plugin source ──────────────────────────────────────────────────

	/** @return string[] */
	private function plugin_php_files(): array {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/certificate-generator.php' );
		foreach ( array( 'includes', 'src' ) as $dir ) {
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( 'php' === $file->getExtension() ) {
					$files[] = $file->getPathname();
				}
			}
		}
		return $files;
	}

	public function test_every_csv_call_in_the_plugin_spells_out_the_escape_argument(): void {
		$scanned    = 0;
		$violations = array();
		foreach ( $this->plugin_php_files() as $file ) {
			foreach ( $this->csv_calls( (string) file_get_contents( $file ) ) as list( $name, $line, $args ) ) {
				++$scanned;
				if ( $args < self::NEEDS[ $name ] ) {
					$violations[] = str_replace( dirname( __DIR__, 2 ) . '/', '', str_replace( '\\', '/', $file ) ) . ":$line $name() has $args argument(s), needs " . self::NEEDS[ $name ];
				}
			}
		}

		$this->assertGreaterThan( 5, $scanned, 'the scan found the plugin\'s CSV calls (fputcsv in the helper, fgetcsv in the importer)' );
		$this->assertSame( array(), $violations, "PHP 8.4+ deprecates relying on the default \$escape:\n" . implode( "\n", $violations ) );
	}
}
