<?php
/**
 * Tests for the WooCommerce product type handling of the Post module.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Post;

/**
 * Class PostProductTypeTest
 *
 * @since 0.12.2
 */
class PostProductTypeTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Registers the fixtures WooCommerce would normally register.
	 *
	 * @since 0.12.2
	 */
	public function setUp(): void {
		parent::setUp();

		register_post_type(
			'product',
			[
				'public' => true,
				'label'  => 'Products',
			]
		);

		register_taxonomy(
			'product_type',
			[ 'product' ],
			[
				'public'       => false,
				'hierarchical' => false,
				'show_ui'      => false,
				'label'        => 'Product type',
			]
		);

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * Removes the fixtures registered for these tests.
	 *
	 * @since 0.12.2
	 */
	public function tearDown(): void {
		unregister_taxonomy( 'product_type' );
		unregister_post_type( 'product' );

		parent::tearDown();
	}

	/**
	 * Stores a product through the module and skips the error assertion boilerplate.
	 *
	 * @since 0.12.2
	 *
	 * @param array $data Post fields passed to the module.
	 *
	 * @return int The new product ID.
	 */
	private function store_product( array $data ): int {
		$module  = new Post();
		$post_id = $module->filter_save_response(
			null,
			array_merge(
				[
					'post_title'  => 'Test product',
					'post_status' => 'publish',
					'post_type'   => 'product',
				],
				$data
			),
			$module
		);

		$this->assertIsInt( $post_id );
		$this->assertGreaterThan( 0, $post_id );

		return $post_id;
	}

	/**
	 * Reads the product type slugs assigned to a post.
	 *
	 * @since 0.12.2
	 *
	 * @param int $post_id The post to inspect.
	 *
	 * @return array The product type slugs.
	 */
	private function get_product_type_slugs( int $post_id ): array {
		$terms = get_the_terms( $post_id, 'product_type' );

		$this->assertNotInstanceOf( \WP_Error::class, $terms );

		return $terms === false ? [] : wp_list_pluck( $terms, 'slug' );
	}

	/**
	 * A product without a configured type is saved as a simple product.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_assign_simple_product_type_to_products(): void {
		$post_id = $this->store_product( [] );

		$this->assertSame( [ 'simple' ], $this->get_product_type_slugs( $post_id ) );
	}

	/**
	 * A configured product type is not replaced by the default.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_preserve_an_explicit_product_type(): void {
		$term = wp_insert_term( 'Variable', 'product_type', [ 'slug' => 'variable' ] );

		$this->assertIsArray( $term );

		$post_id = $this->store_product(
			[
				'tax_input' => [
					'product_type' => [ $term['term_id'] ],
				],
			]
		);

		$this->assertSame( [ 'variable' ], $this->get_product_type_slugs( $post_id ) );
	}

	/**
	 * An empty product type configuration falls back to the default.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_default_when_the_product_type_rule_is_empty(): void {
		$post_id = $this->store_product( [ 'tax_input' => [ 'product_type' => null ] ] );

		$this->assertSame( [ 'simple' ], $this->get_product_type_slugs( $post_id ) );
	}

	/**
	 * Regular posts are not given product types.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_leave_other_post_types_untouched(): void {
		$post_id = $this->store_product( [ 'post_type' => 'post' ] );

		$this->assertSame( [], $this->get_product_type_slugs( $post_id ) );
		$this->assertSame( 'post', get_post_type( $post_id ) );
	}

	/**
	 * A taxonomy with the same name for another post type is left untouched.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_ignore_a_product_type_taxonomy_for_another_post_type(): void {
		unregister_taxonomy( 'product_type' );
		register_taxonomy( 'product_type', [ 'post' ], [ 'public' => false ] );

		$post_id = $this->store_product( [] );

		$this->assertSame( [], $this->get_product_type_slugs( $post_id ) );
		$this->assertFalse( is_object_in_taxonomy( 'product', 'product_type' ) );
	}

	/**
	 * Sites without the `product_type` taxonomy keep working as before.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_store_products_when_the_taxonomy_is_missing(): void {
		unregister_taxonomy( 'product_type' );

		$post_id = $this->store_product( [] );

		$this->assertSame( 'product', get_post_type( $post_id ) );
		$this->assertFalse( taxonomy_exists( 'product_type' ) );
	}

	/**
	 * `wp_insert_post()` skips the terms of a user who cannot assign them, and the product still gets its type.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_assign_the_type_for_a_user_who_cannot_assign_terms(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertFalse( current_user_can( get_taxonomy( 'product_type' )->cap->assign_terms ) );

		$post_id = $this->store_product( [] );

		$this->assertSame( [ 'simple' ], $this->get_product_type_slugs( $post_id ) );
	}

	/**
	 * Products generated with no signed-in user, as in WP-CLI and cron, get their type.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_assign_the_type_when_nobody_is_signed_in(): void {
		wp_set_current_user( 0 );

		$ids = ( new Post() )->parse_request( 2, [ 'post_types' => 'product' ] );

		$this->assertCount( 2, $ids );

		foreach ( $ids as $id ) {
			$this->assertSame( [ 'simple' ], $this->get_product_type_slugs( $id ) );
		}
	}
}
