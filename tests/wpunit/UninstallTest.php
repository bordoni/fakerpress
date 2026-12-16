<?php
/**
 * Tests for the uninstall cleanup.
 *
 * @since 0.12.1
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests;

use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Term;

/**
 * Class UninstallTest
 *
 * Covers issue #265: deleting the plugin leaves its options behind. The
 * uninstall file must remove those options on every site and leave generated
 * content, its flags and the list of generated terms untouched.
 *
 * @since 0.12.1
 */
class UninstallTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Whether loading the uninstall file removed the option seeded before it.
	 *
	 * @since 0.12.1
	 *
	 * @var bool
	 */
	private static bool $loading_cleaned = false;

	/**
	 * Loads the uninstall file once, the way WordPress does when deleting the plugin.
	 *
	 * Loading it runs one cleanup, before any test adds its data, so each test then runs exactly one of its own.
	 * An option seeded first shows whether that load ran it.
	 *
	 * @since 0.12.1
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}

		update_option( 'fakerpress-plugin-options', [ 'seeded' => true ] );

		require_once dirname( __DIR__, 2 ) . '/uninstall.php';

		self::$loading_cleaned = get_option( 'fakerpress-plugin-options' ) === false;
	}

	/**
	 * Loading the file runs the cleanup, as WordPress expects when it includes it.
	 *
	 * @test
	 */
	public function it_should_clean_up_when_loaded(): void {
		$this->assertTrue( self::$loading_cleaned );
	}

	/**
	 * Generates a term the way 0.12.0 does: term meta, and its ID on the term list.
	 *
	 * @since 0.12.1
	 *
	 * @param string $name Term name.
	 *
	 * @return int The term ID.
	 */
	private function generated_term( string $name ): int {
		$term = wp_insert_term( $name, 'category' );
		$this->assertIsArray( $term );

		add_term_meta( (int) $term['term_id'], Abstract_Module::META_KEY_MODULE, Term::get_slug(), true );

		$listed               = get_option( 'fakerpress.module_flag.terms', [] );
		$listed['category'][] = (int) $term['term_id'];
		update_option( 'fakerpress.module_flag.terms', $listed );

		return (int) $term['term_id'];
	}

	/**
	 * Every FakerPress option is removed, and only those.
	 *
	 * @test
	 */
	public function it_should_remove_fakerpress_options(): void {
		update_option( 'fakerpress-plugin-options', [ '500px' => [ 'key' => 'secret' ] ] );
		update_option( 'fakerpress_generate_capability', 'manage_options' );
		update_option( 'fakerpress.module_flag.term', [ 'category' => [ 12 ] ] );
		update_option( '_fp_activation_error_0.10.3', 'php_invalid' );
		update_option( '_fp_activation_error_generic', 'php_invalid' );
		update_option( 'fakerpress_addon_settings', 'keep' );
		update_option( 'unrelated_option', 'keep' );

		\_fp_uninstall();

		$this->assertFalse( get_option( 'fakerpress-plugin-options' ) );
		$this->assertFalse( get_option( 'fakerpress_generate_capability' ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.term' ) );
		$this->assertFalse( get_option( '_fp_activation_error_0.10.3' ) );
		$this->assertFalse( get_option( '_fp_activation_error_generic' ) );
		$this->assertSame( 'keep', get_option( 'fakerpress_addon_settings' ), 'An option an add-on keeps under a similar name survives.' );
		$this->assertSame( 'keep', get_option( 'unrelated_option' ) );
	}

	/**
	 * An empty term list is removed with the other options.
	 *
	 * @test
	 */
	public function it_should_remove_an_empty_term_list(): void {
		update_option( 'fakerpress.module_flag.terms', [] );
		\_fp_uninstall();
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ) );

		update_option( 'fakerpress.module_flag.terms', [ 'category' => [], 'post_tag' => [] ] );
		\_fp_uninstall();
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ), 'A list whose taxonomies have no IDs is empty too.' );
	}

	/**
	 * Generated content, its flags and the term list are kept, and erase still removes them after a reinstall.
	 *
	 * @test
	 */
	public function it_should_keep_what_erase_needs_after_a_reinstall(): void {
		$post_id = self::factory()->post->create();
		add_post_meta( $post_id, 'fakerpress_flag', 1 );

		$term_id = $this->generated_term( 'Dolorum quia nulla' );

		\_fp_uninstall();

		$this->assertInstanceOf( \WP_Post::class, get_post( $post_id ) );
		$this->assertSame( '1', get_post_meta( $post_id, 'fakerpress_flag', true ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $term_id ) );
		$this->assertSame( Term::get_slug(), get_term_meta( $term_id, Abstract_Module::META_KEY_MODULE, true ) );
		$this->assertSame( [ 'category' => [ $term_id ] ], get_option( 'fakerpress.module_flag.terms' ) );

		// The plugin is active again in this test, so erase runs as it would after a reinstall.
		$deleted = Term::delete( Term::fetch() );

		$this->assertTrue( $deleted['category'][ $term_id ] );
		$this->assertNull( get_term( $term_id ) );
	}

	/**
	 * Uninstall writes no flag, so a term a person made never looks generated.
	 *
	 * @test
	 */
	public function it_should_not_flag_listed_terms(): void {
		$term = wp_insert_term( 'Recipes', 'category' );
		$this->assertIsArray( $term );
		update_option( 'fakerpress.module_flag.terms', [ 'category' => [ (int) $term['term_id'] ] ] );

		\_fp_uninstall();

		$this->assertSame( [], get_term_meta( (int) $term['term_id'] ) );
	}

	/**
	 * On a network, every site loses its options and keeps its content, past the first page of sites.
	 *
	 * @test
	 */
	public function it_should_clean_every_site_of_a_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs on a multisite install only.' );
		}

		$main  = get_current_blog_id();
		$sites = array_merge( [ $main ], self::factory()->blog->create_many( 100 ) );
		$last  = end( $sites );

		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			update_option( 'fakerpress-plugin-options', [ 'key' => 'value' ] );
			restore_current_blog();
		}

		switch_to_blog( $last );
		update_option( 'fakerpress_addon_settings', 'keep' );
		$post_id = self::factory()->post->create();
		add_post_meta( $post_id, 'fakerpress_flag', 1 );
		restore_current_blog();

		\_fp_uninstall();

		$this->assertSame( $main, get_current_blog_id() );

		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			$this->assertFalse( get_option( 'fakerpress-plugin-options' ), "Site {$site_id}" );
			restore_current_blog();
		}

		switch_to_blog( $last );
		$this->assertSame( 'keep', get_option( 'fakerpress_addon_settings' ) );
		$this->assertSame( '1', get_post_meta( $post_id, 'fakerpress_flag', true ) );
		restore_current_blog();
	}
}
