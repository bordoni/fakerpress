<?php

namespace FakerPress\Tests\Admin;

use FakerPress\Admin;
use FakerPress\Assets;
use FakerPress\Plugin;
use FakerPress\Utils\Assets as UtilsAssets;
use function FakerPress\make;

/**
 * Tests for the legacy admin asset gate.
 *
 * @since 0.11.0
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

		remove_filter( 'fakerpress.admin.enqueue_legacy_assets', '__return_true' );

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
	 * Verify the legacy handles stay registered but no longer enqueue.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_not_enqueue_legacy_assets_by_default(): void {
		$this->enqueue_on_admin_page();

		foreach ( $this->legacy_scripts() as $handle ) {
			$this->assertTrue( wp_script_is( $handle, 'registered' ), $handle . ' should stay registered.' );
			$this->assertFalse( wp_script_is( $handle, 'enqueued' ), $handle . ' should not be enqueued.' );
		}

		foreach ( $this->legacy_styles() as $handle ) {
			$this->assertTrue( wp_style_is( $handle, 'registered' ), $handle . ' should stay registered.' );
			$this->assertFalse( wp_style_is( $handle, 'enqueued' ), $handle . ' should not be enqueued.' );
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

	/**
	 * Verify third parties can opt the legacy assets back in.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_allow_filtering_legacy_assets_back_in(): void {
		add_filter( 'fakerpress.admin.enqueue_legacy_assets', '__return_true' );

		$this->enqueue_on_admin_page();

		foreach ( $this->legacy_scripts() as $handle ) {
			$this->assertTrue( wp_script_is( $handle, 'enqueued' ), $handle . ' should be enqueued.' );
		}

		foreach ( $this->legacy_styles() as $handle ) {
			$this->assertTrue( wp_style_is( $handle, 'enqueued' ), $handle . ' should be enqueued.' );
		}
	}

	/**
	 * Verify the opt-in filter only applies on FakerPress pages.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_not_enqueue_legacy_assets_outside_fakerpress_pages(): void {
		add_filter( 'fakerpress.admin.enqueue_legacy_assets', '__return_true' );

		$_GET['page'] = 'some-other-page';

		$this->assertFalse( make( Admin::class )->should_enqueue_legacy_assets() );
	}

	/**
	 * Verify a third party can enqueue a legacy handle even when the gate is off.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_allow_manual_enqueue_of_legacy_handles(): void {
		$this->enqueue_on_admin_page();

		wp_enqueue_script( 'fakerpress-fields' );
		make( Assets::class )->setup_script_translations();

		$this->assertTrue( wp_script_is( 'fakerpress-fields', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'fakerpress-module', 'registered' ) );
		$this->assertTrue( wp_script_is( 'fakerpress-select2', 'registered' ) );
		$this->assertSame( 'fakerpress', wp_scripts()->registered['fakerpress-module']->textdomain, 'The module pulled in as a dependency keeps its translations.' );
	}
}
