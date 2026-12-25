<?php
/**
 * Tests for the generation batch hooks.
 *
 * @since 0.13.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Module\Post;
use FakerPress\REST\Endpoints\Posts;
use FakerPress\Tests\Traits\REST_Test_Case;
use FakerPress\UUID;
use WP_Error;

/**
 * Class GenerationHooksTest
 *
 * Tests `fakerpress.module.before_generate_batch` and `fakerpress.module.after_generate_batch`
 * through the REST endpoints and directly through the batching trait.
 *
 * @since 0.13.0
 */
class GenerationHooksTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The route being tested.
	 *
	 * @since 0.13.0
	 *
	 * @var string
	 */
	private string $route = '/fakerpress/v1/posts/generate';

	/**
	 * Arguments received by the before hook, one entry per call.
	 *
	 * @since 0.13.0
	 *
	 * @var array[]
	 */
	private array $before_calls = [];

	/**
	 * Arguments received by the after hook, one entry per call.
	 *
	 * @since 0.13.0
	 *
	 * @var array[]
	 */
	private array $after_calls = [];

	/**
	 * Set up each test.
	 *
	 * @since 0.13.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		$this->before_calls = [];
		$this->after_calls  = [];

		add_action( 'fakerpress.module.before_generate_batch', [ $this, 'record_before' ], 10, 3 );
		add_action( 'fakerpress.module.after_generate_batch', [ $this, 'record_after' ], 10, 4 );
	}

	/**
	 * Remove the listeners after each test.
	 *
	 * @since 0.13.0
	 */
	public function tear_down(): void {
		remove_action( 'fakerpress.module.before_generate_batch', [ $this, 'record_before' ], 10 );
		remove_action( 'fakerpress.module.after_generate_batch', [ $this, 'record_after' ], 10 );

		parent::tear_down();
	}

	/**
	 * Stores the arguments the before hook received.
	 *
	 * @since 0.13.0
	 *
	 * @param mixed  $module Module handling the batch.
	 * @param string $run_id Run identifier.
	 * @param array  $params Request parameters.
	 */
	public function record_before( $module, $run_id, $params ): void {
		$this->before_calls[] = [
			'module' => $module,
			'run_id' => $run_id,
			'params' => $params,
		];
	}

	/**
	 * Stores the arguments the after hook received.
	 *
	 * @since 0.13.0
	 *
	 * @param mixed  $module Module that generated the batch.
	 * @param string $run_id Run identifier.
	 * @param array  $items  Generated item IDs.
	 * @param array  $params Request parameters.
	 */
	public function record_after( $module, $run_id, $items, $params ): void {
		$this->after_calls[] = [
			'module' => $module,
			'run_id' => $run_id,
			'items'  => $items,
			'params' => $params,
		];
	}

	/**
	 * Both hooks must run once per batch, with the module, the run ID of the response and the request parameters.
	 *
	 * @test
	 */
	public function it_should_fire_both_hooks_with_the_run_id_of_the_response(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 2 ] );

		$this->assert_success_response( $response );

		$data   = $response->get_data();
		$run_id = $data['data']['run_id'];

		$this->assertTrue( UUID::is_v7( $run_id ) );

		$this->assertCount( 1, $this->before_calls );
		$this->assertInstanceOf( Post::class, $this->before_calls[0]['module'] );
		$this->assertSame( $run_id, $this->before_calls[0]['run_id'] );
		$this->assertSame( 2, $this->before_calls[0]['params']['quantity'] );

		$this->assertCount( 1, $this->after_calls );
		$this->assertInstanceOf( Post::class, $this->after_calls[0]['module'] );
		$this->assertSame( $run_id, $this->after_calls[0]['run_id'] );
		$this->assertSame( $data['data']['ids'], $this->after_calls[0]['items'] );
		$this->assertSame( 2, $this->after_calls[0]['params']['quantity'] );
	}

	/**
	 * Every batch of one run must give the hooks the same run ID.
	 *
	 * @test
	 */
	public function it_should_share_the_run_id_across_batches(): void {
		$this->set_admin_user();

		$first  = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 16 ] );
		$run_id = $first->get_data()['data']['run_id'];
		$second = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'offset' => 15,
				'total'  => 16,
				'run_id' => $run_id,
			]
		);

		$this->assert_success_response( $second );

		$this->assertSame( [ $run_id, $run_id ], array_column( $this->before_calls, 'run_id' ) );
		$this->assertSame( [ $run_id, $run_id ], array_column( $this->after_calls, 'run_id' ) );
	}

	/**
	 * Every generation endpoint must fire the batch hooks, not only posts.
	 *
	 * @test
	 */
	public function it_should_fire_the_hooks_for_the_other_generation_endpoints(): void {
		$this->set_admin_user();

		foreach ( [ 'users', 'terms', 'comments' ] as $slug ) {
			$this->before_calls = [];
			$this->after_calls  = [];

			$response = $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$slug}/generate", [ 'quantity' => 1 ] );

			$this->assert_success_response( $response );
			$this->assertCount( 1, $this->before_calls, sprintf( 'The before hook should fire for the %s endpoint.', $slug ) );
			$this->assertSame( $slug, $this->before_calls[0]['module']::get_slug() );
			$this->assertSame( $response->get_data()['data']['run_id'], $this->before_calls[0]['run_id'] );
			$this->assertCount( 1, $this->after_calls, sprintf( 'The after hook should fire for the %s endpoint.', $slug ) );
		}
	}

	/**
	 * A module error must fire the before hook and skip the after hook.
	 *
	 * @test
	 */
	public function it_should_skip_the_after_hook_when_generation_returns_an_error(): void {
		$endpoint = new class() extends Posts {
			/**
			 * Runs one batch without a request.
			 *
			 * @param Post $module The module to run.
			 *
			 * @return array|WP_Error
			 */
			public function run_empty_batch( Post $module ): array|WP_Error {
				return $this->run_batched_generation( $module, 0, [], 'test-run-error' );
			}
		};

		$result = $endpoint->run_empty_batch( new Post() );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertCount( 1, $this->before_calls );
		$this->assertSame( 'test-run-error', $this->before_calls[0]['run_id'] );
		$this->assertCount( 0, $this->after_calls );
	}
}
