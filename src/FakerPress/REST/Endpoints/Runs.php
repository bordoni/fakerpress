<?php
/**
 * Runs endpoint for the FakerPress REST API.
 *
 * Lets the admin close a generation run once every batch has been sent.
 *
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\REST\Abstract_Endpoint;
use FakerPress\Run_Index;
use FakerPress\UUID;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Class Runs
 *
 * Endpoint for finishing a generation run.
 *
 * @since 0.12.1
 */
class Runs extends Abstract_Endpoint {
	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	protected string $base_route = '/runs';

	/**
	 * The capability asked for on top of the access capability.
	 *
	 * A user only finishes a run they started, and starting it already took the generator's own permissions,
	 * so finishing asks for nothing more than any signed-in user has.
	 *
	 * @since 0.12.1
	 *
	 * @var ?string
	 */
	protected ?string $permission_required = 'read';

	/**
	 * The index the runs are kept in.
	 *
	 * @since 0.12.1
	 *
	 * @var Run_Index
	 */
	protected Run_Index $runs;

	/**
	 * Builds the endpoint.
	 *
	 * @since 0.12.1
	 *
	 * @param Run_Index $runs The index the runs are kept in.
	 */
	public function __construct( Run_Index $runs ) {
		$this->runs = $runs;
	}

	/**
	 * Get the routes configuration for this endpoint.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	protected function get_routes(): array {
		return [
			'/finish' => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'finish_run' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Finish a generation run',
				'description'         => 'Marks a run as finished once the client has sent every batch.',
			],
		];
	}

	/**
	 * Marks a run as finished.
	 *
	 * Only the user who started a run can finish it. Another user's run answers like a missing one, so a
	 * request cannot tell the two apart.
	 *
	 * @since 0.12.1
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function finish_run( WP_REST_Request $request ): WP_REST_Response {
		$run_id = strtolower( (string) $request->get_param( 'run_id' ) );
		$run    = $this->runs->get( $run_id );
		$run    = $run && $run->is_owned_by( get_current_user_id() ) ? $this->runs->finish( $run_id ) : null;

		if ( $run === null ) {
			return $this->error_response(
				__( 'No run matches this ID.', 'fakerpress' ),
				'fakerpress_run_not_found',
				404
			);
		}

		return $this->success_response(
			$run->to_array(),
			__( 'Run finished.', 'fakerpress' )
		);
	}

	/**
	 * Get endpoint arguments for validation.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	protected function get_endpoint_args(): array {
		return [
			'run_id' => [
				'description'       => __( 'The run ID returned by the first batch.', 'fakerpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => static fn( $value ): bool => is_string( $value ) && UUID::is_v7( $value ),
			],
		];
	}

	/**
	 * Get the schema for response data.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	public function get_response_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'success' => [
					'type'        => 'boolean',
					'description' => __( 'Indicates if the run was finished.', 'fakerpress' ),
					'examples'    => [ true ],
				],
				'data'    => [
					'type'        => 'object',
					'description' => __( 'The finished run.', 'fakerpress' ),
					'properties'  => [
						'run_id'   => [
							'type'     => 'string',
							'examples' => [ '01936c1e-8f2a-7c3b-9d4e-5f60718293a4' ],
						],
						'module'   => [
							'type'     => 'string',
							'examples' => [ 'posts' ],
						],
						'user_id'  => [
							'type'     => 'integer',
							'examples' => [ 1 ],
						],
						'started'  => [
							'type'     => 'string',
							'format'   => 'date-time',
							'examples' => [ '2026-12-01T12:00:00.000Z' ],
						],
						'items'    => [
							'type'     => 'integer',
							'examples' => [ 20 ],
						],
						'batches'  => [
							'type'     => 'integer',
							'examples' => [ 2 ],
						],
						'finished' => [
							'type'     => [ 'string', 'null' ],
							'format'   => 'date-time',
							'examples' => [ '2026-12-01T12:00:04.000Z' ],
						],
						'seed'     => [
							'type'     => [ 'integer', 'null' ],
							'examples' => [ 42 ],
						],
					],
				],
				'message' => [
					'type'     => 'string',
					'examples' => [ __( 'Run finished.', 'fakerpress' ) ],
				],
			],
			'required'   => [ 'success', 'data' ],
		];
	}
}
