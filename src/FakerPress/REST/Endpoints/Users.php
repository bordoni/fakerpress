<?php
/**
 * Users generation endpoint for FakerPress REST API.
 *
 * Handles fake user generation via REST API.
 *
 * @since TBD
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\REST\Abstract_Endpoint;
use FakerPress\REST\Traits\Handles_Batching;
use FakerPress\Module\Factory;
use FakerPress\Admin\View\Factory as View_Factory;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Class Users
 *
 * Endpoint for generating fake users.
 *
 * @since 0.9.0
 */
class Users extends Abstract_Endpoint {
	use Handles_Batching;

	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	protected string $base_route = '/users';

	/**
	 * The permission required to access this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @var ?string
	 */
	protected ?string $permission_required = 'create_users';

	/**
	 * Get the routes configuration for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	protected function get_routes() {
		return [
			'/generate' => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'generate_users' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Generate fake users',
				'description'         => 'Generates fake users with customizable parameters.',
			],
		];
	}

	/**
	 * Generate fake users.
	 *
	 * @since 0.9.0
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function generate_users( $request ) {
		$start_time = microtime( true );

		// Validate the request.
		$validation = $this->validate_request( $request );
		if ( is_wp_error( $validation ) ) {
			return $this->error_response(
				$validation->get_error_message(),
				$validation->get_error_code(),
				400,
				$validation->get_error_data()
			);
		}

		// Sanitize the request data.
		$params = $this->sanitize_request( $request );

		// Translate REST params to module format.
		// The admin form posts `roles` (plural, the same key the module reads); the public
		// REST schema also exposes a singular `role` alias. Accept whichever arrived and
		// sanitize_request() already joined the plural list into the string the User module expects.
		$roles_value = $params['roles'] ?? $params['role'] ?? null;
		if ( null !== $roles_value ) {
			$params['roles'] = implode( ',', array_map( 'sanitize_key', explode( ',', (string) $roles_value ) ) );
			unset( $params['role'] );
		}

		// Get the module.
		$module = make( Factory::class )->get( 'users' );
		if ( empty( $module ) ) {
			return $this->error_response(
				__( 'Users module not found.', 'fakerpress' ),
				'module_not_found',
				404
			);
		}

		// Check module-specific permissions.
		$permission_required = $module::get_permission_required();
		if ( ! current_user_can( $permission_required ) ) {
			return $this->error_response(
				sprintf(
					/* translators: %s: Name of the WordPress capability the current user is missing. */
					__( 'Your user needs the "%s" permission to generate users.', 'fakerpress' ),
					$permission_required
				),
				'insufficient_permissions',
				403
			);
		}

		// Resolve the run ID, minting one for the first batch.
		$run_id = $this->resolve_run_id( $params, $module::get_slug() );
		if ( is_wp_error( $run_id ) ) {
			return $this->error_response(
				$run_id->get_error_message(),
				$run_id->get_error_code(),
				$run_id->get_error_data()['status'] ?? 400
			);
		}

		// Calculate quantity with batching support.
		$batch_info = $this->calculate_batched_quantity( $params, $module );

		// Generate the users.
		$results = $this->run_batched_generation( $module, $batch_info['quantity'], $params, $run_id );
		$errors  = $this->get_batched_errors( $module );

		$end_time = microtime( true );

		// Handle results.
		if ( is_wp_error( $results ) ) {
			return $this->error_response(
				$results->get_error_message(),
				$results->get_error_code(),
				$results->get_error_data()['status'] ?? 400,
				// What the batch saved before it stopped has this run ID.
				[
					'status' => $results->get_error_data()['status'] ?? 400,
					'run_id' => $run_id,
				]
			);
		}

		// Format the response.
		$view            = make( View_Factory::class )->get( 'users' );
		$formatted_links = array_map( [ $view, 'format_link' ], $results );

		$run_id = $this->record_run_batch( $run_id, $module::get_slug(), count( $results ) );

		$response_data = $this->build_batched_response_data(
			$results,
			$batch_info,
			$formatted_links,
			$end_time - $start_time,
			'user',
			$errors,
			[],
			$run_id
		);

		$message = $this->format_batched_success_message(
			count( $results ),
			'user',
			$batch_info,
			$errors
		);

		return $this->success_response( $response_data, $message );
	}


	/**
	 * Get endpoint arguments for validation.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	protected function get_endpoint_args(): array {
		return array_merge(
			[
				'quantity'         => [
					'description'       => __( 'Number of users to generate.', 'fakerpress' ),
					'type'              => 'integer',
					'minimum'           => 1,
					'default'           => null,
					// absint() alone would turn -5 or "5abc" into a valid count; validate the raw value first.
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => function ( $value ) {
						return null === $value ? null : absint( $value );
					},
				],
				'qty'              => [
					'description' => __( 'Quantity range with min/max values.', 'fakerpress' ),
					'type'        => 'object',
					'properties'  => [
						'min' => [
							'type'    => 'integer',
							'minimum' => 1,
						],
						'max' => [
							'type'    => 'integer',
							'minimum' => 1,
						],
					],
				],
				'roles'            => $this->get_list_arg( __( 'User roles to sample from. Accepts an array of slugs or a comma-separated string.', 'fakerpress' ) ),
				'description_size' => $this->get_size_arg( __( 'Number of paragraphs, or of HTML elements when use_html is on, in the description: an exact number, a [ min, max ] pair or a { min, max } range.', 'fakerpress' ) ),
				'html_tags'        => $this->get_list_arg( __( 'HTML tags to use in the description when use_html is on. Accepts an array or a comma-separated string.', 'fakerpress' ) ),
				'role'             => [
					'description' => __( 'Deprecated singular alias for roles — accepts a single role slug.', 'fakerpress' ),
					'type'        => 'string',
				],
			],
			$this->get_meta_args( __( 'Meta data to assign to generated users.', 'fakerpress' ) ),
			$this->get_batching_args(),
			$this->get_locale_args()
		);
	}

	/**
	 * Get the schema for response data.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	public function get_response_schema() {
		return [
			'type'       => 'object',
			'properties' => [
				'success' => [
					'type'        => 'boolean',
					'description' => __( 'Indicates if the generation was successful.', 'fakerpress' ),
					'examples'    => [ true ],
				],
				'data'    => [
					'$ref' => '#/components/schemas/GenerationResult',
				],
				'message' => [
					'type'        => 'string',
					'description' => __( 'Success message.', 'fakerpress' ),
					'examples'    => [ __( 'Successfully generated 10 users.', 'fakerpress' ) ],
				],
			],
			'required'   => [ 'success', 'data' ],
		];
	}

	/**
	 * Get the meta type for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @return string
	 */
	protected function get_meta_type() {
		return 'user';
	}
} 
