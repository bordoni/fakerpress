<?php

namespace FakerPress\Tests\Admin;

use FakerPress\Ajax;
use FakerPress\Fields;
use FakerPress\Plugin;
use function FakerPress\make;

/**
 * Tests for the legacy deprecation notices.
 *
 * @since 0.11.0
 */
class LegacyDeprecationTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Verify the AJAX term search reports its deprecation.
	 *
	 * @test
	 */
	public function it_should_deprecate_the_ajax_term_search(): void {
		$captured = [];

		$listener = static function ( $function, $replacement, $version ) use ( &$captured ) {
			$captured[] = [
				'function'    => $function,
				'replacement' => $replacement,
				'version'     => $version,
			];
		};

		add_action( 'deprecated_function_run', $listener, 10, 3 );

		$this->setExpectedDeprecated( Ajax::class . '::search_terms' );

		try {
			wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

			$response = make( Ajax::class )->search_terms(
				[
					'search'     => '',
					'post_type'  => [],
					'taxonomies' => [ 'category' ],
					'exclude'    => [],
					'page'       => 1,
					'page_limit' => 10,
					'nonce'      => wp_create_nonce( Plugin::$slug . '-select2-search_terms' ),
				]
			);
		} finally {
			remove_action( 'deprecated_function_run', $listener, 10 );
		}

		$this->assertIsObject( $response, 'The non-AJAX call should return the response object.' );

		$notices = array_values(
			array_filter(
				$captured,
				static function ( $notice ) {
					return Ajax::class . '::search_terms' === $notice['function'];
				}
			)
		);

		$this->assertNotEmpty( $notices, 'The term search should trigger a deprecation notice.' );

		$notice = $notices[0];

		$this->assertSame( '0.11.0', $notice['version'] );
		$this->assertStringContainsString( '/fakerpress/v1/terms/search', $notice['replacement'] );
	}

	/**
	 * Verify hooking the legacy field types filter reports its deprecation.
	 *
	 * @test
	 */
	public function it_should_deprecate_the_fields_filter(): void {
		$this->setExpectedDeprecated( 'fakerpress.fields' );

		// Each legacy field file reports itself once, the first time it loads.
		$files = [
			'src/FakerPress/Fields/Factory.php'         => Fields\Factory::class,
			'src/FakerPress/Fields/Field_Interface.php' => Fields\Field_Interface::class,
			'src/FakerPress/Fields/Field_Abstract.php'  => Fields\Field_Abstract::class,
			'src/FakerPress/Fields/Raw_Field.php'       => Fields\Raw_Field::class,
			'src/FakerPress/Fields/Fieldset_Field.php'  => Fields\Fieldset_Field::class,
		];

		foreach ( $files as $file => $class ) {
			if ( ! class_exists( $class, false ) && ! interface_exists( $class, false ) ) {
				$this->setExpectedDeprecated( $file );
			}
		}

		$callback = static function ( $types ) {
			return $types;
		};

		add_filter( 'fakerpress.fields', $callback );

		try {
			$types = make( Fields\Factory::class )->get_all_types();
		} finally {
			remove_filter( 'fakerpress.fields', $callback );
		}

		$this->assertArrayHasKey( Fields\Raw_Field::get_slug(), $types, 'The legacy types still resolve.' );
	}
}
