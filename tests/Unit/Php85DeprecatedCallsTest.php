<?php
/**
 * PHP 8.5 deprecates functions that have done nothing since PHP 8.0, when their resources became objects:
 * imagedestroy(), curl_close(), curl_share_close(), finfo_close(), xml_parser_free() (each checked on PHP 8.5.12:
 * "Function … is deprecated since 8.5"). The plugin needs PHP 8.2+, so unset() is the replacement. PHPUnit 9 does
 * not fail on deprecations, so the integration suite on 8.5 stays green while every PNG render logs a notice; this
 * static check catches them on any PHP version.
 */

use PHPUnit\Framework\TestCase;

class Php85DeprecatedCallsTest extends TestCase {

	private const DEPRECATED = array( 'imagedestroy', 'curl_close', 'curl_share_close', 'finfo_close', 'xml_parser_free' );

	/**
	 * Direct calls to a deprecated function in $source, as "name:line". Method calls, static calls,
	 * declarations and look-alike names (my_imagedestroy) don't count.
	 *
	 * @return string[]
	 */
	private function deprecated_calls( string $source ): array {
		$tokens = token_get_all( $source );
		$skip   = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$found  = array();
		foreach ( $tokens as $i => $token ) {
			if ( ! is_array( $token ) || ! in_array( $token[0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) ) {
				continue;
			}
			$name = strtolower( ltrim( $token[1], '\\' ) );
			if ( ! in_array( $name, self::DEPRECATED, true ) ) {
				continue;
			}
			$prev = $i - 1;
			while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], $skip, true ) ) {
				--$prev;
			}
			if ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST ), true ) ) {
				continue;
			}
			$next = $i + 1;
			while ( isset( $tokens[ $next ] ) && is_array( $tokens[ $next ] ) && in_array( $tokens[ $next ][0], $skip, true ) ) {
				++$next;
			}
			if ( isset( $tokens[ $next ] ) && '(' === $tokens[ $next ] ) {
				$found[] = $name . ':' . $token[2];
			}
		}
		return $found;
	}

	public function test_detector_finds_direct_calls_only(): void {
		$src = "<?php\nimagedestroy( \$a );\n\\curl_close(\$c);\nIMAGEDESTROY(\$b);\n\$o->imagedestroy();\nFoo::finfo_close();\nfunction xml_parser_free() {}\nmy_imagedestroy(\$x);\n// imagedestroy( \$y );\n\$s = 'imagedestroy(';\n";
		$this->assertSame( array( 'imagedestroy:2', 'curl_close:3', 'imagedestroy:4' ), $this->deprecated_calls( $src ) );
	}

	public function test_plugin_source_has_no_php85_deprecated_calls(): void {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/certificate-generator.php' );
		foreach ( array( 'includes', 'src' ) as $dir ) {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $file ) {
				if ( 'php' === $file->getExtension() ) {
					$files[] = $file->getPathname();
				}
			}
		}
		$this->assertGreaterThan( 50, count( $files ), 'the scan found the plugin source' );
		$hits = array();
		foreach ( $files as $file ) {
			foreach ( $this->deprecated_calls( (string) file_get_contents( $file ) ) as $hit ) {
				$hits[] = substr( $file, strlen( $root ) + 1 ) . ' ' . $hit;
			}
		}
		$this->assertSame( array(), $hits, 'Use unset() instead (PHP 8.5 deprecation)' );
	}
}
