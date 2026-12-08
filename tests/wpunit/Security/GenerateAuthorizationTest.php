<?php
/**
 * Tests for what a generate request may ask for, by user.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests\Security
 */

namespace FakerPress\Tests\Security;

use FakerPress\Admin\View\Post_View;
use FakerPress\Module\Meta;
use FakerPress\REST\Endpoints\Attachments;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\make;

/**
 * Class GenerateAuthorizationTest
 *
 * The generators follow the rules WordPress applies when the user creates the same content by hand:
 * post types they can publish, their own name unless they can edit others' posts, parents they can edit.
 *
 * @since 0.11.1
 */
class GenerateAuthorizationTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;
	use Mocks_Image_Requests;

	/**
	 * An administrator, and a private page of theirs.
	 *
	 * @var int
	 */
	private int $admin_id;

	/**
	 * A private page the administrator wrote.
	 *
	 * @var int
	 */
	private int $private_page_id;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.1
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		$this->admin_id        = static::factory()->user->create( [ 'role' => 'administrator' ] );
		$this->private_page_id = static::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => 'private',
				'post_author' => $this->admin_id,
				'post_title'  => 'Private plans',
			]
		);

		$this->mock_image_requests();

		// These tests are about a site that lets other roles generate: by default only administrators reach the endpoints.
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'read' );
	}

	/**
	 * By default the generate endpoints are for administrators, like the admin pages; a filter opens them to the roles each one names.
	 *
	 * @test
	 */
	public function it_should_keep_the_generate_endpoints_for_administrators_by_default(): void {
		remove_all_filters( 'fakerpress.rest.access_capability' );

		// An editor has every capability the five endpoints name themselves, except `create_users`.
		$this->set_user_with_role( 'editor' );

		foreach ( [ 'posts', 'attachments', 'terms', 'comments', 'users' ] as $module ) {
			$response = $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$module}/generate", [ 'quantity' => 1 ] );

			$this->assertSame( 403, $response->get_status(), $module );
		}

		add_filter( 'fakerpress.rest.access_capability', static fn() => 'edit_others_posts' );

		$this->assertCount( 1, $this->generate( 'posts', [] ) );
		$this->assertCount( 1, $this->generate( 'terms', [ 'taxonomies' => 'category' ] ) );
		$this->assertSame( 403, $this->dispatch_rest_request( 'POST', '/fakerpress/v1/users/generate', [ 'quantity' => 1 ] )->get_status(), 'Still needs create_users.' );

		wp_set_current_user( $this->admin_id );
		remove_all_filters( 'fakerpress.rest.access_capability' );

		$this->assertCount( 1, $this->generate( 'posts', [] ) );
		$this->assertCount( 1, $this->generate( 'users', [] ) );
	}

	/**
	 * Asserts a generate request was refused with a 400 that names the parameter.
	 *
	 * @since 0.11.1
	 *
	 * @param string $module The endpoint module.
	 * @param array  $body   Request body.
	 * @param string $param  The parameter the error must name.
	 */
	private function assert_refused( string $module, array $body, string $param ): void {
		$response = $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$module}/generate", $body + [ 'quantity' => 1 ] );
		$data     = $response->get_data();

		$this->assertSame( 400, $response->get_status(), wp_json_encode( $data ) );
		$this->assertSame( 'rest_invalid_param', $data['code'] );
		$this->assertArrayHasKey( $param, $data['data']['params'], wp_json_encode( $data ) );
	}

	/**
	 * Generates and returns the IDs.
	 *
	 * @since 0.11.1
	 *
	 * @param string $module The endpoint module.
	 * @param array  $body   Request body.
	 *
	 * @return int[]
	 */
	private function generate( string $module, array $body ): array {
		$response = $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$module}/generate", $body + [ 'quantity' => 1 ] );

		$this->assert_success_response( $response );

		return array_map( 'intval', $response->get_data()['data']['ids'] );
	}

	/**
	 * An author generates posts, not pages: only the post types the user can publish.
	 *
	 * @test
	 */
	public function it_should_only_generate_post_types_the_user_can_publish(): void {
		$this->set_user_with_role( 'author' );

		$this->assert_refused( 'posts', [ 'post_types' => 'page' ], 'post_types' );
		$this->assert_refused( 'posts', [ 'post_types' => [ 'post', 'page' ] ], 'post_types' );
		$this->assert_refused( 'posts', [ 'post_types' => 'no_such_type' ], 'post_types' );

		// With no post type named, never one the user cannot publish.
		foreach ( $this->generate( 'posts', [ 'post_types' => '', 'quantity' => 5 ] ) as $id ) {
			$this->assertSame( 'post', get_post_type( $id ) );
		}

		$this->assert_refused( 'posts', [ 'post_types' => '0' ], 'post_types' );

		$this->set_user_with_role( 'editor' );

		$this->assertSame( 'page', get_post_type( $this->generate( 'posts', [ 'post_types' => 'page' ] )[0] ) );

		// A public type nobody may create posts in, and one with no admin UI.
		register_post_type(
			'fp_locked',
			[
				'public'       => true,
				'capabilities' => [ 'create_posts' => 'do_not_allow' ],
			]
		);
		register_post_type(
			'fp_hidden',
			[
				'public'  => true,
				'show_ui' => false,
			]
		);

		wp_set_current_user( $this->admin_id );

		$this->assert_refused( 'posts', [ 'post_types' => 'fp_locked' ], 'post_types' );
		$this->assertSame( 'fp_hidden', get_post_type( $this->generate( 'posts', [ 'post_types' => 'fp_hidden' ] )[0] ) );

		foreach ( $this->generate( 'posts', [ 'post_types' => '', 'quantity' => 8 ] ) as $id ) {
			$this->assertContains( get_post_type( $id ), [ 'post', 'page' ], 'Not named: only types with an admin UI.' );
		}

		unregister_post_type( 'fp_locked' );
		unregister_post_type( 'fp_hidden' );
	}

	/**
	 * An author generates posts in their own name; naming someone else takes `edit_others_posts`.
	 *
	 * @test
	 */
	public function it_should_only_generate_posts_as_another_author_for_users_who_edit_others_posts(): void {
		$author_id = $this->set_user_with_role( 'author' );

		$this->assert_refused( 'posts', [ 'author' => (string) $this->admin_id ], 'author' );
		$this->assert_refused( 'posts', [ 'author' => [ $author_id, $this->admin_id ] ], 'author' );
		$this->assert_refused( 'posts', [ 'author_ids' => [ $this->admin_id ] ], 'author' );

		// With no author named, the module would pick among every user.
		foreach ( $this->generate( 'posts', [ 'quantity' => 5 ] ) as $id ) {
			$this->assertSame( $author_id, (int) get_post_field( 'post_author', $id ) );
		}

		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $this->generate( 'posts', [ 'author' => (string) $author_id ] )[0] ) );

		// A list with no real ID in it is no author named.
		foreach ( [ [ 'author' => '0,0' ], [ 'author' => ',' ], [ 'author_ids' => [ 0, 0 ] ] ] as $no_author ) {
			foreach ( $this->generate( 'posts', $no_author + [ 'quantity' => 3 ] ) as $id ) {
				$this->assertSame( $author_id, (int) get_post_field( 'post_author', $id ), wp_json_encode( $no_author ) );
			}
		}

		$this->set_user_with_role( 'editor' );

		$this->assertSame( $this->admin_id, (int) get_post_field( 'post_author', $this->generate( 'posts', [ 'author' => (string) $this->admin_id ] )[0] ) );
	}

	/**
	 * Naming another author takes the capability of the post type generated, not the one for posts.
	 *
	 * @test
	 */
	public function it_should_check_the_post_types_own_capability_for_other_authors(): void {
		// Publishes pages and edits others' posts, but not others' pages.
		$this->set_user_with_role( 'author' );
		$user = wp_get_current_user();
		$user->add_cap( 'edit_others_posts' );
		$user->add_cap( 'edit_pages' );
		$user->add_cap( 'publish_pages' );

		$this->assert_refused(
			'posts',
			[
				'post_types' => 'page',
				'author'     => (string) $this->admin_id,
			],
			'author'
		);
		$this->assert_refused(
			'posts',
			[
				'post_types' => 'post,page',
				'author'     => (string) $this->admin_id,
			],
			'author'
		);

		$post_id = $this->generate(
			'posts',
			[
				'post_types' => 'post',
				'author'     => (string) $this->admin_id,
			]
		)[0];

		$this->assertSame( $this->admin_id, (int) get_post_field( 'post_author', $post_id ) );

		// With no author named, their own pages.
		$this->assertSame( $user->ID, (int) get_post_field( 'post_author', $this->generate( 'posts', [ 'post_types' => 'page' ] )[0] ) );
	}

	/**
	 * A parent has to be a post the user can edit, for posts and for attachments.
	 *
	 * @test
	 */
	public function it_should_only_generate_under_parents_the_user_can_edit(): void {
		$author_id = $this->set_user_with_role( 'author' );
		$own_post  = static::factory()->post->create( [ 'post_author' => $author_id ] );

		$this->assert_refused( 'posts', [ 'post_parent' => (string) $this->private_page_id ], 'post_parent' );
		$this->assert_refused( 'posts', [ 'post_parent' => [ $own_post, $this->private_page_id ] ], 'post_parent' );
		$this->assert_refused( 'attachments', [ 'post_parent' => $this->private_page_id ], 'post_parent' );
		$this->assert_refused( 'attachments', [ 'post_parent' => [ $own_post, $this->private_page_id ] ], 'post_parent' );
		$this->assert_refused( 'attachments', [ 'post_parent' => 999999 ], 'post_parent' );

		$this->assertSame( $own_post, wp_get_post_parent_id( $this->generate( 'attachments', [ 'post_parent' => $own_post ] )[0] ) );
	}

	/**
	 * Generated attachments belong to the user who generates them, unless that user can edit others' posts and names someone.
	 *
	 * @test
	 */
	public function it_should_only_generate_attachments_as_another_author_for_users_who_edit_others_posts(): void {
		$author_id = $this->set_user_with_role( 'author' );

		$this->assert_refused( 'attachments', [ 'author' => (string) $this->admin_id ], 'author' );
		$this->assert_refused( 'attachments', [ 'author_ids' => [ $this->admin_id ] ], 'author' );

		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $this->generate( 'attachments', [] )[0] ), 'No longer user 1 by default.' );
		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $this->generate( 'attachments', [ 'author' => '0,0' ] )[0] ) );
		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $this->generate( 'attachments', [ 'author_ids' => [ 0 ] ] )[0] ) );

		$this->set_user_with_role( 'editor' );

		$this->assertSame( $this->admin_id, (int) get_post_field( 'post_author', $this->generate( 'attachments', [ 'author_ids' => [ $this->admin_id ] ] )[0] ) );
	}

	/**
	 * The response names the post an attachment is attached to only when the user can read that post.
	 *
	 * @test
	 */
	public function it_should_only_name_a_parent_the_user_can_read(): void {
		$attachment_id = static::factory()->attachment->create( [ 'post_parent' => $this->private_page_id ] );
		$describe      = new \ReflectionMethod( Attachments::class, 'describe_generated_post' );
		$describe->setAccessible( true );

		$this->set_user_with_role( 'author' );

		$this->assertStringNotContainsString( 'Private plans', wp_json_encode( $describe->invoke( new Attachments(), $attachment_id ) ) );

		wp_set_current_user( $this->admin_id );

		$this->assertStringContainsString( 'Private plans', wp_json_encode( $describe->invoke( new Attachments(), $attachment_id ) ) );
	}

	/**
	 * The `wp_query` meta type runs any query and shows its result, so it is for administrators.
	 *
	 * @test
	 */
	public function it_should_keep_the_wp_query_meta_type_for_administrators(): void {
		$rule = [
			'type'   => 'wp_query',
			'name'   => 'fp_found',
			'query'  => 'post_type=page&post_status=private&p=' . $this->private_page_id,
			'weight' => 100,
		];

		foreach ( [ 'author', 'editor' ] as $role ) {
			$this->set_user_with_role( $role );

			$this->assert_refused( 'posts', [ 'meta' => [ $rule ] ], 'meta' );
			$this->assertNull( make( Meta::class )->get_faker()->meta_type_wp_query( $rule['query'], 100 ), 'Without REST in front.' );
		}

		wp_set_current_user( $this->admin_id );

		$this->assertSame( (string) $this->private_page_id, get_post_meta( $this->generate( 'posts', [ 'meta' => [ $rule ] ] )[0], 'fp_found', true ) );
	}

	/**
	 * A posted generate form skips the REST checks above, so it only runs for administrators.
	 *
	 * @test
	 */
	public function it_should_only_run_a_posted_generate_form_for_administrators(): void {
		$can_generate = new \ReflectionMethod( Post_View::class, 'current_user_can_generate' );
		$can_generate->setAccessible( true );

		foreach ( [ 'author', 'editor' ] as $role ) {
			$this->set_user_with_role( $role );

			$this->assertFalse( $can_generate->invoke( make( Post_View::class ) ) );
		}

		wp_set_current_user( $this->admin_id );

		$this->assertTrue( $can_generate->invoke( make( Post_View::class ) ) );
	}
}
