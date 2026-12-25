<?php
/**
 * Tests for run IDs on the generation endpoints and the finish endpoint.
 *
 * @since 0.12.1
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Factory;
use FakerPress\Run;
use FakerPress\Run_Index;
use FakerPress\Tests\Traits\REST_Test_Case;
use FakerPress\UUID;

use function FakerPress\make;

/**
 * Class RunIdTest
 *
 * Tests that the server mints one run ID per run, sends it back on later batches, stores it on every
 * generated item and closes the run when the client asks.
 *
 * @since 0.12.1
 */
class RunIdTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The posts generation route.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	private string $posts_route = '/fakerpress/v1/posts/generate';

	/**
	 * The route that finishes a run.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	private string $finish_route = '/fakerpress/v1/runs/finish';

	/**
	 * Minimal valid JPEG binary (1x1 pixel), used by the attachment test.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	private string $fake_jpeg;

	/**
	 * Set up each test.
	 *
	 * @since 0.12.1
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		delete_option( Run_Index::OPTION );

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
	 * @since 0.12.1
	 */
	public function tear_down(): void {
		// A failed assertion must not leave a run ID on the singleton modules for the next test.
		make( Factory::class )->get( 'posts' )->set_run_id( '' );
		make( Factory::class )->get( 'attachments' )->set_run_id( '' );
		remove_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10 );
		delete_option( Run_Index::OPTION );

		parent::tear_down();
	}

	/**
	 * Mock HTTP requests to return a fake JPEG response.
	 *
	 * @since 0.12.1
	 *
	 * @param false|array $preempt Whether to preempt the request.
	 * @param array       $args    HTTP request arguments.
	 * @param string      $url     The request URL.
	 *
	 * @return array Fake HTTP response.
	 */
	public function mock_http_request( mixed $preempt, array $args, string $url ): array {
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
	 * Posts one generation request and returns its batch data.
	 *
	 * @since 0.12.1
	 *
	 * @param array  $params Request parameters.
	 * @param string $route  Optional. The route to use. Defaults to the posts route.
	 *
	 * @return array
	 */
	private function generate( array $params, string $route = '' ): array {
		$response = $this->dispatch_rest_request( 'POST', $route !== '' ? $route : $this->posts_route, $params );

		$this->assert_success_response( $response );

		return $response->get_data()['data'];
	}

	/**
	 * Verify that a run ID comes back and lands on every generated post.
	 *
	 * @test
	 */
	public function it_should_return_a_run_id_and_store_it_on_the_generated_posts(): void {
		$this->set_admin_user();

		$data = $this->generate( [ 'quantity' => 2 ] );

		$this->assertArrayHasKey( 'run_id', $data );
		$this->assertTrue( UUID::is_v7( $data['run_id'] ) );
		$this->assertCount( 2, $data['ids'] );

		foreach ( $data['ids'] as $post_id ) {
			$this->assertSame( $data['run_id'], get_post_meta( $post_id, Abstract_Module::RUN_ID_META_KEY, true ) );
		}

		// The run ID is bookkeeping, so the described items do not expose it.
		foreach ( $data['items'] as $item ) {
			$this->assertArrayNotHasKey( Abstract_Module::RUN_ID_META_KEY, $item['details']['meta'] );
		}

		$run = make( Run_Index::class )->get( $data['run_id'] );

		$this->assertInstanceOf( Run::class, $run );
		$this->assertSame( 'posts', $run->module );
		$this->assertSame( 2, $run->items );
		$this->assertSame( 1, $run->batches );
		$this->assertNotEmpty( $run->started );
		$this->assertNull( $run->finished );
	}

	/**
	 * Verify that both batches of one run share the run ID, and the index adds them up.
	 *
	 * @test
	 */
	public function it_should_share_one_run_id_across_batches(): void {
		$this->set_admin_user();

		$first = $this->generate( [ 'quantity' => 20 ] );

		$this->assertSame( 15, $first['generated'] );
		$this->assertTrue( $first['is_capped'] );
		$this->assertSame( 15, $first['offset'] );
		$this->assertSame( 20, $first['total'] );

		$second = $this->generate(
			[
				'offset' => 15,
				'total'  => 20,
				'run_id' => $first['run_id'],
			]
		);

		$this->assertSame( 5, $second['generated'] );
		$this->assertSame( $first['run_id'], $second['run_id'] );

		$ids = array_merge( $first['ids'], $second['ids'] );

		$this->assertCount( 20, $ids );

		foreach ( $ids as $post_id ) {
			$this->assertSame( $first['run_id'], get_post_meta( $post_id, Abstract_Module::RUN_ID_META_KEY, true ) );
		}

		$run = make( Run_Index::class )->get( $first['run_id'] );

		$this->assertInstanceOf( Run::class, $run );
		$this->assertSame( 20, $run->items );
		$this->assertSame( 2, $run->batches );
	}

	/**
	 * Verify that a run ID that is not a version 7 UUID is rejected by the route.
	 *
	 * @test
	 */
	public function it_should_reject_a_malformed_run_id(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'quantity' => 1,
				'run_id'   => 'not-a-uuid',
			]
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
	}

	/**
	 * Verify that a run ID the client picks for the first batch is refused: only the server mints them.
	 *
	 * @test
	 */
	public function it_should_reject_a_run_id_the_client_picked_on_the_first_batch(): void {
		$this->set_admin_user();

		$sent     = UUID::v7();
		$response = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'quantity' => 1,
				'run_id'   => $sent,
			]
		);

		$this->assert_error_response( $response, 'fakerpress_run_not_found', 400 );
		$this->assertNull( make( Run_Index::class )->get( $sent ) );
	}

	/**
	 * Verify that a batch cannot join a run another module started.
	 *
	 * @test
	 */
	public function it_should_reject_a_run_id_from_another_module(): void {
		$this->set_admin_user();

		$data     = $this->generate( [ 'quantity' => 1 ], '/fakerpress/v1/users/generate' );
		$response = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'quantity' => 1,
				'run_id'   => $data['run_id'],
			]
		);

		$this->assert_error_response( $response, 'fakerpress_run_not_found', 400 );
	}

	/**
	 * Verify that a batch cannot join a run another user started.
	 *
	 * @test
	 */
	public function it_should_reject_a_run_id_from_another_user(): void {
		$this->set_admin_user();
		$data = $this->generate( [ 'quantity' => 1 ] );

		$this->set_admin_user();
		$response = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'quantity' => 1,
				'run_id'   => $data['run_id'],
			]
		);

		$this->assert_error_response( $response, 'fakerpress_run_not_found', 400 );
		$this->assertSame( 1, make( Run_Index::class )->get( $data['run_id'] )->items );
	}

	/**
	 * Verify that a finished run takes no more batches.
	 *
	 * @test
	 */
	public function it_should_reject_a_batch_for_a_finished_run(): void {
		$this->set_admin_user();

		$data = $this->generate( [ 'quantity' => 1 ] );
		$this->assert_success_response( $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] ) );

		$response = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'quantity' => 1,
				'run_id'   => $data['run_id'],
			]
		);

		$this->assert_error_response( $response, 'fakerpress_run_not_found', 400 );
	}

	/**
	 * Verify that items a save filter refuses are not counted in the run, though the post FakerPress inserted keeps the run ID.
	 *
	 * @test
	 */
	public function it_should_not_count_items_that_failed_to_save(): void {
		$this->set_admin_user();

		$calls  = 0;
		$refuse = static function ( $response ) use ( &$calls ) {
			++$calls;

			return $calls === 2 ? new \WP_Error( 'refused', 'Refused by the test.' ) : $response;
		};
		add_filter( 'fakerpress.module.posts.save', $refuse );

		$data = $this->generate( [ 'quantity' => 3 ] );

		remove_filter( 'fakerpress.module.posts.save', $refuse );

		$this->assertSame( 2, $data['generated'] );
		$this->assertSame( 1, $data['failed'] );
		$this->assertSame( 2, make( Run_Index::class )->get( $data['run_id'] )->items );

		$stamped = get_posts(
			[
				'post_type'   => 'any',
				'post_status' => 'any',
				'fields'      => 'ids',
				'meta_key'    => Abstract_Module::RUN_ID_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $data['run_id'], // phpcs:ignore WordPress.DB.SlowDBQuery
			]
		);

		$this->assertCount( 3, $stamped );
		$this->assertEmpty( array_diff( $data['ids'], $stamped ) );
	}

	/**
	 * Verify that a later batch cannot use a run ID this site did not start.
	 *
	 * @test
	 */
	public function it_should_reject_a_later_batch_with_an_unknown_run_id(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'offset' => 15,
				'total'  => 20,
				'run_id' => UUID::v7(),
			]
		);

		$this->assert_error_response( $response, 'fakerpress_run_not_found', 400 );
	}

	/**
	 * Verify that the module drops the run ID when the batch ends, so later saves in the same process are clean.
	 *
	 * @test
	 */
	public function it_should_not_keep_the_run_id_on_the_module_after_the_batch(): void {
		$this->set_admin_user();

		$this->generate( [ 'quantity' => 1 ] );

		$module = make( Factory::class )->get( 'posts' );

		$this->assertSame( '', $module->get_run_id() );

		$post_id = $module->set( 'post_title' )->generate()->save();

		$this->assertIsInt( $post_id );
		$this->assertSame( '', get_post_meta( $post_id, Abstract_Module::RUN_ID_META_KEY, true ) );
	}

	/**
	 * Verify that users, terms and comments get the run ID stored as their kind of meta.
	 *
	 * @test
	 */
	public function it_should_store_the_run_id_on_every_kind_of_item(): void {
		$this->set_admin_user();

		$cases = [
			[ '/fakerpress/v1/users/generate', [ 'quantity' => 1 ], 'get_user_meta' ],
			[
				'/fakerpress/v1/terms/generate',
				[
					'quantity'   => 1,
					'taxonomies' => 'post_tag',
				],
				'get_term_meta',
			],
			[ '/fakerpress/v1/comments/generate', [ 'quantity' => 1 ], 'get_comment_meta' ],
		];

		foreach ( $cases as $case ) {
			list( $route, $params, $get_meta ) = $case;

			$data = $this->generate( $params, $route );

			$this->assertTrue( UUID::is_v7( $data['run_id'] ) );
			$this->assertNotEmpty( $data['ids'] );

			foreach ( $data['ids'] as $item_id ) {
				$this->assertSame( $data['run_id'], $get_meta( $item_id, Abstract_Module::RUN_ID_META_KEY, true ) );
			}
		}
	}

	/**
	 * Verify that attachments get the run ID too, though they bypass the shared save method.
	 *
	 * @test
	 */
	public function it_should_store_the_run_id_on_attachments(): void {
		$this->set_admin_user();

		$data = $this->generate( [ 'quantity' => 1 ], '/fakerpress/v1/attachments/generate' );

		$this->assertTrue( UUID::is_v7( $data['run_id'] ) );
		$this->assertCount( 1, $data['ids'] );
		$this->assertSame(
			$data['run_id'],
			get_post_meta( $data['ids'][0], Abstract_Module::RUN_ID_META_KEY, true )
		);
		$this->assertSame( 'attachments', make( Run_Index::class )->get( $data['run_id'] )->module );
	}

	/**
	 * Verify that fewer requests than the cap keep every run, newest first.
	 *
	 * @test
	 */
	public function it_should_list_runs_newest_first(): void {
		$this->set_admin_user();

		$first = $this->generate( [ 'quantity' => 1 ] );
		// Version 7 ties break on the random bits, so leave a few milliseconds between the runs.
		usleep( 10000 );
		$second = $this->generate( [ 'quantity' => 1 ] );

		$recent = make( Run_Index::class )->get_recent();

		$this->assertSame(
			[ $second['run_id'], $first['run_id'] ],
			array_slice( array_keys( $recent ), 0, 2 )
		);
	}

	/**
	 * Verify that finishing a run stores the finish time and that repeating it is harmless.
	 *
	 * @test
	 */
	public function it_should_finish_a_run(): void {
		$this->set_admin_user();

		$data = $this->generate( [ 'quantity' => 2 ] );

		$response = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] );

		$this->assert_success_response( $response );

		$run = $response->get_data()['data'];

		$this->assertSame( $data['run_id'], $run['run_id'] );
		$this->assertSame( 'posts', $run['module'] );
		$this->assertNotEmpty( $run['finished'] );

		$again = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] );

		$this->assert_success_response( $again );
		$this->assertSame( $run['finished'], $again->get_data()['data']['finished'] );
	}

	/**
	 * Verify that finishing a run the index does not know returns a 404.
	 *
	 * @test
	 */
	public function it_should_return_a_404_when_finishing_an_unknown_run(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => UUID::v7() ] );

		$this->assert_error_response( $response, 'fakerpress_run_not_found', 404 );
	}

	/**
	 * Verify that the finish route validates the run ID like the generate route does.
	 *
	 * @test
	 */
	public function it_should_reject_a_malformed_run_id_when_finishing(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => 'not-a-uuid' ] );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
	}

	/**
	 * Verify that finishing a run requires a logged-in user.
	 *
	 * @test
	 */
	public function it_should_reject_a_logged_out_finish(): void {
		wp_set_current_user( 0 );

		$response = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => UUID::v7() ] );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'rest_not_logged_in', $response->get_data()['code'] );
	}

	/**
	 * Verify that a user without the access capability cannot finish a run.
	 *
	 * @test
	 */
	public function it_should_reject_a_finish_from_a_user_who_cannot_generate(): void {
		$this->set_admin_user();

		$data = $this->generate( [ 'quantity' => 1 ] );

		$this->set_user_with_role( 'subscriber' );

		$response = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'rest_forbidden', $response->get_data()['code'] );
	}

	/**
	 * Verify that a site that lets uploaders generate lets them finish their own attachment run.
	 *
	 * @test
	 */
	public function it_should_let_a_lowered_access_capability_finish_its_own_run(): void {
		add_role( 'fakerpress_uploader', 'FakerPress Uploader', [ 'read' => true, 'upload_files' => true ] );
		$user_id = static::factory()->user->create( [ 'role' => 'fakerpress_uploader' ] );
		wp_set_current_user( $user_id );

		// The site lets uploaders generate.
		$access = static fn() => 'upload_files';
		add_filter( 'fakerpress.rest.access_capability', $access );

		$data     = $this->generate( [ 'quantity' => 1 ], '/fakerpress/v1/attachments/generate' );
		$response = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] );

		remove_filter( 'fakerpress.rest.access_capability', $access );
		remove_role( 'fakerpress_uploader' );

		$this->assert_success_response( $response );
	}

	/**
	 * Verify that finishing a run asks for the access capability the generate endpoints ask for.
	 *
	 * @test
	 */
	public function it_should_require_the_access_capability_to_finish_a_run(): void {
		$this->set_admin_user();
		$data = $this->generate( [ 'quantity' => 1 ] );

		// Editors can publish posts but, by default, cannot generate.
		$this->set_user_with_role( 'editor' );

		$response = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Verify that a user cannot finish a run another user started.
	 *
	 * @test
	 */
	public function it_should_not_finish_another_users_run(): void {
		$this->set_admin_user();
		$data = $this->generate( [ 'quantity' => 1 ] );

		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] );

		$this->assert_error_response( $response, 'fakerpress_run_not_found', 404 );
		$this->assertNull( make( Run_Index::class )->get( $data['run_id'] )->finished );
	}

	/**
	 * Verify that a run ID that is not a string is refused on both routes, without a PHP warning.
	 *
	 * @test
	 */
	public function it_should_reject_a_run_id_that_is_not_a_string(): void {
		$this->set_admin_user();

		$array = [ UUID::v7() ];

		$generate = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'quantity' => 1,
				'run_id'   => $array,
			]
		);
		$finish   = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $array ] );

		$this->assertSame( 400, $generate->get_status() );
		$this->assertSame( 400, $finish->get_status() );
	}

	/**
	 * Verify that another user's run and a missing one get the same answer, whatever the module.
	 *
	 * @test
	 */
	public function it_should_answer_the_same_for_another_users_run_and_a_missing_one(): void {
		$this->set_admin_user();
		$data = $this->generate( [ 'quantity' => 1 ], '/fakerpress/v1/attachments/generate' );

		// A user who may generate, but not publish posts.
		add_role( 'fakerpress_uploader', 'FakerPress Uploader', [ 'read' => true, 'upload_files' => true ] );
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'fakerpress_uploader' ] ) );
		$access = static fn() => 'upload_files';
		add_filter( 'fakerpress.rest.access_capability', $access );

		$foreign = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => $data['run_id'] ] );
		$missing = $this->dispatch_rest_request( 'POST', $this->finish_route, [ 'run_id' => UUID::v7() ] );

		remove_filter( 'fakerpress.rest.access_capability', $access );
		remove_role( 'fakerpress_uploader' );

		$this->assert_error_response( $foreign, 'fakerpress_run_not_found', 404 );
		$this->assert_error_response( $missing, 'fakerpress_run_not_found', 404 );
	}

	/**
	 * Verify that a batch puts back the run ID the module had before it, for a batch started inside another.
	 *
	 * @test
	 */
	public function it_should_restore_the_previous_run_id_after_a_batch(): void {
		$this->set_admin_user();

		$module = make( Factory::class )->get( 'posts' );
		$outer  = UUID::v7();
		$module->set_run_id( $outer );

		$data = $this->generate( [ 'quantity' => 1 ] );

		$this->assertNotSame( $outer, $data['run_id'] );
		$this->assertSame( $outer, $module->get_run_id() );

		$module->set_run_id( '' );
	}

	/**
	 * Verify that the OpenAPI document lists run_id as the required body of the finish route.
	 *
	 * @test
	 */
	public function it_should_document_the_finish_request_body(): void {
		$schema = make( \FakerPress\REST\Endpoints\Runs::class )->get_openapi_schema()['/runs/finish']['post']['requestBody']['content']['application/json']['schema'];

		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'run_id', $schema['properties'] );
		$this->assertContains( 'run_id', $schema['required'] ?? [] );
	}

	/**
	 * Verify that attachments a batch makes on the side, through the attachment module, get the run ID too.
	 *
	 * @test
	 */
	public function it_should_store_the_run_id_on_attachments_made_on_the_side(): void {
		$this->set_admin_user();

		$made = [];
		$side = static function ( $response ) use ( &$made ) {
			// The same call the attachment meta type and the inline images make.
			$made[] = make( \FakerPress\Module\Attachment::class )->set( 'attachment_url', 'placeholder' )->generate()->save();

			return $response;
		};
		add_filter( 'fakerpress.module.posts.save', $side );

		$data = $this->generate( [ 'quantity' => 1 ] );

		remove_filter( 'fakerpress.module.posts.save', $side );

		$this->assertCount( 1, $made );
		$this->assertIsInt( $made[0] );
		$this->assertSame( $data['run_id'], get_post_meta( $made[0], Abstract_Module::RUN_ID_META_KEY, true ) );
		$this->assertSame( '', make( Factory::class )->get( 'attachments' )->get_run_id() );
	}

	/**
	 * Verify that a save filter returning an item from an earlier run does not move it into this run.
	 *
	 * @test
	 */
	public function it_should_keep_the_run_id_an_item_already_has(): void {
		$this->set_admin_user();

		$earlier = $this->generate( [ 'quantity' => 1 ] );
		$item_id = $earlier['ids'][0];

		$reuse = static fn() => $item_id;
		add_filter( 'fakerpress.module.posts.save', $reuse, 20 );

		$this->generate( [ 'quantity' => 1 ] );

		remove_filter( 'fakerpress.module.posts.save', $reuse, 20 );

		$this->assertSame( [ $earlier['run_id'] ], get_post_meta( $item_id, Abstract_Module::RUN_ID_META_KEY ) );
	}

	/**
	 * Verify that a save filter returning an unrelated post does not stamp it, and the inserted post is stamped.
	 *
	 * @test
	 */
	public function it_should_stamp_the_inserted_item_not_the_one_a_filter_returns(): void {
		$this->set_admin_user();

		$unrelated = static::factory()->post->create();
		$inserted  = [];
		$swap      = static function ( $response ) use ( $unrelated, &$inserted ) {
			$inserted[] = $response;

			return $unrelated;
		};
		add_filter( 'fakerpress.module.posts.save', $swap, 20 );

		$data = $this->generate( [ 'quantity' => 1 ] );

		remove_filter( 'fakerpress.module.posts.save', $swap, 20 );

		$this->assertSame( '', get_post_meta( $unrelated, Abstract_Module::RUN_ID_META_KEY, true ) );
		$this->assertSame( $data['run_id'], get_post_meta( $inserted[0], Abstract_Module::RUN_ID_META_KEY, true ) );
	}

	/**
	 * Verify that a batch the index could not store leaves the run ID out of the response.
	 *
	 * @test
	 */
	public function it_should_leave_the_run_id_out_when_the_index_cannot_store_it(): void {
		$this->set_admin_user();

		// Every write to the index loses its race.
		$lose = static fn( $query ) => str_contains( $query, Run_Index::OPTION ) && ! str_starts_with( $query, 'SELECT' ) ? 'SELECT 1 FROM DUAL WHERE 0' : $query;
		add_filter( 'query', $lose );

		$response = $this->dispatch_rest_request( 'POST', $this->posts_route, [ 'quantity' => 1 ] );

		remove_filter( 'query', $lose );

		$this->assert_success_response( $response );
		$this->assertArrayNotHasKey( 'run_id', $response->get_data()['data'] );
		$this->assertSame( 1, $response->get_data()['data']['generated'] );
	}

	/**
	 * Verify that the container builds the generate endpoints with the shared attachment module.
	 *
	 * @test
	 */
	public function it_should_inject_what_the_batches_need(): void {
		$endpoint = make( \FakerPress\REST\Endpoints\Posts::class );
		$property = new \ReflectionProperty( $endpoint, 'attachment_module' );
		$property->setAccessible( true );

		$this->assertSame( make( \FakerPress\Module\Attachment::class ), $property->getValue( $endpoint ) );
		$this->assertInstanceOf( Run_Index::class, ( new \ReflectionProperty( $endpoint, 'run_index' ) )->getValue( $endpoint ) );
	}

	/**
	 * Verify that a save filter that deletes the inserted post leaves no run ID behind.
	 *
	 * @test
	 */
	public function it_should_leave_no_run_id_on_a_post_a_filter_deletes(): void {
		global $wpdb;

		$this->set_admin_user();

		$deleted = [];
		$delete  = static function ( $response ) use ( &$deleted ) {
			$deleted[] = $response;
			wp_delete_post( $response, true );

			return new \WP_Error( 'deleted', 'Deleted by the test.' );
		};
		add_filter( 'fakerpress.module.posts.save', $delete, 20 );

		$data = $this->generate( [ 'quantity' => 1 ] );

		remove_filter( 'fakerpress.module.posts.save', $delete, 20 );

		$this->assertSame( 1, $data['failed'] );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d", $deleted[0] ) ) );
	}
}
