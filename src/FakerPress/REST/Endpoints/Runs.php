<?php
/**
 * Runs endpoint for the FakerPress REST API.
 *
 * Lets the admin list recent generation runs, close a run once every batch has been sent, and erase the items
 * one run created.
 *
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\Exceptions\Run_Not_Finished_Exception;
use FakerPress\Exceptions\Run_Not_Found_Exception;
use FakerPress\Module\Factory;
use FakerPress\REST\Abstract_Endpoint;
use FakerPress\Run_Eraser;
use FakerPress\Run_Index;
use FakerPress\UUID;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class Runs
 *
 * Endpoints for the generation run history.
 *
 * @since 0.11.1
 */
class Runs extends Abstract_Endpoint {
	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.11.1
	 *
	 * @var string
	 */
	protected string $base_route = '/runs';

	/**
	 * The permission used when the run is not in the index and its module is unknown.
	 *
	 * @since 0.11.1
	 *
	 * @var string
	 */
	protected ?string $permission_required = 'publish_posts';

	/**
	 * The run history.
	 *
	 * @since 0.11.1
	 *
	 * @var Run_Index
	 */
	protected Run_Index $run_index;

	/**
	 * Deletes the items of a run.
	 *
	 * @since 0.11.1
	 *
	 * @var Run_Eraser
	 */
	protected Run_Eraser $run_eraser;

	/**
	 * The module registry, used to read the capability a run's module asks for.
	 *
	 * @since 0.11.1
	 *
	 * @var Factory
	 */
	protected Factory $module_factory;

	/**
	 * Builds the endpoint.
	 *
	 * @since 0.11.1
	 *
	 * @param Run_Index  $run_index      The run history.
	 * @param Run_Eraser $run_eraser    Deletes the items of a run.
	 * @param Factory    $module_factory The module registry.
	 */
	public function __construct( Run_Index $run_index, Run_Eraser $run_eraser, Factory $module_factory ) {
		$this->run_index      = $run_index;
		$this->run_eraser     = $run_eraser;
		$this->module_factory = $module_factory;
	}

	/**
	 * Get the routes configuration for this endpoint.
	 *
	 * @since 0.11.1
	 *
	 * @return array
	 */
	protected function get_routes() {
		return [
			''        => [
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_runs' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'summary'             => 'List recent generation runs',
				'description'         => 'Returns the runs kept in the history, newest first.',
			],
			'/finish' => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'finish_run' ],
				'permission_callback' => [ $this, 'check_finish_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Finish a generation run',
				'description'         => 'Marks a run as finished once the client has sent every batch.',
			],
			'/erase/(?P<run_id>[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-7[0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12})' => [
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'erase_run' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'args'                => $this->get_erase_args(),
				'summary'             => 'Erase the items of a generation run',
				'description'         => 'Deletes one batch of the items a finished run created. Repeat until the response reports nothing left.',
			],
		];
	}

	/**
	 * Lists the recent runs.
	 *
	 * @since 0.11.1
	 *
	 * @return WP_REST_Response
	 */
	public function get_runs(): WP_REST_Response {
		$runs = array_values( $this->run_index->get_recent() );

		foreach ( $runs as $index => $run ) {
			$runs[ $index ]['active'] = empty( $run['finished'] );
		}

		return $this->success_response(
			[ 'runs' => $runs ],
			__( 'Generation runs loaded.', 'fakerpress' )
		);
	}

	/**
	 * Deletes one batch of the items a run created.
	 *
	 * @since 0.11.1
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function erase_run( WP_REST_Request $request ): WP_REST_Response {
		$run_id     = strtolower( (string) $request->get_param( 'run_id' ) );
		$batch_size = (int) $request->get_param( 'batch_size' );

		if ( $batch_size < Run_Eraser::MIN_BATCH_SIZE ) {
			$batch_size = Run_Eraser::DEFAULT_BATCH_SIZE;
		}

		try {
			$result = $this->run_eraser->erase( $run_id, $batch_size );
		} catch ( Run_Not_Found_Exception $exception ) {
			return $this->error_response(
				$exception->getMessage(),
				'fakerpress_run_not_found',
				404
			);
		} catch ( Run_Not_Finished_Exception $exception ) {
			return $this->error_response(
				$exception->getMessage(),
				'fakerpress_run_not_finished',
				409
			);
		}

		$message = $result['complete']
			? __( 'Every item of the run is gone.', 'fakerpress' )
			: __( 'Part of the run was erased. Repeat the request to delete the rest.', 'fakerpress' );

		return $this->success_response( $result, $message );
	}

	/**
	 * Marks a run as finished.
	 *
	 * @since 0.11.1
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function finish_run( $request ) {
		$run_id = strtolower( (string) $request->get_param( 'run_id' ) );
		$run    = $this->run_index->finish( $run_id );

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
	 * Checks that the current user can see the run history and erase runs.
	 *
	 * Erasing is final and spans every content type, so it stays with administrators.
	 *
	 * @since 0.11.1
	 *
	 * @return bool|WP_Error True or false from the capability check, or a 401 error for logged-out users.
	 */
	public function check_admin_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'You must be logged in to access this endpoint.', 'fakerpress' ), [ 'status' => 401 ] );
		}

		return current_user_can( 'manage_options' );
	}

	/**
	 * Checks that the current user can finish the run.
	 *
	 * The run index knows which module started the run, so the permission is the one that module asks
	 * for. Unknown runs fall back to the default permission, and the handler answers 404 for them.
	 *
	 * @since 0.11.1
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
		$run         = UUID::is_v7( $run_id ) ? $this->run_index->get( $run_id ) : null;
		$module_slug = is_array( $run ) ? (string) ( $run['module'] ?? '' ) : '';
		$module      = '' !== $module_slug ? $this->module_factory->get( $module_slug ) : null;

		$permission = $module ? $module::get_permission_required() : (string) $this->get_permission_required();

		return current_user_can( $permission );
	}

	/**
	 * Get the arguments for the erase route.
	 *
	 * @since 0.11.1
	 *
	 * @return array
	 */
	protected function get_erase_args(): array {
		return [
			'run_id'     => $this->get_run_id_arg(),
			'batch_size' => [
				'description'       => __( 'How many items of each content type to delete in this request.', 'fakerpress' ),
				'type'              => 'integer',
				'minimum'           => Run_Eraser::MIN_BATCH_SIZE,
				'maximum'           => Run_Eraser::MAX_BATCH_SIZE,
				'default'           => Run_Eraser::DEFAULT_BATCH_SIZE,
				'sanitize_callback' => 'absint',
			],
		];
	}

	/**
	 * Get endpoint arguments for validation.
	 *
	 * @since 0.11.1
	 *
	 * @return array
	 */
	protected function get_endpoint_args(): array {
		return [
			'run_id' => $this->get_run_id_arg(),
		];
	}

	/**
	 * Get the run ID argument, shared by the routes that take one.
	 *
	 * @since 0.11.1
	 *
	 * @return array
	 */
	protected function get_run_id_arg(): array {
		return [
			'description'       => __( 'The run ID returned by the first batch.', 'fakerpress' ),
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_text_field',
			'validate_callback' => static function ( $value ) {
				return UUID::is_v7( (string) $value );
			},
		];
	}

	/**
	 * Get the schema for request parameters.
	 *
	 * @since 0.11.1
	 *
	 * @return array
	 */
	public function get_request_schema() {
		return [];
	}

	/**
	 * Get the schema for response data.
	 *
	 * @since 0.11.1
	 *
	 * @return array
	 */
	public function get_response_schema() {
		return [
			'type'       => 'object',
			'properties' => [
				'success' => [
					'type'        => 'boolean',
					'description' => __( 'Indicates if the request succeeded.', 'fakerpress' ),
					'example'     => true,
				],
				'data'    => [
					'type'        => 'object',
					'description' => __( 'The run, the run history, or the erase result.', 'fakerpress' ),
				],
				'message' => [
					'type'    => 'string',
					'example' => __( 'Run finished.', 'fakerpress' ),
				],
			],
			'required'   => [ 'success', 'data' ],
		];
	}
}
