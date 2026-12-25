<?php
/**
 * Tests for the Documentation REST endpoint.
 *
 * @since 0.9.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Plugin;
use FakerPress\REST\Controller;
use FakerPress\Tests\Traits\REST_Test_Case;

/**
 * Class DocumentationEndpointTest
 *
 * Tests GET /fakerpress/v1/docs/openapi (administrators only).
 *
 * @since 0.9.0
 */
class DocumentationEndpointTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The route being tested.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	private string $route = '/fakerpress/v1/docs/openapi';

	/**
	 * Set up each test.
	 *
	 * @since 0.9.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * Verify that the OpenAPI route is registered.
	 *
	 * @test
	 */
	public function it_should_register_the_openapi_route(): void {
		$routes = $this->server->get_routes();

		$this->assertArrayHasKey( $this->route, $routes );
	}

	/**
	 * Verify that the specification, which lists the plugin version and what the site registers, is for administrators.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_only_answer_users_who_can_generate(): void {
		$this->assertSame( 200, $this->dispatch_rest_request( 'GET', $this->route )->get_status() );

		wp_set_current_user( 0 );
		$response = $this->dispatch_rest_request( 'GET', $this->route );

		$this->assertSame( 401, $response->get_status() );
		$this->assertArrayNotHasKey( 'info', (array) $response->get_data() );

		foreach ( [ 'subscriber', 'author', 'editor' ] as $role ) {
			wp_set_current_user( static::factory()->user->create( [ 'role' => $role ] ) );

			$this->assertSame( 403, $this->dispatch_rest_request( 'GET', $this->route )->get_status(), $role );
		}
	}

	/**
	 * Verify the response contains valid OpenAPI structure.
	 *
	 * @test
	 */
	public function it_should_return_valid_openapi_structure(): void {
		$response = $this->dispatch_rest_request( 'GET', $this->route );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'openapi', $data );
		$this->assertArrayHasKey( 'info', $data );
		$this->assertArrayHasKey( 'paths', $data );
		$this->assertArrayHasKey( 'components', $data );
	}

	/**
	 * Verify that info.version matches Plugin::VERSION.
	 *
	 * @test
	 */
	public function it_should_include_api_version_in_info(): void {
		$response = $this->dispatch_rest_request( 'GET', $this->route );
		$data     = $response->get_data();

		$this->assertSame( Plugin::VERSION, $data['info']['version'] );
	}

	/**
	 * Verify that all endpoint paths are included in the documentation.
	 *
	 * @test
	 */
	public function it_should_include_all_endpoint_paths(): void {
		$response = $this->dispatch_rest_request( 'GET', $this->route );
		$data     = $response->get_data();

		$expected_paths = [
			'/posts/generate',
			'/users/generate',
			'/terms/generate',
			'/comments/generate',
			'/attachments/generate',
			'/erase',
			'/erase/status',
			'/runs/finish',
			'/runs/items',
			'/runs/undo',
		];

		foreach ( $expected_paths as $path ) {
			$this->assertArrayHasKey( $path, $data['paths'], "Path {$path} should be in the OpenAPI docs." );
		}
	}

	/**
	 * The erase routes document their own request and responses: counts for the status, a batch for the erase.
	 *
	 * @test
	 */
	public function it_should_document_the_erase_routes(): void {
		$paths = $this->dispatch_rest_request( 'GET', $this->route )->get_data()['paths'];

		$status = $paths['/erase/status']['get']['responses'][200]['content']['application/json']['schema'];
		$batch  = $paths['/erase']['post']['responses'][200]['content']['application/json']['schema'];

		$this->assertArrayHasKey( 'counts', $status['properties']['data']['properties'] );
		$this->assertArrayHasKey( 'total', $status['properties']['data']['properties'] );
		$this->assertArrayNotHasKey( 'done', $status['properties']['data']['properties'] );
		$this->assertArrayHasKey( 'done', $batch['properties']['data']['properties'] );
		$this->assertArrayHasKey( 'next', $batch['properties']['data']['properties'] );

		$request = wp_json_encode( $paths['/erase']['post'] );

		foreach ( [ 'force', 'batch_size', 'next_module', 'next_offset' ] as $param ) {
			$this->assertStringContainsString( "\"{$param}\"", $request, "The {$param} parameter is documented." );
		}
	}

	/**
	 * Verify that the response contains tags.
	 *
	 * @test
	 */
	public function it_should_include_tags(): void {
		$response = $this->dispatch_rest_request( 'GET', $this->route );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'tags', $data );
		$this->assertIsArray( $data['tags'] );
		$this->assertNotEmpty( $data['tags'] );
	}
}
