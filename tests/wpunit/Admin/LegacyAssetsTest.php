<?php

namespace FakerPress\Tests\Admin;

use FakerPress\Assets;
use FakerPress\Plugin;
use FakerPress\Utils\Assets as UtilsAssets;
use function FakerPress\make;

/**
 * Tests that the retired field and generator assets are gone, and what replaced them still loads.
 *
 * @since 0.11.0
 * @since 0.11.1 The legacy assets were removed instead of being kept behind a filter.
 */
class LegacyAssetsTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Script handles that belong to the retired field and generator UI.
	 *
	 * @since 0.11.0
	 *
	 * @return string[]
	 */
	protected function legacy_scripts(): array {
		return [
			'fakerpress-qs',
			'fakerpress-select2',
			'fakerpress-fields',
			'fakerpress-module',
		];
	}

	/**
	 * Style handles that belong to the retired field UI.
	 *
	 * @since 0.11.0
	 *
	 * @return string[]
	 */
	protected function legacy_styles(): array {
		return [
			'fakerpress-select2-styles',
			'fakerpress-select2-wordpress',
			'fakerpress-jquery-ui',
			'fakerpress-datepicker',
		];
	}

	/**
	 * Clear the request state and any handles enqueued by a test.
	 *
	 * @since 0.11.0
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_GET['page'] );

		foreach ( array_merge( $this->legacy_scripts(), [ 'fakerpress-admin-react' ] ) as $handle ) {
			wp_dequeue_script( $handle );
		}

		foreach ( array_merge( $this->legacy_styles(), [ 'fakerpress-admin', 'fakerpress-messages', 'fakerpress-admin-react-styles' ] ) as $handle ) {
			wp_dequeue_style( $handle );
		}

		parent::tearDown();
	}

	/**
	 * Simulate the admin enqueue hook on a FakerPress page.
	 *
	 * @since 0.11.0
	 *
	 * @return void
	 */
	protected function enqueue_on_admin_page(): void {
		$_GET['page'] = Plugin::$slug;

		// The bundle only loads for a user who can use the page.
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// Run the enqueue callback in the admin_enqueue_scripts context without
		// firing the rest of the admin hooks, which need a full screen setup.
		$GLOBALS['wp_current_filter'][] = 'admin_enqueue_scripts';

		try {
			make( UtilsAssets::class )->enqueue();
			make( Assets::class )->register_react_assets();
		} finally {
			array_pop( $GLOBALS['wp_current_filter'] );
		}
	}

	/**
	 * Verify the legacy handles and their files are gone, whatever the old opt-in filter says.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_not_register_or_ship_the_legacy_assets(): void {
		add_filter( 'fakerpress.admin.enqueue_legacy_assets', '__return_true' );

		try {
			$this->enqueue_on_admin_page();
		} finally {
			remove_filter( 'fakerpress.admin.enqueue_legacy_assets', '__return_true' );
		}

		foreach ( $this->legacy_scripts() as $handle ) {
			$this->assertFalse( wp_script_is( $handle, 'registered' ), $handle . ' should not be registered.' );
		}

		foreach ( $this->legacy_styles() as $handle ) {
			$this->assertFalse( wp_style_is( $handle, 'registered' ), $handle . ' should not be registered.' );
		}

		$this->assertDirectoryDoesNotExist( Plugin::path( 'src/resources/js' ) );

		foreach ( [ 'select2', 'select2-wordpress', 'jquery-ui', 'datepicker' ] as $style ) {
			$this->assertFileDoesNotExist( Plugin::path( "src/resources/pcss/{$style}.pcss" ) );
		}
	}

	/**
	 * Verify the styles still needed by the React pages keep loading.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_keep_shared_admin_styles(): void {
		$this->enqueue_on_admin_page();

		$this->assertTrue( wp_style_is( 'fakerpress-admin', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'fakerpress-messages', 'enqueued' ) );
	}

	/**
	 * Verify the React bundle still loads on the admin pages.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_keep_loading_the_react_bundle(): void {
		if ( ! file_exists( Plugin::path( 'build/admin.asset.php' ) ) ) {
			$this->markTestSkipped( 'Build assets not found. Run bun run build first.' );
		}

		$this->enqueue_on_admin_page();

		$this->assertTrue( wp_script_is( 'fakerpress-admin-react', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'fakerpress-admin-react-styles', 'enqueued' ) );
	}
}
