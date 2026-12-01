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

use FakerPress\Generation\Generation_Service;
use FakerPress\REST\Abstract_Endpoint;
use FakerPress\REST\Traits\Handles_Batching;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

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
	 * Builds the endpoint.
	 *
	 * @since 0.11.2
	 *
	 * @param Generation_Service $generation_service The service that runs the generation.
	 */
	public function __construct( Generation_Service $generation_service ) {
		$this->generation_service = $generation_service;
	}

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

		// Check module-specific permissions.
		$permission_error = $this->get_generation_permission_error( 'comment' );
		if ( null !== $permission_error ) {
			return $this->error_response(
				$permission_error->get_error_message(),
				$permission_error->get_error_code(),
				$permission_error->get_error_data()['status'] ?? 400
			);
		}

		// Generate the comments.
		$result = $this->run_generation( 'comment', $params );
		if ( is_wp_error( $result ) ) {
			return $this->error_response(
				$result->get_error_message(),
				$result->get_error_code(),
				$result->get_error_data()['status'] ?? 400
			);
		}

		return $this->success_response(
			$this->build_batched_response_data( $result, 'comment' ),
			$this->format_batched_success_message( $result, 'comment' )
		);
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
			$this->get_batching_args()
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
					'example'     => true,
				],
				'data'    => [
					'$ref' => '#/components/schemas/GenerationResult',
				],
				'message' => [
					'type'        => 'string',
					'description' => __( 'Success message.', 'fakerpress' ),
					'example'     => __( 'Successfully generated 10 comments.', 'fakerpress' ),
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
