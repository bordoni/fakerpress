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

use FakerPress\Contracts\Container;
use FakerPress\Contracts\Service_Provider;
use FakerPress\Registry;

use function FakerPress\singleton;
use function FakerPress\make;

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
	 *
	 * @var string
	 */
	const NAMESPACE = 'fakerpress/v1';

	/**
	 * Array of registered endpoint controllers.
	 *
	 * @since 0.9.0
	 *
	 * @var Abstract_Endpoint[]
	 */
	protected $endpoints = [];

	/**
	 * Registry the endpoint classes are read from.
	 *
	 * @since TBD
	 *
	 * @var Registry
	 */
	protected Registry $registry;

	/**
	 * Constructor.
	 *
	 * @since TBD
	 *
	 * @param Container     $container The FakerPress container.
	 * @param Registry|null $registry  Registry of modules, pages, endpoints and erase targets.
	 */
	public function __construct( Container $container, ?Registry $registry = null ) {
		parent::__construct( $container );

		$this->registry = $registry ?? make( Registry::class );
	}

	/**
	 * Binds and sets up implementations.
	 *
	 * @since 0.9.0
	 */
	public function register() {
		singleton( static::class, $this );

		$this->add_actions();
		
		// Ensure REST routes are registered early enough.
		add_action( 'init', [ $this, 'ensure_rest_routes' ], 5 );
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

		$endpoint_classes = $this->registry->get_endpoints();

		/**
		 * Filter the list of REST endpoint classes to load.
		 *
		 * @since 0.9.0
		 * @since TBD The default list comes from the Registry.
		 *
		 * @param string[] $endpoint_classes Array of endpoint class names.
		 */
		$endpoint_classes = apply_filters( 'fakerpress_rest_endpoint_classes', $endpoint_classes );

		$endpoint_classes = array_filter(
			(array) $endpoint_classes,
			static function ( $endpoint_class ) {
				return is_string( $endpoint_class ) && class_exists( $endpoint_class );
			}
		);

		$endpoints = [];

		foreach ( array_unique( $endpoint_classes ) as $endpoint_class ) {
			if ( ! is_subclass_of( $endpoint_class, Interface_Endpoint::class ) ) {
				continue;
			}

			$endpoints[] = make( $endpoint_class );
		}

		return $endpoints;
	}

	/**
	 * Get the REST namespace.
	 *
	 * @since 0.9.0
	 *
	 * @return string
	 */
	public static function get_namespace() {
		return self::NAMESPACE;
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
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function ensure_rest_routes() {
		// Force re-registration of routes if needed.
		if ( did_action( 'rest_api_init' ) ) {
			$this->register_routes();
		}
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
