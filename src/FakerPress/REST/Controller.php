<?php
/**
 * REST API Controller for FakerPress.
 *
 * Handles the registration and management of REST endpoints for FakerPress modules.
 *
 * @since TBD
 * @package FakerPress
 */

namespace FakerPress\REST;

use FakerPress\Contracts\Service_Provider;

use function FakerPress\singleton;
use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Class Controller
 *
 * Main REST API controller that manages endpoint registration and routing.
 *
 * @since 0.9.0
 */
class Controller extends Service_Provider {

	/**
	 * The namespace for all FakerPress REST endpoints.
	 *
	 * @since 0.9.0
	 * @since 0.12.0 Renamed from `NAMESPACE`, which PHP 8.6 deprecates as a constant name.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'fakerpress/v1';

	/**
	 * Array of registered endpoint controllers.
	 *
	 * @since 0.9.0
	 *
	 * @var Abstract_Endpoint[]
	 */
	protected $endpoints = [];

	/**
	 * Binds and sets up implementations.
	 *
	 * @since 0.9.0
	 */
	public function register() {
		singleton( static::class, $this );

		$this->add_actions();
	}

	/**
	 * Adds the actions required by the REST API.
	 *
	 * @since 0.9.0
	 */
	protected function add_actions() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register all REST API routes.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function register_routes() {
		foreach ( $this->get_endpoints() as $endpoint ) {
			$endpoint->register_routes();
		}
	}

	/**
	 * Get all registered endpoints.
	 *
	 * @since 0.9.0
	 *
	 * @return Abstract_Endpoint[]
	 */
	public function get_endpoints() {
		if ( empty( $this->endpoints ) ) {
			$this->endpoints = $this->load_endpoints();
		}

		return $this->endpoints;
	}

	/**
	 * Load and instantiate all endpoint classes.
	 *
	 * @since 0.9.0
	 *
	 * @return Abstract_Endpoint[]
	 */
	protected function load_endpoints() {

		/**
		 * Filter the list of REST endpoint classes to load.
		 *
		 * @since 0.9.0
		 *
		 * @param array $endpoint_classes Array of endpoint class names.
		 */
		$endpoint_classes = apply_filters(
			'fakerpress_rest_endpoint_classes',
			[
				Endpoints\Documentation::class,
				Endpoints\Posts::class,
				Endpoints\Users::class,
				Endpoints\Terms::class,
				Endpoints\Comments::class,
				Endpoints\Attachments::class,
				Endpoints\Erase::class,
				Endpoints\Runs::class,
				Endpoints\Run_Items::class,
				Endpoints\Run_Undo::class,
				Endpoints\Presets::class,
			// Add more endpoint classes here, e.g. FakerPress\REST\Endpoints\Meta.
			] 
		);

		$endpoints = array_map(
			static function ( $endpoint_class ) {
				return class_exists( $endpoint_class ) ? make( $endpoint_class ) : null;
			},
			$endpoint_classes
		);

		// Filter out null values (classes that don't exist).
		return array_filter( $endpoints );
	}

	/**
	 * Get the REST namespace.
	 *
	 * @since 0.9.0
	 *
	 * @return string
	 */
	public static function get_namespace() {
		return self::REST_NAMESPACE;
	}

	/**
	 * Check if the current user has permission to access FakerPress endpoints.
	 *
	 * @since 0.9.0
	 *
	 * @param string $permission The required permission capability.
	 *
	 * @return bool
	 */
	public static function check_permission( $permission = 'manage_options' ) {
		return current_user_can( $permission );
	}

	/**
	 * Ensure REST routes are properly registered.
	 *
	 * Routes register once on `rest_api_init`; running them again here registered them twice.
	 *
	 * @since 0.9.0
	 * @deprecated 0.11.0 Routes register on `rest_api_init` only. To be removed in 0.13.
	 *
	 * @return void
	 */
	public function ensure_rest_routes() {
		_deprecated_function( __METHOD__, '0.11.0' );
	}

	/**
	 * Get OpenAPI documentation for all endpoints.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	public function get_openapi_documentation() {
		$documentation = OpenAPI::get_base_spec();

		foreach ( $this->get_endpoints() as $endpoint ) {
			if ( method_exists( $endpoint, 'get_openapi_schema' ) ) {
				$schema                 = $endpoint->get_openapi_schema();
				$documentation['paths'] = array_merge( $documentation['paths'], $schema );
			}
		}

		return $documentation;
	}
} 
