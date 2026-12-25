<?php
/**
 * Tests for the endpoints that tell what a run made and undo it.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Admin\Run_Filter;
use FakerPress\Run_Index;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use FakerPress\Tests\Traits\REST_Test_Case;
use FakerPress\Tests\Traits\Undoes_Runs;
use FakerPress\UUID;

use function FakerPress\make;

/**
 * Class RunUndoEndpointTest
 *
 * @since 0.12.2
 */
class RunUndoEndpointTest extends \Codeception\TestCase\WPTestCase {
	use Mocks_Image_Requests;
	use REST_Test_Case;
	use Undoes_Runs;

	/**
	 * The route that undoes a run.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	private string $undo_route = '/fakerpress/v1/runs/undo';

	/**
	 * Set up each test.
	 *
	 * @since 0.12.2
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->mock_image_requests();
	}

	/**
	 * Deletes the files the test made.
	 *
	 * @since 0.12.2
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Lets everyone who can publish posts generate, the way the setting does.
	 *
	 * @since 0.12.2
	 */
	private function let_authors_generate(): void {
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'publish_posts' );
	}

	/**
	 * Lists what a run made, with a link to each list.
	 *
	 * @test
	 */
	public function it_should_tell_what_a_run_made(): void {
		$this->set_admin_user();

		$run  = $this->generate_run(
			'posts',
			[
				'quantity' => 2,
				'meta'     => [
					[
						'type'      => 'attachment',
						'name'      => '_thumbnail_id',
						'store'     => 'id',
						'providers' => 'placeholder',
						'weight'    => 100,
					],
				],
			]
		);
		$data = $this->get_run_items( $run['run_id'] )->get_data()['data'];

		$this->assertSame( $run['run_id'], $data['run_id'] );
		$this->assertSame( 4, $data['total'] );
		$this->assertTrue( $data['can_undo'] );
		$this->assertSame( [ 'Posts', 'Media' ], array_column( $data['items'], 'label' ) );
		$this->assertSame( [ 2, 2 ], array_column( $data['items'], 'count' ) );
		$this->assertStringContainsString( 'edit.php?post_type=post', $data['items'][0]['url'] );
		$this->assertStringContainsString( 'upload.php?mode=list', $data['items'][1]['url'] );

		foreach ( $data['items'] as $item ) {
			$this->assertStringContainsString( Run_Filter::PARAM . '=' . $run['run_id'], $item['url'] );
		}
	}

	/**
	 * Someone who can only generate sees their own run, with the lists they can open, and cannot undo it.
	 *
	 * @test
	 */
	public function it_should_let_people_who_only_generate_see_their_own_run(): void {
		$this->let_authors_generate();
		$this->set_user_with_role( 'author' );

		$run  = $this->generate_run( 'posts', [ 'quantity' => 1 ] );
		$data = $this->get_run_items( $run['run_id'] )->get_data()['data'];

		$this->assertSame( 1, $data['total'] );
		$this->assertFalse( $data['can_undo'] );
		$this->assertNotNull( $data['items'][0]['url'] );

		$undo = [
			'run_id' => $run['run_id'],
			'force'  => true,
		];
		$this->assertSame( 403, $this->dispatch_rest_request( 'POST', $this->undo_route, $undo )->get_status() );
		$this->assertInstanceOf( \WP_Post::class, get_post( $run['ids'][0] ) );

		$this->set_user_with_role( 'author' );
		$this->assert_error_response( $this->get_run_items( $run['run_id'] ), 'fakerpress_run_not_found', 404 );
		$this->assert_error_response( $this->get_run_items( UUID::v7() ), 'fakerpress_run_not_found', 404 );
	}

	/**
	 * An administrator can see and undo any run, also one the index dropped, and doing it twice is fine.
	 *
	 * @test
	 */
	public function it_should_undo_a_run_the_index_no_longer_lists(): void {
		$this->let_authors_generate();
		$this->set_user_with_role( 'editor' );
		$run = $this->generate_run( 'posts', [ 'quantity' => 3 ] );
		delete_option( Run_Index::OPTION );

		$this->set_admin_user();

		$this->assertSame( 3, $this->get_run_items( $run['run_id'] )->get_data()['data']['total'] );
		$this->assertSame( [ 'posts' => 3 ], $this->undo_run( $run['run_id'], 2 )['deleted'] );
		$this->assertSame( 0, $this->get_run_items( $run['run_id'] )->get_data()['data']['total'] );
		$this->assertSame( [], $this->undo_run( $run['run_id'] )['deleted'] );
	}

	/**
	 * The generators, each with a filter that runs before it saves an item.
	 *
	 * @since 0.12.2
	 *
	 * @return array<string, array{0: string, 1: string, 2: array}>
	 */
	public static function generators(): array {
		return [
			'posts'       => [ 'posts', 'fakerpress.module.posts.before_save', [] ],
			'users'       => [ 'users', 'fakerpress.module.users.before_save', [] ],
			'terms'       => [ 'terms', 'fakerpress.module.terms.before_save', [ 'taxonomies' => 'post_tag' ] ],
			'comments'    => [ 'comments', 'fakerpress.module.comments.before_save', [] ],
			'attachments' => [ 'attachments', 'fakerpress.module.attachment.download_url_timeout', [] ],
		];
	}

	/**
	 * A batch that stopped halfway returns the run ID, so whoever sent it can see what it saved, and it can be undone.
	 *
	 * @test
	 * @dataProvider generators
	 *
	 * @param string $module The generator.
	 * @param string $hook   A hook that runs once per item.
	 * @param array  $params Request parameters.
	 */
	public function it_should_return_the_run_id_when_a_batch_stops_halfway( string $module, string $hook, array $params ): void {
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'read' );
		add_filter( 'user_has_cap', static fn( array $caps ): array => array_diff_key( $caps + array_fill_keys( [ 'create_users', 'upload_files', 'publish_posts', 'moderate_comments', 'manage_categories', 'edit_posts', 'edit_others_posts' ], true ), [ 'manage_options' => true ] ) );
		$this->set_user_with_role( 'editor' );
		static::factory()->post->create();

		$calls = 0;
		add_filter(
			$hook,
			static function ( $value ) use ( &$calls ) {
				if ( ++$calls === 3 ) {
					throw new \RuntimeException( 'Stopped by the test.' );
				}

				return $value;
			}
		);

		$response = $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$module}/generate", [ 'quantity' => 5 ] + $params );
		remove_all_filters( $hook );

		$this->assert_error_response( $response, 'fakerpress_generation_failed', 500 );

		$run_id = $response->get_data()['data']['run_id'];

		$this->assertSame( 2, $response->get_data()['data']['generated'] );
		$this->assertSame( 2, make( Run_Index::class )->get( $run_id )->items );
		$this->assertSame( 2, $this->get_run_items( $run_id )->get_data()['data']['total'] );

		remove_all_filters( 'user_has_cap' );
		$this->set_admin_user();
		$this->assertSame( [ $module => 2 ], $this->undo_run( $run_id )['deleted'] );
	}

	/**
	 * An error with nothing saved names no run, and leaves no entry in the index.
	 *
	 * @test
	 */
	public function it_should_not_record_a_run_that_saved_nothing(): void {
		$this->set_admin_user();
		delete_option( Run_Index::OPTION );
		add_action(
			'fakerpress.module.posts.before_save',
			static function (): void {
				throw new \RuntimeException( 'Stopped by the test.' );
			}
		);

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 1 ] );

		$this->assertArrayNotHasKey( 'run_id', $response->get_data()['data'] );
		$this->assertSame( [], make( Run_Index::class )->get_recent() );
	}

	/**
	 * A query that failed stops the undo: nothing using an item and not knowing are different answers.
	 *
	 * @test
	 */
	public function it_should_delete_nothing_when_it_cannot_tell_what_is_in_use(): void {
		$this->set_admin_user();
		$run   = $this->generate_run( 'posts', [ 'quantity' => 2 ] );
		$break = static fn( string $sql ): string => str_contains( $sql, "child.post_parent = {$run['ids'][0]} " ) ? 'SELECT broken' : $sql;

		add_filter( 'query', $break );
		$GLOBALS['wpdb']->suppress_errors( true );
		$response = $this->dispatch_rest_request(
			'POST',
			$this->undo_route,
			[
				'run_id' => $run['run_id'],
				'force'  => true,
			]
		);
		$GLOBALS['wpdb']->suppress_errors( false );
		remove_filter( 'query', $break );

		$this->assert_error_response( $response, 'fakerpress_undo_stopped', 500 );
		$this->assertInstanceOf( \WP_Post::class, get_post( $run['ids'][0] ) );

		// The newer post was gone by then, and the answer says so.
		$this->assertNull( get_post( $run['ids'][1] ) );
		$this->assertSame( [ 'posts' => 1 ], (array) $response->get_data()['data']['deleted'] );
	}

	/**
	 * An item whose delete hook failed after WordPress deleted it counts as deleted.
	 *
	 * @test
	 */
	public function it_should_count_an_item_that_was_gone_before_the_error(): void {
		$this->set_admin_user();
		$run = $this->generate_run( 'posts', [ 'quantity' => 1 ] );
		add_action(
			'deleted_post',
			static function (): void {
				throw new \Error( 'Broken plugin.' );
			}
		);

		$response = $this->dispatch_rest_request(
			'POST',
			$this->undo_route,
			[
				'run_id' => $run['run_id'],
				'force'  => true,
			]
		);

		$this->assert_error_response( $response, 'fakerpress_undo_stopped', 500 );
		$this->assertSame( [ 'posts' => 1 ], (array) $response->get_data()['data']['deleted'] );
	}

	/**
	 * When what a stopped batch saved cannot be counted, the run ID is still returned.
	 *
	 * @test
	 */
	public function it_should_return_the_run_id_when_it_cannot_count(): void {
		$this->set_admin_user();
		add_action(
			'fakerpress.module.posts.before_save',
			static function (): void {
				throw new \RuntimeException( 'Stopped by the test.' );
			}
		);
		add_filter( 'query', static fn( string $sql ): string => str_contains( $sql, 'COUNT( DISTINCT run.' ) ? 'SELECT broken' : $sql );
		$GLOBALS['wpdb']->suppress_errors( true );

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 1 ] );
		$GLOBALS['wpdb']->suppress_errors( false );

		$this->assertArrayHasKey( 'run_id', $response->get_data()['data'] );
	}

	/**
	 * An error in a plugin's delete hook is answered like any other.
	 *
	 * @test
	 */
	public function it_should_answer_when_a_delete_hook_throws(): void {
		$this->set_admin_user();
		$run = $this->generate_run( 'posts', [ 'quantity' => 1 ] );
		add_action(
			'before_delete_post',
			static function (): void {
				throw new \Error( 'Broken plugin.' );
			}
		);

		$response = $this->dispatch_rest_request(
			'POST',
			$this->undo_route,
			[
				'run_id' => $run['run_id'],
				'force'  => true,
			]
		);

		$this->assert_error_response( $response, 'fakerpress_undo_stopped', 500 );
		$this->assertStringContainsString( 'Broken plugin.', $response->get_data()['message'] );
	}

	/**
	 * The pages and images the site's settings name stay, and so do the settings.
	 *
	 * @test
	 */
	public function it_should_keep_what_the_settings_name(): void {
		$this->set_admin_user();
		$pages = $this->generate_run(
			'posts',
			[
				'quantity'   => 4,
				'post_types' => 'page',
			]
		);
		$image = $this->generate_run( 'attachments', [ 'quantity' => 1 ] );
		update_option( 'page_on_front', $pages['ids'][0] );
		update_option( 'page_for_posts', $pages['ids'][1] );
		update_option( 'woocommerce_shop_page_id', $pages['ids'][2] );
		update_option( 'posts_per_page', $pages['ids'][3] );
		update_option( 'site_icon', $image['ids'][0] );

		$this->assertSame( [ 'posts' => 1 ], $this->undo_run( $pages['run_id'] )['deleted'] );
		$this->assertSame( [], $this->undo_run( $image['run_id'] )['deleted'] );
		$this->assertSame( $pages['ids'][0], (int) get_option( 'page_on_front' ) );
		$this->assertSame( $image['ids'][0], (int) get_option( 'site_icon' ) );
	}

	/**
	 * Undoing asks for `manage_options`, a valid run ID and `force`, and deletes nothing without them.
	 *
	 * @test
	 */
	public function it_should_refuse_a_bad_undo_request(): void {
		$this->set_admin_user();
		$run  = $this->generate_run( 'posts', [ 'quantity' => 1 ] );
		$undo = static fn( array $params ): array => $params + [
			'run_id' => $run['run_id'],
			'force'  => true,
		];

		foreach (
			[
				[ 'force' => false ],
				[ 'run_id' => 'not-a-uuid' ],
				[ 'run_id' => wp_generate_uuid4() ],
				[ 'run_id' => [ $run['run_id'] ] ],
				[ 'batch_size' => 0 ],
				[ 'batch_size' => 101 ],
				[ 'next_type' => 'options' ],
				[ 'next_before' => 0 ],
			] as $params
		) {
			$this->assertSame( 400, $this->dispatch_rest_request( 'POST', $this->undo_route, $undo( $params ) )->get_status(), wp_json_encode( $params ) );
		}
		$this->assertSame( 400, $this->dispatch_rest_request( 'POST', $this->undo_route, [ 'run_id' => $run['run_id'] ] )->get_status() );

		$this->set_user_with_role( 'editor' );
		$this->assertSame( 403, $this->dispatch_rest_request( 'POST', $this->undo_route, $undo( [] ) )->get_status() );
		$this->assertSame( 403, $this->get_run_items( $run['run_id'] )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch_rest_request( 'POST', $this->undo_route, $undo( [] ) )->get_status() );

		$this->assertInstanceOf( \WP_Post::class, get_post( $run['ids'][0] ) );
	}
}
