<?php
/**
 * Tests for the Hooks service provider.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests;

use FakerPress\Hooks;
use FakerPress\Plugin;

use function FakerPress\make;

/**
 * Class HooksTest
 *
 * @since 0.11.0
 */
class HooksTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The text domain points WordPress at the plugin's real languages folder.
	 *
	 * @test
	 */
	public function it_should_load_the_text_domain_from_the_plugin_languages_folder(): void {
		global $wp_textdomain_registry;

		make( Hooks::class )->load_text_domain();

		$paths = ( new \ReflectionProperty( $wp_textdomain_registry, 'custom_paths' ) );
		$paths->setAccessible( true );
		$path = $paths->getValue( $wp_textdomain_registry )[ Plugin::$slug ] ?? '';

		$this->assertDirectoryExists( $path );
		$this->assertFileExists( $path . '/fakerpress.pot' );
	}
}
