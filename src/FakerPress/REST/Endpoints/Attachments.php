<?php
/**
 * Attachments generation endpoint for FakerPress REST API.
 *
 * Handles fake attachment generation via REST API.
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
 * Class Attachments
 *
 * Endpoint for generating fake attachments.
 *
 * @since 0.9.0
 */
class Attachments extends Abstract_Endpoint {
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
	protected string $base_route = '/attachments';

	/**
	 * The permission required to access this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	protected ?string $permission_required = 'upload_files';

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
				'callback'            => [ $this, 'generate_attachments' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Generate fake attachments',
				'description'         => 'Generates fake attachments with customizable parameters including image sizes, providers, and metadata.',
			],
		];
	}

	/**
	 * Generate fake attachments.
	 *
	 * @since 0.9.0
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function generate_attachments( $request ) {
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

		// Check module-specific permissions.
		$permission_error = $this->get_generation_permission_error( 'attachment' );
		if ( null !== $permission_error ) {
			return $this->error_response(
				$permission_error->get_error_message(),
				$permission_error->get_error_code(),
				$permission_error->get_error_data()['status'] ?? 400
			);
		}

		// Generate the attachments.
		$result = $this->run_generation( 'attachment', $params );
		if ( is_wp_error( $result ) ) {
			return $this->error_response(
				$result->get_error_message(),
				$result->get_error_code(),
				$result->get_error_data()['status'] ?? 400
			);
		}

		return $this->success_response(
			$this->build_batched_response_data( $result, 'attachment' ),
			$this->format_batched_success_message( $result, 'attachment' )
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
				'quantity'             => [
					'description'       => __( 'Number of attachments to generate.', 'fakerpress' ),
					'type'              => 'integer',
					'minimum'           => 1,
					'default'           => null,
					// absint() alone would turn -5 or "5abc" into a valid count; validate the raw value first.
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => function ( $value ) {
						return null === $value ? null : absint( $value );
					},
				],
				'qty'                  => [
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
				'provider'             => [
					'description' => __( 'Image provider to use for generating images.', 'fakerpress' ),
					'type'        => 'string',
					'default'     => 'placeholder',
					'enum'        => [ 'placeholder', 'lorempicsum' ],
				],
				'width'                => [
					'description' => __( 'Image width range or specific value.', 'fakerpress' ),
					'type'        => [ 'integer', 'object' ],
					'properties'  => [
						'min' => [
							'type'    => 'integer',
							'minimum' => 50,
						],
						'max' => [
							'type'    => 'integer',
							'minimum' => 50,
						],
					],
				],
				'height'               => [
					'description' => __( 'Image height range or specific value.', 'fakerpress' ),
					'type'        => [ 'integer', 'object' ],
					'properties'  => [
						'min' => [
							'type'    => 'integer',
							'minimum' => 50,
						],
						'max' => [
							'type'    => 'integer',
							'minimum' => 50,
						],
					],
				],
				'aspect_ratio'         => [
					'description' => __( 'Aspect ratio for generated images (width/height).', 'fakerpress' ),
					'type'        => 'number',
					'minimum'     => 0.1,
					'maximum'     => 10,
					'default'     => 1.5,
				],
				'file_types'           => [
					'description' => __( 'Array of file types to generate (jpg, png, gif, webp).', 'fakerpress' ),
					'type'        => 'array',
					'items'       => [
						'type' => 'string',
						'enum' => [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ],
					],
					'default'     => [ 'jpg' ],
				],
				'post_parent'          => [
					'description' => __( 'Parent post ID or array of IDs to attach images to.', 'fakerpress' ),
					'type'        => [ 'integer', 'array' ],
					'items'       => [
						'type' => 'integer',
					],
					'default'     => 0,
				],
				'author'               => $this->get_list_arg( __( 'Author user IDs to sample from. Accepts an array of IDs or a comma-separated string.', 'fakerpress' ), 'integer' ),
				'author_ids'           => [
					'description' => __( 'Array of author IDs to assign to attachments.', 'fakerpress' ),
					'type'        => 'array',
					'items'       => [
						'type' => 'integer',
					],
				],
				'generate_alt_text'    => [
					'description' => __( 'Whether to generate random alt text for images.', 'fakerpress' ),
					'type'        => 'boolean',
					'default'     => true,
				],
				'generate_caption'     => [
					'description' => __( 'Whether to generate random captions for images.', 'fakerpress' ),
					'type'        => 'boolean',
					'default'     => true,
				],
				'generate_description' => [
					'description' => __( 'Whether to generate random descriptions for images.', 'fakerpress' ),
					'type'        => 'boolean',
					'default'     => true,
				],
				'date_range'           => [
					'description' => __( 'Date range for attachment creation dates.', 'fakerpress' ),
					'type'        => 'object',
					'properties'  => [
						'min' => [
							'type'   => 'string',
							'format' => 'date',
						],
						'max' => [
							'type'   => 'string',
							'format' => 'date',
						],
					],
				],
				'meta'                 => [
					'description' => __( 'Meta data to assign to generated attachments.', 'fakerpress' ),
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
					'description' => 'Indicates if the generation was successful.',
					'example'     => true,
				],
				'data'    => [
					'$ref' => '#/components/schemas/GenerationResult',
				],
				'message' => [
					'type'        => 'string',
					'description' => 'Success message.',
					'example'     => __( 'Successfully generated 10 attachments.', 'fakerpress' ),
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
		return 'post';
	}
}
