<?php
/**
 * Comments generation endpoint for FakerPress REST API.
 *
 * Handles fake comment generation via REST API.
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

/**
 * Class Comments
 *
 * Endpoint for generating fake comments.
 *
 * @since 0.9.0
 */
class Comments extends Abstract_Endpoint {
	use Handles_Batching;

	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	protected string $base_route = '/comments';

	/**
	 * The permission required to access this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @var ?string
	 */
	protected ?string $permission_required = 'moderate_comments';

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
				'callback'            => [ $this, 'generate_comments' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Generate fake comments',
				'description'         => 'Generates fake comments with customizable parameters.',
			],
		];
	}

	/**
	 * Generate fake comments.
	 *
	 * @since 0.9.0
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function generate_comments( $request ) {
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

		// Translate REST comment_status to module's comment_approved format.
		if ( isset( $params['comment_status'] ) ) {
			$status_map = [
				'approve' => '1',
				'hold'    => '0',
				'spam'    => 'spam',
				'trash'   => 'trash',
			];

			$params['comment_approved'] = $status_map[ $params['comment_status'] ] ?? '1';
		}

		// Get the module.
		$module = make( Factory::class )->get( 'comments' );
		if ( empty( $module ) ) {
			return $this->error_response(
				__( 'Comments module not found.', 'fakerpress' ),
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
					__( 'Your user needs the "%s" permission to generate comments.', 'fakerpress' ),
					$permission_required
				),
				'insufficient_permissions',
				403
			);
		}

		// Resolve the run ID, minting one for the first batch.
		$run_id = $this->resolve_run_id( $params );
		if ( is_wp_error( $run_id ) ) {
			return $this->error_response(
				$run_id->get_error_message(),
				$run_id->get_error_code(),
				$run_id->get_error_data()['status'] ?? 400
			);
		}

		// Calculate quantity with batching support.
		$batch_info = $this->calculate_batched_quantity( $params, $module );

		// Generate the comments.
		$results = $this->run_batched_generation( $module, $batch_info['quantity'], $params, $run_id );
		$errors  = $this->get_batched_errors( $module );

		$end_time = microtime( true );

		// Handle results.
		if ( is_wp_error( $results ) ) {
			return $this->error_response(
				$results->get_error_message(),
				$results->get_error_code(),
				$results->get_error_data()['status'] ?? 400
			);
		}

		// Format the response.
		$view            = make( View_Factory::class )->get( 'comments' );
		$formatted_links = array_map( [ $view, 'format_link' ], $results );

		$this->record_run_batch( $run_id, $module::get_slug(), count( $results ) );

		$response_data = $this->build_batched_response_data(
			$results,
			$batch_info,
			$formatted_links,
			$end_time - $start_time,
			'comment',
			$errors,
			$run_id
		);

		$message = $this->format_batched_success_message(
			count( $results ),
			'comment',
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
				'quantity'       => [
					'description'       => __( 'Number of comments to generate.', 'fakerpress' ),
					'type'              => 'integer',
					'minimum'           => 1,
					'default'           => null,
					// absint() alone would turn -5 or "5abc" into a valid count; validate the raw value first.
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => function ( $value ) {
						return null === $value ? null : absint( $value );
					},
				],
				'qty'            => [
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
				'post_ids'       => [
					'description' => __( 'Array of post IDs to assign comments to.', 'fakerpress' ),
					'type'        => 'array',
					'items'       => [
						'type' => 'integer',
					],
				],
				'type'           => $this->get_list_arg( __( 'Comment types to sample from. Accepts an array or a comma-separated string.', 'fakerpress' ) ),
				'post_types'     => $this->get_list_arg( __( 'Post types whose posts receive the comments. Accepts an array of slugs or a comma-separated string.', 'fakerpress' ) ),
				'html_tags'      => $this->get_list_arg( __( 'HTML tags to use in the content when use_html is on. Accepts an array or a comma-separated string.', 'fakerpress' ) ),
				'comment_status' => [
					'description' => __( 'Comment status for generated comments.', 'fakerpress' ),
					'type'        => 'string',
					'default'     => 'approve',
					'enum'        => [ 'approve', 'hold', 'spam', 'trash' ],
				],
				'meta'           => [
					'description' => __( 'Meta data to assign to generated comments.', 'fakerpress' ),
					'type'        => 'object',
				],
			],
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
					'examples'    => [ __( 'Successfully generated 10 comments.', 'fakerpress' ) ],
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
		return 'comment';
	}
} 
