<?php
/**
 * Run undo endpoint for the FakerPress REST API.
 *
 * Deletes what one generation run made, in batches.
 *
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\Exceptions\Run_Undo_Stopped;
use FakerPress\Kept_Reason;
use FakerPress\REST\Abstract_Endpoint;
use FakerPress\Run_Item_Type;
use FakerPress\Run_Undo as Undo;
use FakerPress\Run_Undo_Batch;
use FakerPress\UUID;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Class Run_Undo
 *
 * Endpoint for undoing a generation run.
 *
 * @since 0.12.2
 */
class Run_Undo extends Abstract_Endpoint {
	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	protected string $base_route = '/runs/undo';

	/**
	 * Builds the endpoint.
	 *
	 * @since 0.12.2
	 *
	 * @param Undo $undo Undoes the runs.
	 */
	public function __construct( protected readonly Undo $undo ) {}

	/**
	 * Undoing deletes for good, so like erasing it asks for `manage_options`, whatever generating needs.
	 *
	 * @since 0.12.2
	 *
	 * @return string
	 */
	public function get_access_capability(): string {
		return 'manage_options';
	}

	/**
	 * Get the routes configuration for this endpoint.
	 *
	 * @since 0.12.2
	 *
	 * @return array
	 */
	protected function get_routes(): array {
		return [
			'' => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'undo_batch' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Undo a generation run in batches',
				'description'         => 'Permanently deletes a batch of what a run made, and keeps what the rest of the site depends on. Call it again with the values in next until the response reports done.',
			],
		];
	}

	/**
	 * Undoes one batch of a run.
	 *
	 * @since 0.12.2
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function undo_batch( WP_REST_Request $request ): WP_REST_Response {
		if ( $request->get_param( 'force' ) !== true ) {
			return $this->error_response( __( 'Undoing a run deletes permanently, so it needs force set to true.', 'fakerpress' ), 'rest_undo_requires_force', 400 );
		}

		$run_id = strtolower( (string) $request->get_param( 'run_id' ) );
		$type   = Run_Item_Type::tryFrom( (string) $request->get_param( 'next_type' ) );

		try {
			$batch = $this->undo->undo_batch(
				$run_id,
				(int) $request->get_param( 'batch_size' ),
				$type,
				// An ID alone does not say which type it is of.
				$type ? (int) ( $request->get_param( 'next_before' ) ?? PHP_INT_MAX ) : PHP_INT_MAX,
				$this->get_ids_in_settings()
			);
		} catch ( Run_Undo_Stopped $exception ) {
			return $this->error_response(
				$exception->getMessage(),
				'fakerpress_undo_stopped',
				500,
				[
					'status' => 500,
					'run_id' => $run_id,
				] + $this->describe_batch( $exception->batch )
			);
		}

		return $this->success_response(
			[
				'run_id' => $run_id,
				'done'   => $batch->next_type === null,
				'next'   => $batch->next_type === null ? null : [
					'type'   => $batch->next_type->value,
					'before' => $batch->next_before,
				],
			] + $this->describe_batch( $batch )
		);
	}

	/**
	 * Describes what a batch deleted and kept.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Undo_Batch $batch The batch.
	 *
	 * @return array{deleted: object, kept: array[]}
	 */
	protected function describe_batch( Run_Undo_Batch $batch ): array {
		$kept = [];

		foreach ( $batch->kept as $type => $reasons ) {
			foreach ( $reasons as $reason => $ids ) {
				$kept[] = [
					'type'    => $type,
					'reason'  => $reason,
					'message' => Kept_Reason::from( $reason )->get_message(),
					'ids'     => $ids,
				];
			}
		}

		return [
			'deleted' => (object) $batch->deleted,
			'kept'    => $kept,
		];
	}

	/**
	 * Gets the IDs of the posts and images the site's settings name. WordPress resets a setting when they are deleted.
	 *
	 * @since 0.12.2
	 *
	 * @return int[]
	 */
	protected function get_ids_in_settings(): array {
		return array_filter(
			array_map(
				'intval',
				[
					get_option( 'page_on_front' ),
					get_option( 'page_for_posts' ),
					get_option( 'wp_page_for_privacy_policy' ),
				]
			)
		);
	}

	/**
	 * Get endpoint arguments for validation.
	 *
	 * @since 0.12.2
	 *
	 * @return array
	 */
	protected function get_endpoint_args(): array {
		return [
			'run_id'      => [
				'description'       => __( 'The run ID the generate endpoints return.', 'fakerpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => static fn( $value ): bool => is_string( $value ) && UUID::is_v7( $value ),
			],
			'force'       => [
				'description'       => __( 'Must be true: deleted items skip the trash and cannot be restored.', 'fakerpress' ),
				'type'              => 'boolean',
				'required'          => true,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'rest_sanitize_boolean',
			],
			'batch_size'  => [
				'description'       => __( 'Maximum number of items to go through in this request.', 'fakerpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => 100,
				'default'           => 50,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'absint',
			],
			'next_type'   => [
				'description'       => __( 'Type to resume from, as returned in `next.type` by the previous request.', 'fakerpress' ),
				'type'              => 'string',
				'enum'              => array_column( Run_Item_Type::cases(), 'value' ),
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'next_before' => [
				'description'       => __( 'Resume below this ID, as returned in `next.before` by the previous request.', 'fakerpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'absint',
			],
		];
	}

	/**
	 * Get the schema for response data.
	 *
	 * @since 0.12.2
	 *
	 * @return array
	 */
	public function get_response_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'success' => [
					'type'     => 'boolean',
					'examples' => [ true ],
				],
				'data'    => [
					'type'       => 'object',
					'properties' => [
						'run_id'  => [
							'type'     => 'string',
							'examples' => [ '01936c1e-8f2a-7c3b-9d4e-5f60718293a4' ],
						],
						'done'    => [
							'type'        => 'boolean',
							'description' => 'Whether the whole run was gone through. Items reported as kept stay.',
							'examples'    => [ false ],
						],
						'next'    => [
							'type'        => [ 'object', 'null' ],
							'description' => 'Where to resume. Send these values back as `next_type` and `next_before`; null when the run is done.',
							'properties'  => [
								'type'   => [
									'type' => 'string',
									'enum' => array_column( Run_Item_Type::cases(), 'value' ),
								],
								'before' => [
									'type'     => 'integer',
									'examples' => [ 1204 ],
								],
							],
						],
						'deleted' => [
							'type'                 => 'object',
							'description'          => 'How many items this request deleted, keyed by type.',
							'additionalProperties' => [ 'type' => 'integer' ],
							'examples'             => [ [ 'posts' => 50 ] ],
						],
						'kept'    => [
							'type'        => 'array',
							'description' => 'The items this request kept, grouped by type and reason.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'type'    => [
										'type' => 'string',
										'enum' => array_column( Run_Item_Type::cases(), 'value' ),
									],
									'reason'  => [
										'type' => 'string',
										'enum' => array_column( Kept_Reason::cases(), 'value' ),
									],
									'message' => [
										'type'        => 'string',
										'description' => 'The reason in words.',
									],
									'ids'     => [
										'type'  => 'array',
										'items' => [ 'type' => 'integer' ],
									],
								],
							],
						],
					],
				],
			],
			'required'   => [ 'success', 'data' ],
		];
	}
}
