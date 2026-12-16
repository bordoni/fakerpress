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

/**
 * Class UninstallTest
 *
 * Covers issue #265: deleting the plugin leaves its options and the run index
 * behind. The uninstall file must remove those options on every site and leave
 * generated content and its flags untouched.
 *
 * @since 0.12.1
 */
class UninstallTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Loads the uninstall file the same way WordPress does when deleting the plugin.
	 *
	 * @since 0.12.1
	 *
	 * @return void
	 */
	private function require_uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}

		require_once dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	/**
	 * Lists a term the way releases before 0.12.0 did, with no term meta.
	 *
	 * @since 0.12.1
	 *
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return int The term ID.
	 */
	private function list_term( string $name, string $taxonomy = 'category' ): int {
		$term = wp_insert_term( $name, $taxonomy );
		$this->assertIsArray( $term );

		$listed                = get_option( 'fakerpress.module_flag.terms', [] );
		$listed[ $taxonomy ][] = (int) $term['term_id'];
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
		update_option( 'fakerpress.module_flag.terms', [ 'category' => [ 12 ] ] );
		update_option( 'fakerpress.module_flag.term', [ 'category' => [ 12 ] ] );
		update_option( '_fp_activation_error_0.10.3', 'php_invalid' );
		update_option( '_fp_activation_error_generic', 'php_invalid' );
		update_option( 'fakerpress_addon_settings', 'keep' );
		update_option( 'unrelated_option', 'keep' );

		$this->require_uninstall();
		\_fp_uninstall();

		$this->assertFalse( get_option( 'fakerpress-plugin-options' ) );
		$this->assertFalse( get_option( 'fakerpress_generate_capability' ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.term' ) );
		$this->assertFalse( get_option( '_fp_activation_error_0.10.3' ) );
		$this->assertFalse( get_option( '_fp_activation_error_generic' ) );
		$this->assertSame( 'keep', get_option( 'fakerpress_addon_settings' ), 'An option an add-on keeps under a similar name survives.' );
		$this->assertSame( 'keep', get_option( 'unrelated_option' ) );
	}

	/**
	 * Generated content and the flags that erase depends on are left in place.
	 *
	 * @test
	 */
	public function it_should_keep_generated_content_and_flags(): void {
		$post_id = self::factory()->post->create();
		add_post_meta( $post_id, 'fakerpress_flag', 1 );

		$term_id = $this->list_term( 'Dolorum quia nulla' );
		add_term_meta( $term_id, Abstract_Module::META_KEY_MODULE, 'terms', true );

		$this->require_uninstall();
		\_fp_uninstall();

		$this->assertInstanceOf( \WP_Post::class, get_post( $post_id ) );
		$this->assertSame( '1', get_post_meta( $post_id, 'fakerpress_flag', true ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $term_id ) );
		$this->assertSame( [ 'terms' ], get_term_meta( $term_id, Abstract_Module::META_KEY_MODULE ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ) );
	}

	/**
	 * A listed term from before 0.12.0 gets the term meta, even in a taxonomy not registered on uninstall.
	 *
	 * @test
	 */
	public function it_should_mark_listed_terms_erase_would_take(): void {
		register_taxonomy( 'fp_uninstall_tax', 'post' );

		$category = $this->list_term( 'Consequatur unde' );
		$custom   = $this->list_term( 'Quae est', 'fp_uninstall_tax' );

		unregister_taxonomy( 'fp_uninstall_tax' );

		$this->require_uninstall();
		\_fp_uninstall();

		$this->assertSame( 'terms', get_term_meta( $category, Abstract_Module::META_KEY_MODULE, true ) );
		$this->assertSame( 'terms', get_term_meta( $custom, Abstract_Module::META_KEY_MODULE, true ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ) );
	}

	/**
	 * A listed term with a name FakerPress could not have made is not marked as generated.
	 *
	 * @test
	 */
	public function it_should_not_mark_listed_terms_a_person_made(): void {
		$term_id = $this->list_term( 'Recipes & Cooking 2026' );

		$this->require_uninstall();
		\_fp_uninstall();

		$this->assertSame( '', get_term_meta( $term_id, Abstract_Module::META_KEY_MODULE, true ) );
		$this->assertSame( '', get_term_meta( $term_id, 'fakerpress_flag', true ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $term_id ) );
	}

	/**
	 * A term ID listed under a taxonomy it is not in is skipped.
	 *
	 * @test
	 */
	public function it_should_skip_terms_listed_under_another_taxonomy(): void {
		$tag = wp_insert_term( 'Nulla quia', 'post_tag' );
		$this->assertIsArray( $tag );

		update_option( 'fakerpress.module_flag.terms', [ 'category' => [ (int) $tag['term_id'] ] ] );

		$this->require_uninstall();
		\_fp_uninstall();

		$this->assertSame( '', get_term_meta( (int) $tag['term_id'], Abstract_Module::META_KEY_MODULE, true ) );
	}

	/**
	 * When a term cannot be marked, the list is kept so its IDs are not lost.
	 *
	 * @test
	 */
	public function it_should_keep_the_term_list_when_a_term_cannot_be_marked(): void {
		$term_id = $this->list_term( 'Iusto labore' );
		update_option( 'fakerpress-plugin-options', [ 'key' => 'value' ] );
		add_filter( 'add_term_metadata', '__return_false' );

		$this->require_uninstall();
		\_fp_uninstall();

		remove_filter( 'add_term_metadata', '__return_false' );

		$this->assertSame( [ 'category' => [ $term_id ] ], get_option( 'fakerpress.module_flag.terms' ) );
		$this->assertFalse( get_option( 'fakerpress-plugin-options' ), 'The other options are still removed.' );
	}

	/**
	 * On a network, every site loses its options and keeps its content.
	 *
	 * @test
	 */
	public function it_should_clean_every_site_of_a_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs on a multisite install only.' );
		}

		$sites = [ get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() ];
		$posts = [];

		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			update_option( 'fakerpress-plugin-options', [ 'key' => 'value' ] );
			update_option( 'fakerpress_addon_settings', 'keep' );
			$posts[ $site_id ] = self::factory()->post->create();
			add_post_meta( $posts[ $site_id ], 'fakerpress_flag', 1 );
			restore_current_blog();
		}

		$this->require_uninstall();
		\_fp_uninstall();

		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			$this->assertFalse( get_option( 'fakerpress-plugin-options' ), "Site {$site_id}" );
			$this->assertSame( 'keep', get_option( 'fakerpress_addon_settings' ), "Site {$site_id}" );
			$this->assertSame( '1', get_post_meta( $posts[ $site_id ], 'fakerpress_flag', true ), "Site {$site_id}" );
			restore_current_blog();
		}
	}

	/**
	 * The per-site cleanup works when called directly, which is the multisite path.
	 *
	 * @test
	 */
	public function it_should_clean_the_current_site_when_called_directly(): void {
		$this->require_uninstall();

		update_option( 'fakerpress-plugin-options', [ 'key' => 'value' ] );
		update_option( 'fakerpress_generate_capability', 'edit_posts' );

		\_fp_uninstall_site();

		$this->assertFalse( get_option( 'fakerpress-plugin-options' ) );
		$this->assertFalse( get_option( 'fakerpress_generate_capability' ) );
	}
}
