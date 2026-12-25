<?php
/**
 * Generation preset endpoints for FakerPress REST API.
 *
 * Stores named form configurations against the current user, so a generation page
 * can be reloaded with the settings it was previously saved with. Saving and
 * loading a preset only touches user meta; it never generates content.
 *
 * @since 0.11.0
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\Exceptions\Invalid_Preset_Exception;
use FakerPress\Exceptions\Preset_Exception;
use FakerPress\Presets\Modules;
use FakerPress\Presets\Preset;
use FakerPress\Presets\Repository;
use FakerPress\REST\Abstract_Endpoint;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Class Presets
 *
 * Endpoint for listing, saving and deleting generation presets.
 *
 * @since 0.11.0
 */
class Presets extends Abstract_Endpoint {

	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	protected string $base_route = '/presets';

	/**
	 * Permission is decided per module from the URL, not by one fixed capability.
	 *
	 * @since 0.11.0
	 *
	 * @var ?string
	 */
	protected ?string $permission_required = null;

	/**
	 * The preset storage this endpoint reads and writes.
	 *
	 * @since 0.11.0
	 *
	 * @var Repository
	 */
	protected Repository $repository;

	/**
	 * Build the endpoint around the preset repository.
	 *
	 * @since 0.11.0
	 *
	 * @param Repository $repository The preset storage implementation.
	 */
	public function __construct( Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Get the routes configuration for this endpoint.
	 *
	 * @since 0.11.0
	 *
	 * @return array
	 */
	protected function get_routes() {
		$module_args = [
			'module' => [
				'description' => __( 'Generation module slug (posts, users, terms, comments or attachments).', 'fakerpress' ),
				'type'        => 'string',
				'required'    => true,
				'enum'        => Modules::all(),
			],
		];

		return [
			'/(?P<module>[a-z_]+)'                        => [
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'list_presets' ],
					'permission_callback' => [ $this, 'check_permission' ],
					'args'                => $module_args,
					'summary'             => 'List generation presets',
					'description'         => 'Lists generation presets saved by the current user for one module.',
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'save_preset' ],
					'permission_callback' => [ $this, 'check_permission' ],
					'args'                => $module_args + $this->get_endpoint_args(),
					'summary'             => 'Save a generation preset',
					'description'         => 'Creates a generation preset for the current user, or updates it when an existing preset ID is sent.',
				],
			],
			'/(?P<module>[a-z_]+)/(?P<id>[A-Za-z0-9\-]+)' => [
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'delete_preset' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $module_args + [
					'id' => [
						'description' => __( 'Preset identifier (UUID).', 'fakerpress' ),
						'type'        => 'string',
						'format'      => 'uuid',
						'required'    => true,
					],
				],
				'summary'             => 'Delete a generation preset',
				'description'         => 'Deletes one of the current user\'s generation presets for a module.',
			],
		];
	}

	/**
	 * Check permission for the module named in the URL.
	 *
	 * The module lives in the path, so it is available before the body is read. As on the generate
	 * endpoints, the user also needs the capability get_access_capability() returns.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_REST_Request $request The REST request.
	 *
	 * @return bool|WP_Error
	 */
	public function check_permission( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'You must be logged in to access this endpoint.', 'fakerpress' ), [ 'status' => 401 ] );
		}

		try {
			$capability = Modules::capability_for( (string) $request->get_param( 'module' ) );
		} catch ( Invalid_Preset_Exception $exception ) {
			return new WP_Error( $exception->get_error_code(), $exception->getMessage(), [ 'status' => $exception->get_status() ] );
		}

		return current_user_can( $this->get_access_capability() ) && current_user_can( $capability );
	}

	/**
	 * List the current user's presets for a module.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_REST_Request $request The REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function list_presets( WP_REST_Request $request ) {
		try {
			$presets = $this->repository->for_module( get_current_user_id(), (string) $request->get_param( 'module' ) );
		} catch ( Preset_Exception $exception ) {
			return $this->error_response( $exception->getMessage(), $exception->get_error_code(), $exception->get_status() );
		}

		return $this->success_response(
			[
				'presets' => array_values( array_map( static fn( Preset $preset ) => $preset->to_array(), $presets ) ),
			]
		);
	}

	/**
	 * Save a preset, creating it or updating the one whose ID was sent.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_REST_Request $request The REST request.
	 *
	 * @throws Invalid_Preset_Exception When the preset ID is not a UUID.
	 * @throws Preset_Exception When the module is invalid or the preset no longer exists.
	 *
	 * @return WP_REST_Response
	 */
	public function save_preset( WP_REST_Request $request ) {
		$validation = $this->validate_request( $request );
		if ( is_wp_error( $validation ) ) {
			return $this->error_response(
				$validation->get_error_message(),
				$validation->get_error_code(),
				400,
				$validation->get_error_data()
			);
		}

		$module = (string) $request->get_param( 'module' );
		$name   = (string) $request->get_param( 'name' );
		$id     = $request->get_param( 'id' );

		try {
			Modules::assert_valid( $module );

			if ( null !== $id && '' !== $id ) {
				$id = (string) $id;
				if ( ! Preset::is_valid_id( $id ) ) {
					throw new Invalid_Preset_Exception(
						__( 'The preset ID must be a valid UUID.', 'fakerpress' ),
						'fakerpress_preset_invalid_id',
						400
					);
				}

				if ( null === $this->repository->get( get_current_user_id(), $module, $id ) ) {
					throw new Preset_Exception(
						__( 'The preset could not be found.', 'fakerpress' ),
						'preset_not_found',
						404
					);
				}
			} else {
				$id = $this->repository->new_id();
			}

			$preset = Preset::create( $id, $module, $name, $request->get_param( 'settings' ) );
			$preset = $this->repository->save( get_current_user_id(), $preset );
		} catch ( Preset_Exception $exception ) {
			return $this->error_response( $exception->getMessage(), $exception->get_error_code(), $exception->get_status() );
		}

		return $this->success_response( [ 'preset' => $preset->to_array() ] );
	}

	/**
	 * Delete one of the current user's presets.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_REST_Request $request The REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function delete_preset( WP_REST_Request $request ) {
		try {
			$deleted = $this->repository->delete(
				get_current_user_id(),
				(string) $request->get_param( 'module' ),
				(string) $request->get_param( 'id' )
			);
		} catch ( Preset_Exception $exception ) {
			return $this->error_response( $exception->getMessage(), $exception->get_error_code(), $exception->get_status() );
		}

		if ( ! $deleted ) {
			return $this->error_response(
				__( 'The preset could not be found.', 'fakerpress' ),
				'preset_not_found',
				404
			);
		}

		return $this->success_response( [ 'deleted' => true ] );
	}

	/**
	 * Arguments for saving a preset.
	 *
	 * @since 0.11.0
	 *
	 * @return array
	 */
	protected function get_endpoint_args(): array {
		return [
			'id'       => [
				'description' => __( 'Existing preset identifier to update. Omit to create a new preset.', 'fakerpress' ),
				'type'        => 'string',
				'format'      => 'uuid',
			],
			'name'     => [
				'description' => __( 'Human-readable preset name.', 'fakerpress' ),
				'type'        => 'string',
				'required'    => true,
				'minLength'   => 1,
				'maxLength'   => Preset::NAME_MAX_LENGTH,
			],
			'settings' => [
				'description'          => __( 'Form values to save as the preset, keyed by field name.', 'fakerpress' ),
				'type'                 => 'object',
				'required'             => true,
				'additionalProperties' => true,
			],
		];
	}

	/**
	 * Schema of a preset as returned by these routes.
	 *
	 * @since 0.11.0
	 *
	 * @return array
	 */
	public function get_response_schema() {
		return [
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'generation_preset',
			'type'       => 'object',
			'properties' => [
				'id'       => [
					'type'   => 'string',
					'format' => 'uuid',
				],
				'module'   => [
					'type' => 'string',
					'enum' => Modules::all(),
				],
				'name'     => [
					'type' => 'string',
				],
				'settings' => [
					'type'                 => 'object',
					'additionalProperties' => true,
				],
			],
		];
	}
}
