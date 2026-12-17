<?php
/**
 * Tests for the seed argument shared by the generation endpoints.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Module\Factory;
use FakerPress\Module\Meta;
use FakerPress\Run_Index;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\make;

/**
 * Class SeedParamTest
 *
 * Tests that every generate endpoint takes an optional seed, records it on the run and turns
 * away a later batch whose seed does not match the run.
 *
 * @since 0.12.2
 */
class SeedParamTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The posts generation route.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	private string $posts_route = '/fakerpress/v1/posts/generate';

	/**
	 * Set up each test.
	 *
	 * @since 0.12.2
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->set_admin_user();

		delete_option( Run_Index::OPTION );
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.12.2
	 */
	public function tear_down(): void {
		// A failed assertion must not leave a seed or run ID on the singleton modules for the next test.
		foreach ( [ 'posts', 'users', 'terms', 'comments', 'attachments' ] as $slug ) {
			make( Factory::class )->get( $slug )->set_seed( null )->set_run_id( '' );
		}
		make( Meta::class )->set_seed( null )->set_run_id( '' );

		delete_option( Run_Index::OPTION );

		parent::tear_down();
	}

	/**
	 * Verify every generation endpoint advertises the seed argument.
	 *
	 * @test
	 */
	public function it_should_expose_the_seed_arg_on_every_generate_endpoint(): void {
		$routes = [
			'/fakerpress/v1/posts/generate',
			'/fakerpress/v1/users/generate',
			'/fakerpress/v1/terms/generate',
			'/fakerpress/v1/comments/generate',
			'/fakerpress/v1/attachments/generate',
		];

		$registered = rest_get_server()->get_routes();

		foreach ( $routes as $route ) {
			$this->assertArrayHasKey( $route, $registered, $route . ' should be registered.' );

			$args = $registered[ $route ][0]['args'];

			$this->assertArrayHasKey( 'seed', $args, $route . ' should expose the seed arg.' );
			$this->assertSame( 'integer', $args['seed']['type'] );
			$this->assertSame( 0, $args['seed']['minimum'] );
			$this->assertNull( $args['seed']['default'] );
			$this->assertStringContainsString( 'Picsum', $args['seed']['description'] );
		}
	}

	/**
	 * Verify that a negative seed is rejected before generation runs.
	 *
	 * @test
	 */
	public function it_should_reject_a_negative_seed(): void {
		$response = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'quantity' => 1,
				'seed'     => -1,
			]
		);

		$this->assert_error_response( $response, 'rest_invalid_param', 400 );
		$this->assertArrayHasKey( 'seed', $response->get_data()['data']['params'] );
	}

	/**
	 * Verify that a seed that is not an integer is rejected.
	 *
	 * @test
	 */
	public function it_should_reject_a_seed_that_is_not_an_integer(): void {
		foreach ( [ 'abc', [ 42 ], true ] as $seed ) {
			$response = $this->dispatch_rest_request(
				'POST',
				$this->posts_route,
				[
					'quantity' => 1,
					'seed'     => $seed,
				]
			);

			$this->assertSame( 400, $response->get_status(), wp_json_encode( $seed ) );
		}
	}

	/**
	 * Verify that seed 0 is a valid seed, repeats the content and is recorded on the run.
	 *
	 * @test
	 */
	public function it_should_accept_zero_as_a_seed(): void {
		$params = [
			'quantity' => 2,
			'seed'     => 0,
		];

		$first = $this->generate( $params );

		$this->assertArrayHasKey( 'seed', $first );
		$this->assertSame( 0, $first['seed'] );
		$this->assertSame( 0, make( Run_Index::class )->get( $first['run_id'] )->seed );

		$second = $this->generate( $params );

		$this->assertSame( 0, $second['seed'] );
		$this->assertSame(
			array_map( static fn( int $id ) => get_post_field( 'post_title', $id, 'raw' ), $first['ids'] ),
			array_map( static fn( int $id ) => get_post_field( 'post_title', $id, 'raw' ), $second['ids'] )
		);
	}

	/**
	 * Verify that the seed and the run ID come back on every batch of a seeded run.
	 *
	 * @test
	 */
	public function it_should_return_the_seed_and_record_it_on_the_run(): void {
		$first = $this->generate(
			[
				'quantity' => 20,
				'seed'     => 42,
			]
		);

		$this->assertSame( 42, $first['seed'] );
		$this->assertSame( 42, make( Run_Index::class )->get( $first['run_id'] )->seed );

		$second = $this->generate(
			[
				'offset' => 15,
				'total'  => 20,
				'run_id' => $first['run_id'],
				'seed'   => 42,
			]
		);

		$this->assertSame( 42, $second['seed'] );
		$this->assertSame( $first['run_id'], $second['run_id'] );
		$this->assertSame( 42, make( Run_Index::class )->get( $first['run_id'] )->seed );
	}

	/**
	 * Verify that an unseeded run leaves the seed out of the response and stores no seed.
	 *
	 * @test
	 */
	public function it_should_leave_the_seed_out_of_an_unseeded_run(): void {
		$data = $this->generate( [ 'quantity' => 1 ] );

		$this->assertArrayNotHasKey( 'seed', $data );
		$this->assertNull( make( Run_Index::class )->get( $data['run_id'] )->seed );
	}

	/**
	 * Verify that a later batch with a different or missing seed is refused.
	 *
	 * @test
	 */
	public function it_should_reject_a_later_batch_with_a_different_or_missing_seed(): void {
		$first = $this->generate(
			[
				'quantity' => 20,
				'seed'     => 42,
			]
		);

		$different = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'offset' => 15,
				'total'  => 20,
				'run_id' => $first['run_id'],
				'seed'   => 43,
			]
		);

		$this->assert_error_response( $different, 'fakerpress_run_seed_mismatch', 400 );

		$missing = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'offset' => 15,
				'total'  => 20,
				'run_id' => $first['run_id'],
			]
		);

		$this->assert_error_response( $missing, 'fakerpress_run_seed_mismatch', 400 );

		// The refused batches did not count toward the run.
		$run = make( Run_Index::class )->get( $first['run_id'] );

		$this->assertSame( 15, $run->items );
		$this->assertSame( 1, $run->batches );
		$this->assertSame( 42, $run->seed );
	}

	/**
	 * Verify that a later batch cannot seed a run that started without a seed.
	 *
	 * @test
	 */
	public function it_should_reject_a_seed_on_a_later_batch_of_an_unseeded_run(): void {
		$first = $this->generate( [ 'quantity' => 20 ] );

		$this->assertArrayNotHasKey( 'seed', $first );

		$response = $this->dispatch_rest_request(
			'POST',
			$this->posts_route,
			[
				'offset' => 15,
				'total'  => 20,
				'run_id' => $first['run_id'],
				'seed'   => 5,
			]
		);

		$this->assert_error_response( $response, 'fakerpress_run_seed_mismatch', 400 );
		$this->assertNull( make( Run_Index::class )->get( $first['run_id'] )->seed );
	}

	/**
	 * Verify that the seed is restored on the modules after a batch.
	 *
	 * @test
	 */
	public function it_should_restore_the_module_seed_after_a_batch(): void {
		$module = make( Factory::class )->get( 'posts' );

		$this->assertNull( $module->get_seed() );

		$this->generate(
			[
				'quantity' => 1,
				'seed'     => 42,
			]
		);

		$this->assertNull( $module->get_seed() );
		$this->assertNull( make( Factory::class )->get( 'attachments' )->get_seed() );
		$this->assertNull( make( Meta::class )->get_seed() );

		$module->set_seed( 5 );
		$this->generate(
			[
				'quantity' => 1,
				'seed'     => 42,
			]
		);

		$this->assertSame( 5, $module->get_seed() );
	}

	/**
	 * Verify that the endpoints document the seed argument in their request schema.
	 *
	 * @test
	 */
	public function it_should_describe_the_seed_in_the_request_schema(): void {
		$endpoint   = make( \FakerPress\REST\Endpoints\Posts::class );
		$properties = $endpoint->get_request_schema()['properties'];

		$this->assertArrayHasKey( 'seed', $properties );
		$this->assertSame( 'integer', $properties['seed']['type'] );
		$this->assertSame( 0, $properties['seed']['minimum'] );

		$schemas = \FakerPress\REST\OpenAPI::get_common_schemas();

		$this->assertArrayHasKey( 'seed', $schemas['GenerationResult']['properties'] );

		$seed_param = \FakerPress\REST\OpenAPI::get_parameter_schema( 'seed' );

		$this->assertSame( 'integer', $seed_param['type'] );
		$this->assertSame( 0, $seed_param['minimum'] );
	}

	/**
	 * Posts one generation request and returns its batch data.
	 *
	 * @since 0.12.2
	 *
	 * @param array $params Request parameters.
	 *
	 * @return array
	 */
	private function generate( array $params ): array {
		$response = $this->dispatch_rest_request( 'POST', $this->posts_route, $params );

		$this->assert_success_response( $response );

		return $response->get_data()['data'];
	}
}
