<?php
/**
 * Runs endpoint for the FakerPress REST API.
 *
 * Lets the admin close a generation run once every batch has been sent.
 *
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\Module\Factory;
use FakerPress\REST\Abstract_Endpoint;
use FakerPress\Run_Index;
use FakerPress\UUID;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

use function FakerPress\make;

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
	 * The permission used when the run is not in the index and its module is unknown.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	protected ?string $permission_required = 'publish_posts';

	/**
	 * Get the routes configuration for this endpoint.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	protected function get_routes() {
		return [
			'/finish' => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'finish_run' ],
				'permission_callback' => [ $this, 'check_finish_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Finish a generation run',
				'description'         => 'Marks a run as finished once the client has sent every batch.',
			],
		];
	}

	/**
	 * Marks a run as finished.
	 *
	 * @since 0.12.1
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function finish_run( $request ) {
		$run_id = strtolower( (string) $request->get_param( 'run_id' ) );
		$index  = make( Run_Index::class );
		$run    = $index->get( $run_id );

		// Another user's run answers like a missing one.
		$run = null !== $run && (int) ( $run['user_id'] ?? 0 ) === get_current_user_id() ? $index->finish( $run_id ) : null;

		if ( null === $run ) {
			return $this->error_response(
				__( 'No run matches this ID.', 'fakerpress' ),
				'fakerpress_run_not_found',
				404
			);
		}

		return $this->success_response(
			$run,
			__( 'Run finished.', 'fakerpress' )
		);
	}

	/**
	 * Checks that the current user can finish the run.
	 *
	 * The run index knows which module started the run, so the permission is the one that module asks
	 * for, on top of the access capability every generate endpoint asks for. Unknown runs fall back to the
	 * default permission, and the handler answers 404 for them and for runs another user started.
	 *
	 * @since 0.12.1
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return bool|WP_Error True or false from the capability check, or a 401 error for logged-out users.
	 */
	public function check_finish_permission( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'You must be logged in to access this endpoint.', 'fakerpress' ), [ 'status' => 401 ] );
		}

		$run_id      = strtolower( (string) $request->get_param( 'run_id' ) );
		$run         = UUID::is_v7( $run_id ) ? make( Run_Index::class )->get( $run_id ) : null;
		$module_slug = is_array( $run ) ? (string) ( $run['module'] ?? '' ) : '';
		$module      = '' !== $module_slug ? make( Factory::class )->get( $module_slug ) : null;

		$permission = $module ? $module::get_permission_required() : (string) $this->get_permission_required();

		return current_user_can( $this->get_access_capability() ) && current_user_can( $permission );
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
				'validate_callback' => static function ( $value ) {
					return UUID::is_v7( (string) $value );
				},
			],
		];
	}

	/**
	 * Get the schema for request parameters.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	public function get_request_schema() {
		return [];
	}

	/**
	 * Get the schema for response data.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	public function get_response_schema() {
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
