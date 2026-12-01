<?php
/**
 * Erase endpoint for FakerPress REST API.
 *
 * Deletes the content FakerPress generated, in batches, so large sites do not time out.
 *
 * @since TBD
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Factory;
use FakerPress\REST\Abstract_Endpoint;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class Erase
 *
 * Endpoint for counting and erasing flagged content.
 *
 * @since TBD
 */
class Erase extends Abstract_Endpoint {

	/**
	 * Modules erased by this endpoint, in the order they are processed.
	 *
	 * Attachments are not listed separately: the posts module already fetches flagged
	 * attachments through `post_type => 'any'`, and `wp_delete_post()` removes their files
	 * too. Issue #259 tracks reporting them as their own type.
	 *
	 * @since TBD
	 *
	 * @var string[]
	 */
	private const TARGETS = [ 'posts', 'terms', 'comments', 'users' ];

	/**
	 * Fallback batch size when the request does not carry a usable one.
	 *
	 * @since TBD
	 *
	 * @var int
	 */
	private const DEFAULT_BATCH_SIZE = 100;

	/**
	 * Items to attempt per module in one request when deletions keep failing.
	 *
	 * A failed deletion leaves the item in place, so the request walks past it with an
	 * offset. This bounds that walk and keeps one module from filling a whole request.
	 *
	 * @since TBD
	 *
	 * @var int
	 */
	private const SCAN_ITEM_LIMIT = 1000;

	/**
	 * Module registry.
	 *
	 * @since TBD
	 *
	 * @var Factory
	 */
	private Factory $modules;

	/**
	 * Constructor.
	 *
	 * @since TBD
	 *
	 * @param Factory $modules Module registry.
	 */
	public function __construct( Factory $modules ) {
		$this->modules = $modules;
	}

	/**
	 * The base route for this endpoint.
	 *
	 * @since TBD
	 *
	 * @var string
	 */
	protected string $base_route = '/erase';

	/**
	 * The permission required to access this endpoint.
	 *
	 * @since TBD
	 *
	 * @var string
	 */
	protected ?string $permission_required = 'manage_options';

	/**
	 * Get the routes configuration for this endpoint.
	 *
	 * @since TBD
	 *
	 * @return array
	 */
	protected function get_routes() {
		return [
			''        => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'erase_batch' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => $this->get_endpoint_args(),
				'summary'             => 'Erase faked data in batches',
				'description'         => 'Deletes a batch of the content FakerPress generated. Call it repeatedly until the response reports done.',
			],
			'/status' => [
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_status' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'summary'             => 'Count faked data',
				'description'         => 'Returns how many items FakerPress generated, grouped by module.',
			],
		];
	}

	/**
	 * Count the items FakerPress generated for every module.
	 *
	 * @since TBD
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function get_status( WP_REST_Request $request ): WP_REST_Response {
		$counts = [];
		$total  = 0;

		foreach ( self::TARGETS as $slug ) {
			$count = $this->count_items( $slug );

			$counts[ $slug ] = $count;
			$total          += $count;
		}

		return $this->success_response(
			[
				'counts' => $counts,
				'total'  => $total,
			]
		);
	}

	/**
	 * Erase one batch and report whether any content is left.
	 *
	 * The endpoint is stateless: it always fetches the first items of each module, which is
	 * enough because deleted items no longer show up in the next request. When a module
	 * deletes nothing, the request moves on to the next one so the run always terminates.
	 *
	 * @since TBD
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function erase_batch( WP_REST_Request $request ): WP_REST_Response {
		$batch_size = (int) $request->get_param( 'batch_size' );

		if ( $batch_size < 1 ) {
			$batch_size = self::DEFAULT_BATCH_SIZE;
		}

		$attempted  = [];
		$deleted    = 0;
		$failed     = 0;
		$found      = false;
		$progressed = false;

		// How many pages of one module to try when nothing can be deleted.
		$max_scans = max( 1, (int) ceil( self::SCAN_ITEM_LIMIT / $batch_size ) );

		foreach ( self::TARGETS as $slug ) {
			$module = $this->modules->get( $slug );

			if ( ! $module instanceof Abstract_Module ) {
				continue;
			}

			$type_deleted   = 0;
			$type_failed    = 0;
			$type_attempted = false;
			$offset         = 0;

			for ( $scan = 0; $scan < $max_scans; $scan++ ) {
				$items = $this->fetch_batch( $slug, $module, $batch_size, $offset );
				$count = $this->count_batch( $slug, $items );

				if ( 0 === $count ) {
					break;
				}

				$found          = true;
				$type_attempted = true;
				$results        = $module::delete( $items );
				$tally          = $this->tally_deletions( is_array( $results ) ? $results : [] );

				$type_deleted += $tally['deleted'];
				$type_failed  += $tally['failed'];

				if ( $tally['deleted'] > 0 ) {
					break;
				}

				// Terms drop every attempted ID from the option, even when the term is
				// already gone. Clearing stale IDs is progress, so the run cannot be
				// reported as done while that is still happening.
				if ( 'terms' === $slug ) {
					$progressed = true;
					continue;
				}

				// Meta-flagged items that failed to delete are still there, so skip past
				// them on the next scan.
				$offset += $count;
			}

			if ( ! $type_attempted ) {
				continue;
			}

			$attempted[] = [
				'type'    => $slug,
				'deleted' => $type_deleted,
				'failed'  => $type_failed,
			];

			$deleted += $type_deleted;
			$failed  += $type_failed;

			if ( $type_deleted > 0 ) {
				break;
			}
		}

		return $this->success_response(
			[
				'done'    => ! $progressed && ( ! $found || 0 === $deleted ),
				'batch'   => $attempted,
				'deleted' => $deleted,
				'failed'  => $failed,
			]
		);
	}

	/**
	 * Count the items the given module holds.
	 *
	 * @since TBD
	 *
	 * @param string $slug Module slug.
	 *
	 * @return int
	 */
	private function count_items( string $slug ): int {
		$module = $this->modules->get( $slug );

		if ( ! $module instanceof Abstract_Module ) {
			return 0;
		}

		return $this->count_batch( $slug, $module::fetch() );
	}

	/**
	 * Count the items in a fetch() result.
	 *
	 * Terms are the only module that groups its IDs by taxonomy.
	 *
	 * @since TBD
	 *
	 * @param string $slug  Module slug.
	 * @param array  $items Items returned by `fetch()`.
	 *
	 * @return int
	 */
	private function count_batch( string $slug, array $items ): int {
		if ( 'terms' !== $slug ) {
			return count( $items );
		}

		$total = 0;

		foreach ( $items as $term_ids ) {
			if ( is_array( $term_ids ) ) {
				$total += count( $term_ids );
			}
		}

		return $total;
	}

	/**
	 * Fetch the first items of a module, up to the batch size, skipping a number of them.
	 *
	 * @since TBD
	 *
	 * @param string          $slug       Module slug.
	 * @param Abstract_Module $module     Module instance.
	 * @param int             $batch_size Maximum number of items.
	 * @param int             $offset     Items to skip, used to walk past failed deletions.
	 *
	 * @return array
	 */
	private function fetch_batch( string $slug, Abstract_Module $module, int $batch_size, int $offset = 0 ): array {
		switch ( $slug ) {
			case 'posts':
				return $module::fetch(
					[
						'nopaging'       => false,
						'posts_per_page' => $batch_size,
						'offset'         => $offset,
					]
				);
			case 'comments':
				return $module::fetch(
					[
						'number' => $batch_size,
						'offset' => $offset,
					]
				);
			case 'users':
				return $module::fetch(
					[
						'number'      => $batch_size,
						'offset'      => $offset,
						'count_total' => false,
					]
				);
			case 'terms':
				return $this->fetch_term_batch( $module, $batch_size );
		}

		return [];
	}

	/**
	 * Slice the flagged terms, grouped by taxonomy, down to the batch size.
	 *
	 * @since TBD
	 *
	 * @param Abstract_Module $module     Term module instance.
	 * @param int             $batch_size Maximum number of terms.
	 *
	 * @return array Term IDs grouped by taxonomy.
	 */
	private function fetch_term_batch( Abstract_Module $module, int $batch_size ): array {
		$flagged = $module::fetch();
		$batch   = [];
		$left    = $batch_size;

		foreach ( $flagged as $taxonomy => $term_ids ) {
			if ( ! is_array( $term_ids ) ) {
				continue;
			}

			if ( $left < 1 ) {
				break;
			}

			$slice = array_slice( array_values( $term_ids ), 0, $left );

			if ( empty( $slice ) ) {
				continue;
			}

			$batch[ $taxonomy ] = $slice;
			$left              -= count( $slice );
		}

		return $batch;
	}

	/**
	 * Count how many deletions succeeded and how many failed.
	 *
	 * The modules return their results keyed by ID, some flat and some grouped by taxonomy.
	 *
	 * @since TBD
	 *
	 * @param array $results Results from `delete()`.
	 *
	 * @return array{deleted: int, failed: int}
	 */
	private function tally_deletions( array $results ): array {
		$tally = [
			'deleted' => 0,
			'failed'  => 0,
		];

		array_walk_recursive(
			$results,
			static function ( $value ) use ( &$tally ) {
				if ( $value instanceof WP_Error || ! $value ) {
					++$tally['failed'];
					return;
				}

				++$tally['deleted'];
			}
		);

		return $tally;
	}

	/**
	 * Get endpoint arguments for validation.
	 *
	 * @since TBD
	 *
	 * @return array
	 */
	protected function get_endpoint_args(): array {
		return [
			'batch_size' => [
				'description'       => __( 'Maximum number of items to erase in this request.', 'fakerpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => 500,
				'default'           => self::DEFAULT_BATCH_SIZE,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'absint',
			],
		];
	}

	/**
	 * Get the schema for request parameters.
	 *
	 * The route args already validate and sanitize `batch_size`, so there is nothing extra
	 * for the base class to check.
	 *
	 * @since TBD
	 *
	 * @return array
	 */
	public function get_request_schema() {
		return [];
	}

	/**
	 * Get the schema for response data.
	 *
	 * @since TBD
	 *
	 * @return array
	 */
	public function get_response_schema() {
		return [
			'type'       => 'object',
			'properties' => [
				'success' => [
					'type'        => 'boolean',
					'description' => 'Indicates if the request was successful.',
					'example'     => true,
				],
				'data'    => [
					'type'       => 'object',
					'properties' => [
						'done'    => [
							'type'        => 'boolean',
							'description' => 'Whether every flagged item has been erased.',
							'example'     => false,
						],
						'batch'   => [
							'type'        => 'array',
							'description' => 'Modules processed in this request and their results.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'type'    => [
										'type'    => 'string',
										'example' => 'posts',
									],
									'deleted' => [
										'type'    => 'integer',
										'example' => 100,
									],
									'failed'  => [
										'type'    => 'integer',
										'example' => 0,
									],
								],
							],
						],
						'deleted' => [
							'type'        => 'integer',
							'description' => 'Items erased in this request.',
							'example'     => 100,
						],
						'failed'  => [
							'type'        => 'integer',
							'description' => 'Items that could not be erased in this request.',
							'example'     => 0,
						],
					],
				],
			],
			'required'   => [ 'success', 'data' ],
		];
	}
}
