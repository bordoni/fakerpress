<?php
/**
 * Tests for listing generation runs and erasing the items one run created.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Run_Index;
use FakerPress\Tests\Traits\REST_Test_Case;
use FakerPress\UUID;
use WP_REST_Response;

use function FakerPress\make;

/**
 * Class RunEraseTest
 *
 * Covers the run history route and the batched delete route, including isolation between runs and
 * protection of content FakerPress did not create.
 *
 * @since 0.11.1
 */
class RunEraseTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The posts generation route.
	 *
	 * @since 0.11.1
	 *
	 * @var string
	 */
	private string $posts_route = '/fakerpress/v1/posts/generate';

	/**
	 * The finish route.
	 *
	 * @since 0.11.1
	 *
	 * @var string
	 */
	private string $finish_route = '/fakerpress/v1/runs/finish';

	/**
	 * Minimal valid JPEG binary (1x1 pixel), used by the attachment test.
	 *
	 * @since 0.11.1
	 *
	 * @var string
	 */
	private string $fake_jpeg;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.1
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		delete_option( Run_Index::OPTION );
		delete_option( 'fakerpress.module_flag.terms' );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->fake_jpeg = base64_decode(
			'/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRof'
			. 'Hh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwh'
			. 'MjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAAR'
			. 'CAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAA'
			. 'AAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMR'
			. 'AD8AKwA//9k='
		);

		add_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10, 3 );
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.11.1
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10 );
		delete_option( Run_Index::OPTION );
		delete_option( 'fakerpress.module_flag.terms' );

		parent::tear_down();
	}

	/**
	 * Mock HTTP requests to return a fake JPEG response.
	 *
	 * @since 0.11.1
	 *
	 * @param false|array $preempt Whether to preempt the request.
	 * @param array       $args    HTTP request arguments.
	 * @param string      $url     The request URL.
	 *
	 * @return array Fake HTTP response.
	 */
	public function mock_http_request( $preempt, $args, $url ): array {
		if ( ! empty( $args['filename'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $args['filename'], $this->fake_jpeg );
		}

		return [
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'headers'  => [
				'content-type'   => 'image/jpeg',
				'content-length' => strlen( $this->fake_jpeg ),
			],
			'body'     => $this->fake_jpeg,
			'filename' => $args['filename'] ?? '',
		];
	}

	/**
	 * Generates one batch and finishes the run, so it can be erased.
	 *
	 * @since 0.11.1
	 *
	 * @param array  $params Request parameters.
	 * @param string $route  Optional. Generation route. Defaults to posts.
	 *
	 * @return array The batch data.
	 */
	private function generate_run( array $params, string $route = '' ): array {
		$response = $this->dispatch_rest_request( 'POST', '' !== $route ? $route : $this->posts_route, $params );

		$this->assert_success_response( $response );

		$data = $response->get_data()['data'];

		$finish = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] );

		$this->assert_success_response( $finish );

		return $data;
	}

	/**
	 * Sends one erase request.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 * @param array  $params Optional. Extra request parameters.
	 *
	 * @return WP_REST_Response
	 */
	private function erase_run( string $run_id, array $params = [] ): WP_REST_Response {
		return $this->dispatch_rest_request( 'DELETE', '/fakerpress/v1/runs/erase/' . $run_id, $params );
	}

	/**
	 * Verify that the history lists finished runs newest first and marks them inactive.
	 *
	 * @test
	 */
	public function it_should_list_recent_runs_for_an_administrator(): void {
		$this->set_admin_user();

		$run = $this->generate_run( [ 'quantity' => 2 ] );

		$response = $this->dispatch_rest_request( 'GET', '/fakerpress/v1/runs' );

		$this->assert_success_response( $response );

		$runs = $response->get_data()['data']['runs'];

		$this->assertCount( 1, $runs );
		$this->assertSame( $run['run_id'], $runs[0]['run_id'] );
		$this->assertSame( 'posts', $runs[0]['module'] );
		$this->assertSame( 2, $runs[0]['items'] );
		$this->assertFalse( $runs[0]['active'] );
	}

	/**
	 * Verify that the history and the erase route stay with administrators.
	 *
	 * @test
	 */
	public function it_should_reject_a_user_who_cannot_manage_options(): void {
		$this->set_admin_user();

		$run = $this->generate_run( [ 'quantity' => 1 ] );

		$this->set_user_with_role( 'subscriber' );

		$history = $this->dispatch_rest_request( 'GET', '/fakerpress/v1/runs' );
		$this->assertSame( 403, $history->get_status() );

		$erase = $this->erase_run( $run['run_id'] );
		$this->assertSame( 403, $erase->get_status() );
	}

	/**
	 * Verify that logged-out users get a 401 from both routes.
	 *
	 * @test
	 */
	public function it_should_reject_a_logged_out_request(): void {
		wp_set_current_user( 0 );

		$history = $this->dispatch_rest_request( 'GET', '/fakerpress/v1/runs' );
		$this->assertSame( 401, $history->get_status() );

		$erase = $this->erase_run( UUID::v7() );
		$this->assertSame( 401, $erase->get_status() );
	}

	/**
	 * Verify that erasing a run deletes its posts and leaves another run alone.
	 *
	 * @test
	 */
	public function it_should_delete_only_the_posts_of_the_chosen_run(): void {
		$this->set_admin_user();

		$first  = $this->generate_run( [ 'quantity' => 2 ] );
		$second = $this->generate_run( [ 'quantity' => 2 ] );

		$response = $this->erase_run( $first['run_id'] );

		$this->assert_success_response( $response );

		$result = $response->get_data()['data'];

		$this->assertTrue( $result['complete'] );
		$this->assertSame( 0, $result['remaining'] );
		$this->assertSame( 2, $result['deleted']['posts'] );

		foreach ( $first['ids'] as $post_id ) {
			$this->assertNull( get_post( $post_id ) );
		}

		foreach ( $second['ids'] as $post_id ) {
			$this->assertInstanceOf( \WP_Post::class, get_post( $post_id ) );
		}
	}

	/**
	 * Verify that flagged content without a run ID is left alone by run erasure.
	 *
	 * @test
	 */
	public function it_should_leave_generated_content_without_a_run_id_alone(): void {
		$this->set_admin_user();

		$run = $this->generate_run( [ 'quantity' => 1 ] );

		$legacy = static::factory()->post->create();
		update_post_meta( $legacy, Post::get_flag(), 1 );

		$response = $this->erase_run( $run['run_id'] );

		$this->assert_success_response( $response );
		$this->assertInstanceOf( \WP_Post::class, get_post( $legacy ) );
	}

	/**
	 * Verify that content carrying the run meta but not the FakerPress flag is left alone.
	 *
	 * @test
	 */
	public function it_should_not_delete_content_that_fakerpress_did_not_create(): void {
		$this->set_admin_user();

		$run = $this->generate_run( [ 'quantity' => 1 ] );

		$handmade = static::factory()->post->create();
		update_post_meta( $handmade, Abstract_Module::RUN_ID_META_KEY, $run['run_id'] );

		$response = $this->erase_run( $run['run_id'] );

		$this->assert_success_response( $response );
		$this->assertInstanceOf( \WP_Post::class, get_post( $handmade ) );
	}

	/**
	 * Verify that a large run is erased in the requested batches.
	 *
	 * @test
	 */
	public function it_should_delete_one_batch_at_a_time(): void {
		$this->set_admin_user();

		$run = $this->generate_run( [ 'quantity' => 5 ] );

		$first = $this->erase_run( $run['run_id'], [ 'batch_size' => 2 ] );

		$this->assert_success_response( $first );

		$result = $first->get_data()['data'];

		$this->assertFalse( $result['complete'] );
		$this->assertSame( 2, $result['deleted']['posts'] );
		$this->assertSame( 3, $result['remaining'] );

		$second = $this->erase_run( $run['run_id'], [ 'batch_size' => 2 ] );

		$this->assert_success_response( $second );
		$this->assertSame( 2, $second->get_data()['data']['deleted']['posts'] );

		$third = $this->erase_run( $run['run_id'], [ 'batch_size' => 2 ] );

		$this->assert_success_response( $third );

		$result = $third->get_data()['data'];

		$this->assertTrue( $result['complete'] );
		$this->assertSame( 0, $result['remaining'] );

		foreach ( $run['ids'] as $post_id ) {
			$this->assertNull( get_post( $post_id ) );
		}
	}

	/**
	 * Verify that a finished run leaves the history once every item is gone.
	 *
	 * @test
	 */
	public function it_should_drop_the_run_from_the_history_when_it_is_empty(): void {
		$this->set_admin_user();

		$run = $this->generate_run( [ 'quantity' => 1 ] );

		$this->assertNotNull( make( Run_Index::class )->get( $run['run_id'] ) );

		$this->erase_run( $run['run_id'] );

		$this->assertNull( make( Run_Index::class )->get( $run['run_id'] ) );
	}

	/**
	 * Verify that a run that is still generating cannot be erased.
	 *
	 * @test
	 */
	public function it_should_refuse_to_erase_a_run_that_has_not_finished(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->posts_route, [ 'quantity' => 1 ] );

		$this->assert_success_response( $response );

		$run_id = $response->get_data()['data']['run_id'];

		$erase = $this->erase_run( $run_id );

		$this->assert_error_response( $erase, 'fakerpress_run_not_finished', 409 );
	}

	/**
	 * Verify that an unknown run ID returns a 404.
	 *
	 * @test
	 */
	public function it_should_return_a_404_for_an_unknown_run(): void {
		$this->set_admin_user();

		$response = $this->erase_run( UUID::v7() );

		$this->assert_error_response( $response, 'fakerpress_run_not_found', 404 );
	}

	/**
	 * Verify that the route does not accept a value that is not a version 7 UUID.
	 *
	 * @test
	 */
	public function it_should_not_route_a_malformed_run_id(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'DELETE', '/fakerpress/v1/runs/erase/not-a-uuid' );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'rest_no_route', $response->get_data()['code'] );
	}

	/**
	 * Verify that comments, users and terms created by the run are deleted with it.
	 *
	 * @test
	 */
	public function it_should_delete_every_content_type_of_the_run(): void {
		$this->set_admin_user();

		$cases = [
			'comments' => [ '/fakerpress/v1/comments/generate', [ 'quantity' => 2 ] ],
			'users'    => [ '/fakerpress/v1/users/generate', [ 'quantity' => 2 ] ],
			'terms'    => [ '/fakerpress/v1/terms/generate', [ 'quantity' => 2, 'taxonomies' => 'post_tag' ] ],
		];

		foreach ( $cases as $module => $case ) {
			list( $route, $params ) = $case;
			$run                    = $this->generate_run( $params, $route );

			$response = $this->erase_run( $run['run_id'] );

			$this->assert_success_response( $response );

			$result = $response->get_data()['data'];

			$this->assertTrue( $result['complete'], $module . ' should be fully erased.' );
			$this->assertSame( 2, $result['deleted'][ $module ] );

			foreach ( $run['ids'] as $item_id ) {
				switch ( $module ) {
					case 'comments':
						$this->assertNull( get_comment( $item_id ) );
						break;
					case 'users':
						$this->assertFalse( get_userdata( $item_id ) );
						break;
					case 'terms':
						$this->assertNull( get_term( $item_id ) );
						break;
				}
			}
		}
	}

	/**
	 * Verify that erasing one term run keeps the terms of another run flagged.
	 *
	 * @test
	 */
	public function it_should_keep_other_generated_terms_flagged(): void {
		$this->set_admin_user();

		$first  = $this->generate_run( [ 'quantity' => 2, 'taxonomies' => 'post_tag' ], '/fakerpress/v1/terms/generate' );
		$second = $this->generate_run( [ 'quantity' => 2, 'taxonomies' => 'post_tag' ], '/fakerpress/v1/terms/generate' );

		$this->erase_run( $first['run_id'] );

		$flagged = Term::get_flagged_terms();

		foreach ( $first['ids'] as $term_id ) {
			$this->assertNull( get_term( $term_id ) );
			$this->assertArrayNotHasKey( $term_id, $flagged );
		}

		foreach ( $second['ids'] as $term_id ) {
			$this->assertInstanceOf( \WP_Term::class, get_term( $term_id ) );
			$this->assertArrayHasKey( $term_id, $flagged );
		}
	}

	/**
	 * Verify that attachments created by the run are deleted with it.
	 *
	 * @test
	 */
	public function it_should_delete_attachments_of_the_run(): void {
		$this->set_admin_user();

		$run = $this->generate_run( [ 'quantity' => 1 ], '/fakerpress/v1/attachments/generate' );

		$response = $this->erase_run( $run['run_id'] );

		$this->assert_success_response( $response );

		$result = $response->get_data()['data'];

		$this->assertTrue( $result['complete'] );
		$this->assertSame( 1, $result['deleted']['attachments'] );

		foreach ( $run['ids'] as $attachment_id ) {
			$this->assertNull( get_post( $attachment_id ) );
		}
	}
}
