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
use FakerPress\Module\Term_Migration;
use FakerPress\Run_Index;

/**
 * Tests the uninstall cleanup.
 *
 * Covers issue #265: deleting the plugin leaves its options behind. The
 * uninstall file must remove those options on every site and leave generated
 * content, its flags and the list of generated terms untouched.
 *
 * @since 0.12.1
 */
class UninstallTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Includes the uninstall file the way WordPress does when deleting the plugin.
	 *
	 * The constant names another plugin, as it does when a bulk delete uninstalls one first.
	 *
	 * `include`, not `require_once`: each call is one deletion, and a second copy of the plugin includes it again.
	 *
	 * @since 0.12.1
	 *
	 * @return void
	 */
	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'hello.php' );
		}

		include dirname( __DIR__, 2 ) . '/uninstall.php';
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
	 * @since 0.12.1
	 *
	 * @test
	 */
	public function it_should_remove_fakerpress_options(): void {
		update_option( 'fakerpress-plugin-options', [ '500px' => [ 'key' => 'secret' ] ] );
		update_option( 'fakerpress_generate_capability', 'manage_options' );
		update_option( 'fakerpress.module_flag.term', [ 'category' => [ 12 ] ] );
		update_option( Run_Index::OPTION, [ 'run' => [] ], false );
		update_option( Term_Migration::STATE_OPTION, [ 'last_term_id' => 0, 'done' => true ], false );
		update_option( '_fp_activation_error_0.10.3', 'php_invalid' );
		update_option( '_fp_activation_error_generic', 'php_invalid' );
		update_option( 'fakerpress_addon_settings', 'keep' );
		update_option( 'unrelated_option', 'keep' );

		$this->uninstall();
		$this->uninstall(); // A second copy of the plugin deleted in the same request.

		$this->assertFalse( get_option( 'fakerpress-plugin-options' ) );
		$this->assertFalse( get_option( 'fakerpress_generate_capability' ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.term' ) );
		$this->assertFalse( get_option( Run_Index::OPTION ) );
		$this->assertFalse( get_option( Term_Migration::STATE_OPTION ) );
		$this->assertFalse( get_option( '_fp_activation_error_0.10.3' ) );
		$this->assertFalse( get_option( '_fp_activation_error_generic' ) );
		$this->assertSame( 'keep', get_option( 'fakerpress_addon_settings' ), 'An option an add-on keeps under a similar name survives.' );
		$this->assertSame( 'keep', get_option( 'unrelated_option' ) );
	}

	/**
	 * The options stay while another copy of FakerPress is active, on the site or on the whole network.
	 *
	 * @since 0.12.1
	 *
	 * @test
	 */
	public function it_should_keep_the_options_while_another_copy_is_active(): void {
		update_option( 'fakerpress-plugin-options', [ '500px' => [ 'key' => 'secret' ] ] );
		update_option( Run_Index::OPTION, [ 'run' => [] ], false );

		$active = (array) get_option( 'active_plugins', [] );
		update_option( 'active_plugins', array_merge( $active, [ 'fakerpress-dev/fakerpress.php' ] ) );

		$this->uninstall();

		$this->assertSame( [ '500px' => [ 'key' => 'secret' ] ], get_option( 'fakerpress-plugin-options' ) );
		$this->assertSame( [ 'run' => [] ], get_option( Run_Index::OPTION ) );

		// This copy's own file being active is not another copy.
		update_option( 'active_plugins', array_merge( $active, [ plugin_basename( __FP_FILE__ ) ] ) );

		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', [] );
			update_site_option( 'active_sitewide_plugins', $network + [ 'fakerpress-dev/fakerpress.php' => time() ] );

			$this->uninstall();

			$this->assertSame( [ '500px' => [ 'key' => 'secret' ] ], get_option( 'fakerpress-plugin-options' ), 'A copy active on the network keeps every site\'s options.' );

			update_site_option( 'active_sitewide_plugins', $network );
		}

		$this->uninstall();

		$this->assertFalse( get_option( 'fakerpress-plugin-options' ), 'Once no other copy is active, the options go.' );
	}

	/**
	 * A copy active on a second network keeps the options of that network's sites only.
	 *
	 * @since 0.12.1
	 *
	 * @test
	 */
	public function it_should_check_each_site_against_its_own_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs on a multisite install only.' );
		}

		$network = (int) self::factory()->network->create( [ 'domain' => 'second.test', 'path' => '/' ] );
		$there   = (int) self::factory()->blog->create( [ 'domain' => 'second.test', 'path' => '/', 'network_id' => $network ] );
		$here    = (int) self::factory()->blog->create();

		update_network_option( $network, 'active_sitewide_plugins', [ 'fakerpress-dev/fakerpress.php' => time() ] );

		foreach ( [ $there, $here ] as $site_id ) {
			switch_to_blog( $site_id );
			update_option( 'fakerpress-plugin-options', [ 'key' => 'value' ] );
			restore_current_blog();
		}

		$this->uninstall();

		switch_to_blog( $there );
		$this->assertSame( [ 'key' => 'value' ], get_option( 'fakerpress-plugin-options' ), 'The second network uses another copy.' );
		restore_current_blog();

		switch_to_blog( $here );
		$this->assertFalse( get_option( 'fakerpress-plugin-options' ) );
		restore_current_blog();
	}

	/**
	 * An empty term list is removed with the other options.
	 *
	 * @since 0.12.1
	 *
	 * @test
	 */
	public function it_should_remove_an_empty_term_list(): void {
		update_option( 'fakerpress.module_flag.terms', [] );
		$this->uninstall();
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ) );

		update_option( 'fakerpress.module_flag.terms', [ 'category' => [], 'post_tag' => [] ] );
		$this->uninstall();
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ), 'A list whose taxonomies have no IDs is empty too.' );
	}

	/**
	 * Generated content, its flags and the term list are kept, and erase still removes them after a reinstall.
	 *
	 * @since 0.12.1
	 *
	 * @test
	 */
	public function it_should_keep_what_erase_needs_after_a_reinstall(): void {
		$post_id = self::factory()->post->create();
		add_post_meta( $post_id, 'fakerpress_flag', 1 );
		add_post_meta( $post_id, Abstract_Module::RUN_ID_META_KEY, 'run' );

		$term_id = $this->generated_term( 'Dolorum quia nulla' );

		// A term generated since 0.12.1 carries the flag term meta and is not on the list.
		$flagged = wp_insert_term( 'Quia dolorem', 'category' );
		$this->assertIsArray( $flagged );
		$flagged_id = (int) $flagged['term_id'];
		add_term_meta( $flagged_id, Abstract_Module::META_KEY_MODULE, Term::get_slug(), true );
		add_term_meta( $flagged_id, Term::get_flag(), 1, true );

		$this->uninstall();

		$this->assertInstanceOf( \WP_Post::class, get_post( $post_id ) );
		$this->assertSame( '1', get_post_meta( $post_id, 'fakerpress_flag', true ) );
		$this->assertSame( 'run', get_post_meta( $post_id, Abstract_Module::RUN_ID_META_KEY, true ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $term_id ) );
		$this->assertSame( Term::get_slug(), get_term_meta( $term_id, Abstract_Module::META_KEY_MODULE, true ) );
		$this->assertSame( [ 'category' => [ $term_id ] ], get_option( 'fakerpress.module_flag.terms' ) );
		$this->assertSame( '1', get_term_meta( $flagged_id, Term::get_flag(), true ) );

		// The plugin is active again in this test, so erase runs as it would after a reinstall.
		$deleted = Term::delete( Term::fetch() );

		$this->assertTrue( $deleted['category'][ $term_id ] );
		$this->assertNull( get_term( $term_id ) );
		$this->assertTrue( $deleted['category'][ $flagged_id ] );
		$this->assertNull( get_term( $flagged_id ) );
	}

	/**
	 * Uninstall writes no flag, so a term a person made never looks generated.
	 *
	 * @since 0.12.1
	 *
	 * @test
	 */
	public function it_should_not_flag_listed_terms(): void {
		$term = wp_insert_term( 'Recipes', 'category' );
		$this->assertIsArray( $term );
		update_option( 'fakerpress.module_flag.terms', [ 'category' => [ (int) $term['term_id'] ] ] );

		$this->uninstall();

		$this->assertSame( [], get_term_meta( (int) $term['term_id'] ) );
	}

	/**
	 * On a network, every site loses its options and keeps its content, past the first page of sites.
	 *
	 * @since 0.12.1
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
		$other = $sites[1]; // Another copy of FakerPress is active on this site only.

		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			update_option( 'fakerpress-plugin-options', [ 'key' => 'value' ] );
			update_option( Run_Index::OPTION, [ 'run' => [] ], false );
			restore_current_blog();
		}

		switch_to_blog( $other );
		update_option( 'active_plugins', [ 'fakerpress-dev/fakerpress.php' ] );
		restore_current_blog();

		switch_to_blog( $last );
		update_option( 'fakerpress_addon_settings', 'keep' );
		$post_id = self::factory()->post->create();
		add_post_meta( $post_id, 'fakerpress_flag', 1 );
		restore_current_blog();

		$this->uninstall();

		$this->assertSame( $main, get_current_blog_id() );

		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );

			if ( $site_id === $other ) {
				$this->assertSame( [ 'key' => 'value' ], get_option( 'fakerpress-plugin-options' ), 'The site using another copy keeps its options.' );
				restore_current_blog();
				continue;
			}

			$this->assertFalse( get_option( 'fakerpress-plugin-options' ), "Site {$site_id}" );
			$this->assertFalse( get_option( Run_Index::OPTION ), "Site {$site_id}" );
			restore_current_blog();
		}

		switch_to_blog( $last );
		$this->assertSame( 'keep', get_option( 'fakerpress_addon_settings' ) );
		$this->assertSame( '1', get_post_meta( $post_id, 'fakerpress_flag', true ) );
		restore_current_blog();
	}
}
