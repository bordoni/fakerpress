<?php
/**
 * Tests that the plugin's PHP files refuse to run outside WordPress.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests\Security
 */

namespace FakerPress\Tests\Security;

use FakerPress\Plugin;

/**
 * Class DirectAccessTest
 *
 * @since 0.11.1
 */
class DirectAccessTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Every PHP file of the plugin starts with the guard, before any other code.
	 *
	 * Left out: the generated `src/data/readme.php`, which only returns data and has no docblock to follow.
	 *
	 * @test
	 */
	public function it_should_guard_every_php_file_against_direct_requests(): void {
		$files    = [ Plugin::path( 'fakerpress.php' ) ];
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( Plugin::path( 'src' ), \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $iterator as $file ) {
			if ( $file->getExtension() === 'php' && ! str_ends_with( $file->getPathname(), 'src/data/readme.php' ) ) {
				$files[] = $file->getPathname();
			}
		}

		$this->assertGreaterThan( 90, count( $files ) );

		foreach ( $files as $file ) {
			// Only the file docblock, the namespace and its imports may come before the guard.
			$this->assertMatchesRegularExpression(
				'#\A<\?php\n(?:/\*\*.*?\*/\n+)?(?:namespace [^;]+;\n+)?(?:use [^;]+;\n+)*defined\( \'ABSPATH\' \) \|\| exit;\n#s',
				(string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
				str_replace( Plugin::path(), '', $file )
			);
		}
	}
}
