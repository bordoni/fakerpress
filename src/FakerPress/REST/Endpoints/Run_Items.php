<?php
/**
 * Run items endpoint for the FakerPress REST API.
 *
 * Tells what one generation run made and where to see it.
 *
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\Admin\Run_Filter;
use FakerPress\Exceptions\Run_Query_Failed;
use FakerPress\REST\Abstract_Endpoint;
use FakerPress\Run_Index;
use FakerPress\Run_Items as Items;
use FakerPress\Run_Item_Count;
use FakerPress\Run_Item_Type;
use FakerPress\UUID;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Class Run_Items
 *
 * Endpoint for counting the items of a generation run.
 *
 * @since 0.12.2
 */
class Run_Items extends Abstract_Endpoint {
	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	protected string $base_route = '/runs/items';

	/**
	 * The capability asked for on top of the access capability, the same one finishing a run asks for.
	 *
	 * @since 0.12.2
	 *
	 * @var ?string
	 */
	protected ?string $permission_required = 'read';

	/**
	 * Builds the endpoint.
	 *
	 * @since 0.12.2
	 *
	 * @param Items      $items  Finds the items of a run.
	 * @param Run_Index  $runs   The index the runs are kept in.
	 * @param Run_Filter $filter Links to the filtered lists.
	 */
	public function __construct( protected Items $items, protected Run_Index $runs, protected Run_Filter $filter ) {}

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
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_items' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Count what a generation run made',
				'description'         => 'Returns how many items of a run are on the site, per post type and taxonomy, with a link to the WordPress list filtered to them.',
			],
		];
	}

	/**
	 * Counts the items of a run.
	 *
	 * Administrators can ask for any run, one the index no longer lists included. Anyone else only for a run
	 * they started, and gets the same answer for another user's run as for a missing one.
	 *
	 * @since 0.12.2
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function get_items( WP_REST_Request $request ): WP_REST_Response {
		$run_id   = strtolower( (string) $request->get_param( 'run_id' ) );
		$can_undo = current_user_can( 'manage_options' );

		if ( ! $can_undo && ! $this->runs->get( $run_id )?->is_owned_by( get_current_user_id() ) ) {
			return $this->error_response(
				__( 'No run matches this ID.', 'fakerpress' ),
				'fakerpress_run_not_found',
				404
			);
		}

		try {
			$counts = $this->items->count( $run_id );
		} catch ( Run_Query_Failed $exception ) {
			return $this->error_response( $exception->getMessage(), 'fakerpress_run_query_failed', 500 );
		}

		return $this->success_response(
			[
				'run_id'   => $run_id,
				'total'    => array_sum( array_column( $counts, 'count' ) ),
				'can_undo' => $can_undo,
				'items'    => array_map(
					fn( Run_Item_Count $count ): array => [
						'type'    => $count->type->value,
						'subtype' => $count->subtype,
						'label'   => $this->get_label( $count ),
						'count'   => $count->count,
						'url'     => $this->filter->get_url( $count->type, $count->subtype, $run_id ),
					],
					$counts
				),
			]
		);
	}

	/**
	 * Gets the plural name of a kind of item.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Count $count The count of that kind.
	 *
	 * @return string
	 */
	protected function get_label( Run_Item_Count $count ): string {
		return match ( $count->type ) {
			Run_Item_Type::POSTS       => get_post_type_object( $count->subtype )->labels->name ?? $count->subtype,
			Run_Item_Type::ATTACHMENTS => __( 'Media', 'fakerpress' ),
			Run_Item_Type::TERMS       => get_taxonomy( $count->subtype )->labels->name ?? $count->subtype,
			Run_Item_Type::COMMENTS    => __( 'Comments', 'fakerpress' ),
			Run_Item_Type::USERS       => __( 'Users', 'fakerpress' ),
		};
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
			'run_id' => [
				'description'       => __( 'The run ID the generate endpoints return.', 'fakerpress' ),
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
						'run_id'   => [
							'type'     => 'string',
							'examples' => [ '01936c1e-8f2a-7c3b-9d4e-5f60718293a4' ],
						],
						'total'    => [
							'type'        => 'integer',
							'description' => 'How many items of the run are on the site.',
							'examples'    => [ 19 ],
						],
						'can_undo' => [
							'type'        => 'boolean',
							'description' => 'Whether the current user can undo the run.',
							'examples'    => [ true ],
						],
						'items'    => [
							'type'        => 'array',
							'description' => 'One entry per post type and taxonomy, and one each for media, comments and users.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'type'    => [
										'type' => 'string',
										'enum' => array_column( Run_Item_Type::cases(), 'value' ),
									],
									'subtype' => [
										'type'        => 'string',
										'description' => 'The post type or taxonomy, empty for comments and users.',
										'examples'    => [ 'post' ],
									],
									'label'   => [
										'type'     => 'string',
										'examples' => [ 'Posts' ],
									],
									'count'   => [
										'type'     => 'integer',
										'examples' => [ 15 ],
									],
									'url'     => [
										'type'        => [ 'string', 'null' ],
										'description' => 'The WordPress list filtered to these items, null when the current user cannot open it.',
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
