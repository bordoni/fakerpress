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

use FakerPress\REST\Abstract_Endpoint;
use FakerPress\REST\Traits\Handles_Batching;
use FakerPress\REST\Warnings;
use FakerPress\Module\Factory;
use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Provider\Image\Pixabay;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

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
	 * @since 0.12.0 Leaves out the authors and parents the user cannot use, and says so under `warnings`.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function generate_attachments( $request ) {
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

		$warnings = new Warnings();

		// One list of real IDs, checked here and handed to the module as checked; without one it uses the current user.
		$authors = $this->keep_usable_authors( array_unique( array_filter( array_merge( wp_parse_id_list( $params['author'] ?? '' ), wp_parse_id_list( $params['author_ids'] ?? [] ) ) ) ), [ 'attachment' ], $warnings );

		$params['author'] = implode( ',', $authors );
		unset( $params['author_ids'] );

		$parents = $this->keep_usable_parents( wp_parse_id_list( $params['post_parent'] ?? [] ), $warnings );

		if ( ! $parents && $warnings->get( 'post_parent' ) ) {
			return $this->nothing_left_response( 'fakerpress_no_parent', __( 'Nothing was generated: none of the parents in the request can be used.', 'fakerpress' ), $warnings );
		}

		// A list, which the module picks from for each attachment.
		$params['post_parent'] = $parents;

		// Get the module.
		$module = make( Factory::class )->get( 'attachments' );
		if ( empty( $module ) ) {
			return $this->error_response(
				__( 'Attachments module not found.', 'fakerpress' ),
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
					__( 'Your user needs the "%s" permission to generate attachments.', 'fakerpress' ),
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

		// Generate the attachments.
		$results = $this->run_batched_generation( $module, $batch_info['quantity'], $params, $run_id );
		$errors  = $this->get_batched_errors( $module );

		$end_time = microtime( true );

		// Handle WP Error.
		if ( is_wp_error( $results ) ) {
			return $this->stopped_batch_response( $results, $run_id, $module::get_slug() );
		}

		// Format the response.
		$view            = make( View_Factory::class )->get( 'attachments' );
		$formatted_links = array_map( [ $view, 'format_link' ], $results );

		$run_id = $this->record_run_batch( $run_id, $module::get_slug(), count( $results ) );

		$response_data = $this->build_batched_response_data(
			$results,
			$batch_info,
			$formatted_links,
			$end_time - $start_time,
			'attachment',
			$errors,
			$warnings->get(),
			$run_id
		);

		$message = $this->format_batched_success_message(
			count( $results ),
			'attachment',
			$batch_info,
			$errors,
			$warnings->get()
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
					'enum'        => [ 'placeholder', 'lorempicsum', Pixabay::ID ],
				],
				'pixabay_query'        => [
					'description'       => __( 'Optional search term used when the Pixabay provider is selected.', 'fakerpress' ),
					'type'              => 'string',
					'default'           => '',
					'maxLength'         => 100,
					'sanitize_callback' => 'sanitize_text_field',
				],
				'width'                => [
					'description'          => __( 'Image width range or specific value.', 'fakerpress' ),
					'type'                 => [ 'integer', 'object' ],
					'additionalProperties' => false,
					'properties'           => [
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
					'description'          => __( 'Image height range or specific value.', 'fakerpress' ),
					'type'                 => [ 'integer', 'object' ],
					'additionalProperties' => false,
					'properties'           => [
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
			],
			$this->get_meta_args( __( 'Meta data to assign to generated attachments.', 'fakerpress' ) ),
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
					'description' => 'Indicates if the generation was successful.',
					'examples'    => [ true ],
				],
				'data'    => [
					'$ref' => '#/components/schemas/GenerationResult',
				],
				'message' => [
					'type'        => 'string',
					'description' => 'Success message.',
					'examples'    => [ __( 'Successfully generated 10 attachments.', 'fakerpress' ) ],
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
