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

		// Another user's run answers like a missing one.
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
	 * A batch that stopped halfway returns the run ID, so what it saved can be undone.
	 *
	 * @test
	 */
	public function it_should_return_the_run_id_when_a_batch_stops_halfway(): void {
		$this->set_admin_user();

		$saved = 0;
		$stop  = static function () use ( &$saved ) {
			if ( ++$saved === 3 ) {
				throw new \RuntimeException( 'Stopped by the test.' );
			}
		};
		add_action( 'fakerpress.module.posts.before_save', $stop );

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 5 ] );

		$this->assert_error_response( $response, 'fakerpress_generation_failed', 500 );

		$run_id = $response->get_data()['data']['run_id'];

		$this->assertSame( 2, $this->get_run_items( $run_id )->get_data()['data']['total'] );
		$this->assertSame( [ 'posts' => 2 ], $this->undo_run( $run_id )['deleted'] );
	}

	/**
	 * A query that failed stops the undo: nothing using an item and not knowing are different answers.
	 *
	 * @test
	 */
	public function it_should_delete_nothing_when_it_cannot_tell_what_is_in_use(): void {
		$this->set_admin_user();
		$run   = $this->generate_run( 'posts', [ 'quantity' => 1 ] );
		$break = static fn( string $sql ): string => str_contains( $sql, 'child.post_parent' ) ? 'SELECT broken' : $sql;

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

		$this->assert_error_response( $response, 'fakerpress_run_query_failed', 500 );
		$this->assertInstanceOf( \WP_Post::class, get_post( $run['ids'][0] ) );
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
