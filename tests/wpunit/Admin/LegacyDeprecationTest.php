<?php

namespace FakerPress\Tests\Admin;

use FakerPress\Ajax;
use FakerPress\Plugin;
use function FakerPress\make;

/**
 * Tests for the legacy deprecation notices.
 *
 * @since 0.10.6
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

		$this->assertSame( '0.10.6', $notice['version'] );
		$this->assertStringContainsString( '/fakerpress/v1/terms/search', $notice['replacement'] );
	}
}
