<?php
/**
 * Posts generation endpoint for FakerPress REST API.
 *
 * Handles fake post generation via REST API.
 *
 * @since TBD
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\REST\Abstract_Endpoint;
use FakerPress\REST\Traits\Handles_Batching;
use FakerPress\Module\Factory;
use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Utils\AI_Content;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

use function FakerPress\make;
use function FakerPress\is_truthy;

/**
 * Class Posts
 *
 * Endpoint for generating fake posts.
 *
 * @since 0.9.0
 */
class Posts extends Abstract_Endpoint {
	use Handles_Batching;

	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	protected string $base_route = '/posts';

	/**
	 * The permission required to access this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	protected ?string $permission_required = 'publish_posts';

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
				'callback'            => [ $this, 'generate_posts' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Generate fake posts',
				'description'         => 'Generates fake posts with customizable parameters.',
			],
		];
	}

	/**
	 * Generate fake posts.
	 *
	 * @since 0.9.0
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function generate_posts( $request ) {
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
		// The admin form posts `post_types` (plural, the same key the module reads); the public
		// REST schema also exposes a singular `post_type` alias. Accept whichever arrived;
		// sanitize_request() already joined the plural list into the string the Post module expects.
		$post_types_value = $params['post_types'] ?? $params['post_type'] ?? null;
		if ( null !== $post_types_value ) {
			$params['post_types'] = (string) $post_types_value;
			unset( $params['post_type'] );
		}

		if ( isset( $params['author_ids'] ) && is_array( $params['author_ids'] ) ) {
			$params['author'] = implode( ',', $params['author_ids'] );
		}

		// Get the module.
		$module = make( Factory::class )->get( 'posts' );
		if ( empty( $module ) ) {
			return $this->error_response(
				__( 'Posts module not found.', 'fakerpress' ),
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
					__( 'Your user needs the "%s" permission to generate posts.', 'fakerpress' ),
					$permission_required
				),
				'insufficient_permissions',
				403
			);
		}

		// The provider is shared site-wide, so only users who can manage the site may spend it.
		if ( is_truthy( $params['use_ai'] ?? false ) && ! current_user_can( 'manage_options' ) ) {
			return $this->error_response(
				__( 'Your user needs the "manage_options" permission to generate posts with AI.', 'fakerpress' ),
				'ai_insufficient_permissions',
				403
			);
		}

		// Reject AI requests on sites where no provider can serve them, before any quota is spent.
		if ( is_truthy( $params['use_ai'] ?? false ) && ! make( AI_Content::class )->is_available() ) {
			return $this->error_response(
				__( 'AI generation needs WordPress 7.0 or newer with a provider connected in Settings > Connectors.', 'fakerpress' ),
				'fakerpress_ai_unavailable',
				400
			);
		}

		// Calculate quantity with batching support.
		$batch_info = $this->calculate_batched_quantity( $params, $module );

		// Generate the posts.
		$results = $this->run_batched_generation( $module, $batch_info['quantity'], $params );
		$errors  = $this->get_batched_errors( $module );

		$end_time = microtime( true );

		// Handle WP Error.
		if ( is_wp_error( $results ) ) {
			return $this->error_response(
				$results->get_error_message(),
				$results->get_error_code(),
				$results->get_error_data()['status'] ?? 400
			);
		}

		// Format the response.
		$view            = make( View_Factory::class )->get( 'posts' );
		$formatted_links = array_map( [ $view, 'format_link' ], $results );

		$response_data = $this->build_batched_response_data(
			$results,
			$batch_info,
			$formatted_links,
			$end_time - $start_time,
			'post',
			$errors
		);

		$message = $this->format_batched_success_message(
			count( $results ),
			'post',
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
					'description'       => __( 'Number of posts to generate.', 'fakerpress' ),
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
				'post_types'     => $this->get_list_arg( __( 'Post types to sample from. Accepts an array of slugs or a comma-separated string.', 'fakerpress' ) ),
				'post_parent'    => $this->get_list_arg( __( 'Parent post IDs to sample from. Accepts an array of IDs or a comma-separated string.', 'fakerpress' ), 'integer' ),
				'author'         => $this->get_list_arg( __( 'Author user IDs to sample from. Accepts an array of IDs or a comma-separated string.', 'fakerpress' ), 'integer' ),
				'comment_status' => $this->get_list_arg( __( 'Comment statuses to sample from. Accepts an array or a comma-separated string.', 'fakerpress' ) ),
				'html_tags'      => $this->get_list_arg( __( 'HTML tags to use in the content when use_html is on. Accepts an array or a comma-separated string.', 'fakerpress' ) ),
				'images_origin'  => $this->get_list_arg( __( 'Image providers for images in the content. Accepts an array or a comma-separated string.', 'fakerpress' ) ),
				'taxonomy'       => [
					'description' => __( 'Taxonomy rules: each one names taxonomies, terms, a rate and a qty range.', 'fakerpress' ),
					'type'        => 'array',
					'items'       => [
						'type'       => 'object',
						'properties' => [
							'taxonomies' => $this->get_list_arg( __( 'Taxonomy slugs the rule applies to.', 'fakerpress' ) ),
							'terms'      => [
								'description' => __( 'Term IDs to pick from; all terms of the taxonomy when empty.', 'fakerpress' ),
								'type'        => [ 'array', 'string' ],
								'items'       => [
									'type' => [ 'integer', 'string' ],
								],
							],
							'rate'       => [
								'description' => __( 'Percentage of posts that get terms.', 'fakerpress' ),
								'type'        => 'number',
								'minimum'     => 0,
								'maximum'     => 100,
							],
							'qty'        => [
								'description'          => __( 'Number of terms per post: an exact number, a [ min, max ] pair or a { min, max } range.', 'fakerpress' ),
								'type'                 => [ 'integer', 'array', 'object' ],
								'minimum'              => 0,
								'items'                => [
									'type'    => 'integer',
									'minimum' => 0,
								],
								'maxItems'             => 2,
								'properties'           => [
									'min' => [
										'type'    => 'integer',
										'minimum' => 0,
									],
									'max' => [
										'type'    => 'integer',
										'minimum' => 0,
									],
								],
								'additionalProperties' => false,
							],
						],
					],
				],
				'post_type'      => [
					'description' => __( 'Deprecated singular alias for post_types — accepts a single post type slug.', 'fakerpress' ),
					'type'        => 'string',
					'default'     => 'post',
				],
				'post_status'    => [
					'description' => __( 'Post status for generated posts.', 'fakerpress' ),
					'type'        => 'string',
					'default'     => 'publish',
					'enum'        => array_keys( get_post_stati( [], 'names' ) ),
				],
				'author_ids'     => [
					'description' => __( 'Array of author IDs to assign to posts.', 'fakerpress' ),
					'type'        => 'array',
					'items'       => [
						'type' => 'integer',
					],
				],
				'meta'           => [
					'description' => __( 'Meta data to assign to generated posts.', 'fakerpress' ),
					'type'        => 'object',
				],
			],
			[
				'use_ai'    => [
					'description' => __( 'Write post titles and content with the AI provider connected in WordPress. Requires WordPress 7.0 or newer, a connected provider and the manage_options capability.', 'fakerpress' ),
					'type'        => 'boolean',
					'default'     => false,
				],
				'ai_prompt' => [
					'description'       => __( 'Topic or instructions for the generated posts. Leave empty to let the model pick a topic.', 'fakerpress' ),
					'type'              => 'string',
					'default'           => '',
					'maxLength'         => 500,
					'sanitize_callback' => 'sanitize_textarea_field',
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
					'description' => 'Success message.',
					'examples'    => [ __( 'Successfully generated 10 posts.', 'fakerpress' ) ],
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
