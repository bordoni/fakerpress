<?php
/**
 * Tests for the REST Controller service provider.
 *
 * @since 0.9.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Contracts\Container;
use FakerPress\REST\Controller;
use FakerPress\REST\Abstract_Endpoint;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\make;

/**
 * Class ControllerTest
 *
 * @since 0.9.0
 */
class ControllerTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * Set up each test.
	 *
	 * @since 0.9.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
	}

	/**
	 * Verify that the Controller is registered as a singleton in the container.
	 *
	 * @test
	 */
	public function it_should_be_registered_as_singleton(): void {
		$instance_a = make( Controller::class );
		$instance_b = make( Controller::class );

		$this->assertSame( $instance_a, $instance_b );
	}

	/**
	 * Verify that the namespace constant is correct.
	 *
	 * @test
	 */
	public function it_should_return_correct_namespace(): void {
		$this->assertSame( 'fakerpress/v1', Controller::get_namespace() );
		$this->assertSame( 'fakerpress/v1', Controller::REST_NAMESPACE );
	}

	/**
	 * PHP 8.6 deprecates a class constant named `namespace`, in any case.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_not_declare_a_constant_named_namespace(): void {
		$names = array_map( 'strtolower', array_keys( ( new \ReflectionClass( Controller::class ) )->getConstants() ) );

		$this->assertNotContains( 'namespace', $names );
	}

	/**
	 * Every FakerPress route registers under the namespace `get_namespace()` returns.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_register_routes_under_the_namespace(): void {
		$this->assertContains( Controller::get_namespace(), $this->server->get_namespaces() );

		$routes = array_filter(
			array_keys( $this->server->get_routes( Controller::get_namespace() ) ),
			static function ( $route ) {
				return $route !== '/fakerpress/v1';
			}
		);

		$this->assertNotEmpty( $routes );

		foreach ( $routes as $route ) {
			$this->assertStringStartsWith( '/fakerpress/v1/', $route );
		}
	}

	/**
	 * Verify that all 11 default endpoints are loaded.
	 *
	 * @test
	 */
	public function it_should_load_all_default_endpoints(): void {
		$controller = make( Controller::class );
		$endpoints  = $controller->get_endpoints();

		$this->assertCount( 11, $endpoints );

		foreach ( $endpoints as $endpoint ) {
			$this->assertInstanceOf( Abstract_Endpoint::class, $endpoint );
		}
	}

	/**
	 * Verify that routes for all endpoints are registered on rest_api_init.
	 *
	 * @test
	 */
	public function it_should_register_routes_on_rest_api_init(): void {
		$routes = $this->server->get_routes();

		$expected_routes = [
			'/fakerpress/v1/docs/openapi',
			'/fakerpress/v1/posts/generate',
			'/fakerpress/v1/users/generate',
			'/fakerpress/v1/terms/generate',
			'/fakerpress/v1/comments/generate',
			'/fakerpress/v1/attachments/generate',
			'/fakerpress/v1/erase',
			'/fakerpress/v1/erase/status',
			'/fakerpress/v1/runs/finish',
			'/fakerpress/v1/runs/items',
			'/fakerpress/v1/runs/undo',

			'/fakerpress/v1/presets/(?P<module>[a-z_]+)',
			'/fakerpress/v1/presets/(?P<module>[a-z_]+)/(?P<id>[A-Za-z0-9\-]+)',
		];

		foreach ( $expected_routes as $route ) {
			$this->assertArrayHasKey( $route, $routes, "Route {$route} should be registered." );
		}
	}

	/**
	 * Verify that OpenAPI documentation structure is correct.
	 *
	 * @test
	 */
	public function it_should_generate_openapi_documentation(): void {
		$controller    = make( Controller::class );
		$documentation = $controller->get_openapi_documentation();

		$this->assertArrayHasKey( 'openapi', $documentation );
		$this->assertSame( '3.1.0', $documentation['openapi'], 'Array-valued types need OpenAPI 3.1.' );
		$this->assertStringNotContainsString( '"example":', wp_json_encode( $documentation ), 'OpenAPI 3.1 schemas use examples.' );
		$this->assertArrayHasKey( 'info', $documentation );
		$this->assertArrayHasKey( 'paths', $documentation );
	}

	/**
	 * Verify that the fakerpress_rest_endpoint_classes filter works.
	 *
	 * @test
	 */
	public function it_should_allow_filtering_endpoint_classes(): void {
		// Force a fresh Controller instance for this test.
		$controller = new Controller( Container::init() );

		add_filter(
			'fakerpress_rest_endpoint_classes',
			static function () {
				return [];
			}
		);

		$endpoints = $controller->get_endpoints();

		$this->assertCount( 0, $endpoints );

		// Clean up the filter.
		remove_all_filters( 'fakerpress_rest_endpoint_classes' );
	}

	/**
	 * Routes register once: nothing runs them a second time after rest_api_init.
	 *
	 * @test
	 */
	public function it_should_register_each_route_once(): void {
		$controller = make( Controller::class );
		$before     = count( $this->server->get_routes()['/fakerpress/v1/posts/generate'] );

		$this->assertFalse( has_action( 'init', [ $controller, 'ensure_rest_routes' ] ) );

		$this->setExpectedDeprecated( Controller::class . '::ensure_rest_routes' );
		$controller->ensure_rest_routes();

		$this->assertCount( $before, $this->server->get_routes()['/fakerpress/v1/posts/generate'] );
	}
}
