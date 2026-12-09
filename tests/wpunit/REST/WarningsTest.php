<?php
/**
 * Tests for what a generate request leaves out, and how the response says so.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Admin\View\Post_View;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\make;

/**
 * Class WarningsTest
 *
 * Every generator leaves out what the user cannot use, generates the rest and lists what it left out
 * under `warnings`. Only a request with nothing left is refused, with the same list.
 *
 * @since 0.12.0
 */
class WarningsTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;
	use Mocks_Image_Requests;

	/**
	 * A private page of another user, which an author cannot edit.
	 *
	 * @var int
	 */
	private int $private_page_id;

	/**
	 * Set up each test.
	 *
	 * @since 0.12.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->mock_image_requests();

		register_post_type(
			'fp_locked',
			[
				'public'       => true,
				'labels'       => [ 'name' => 'Locked items' ],
				'capabilities' => [ 'create_posts' => 'do_not_allow' ],
			]
		);
		register_post_type( 'fp_internal_type', [ 'public' => false ] );
		register_taxonomy(
			'fp_restricted',
			'post',
			[
				'public'       => true,
				'capabilities' => [ 'manage_terms' => 'manage_fp_restricted' ],
			]
		);

		$this->private_page_id = static::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => 'private',
				'post_author' => static::factory()->user->create( [ 'role' => 'administrator' ] ),
			]
		);

		$this->set_admin_user();
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.12.0
	 */
	public function tear_down(): void {
		unregister_post_type( 'fp_locked' );
		unregister_post_type( 'fp_internal_type' );
		unregister_taxonomy( 'fp_restricted' );
		remove_all_filters( 'fakerpress.rest.access_capability' );

		parent::tear_down();
	}

	/**
	 * Makes the current user an author on a site that lets every role generate.
	 *
	 * @since 0.12.0
	 *
	 * @return int The author's user ID.
	 */
	private function set_author_who_can_generate(): int {
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'read' );

		return $this->set_user_with_role( 'author' );
	}

	/**
	 * Dispatches a generate request and returns the response body.
	 *
	 * @since 0.12.0
	 *
	 * @param string $module The endpoint module.
	 * @param array  $body   Request body.
	 * @param int    $status HTTP status expected.
	 *
	 * @return array
	 */
	private function request( string $module, array $body, int $status = 200 ): array {
		$response = $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$module}/generate", $body + [ 'quantity' => 3 ] );

		$this->assertSame( $status, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $response->get_data();
	}

	/**
	 * Asserts the warnings of a response, each with its field and value.
	 *
	 * @since 0.12.0
	 *
	 * @param array<int, array{string, string, int|string}> $expected Code, field and value of each warning, in order.
	 * @param array[]                                       $warnings The `warnings` of a response.
	 */
	private function assert_warnings( array $expected, array $warnings ): void {
		$actual = array_map(
			static fn( array $warning ) => [ $warning['code'], $warning['data']['field'], $warning['data']['value'] ],
			$warnings
		);

		$this->assertSame( $expected, $actual, wp_json_encode( $warnings ) );

		foreach ( $warnings as $warning ) {
			$this->assertStringStartsWith( 'Skipped ', $warning['message'] );
			$this->assertStringContainsString( (string) $warning['data']['value'], $warning['message'] );
		}
	}

	/**
	 * A response with nothing left out carries an empty list, on every generator.
	 *
	 * @test
	 */
	public function it_should_always_report_the_warnings(): void {
		static::factory()->post->create();

		foreach ( [ 'posts', 'attachments', 'terms', 'comments', 'users' ] as $module ) {
			$body = $this->request( $module, [ 'quantity' => 1 ] );

			$this->assertSame( [], $body['data']['warnings'], $module );
			$this->assertStringNotContainsString( 'left out', $body['message'], $module );
		}
	}

	/**
	 * Posts: a post type that cannot be used is left out, with the reason; the rest is generated.
	 *
	 * @test
	 */
	public function it_should_leave_out_post_types_and_generate_the_rest(): void {
		$body = $this->request( 'posts', [ 'post_types' => 'post,fp_locked,no_such_type,attachment,fp_internal_type' ] );

		$this->assertCount( 3, $body['data']['ids'] );
		foreach ( $body['data']['ids'] as $id ) {
			$this->assertSame( 'post', get_post_type( $id ) );
		}

		$this->assert_warnings(
			[
				[ 'fakerpress_post_type_not_allowed', 'post_types', 'fp_locked' ],
				[ 'fakerpress_unknown_post_type', 'post_types', 'no_such_type' ],
				[ 'fakerpress_post_type_not_allowed', 'post_types', 'attachment' ],
				[ 'fakerpress_post_type_not_allowed', 'post_types', 'fp_internal_type' ],
			],
			$body['data']['warnings']
		);

		$messages = wp_list_pluck( $body['data']['warnings'], 'message' );
		$this->assertSame( 'Skipped post type "fp_locked": you can\'t create and publish Locked items.', $messages[0] );
		$this->assertSame( 'Skipped post type "no_such_type": it does not exist.', $messages[1] );
		$this->assertSame( 'Skipped post type "fp_internal_type": it is not public.', $messages[3] );
		$this->assertStringContainsString( '4 values in the request were left out, see "warnings".', $body['message'] );
	}

	/**
	 * Posts: with no usable post type the request is refused, and the error lists each one.
	 *
	 * @test
	 */
	public function it_should_refuse_posts_when_no_post_type_is_left(): void {
		$before = wp_count_posts()->publish;
		$body   = $this->request( 'posts', [ 'post_types' => [ 'fp_locked', 'no_such_type' ] ], 400 );

		$this->assertFalse( $body['success'] );
		$this->assertSame( 'fakerpress_no_post_type', $body['code'] );
		$this->assertSame(
			'Nothing was generated: none of the post types in the request can be used. Skipped post type "fp_locked": you can\'t create and publish Locked items. Skipped post type "no_such_type": it does not exist.',
			$body['message']
		);
		$this->assertSame( 400, $body['data']['status'] );
		$this->assert_warnings(
			[
				[ 'fakerpress_post_type_not_allowed', 'post_types', 'fp_locked' ],
				[ 'fakerpress_unknown_post_type', 'post_types', 'no_such_type' ],
			],
			$body['data']['warnings']
		);
		$this->assertSame( $before, wp_count_posts()->publish );
	}

	/**
	 * Posts and attachments: authors and parents the user cannot use are left out.
	 *
	 * @test
	 */
	public function it_should_leave_out_authors_and_parents_and_generate_the_rest(): void {
		$admin_id  = get_current_user_id();
		$author_id = $this->set_author_who_can_generate();
		$own_post  = static::factory()->post->create( [ 'post_author' => $author_id ] );

		foreach ( [ 'posts', 'attachments' ] as $module ) {
			$body = $this->request(
				$module,
				[
					'author'      => "{$admin_id},{$author_id}",
					'post_parent' => "{$own_post},{$this->private_page_id}",
				]
			);

			$this->assertCount( 3, $body['data']['ids'], $module );
			foreach ( $body['data']['ids'] as $id ) {
				$this->assertSame( $author_id, (int) get_post_field( 'post_author', $id ), $module );
				// The posts generator leaves some posts without a parent; an attachment always gets one.
				$this->assertContains( wp_get_post_parent_id( $id ), $module === 'posts' ? [ 0, $own_post ] : [ $own_post ], $module );
			}

			$this->assert_warnings(
				[
					[ 'fakerpress_author_not_allowed', 'author', $admin_id ],
					[ 'fakerpress_parent_not_allowed', 'post_parent', $this->private_page_id ],
				],
				$body['data']['warnings']
			);
		}
	}

	/**
	 * Posts and attachments: with no author left the content is the current user's, and with no parent left the request is refused.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_the_current_user_and_refuse_when_no_parent_is_left(): void {
		$admin_id  = get_current_user_id();
		$author_id = $this->set_author_who_can_generate();

		foreach ( [ 'posts', 'attachments' ] as $module ) {
			$body = $this->request( $module, [ 'author' => (string) $admin_id ] );

			$this->assertCount( 3, $body['data']['ids'], $module );
			foreach ( $body['data']['ids'] as $id ) {
				$this->assertSame( $author_id, (int) get_post_field( 'post_author', $id ), $module );
			}
			$this->assert_warnings( [ [ 'fakerpress_author_not_allowed', 'author', $admin_id ] ], $body['data']['warnings'] );

			$before = wp_count_posts( $module === 'posts' ? 'post' : 'attachment' );
			$body   = $this->request( $module, [ 'post_parent' => "{$this->private_page_id},999999" ], 400 );

			$this->assertSame( 'fakerpress_no_parent', $body['code'], $module );
			$this->assertSame(
				"Nothing was generated: none of the parents in the request can be used. Skipped parent {$this->private_page_id}: no post has that ID, or you can't edit it. Skipped parent 999999: no post has that ID, or you can't edit it.",
				$body['message']
			);
			$this->assert_warnings(
				[
					[ 'fakerpress_parent_not_allowed', 'post_parent', $this->private_page_id ],
					[ 'fakerpress_parent_not_allowed', 'post_parent', 999999 ],
				],
				$body['data']['warnings']
			);
			$this->assertEquals( $before, wp_count_posts( $module === 'posts' ? 'post' : 'attachment' ), $module );
		}
	}

	/**
	 * A parent of zero means no parent: it is never left out, and it is something to generate with.
	 *
	 * @test
	 */
	public function it_should_treat_a_parent_of_zero_as_usable(): void {
		foreach ( [ 'posts', 'attachments' ] as $module ) {
			$this->assertSame( [], $this->request( $module, [ 'post_parent' => '0' ] )['data']['warnings'], $module );

			$body = $this->request( $module, [ 'post_parent' => [ 0, 999999 ] ] );

			$this->assert_warnings( [ [ 'fakerpress_parent_not_allowed', 'post_parent', 999999 ] ], $body['data']['warnings'] );
			foreach ( $body['data']['ids'] as $id ) {
				$this->assertSame( 0, wp_get_post_parent_id( $id ), $module );
			}
		}
	}

	/**
	 * Attachments: an author named in both author fields is left out once.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_warn_once_about_an_author_named_twice(): void {
		$admin_id = get_current_user_id();
		$this->set_author_who_can_generate();

		$body = $this->request(
			'attachments',
			[
				'author'     => (string) $admin_id,
				'author_ids' => [ $admin_id ],
			]
		);

		$this->assert_warnings( [ [ 'fakerpress_author_not_allowed', 'author', $admin_id ] ], $body['data']['warnings'] );
	}

	/**
	 * Attachments: several usable parents are all picked from, as before.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_pick_among_every_usable_attachment_parent(): void {
		$parents = static::factory()->post->create_many( 2 );

		// A fixed seed, so the picks are the same on every run.
		mt_srand( 20261209 );

		$body = $this->request(
			'attachments',
			[
				'post_parent' => $parents,
				'quantity'    => 12,
			]
		);

		$used = array_unique( array_map( 'wp_get_post_parent_id', $body['data']['ids'] ) );
		sort( $used );

		$this->assertSame( [], $body['data']['warnings'] );
		$this->assertSame( $parents, $used );
	}

	/**
	 * Terms: a taxonomy that cannot be used is left out; with none left the request is refused.
	 *
	 * @test
	 */
	public function it_should_leave_out_taxonomies_and_refuse_when_none_is_left(): void {
		$body = $this->request( 'terms', [ 'taxonomies' => 'post_tag,fp_restricted,nav_menu,no_such_taxonomy' ] );

		$this->assertCount( 3, $body['data']['ids'] );
		foreach ( $body['data']['ids'] as $id ) {
			$this->assertSame( 'post_tag', get_term( $id )->taxonomy );
		}

		// Spaces around a name are not part of it.
		$this->assertSame( [], $this->request( 'terms', [ 'taxonomies' => ' post_tag , category ' ] )['data']['warnings'] );

		$this->assert_warnings(
			[
				[ 'fakerpress_taxonomy_not_allowed', 'taxonomies', 'fp_restricted' ],
				[ 'fakerpress_taxonomy_not_allowed', 'taxonomies', 'nav_menu' ],
				[ 'fakerpress_unknown_taxonomy', 'taxonomies', 'no_such_taxonomy' ],
			],
			$body['data']['warnings']
		);

		$before = (int) wp_count_terms( [ 'taxonomy' => get_taxonomies(), 'hide_empty' => false ] );
		$body   = $this->request( 'terms', [ 'taxonomies' => [ 'fp_restricted', 'nav_menu', 'no_such_taxonomy' ] ], 400 );

		$this->assertSame( 'fakerpress_no_taxonomy', $body['code'] );
		$this->assertSame(
			'Nothing was generated: none of the taxonomies in the request can be used. Skipped taxonomy "fp_restricted": you can\'t manage its terms. Skipped taxonomy "nav_menu": it is not public. Skipped taxonomy "no_such_taxonomy": it does not exist.',
			$body['message']
		);
		$this->assertCount( 3, $body['data']['warnings'] );
		$this->assertSame( $before, (int) wp_count_terms( [ 'taxonomy' => get_taxonomies(), 'hide_empty' => false ] ) );
	}

	/**
	 * Comments: a post type that cannot be used is left out; with none left the request is refused.
	 *
	 * @test
	 */
	public function it_should_leave_out_comment_post_types_and_refuse_when_none_is_left(): void {
		$post = static::factory()->post->create();

		$body = $this->request( 'comments', [ 'post_types' => 'post,fp_internal_type,attachment,no_such_type' ] );

		$this->assertCount( 3, $body['data']['ids'] );
		foreach ( $body['data']['ids'] as $id ) {
			$this->assertSame( $post, (int) get_comment( $id )->comment_post_ID );
		}

		$this->assert_warnings(
			[
				[ 'fakerpress_post_type_not_allowed', 'post_types', 'fp_internal_type' ],
				[ 'fakerpress_post_type_not_allowed', 'post_types', 'attachment' ],
				[ 'fakerpress_unknown_post_type', 'post_types', 'no_such_type' ],
			],
			$body['data']['warnings']
		);

		$before = (int) get_comments( [ 'count' => true ] );
		$body   = $this->request( 'comments', [ 'post_types' => [ 'fp_internal_type', 'no_such_type' ] ], 400 );

		$this->assertSame( 'fakerpress_no_post_type', $body['code'] );
		$this->assertSame(
			'Nothing was generated: none of the post types in the request can be used. Skipped post type "fp_internal_type": it is not public. Skipped post type "no_such_type": it does not exist.',
			$body['message']
		);
		$this->assertCount( 2, $body['data']['warnings'] );
		$this->assertSame( $before, (int) get_comments( [ 'count' => true ] ) );
	}

	/**
	 * The posts page only offers the post types the user can create and publish.
	 *
	 * @test
	 */
	public function it_should_not_offer_post_types_the_user_cannot_create(): void {
		$page_data = new \ReflectionMethod( Post_View::class, 'get_page_data' );
		$page_data->setAccessible( true );

		$names = wp_list_pluck( $page_data->invoke( make( Post_View::class ) )['post_types'], 'name' );

		$this->assertContains( 'post', $names );
		$this->assertContains( 'page', $names );
		$this->assertNotContains( 'fp_locked', $names );

		$this->set_user_with_role( 'author' );

		$names = wp_list_pluck( $page_data->invoke( make( Post_View::class ) )['post_types'], 'name' );

		$this->assertContains( 'post', $names );
		$this->assertNotContains( 'page', $names );
	}

	/**
	 * The API documentation describes the warnings.
	 *
	 * @test
	 */
	public function it_should_document_the_warnings(): void {
		$response = $this->dispatch_rest_request( 'GET', '/fakerpress/v1/docs/openapi' );
		$schemas  = $response->get_data()['components']['schemas'];

		$warning = $schemas['GenerationResult']['properties']['warnings']['items']['properties'];

		$this->assertSame( [ 'code', 'message', 'data' ], array_keys( $warning ) );
		$this->assertSame( [ 'field', 'value' ], array_keys( $warning['data']['properties'] ) );
		$this->assertStringContainsString( 'warnings', $schemas['ErrorResponse']['properties']['data']['description'] );
	}
}
