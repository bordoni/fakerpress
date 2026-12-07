<?php
/**
 * Tests for the uninstall cleanup.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests;

/**
 * Class UninstallTest
 *
 * Covers issue #265: deleting the plugin leaves its options and the run index
 * behind. The uninstall file must remove those options on every site and leave
 * generated content and its flags untouched.
 *
 * @since 0.11.1
 */
class UninstallTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Loads the uninstall file the same way WordPress does when deleting the plugin.
	 *
	 * @since 0.11.1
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
	 * Every FakerPress option, including legacy keys and the run index, is removed.
	 *
	 * @test
	 */
	public function it_should_remove_fakerpress_options(): void {
		update_option( 'fakerpress-plugin-options', [ '500px' => [ 'key' => 'secret' ] ] );
		update_option( 'fakerpress.module_flag.terms', [ 'category' => [ 12 ] ] );
		update_option( 'fakerpress.module_flag.term', [ 'category' => [ 12 ] ] );
		update_option( 'fakerpress.runs', [ 'run-id' => [ 'module' => 'terms' ] ] );
		update_option( '_fp_activation_error_0.10.3', 'php_invalid' );
		update_option( '_fp_activation_error_generic', 'php_invalid' );
		update_option( 'unrelated_option', 'keep' );

		$this->require_uninstall();
		\_fp_uninstall();

		$this->assertFalse( get_option( 'fakerpress-plugin-options' ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.term' ) );
		$this->assertFalse( get_option( 'fakerpress.runs' ) );
		$this->assertFalse( get_option( '_fp_activation_error_0.10.3' ) );
		$this->assertFalse( get_option( '_fp_activation_error_generic' ) );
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

		$term = wp_insert_term( 'FP Uninstall ' . wp_generate_password( 6, false ), 'category' );
		$this->assertIsArray( $term );

		update_option( 'fakerpress.module_flag.terms', [ 'category' => [ $term['term_id'] ] ] );

		$this->require_uninstall();
		\_fp_uninstall();

		$this->assertInstanceOf( \WP_Post::class, get_post( $post_id ) );
		$this->assertSame( '1', get_post_meta( $post_id, 'fakerpress_flag', true ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( (int) $term['term_id'] ) );
		$this->assertSame( '1', get_term_meta( (int) $term['term_id'], 'fakerpress_flag', true ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ) );
	}

	/**
	 * Terms in a taxonomy that is not registered on uninstall are still flagged.
	 *
	 * @test
	 */
	public function it_should_flag_terms_of_unregistered_taxonomies(): void {
		register_taxonomy( 'fp_uninstall_tax', 'post' );

		$term = wp_insert_term( 'FP Uninstall Unregistered ' . wp_generate_password( 6, false ), 'fp_uninstall_tax' );
		$this->assertIsArray( $term );

		update_option( 'fakerpress.module_flag.terms', [ 'fp_uninstall_tax' => [ $term['term_id'] ] ] );

		unregister_taxonomy( 'fp_uninstall_tax' );

		$this->require_uninstall();
		\_fp_uninstall();

		$this->assertSame( '1', get_term_meta( (int) $term['term_id'], 'fakerpress_flag', true ) );
		$this->assertFalse( get_option( 'fakerpress.module_flag.terms' ) );
	}

	/**
	 * A failed term flag keeps the index, so the term IDs are not lost.
	 *
	 * @test
	 */
	public function it_should_keep_the_term_index_when_a_flag_cannot_be_written(): void {
		$term = wp_insert_term( 'FP Uninstall Failure ' . wp_generate_password( 6, false ), 'category' );
		$this->assertIsArray( $term );

		update_option( 'fakerpress.module_flag.terms', [ 'category' => [ $term['term_id'] ] ] );
		add_filter( 'add_term_metadata', '__return_false' );

		$this->require_uninstall();
		\_fp_uninstall();

		remove_filter( 'add_term_metadata', '__return_false' );

		$this->assertSame( [ 'category' => [ $term['term_id'] ] ], get_option( 'fakerpress.module_flag.terms' ) );
	}

	/**
	 * The per-site cleanup works when called directly, which is the multisite path.
	 *
	 * @test
	 */
	public function it_should_clean_the_current_site_when_called_directly(): void {
		$this->require_uninstall();

		update_option( 'fakerpress-plugin-options', [ 'key' => 'value' ] );
		update_option( 'fakerpress.runs', [ 'run-id' ] );

		\_fp_uninstall_site();

		$this->assertFalse( get_option( 'fakerpress-plugin-options' ) );
		$this->assertFalse( get_option( 'fakerpress.runs' ) );
	}
}
