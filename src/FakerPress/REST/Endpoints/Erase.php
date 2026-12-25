<?php
/**
 * Erase endpoint for FakerPress REST API.
 *
 * Deletes the content FakerPress generated, in batches, so large sites do not time out.
 *
 * @since 0.12.1
 * @package FakerPress
 */

namespace FakerPress\REST\Endpoints;

use FakerPress\Admin\Erase_Count;
use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Comment;
use FakerPress\Module\Factory;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;
use FakerPress\Registry;
use FakerPress\REST\Abstract_Endpoint;
use WP_Comment;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Class Erase
 *
 * Endpoint for counting and erasing flagged content.
 *
 * @since 0.12.1
 */
class Erase extends Abstract_Endpoint {

	/**
	 * Fallback batch size when the request does not carry a usable one.
	 *
	 * @since 0.12.1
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
	 * Protected so tests can lower it and exercise the resume cursor.
	 *
	 * @since 0.12.1
	 *
	 * @var int
	 */
	protected const SCAN_ITEM_LIMIT = 1000;

	/**
	 * Module registry.
	 *
	 * @since 0.12.1
	 *
	 * @var Factory
	 */
	private Factory $modules;

	/**
	 * Registry the erase targets are read from.
	 *
	 * @since TBD
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Constructor.
	 *
	 * @since 0.12.1
	 * @since TBD Adds `$registry`.
	 *
	 * @param Factory  $modules  Module registry.
	 * @param Registry $registry Registry the erase targets are read from.
	 */
	public function __construct( Factory $modules, Registry $registry ) {
		$this->modules  = $modules;
		$this->registry = $registry;
	}

	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	protected string $base_route = '/erase';

	/**
	 * The permission required to access this endpoint.
	 *
	 * @since 0.12.1
	 *
	 * @var ?string
	 */
	protected ?string $permission_required = 'manage_options';

	/**
	 * Erasing is a Settings page action, so it asks for what that page asks for, `manage_options`,
	 * whatever capability generating needs.
	 *
	 * @since 0.12.1
	 *
	 * @return string
	 */
	public function get_access_capability(): string {
		return 'manage_options';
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
	 * @since 0.12.1
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function get_status( WP_REST_Request $request ): WP_REST_Response {
		$counts = [];
		$total  = 0;

		foreach ( $this->registry->get_erase_targets() as $slug ) {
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
	 * The endpoint keeps no state: each request fetches the items of each module from the
	 * start, or from the `next` cursor the previous request returned. Deleted items no longer
	 * show up, so the walk only has to step past the ones that stay. When a module deletes
	 * nothing, the request moves on to the next one so the run always terminates.
	 *
	 * Items that are kept on purpose, because they have comments FakerPress did not create,
	 * or that FakerPress may not have generated, are walked past like failed ones. They are
	 * reported with their IDs so the page can tell the user what stayed and why.
	 *
	 * One request only walks 1000 items per module when nothing can be erased. A block of
	 * kept items that fills the walk would otherwise hide deletable ones behind it, so the
	 * response then carries a `next` cursor and the caller resumes from that module and
	 * offset. A request that erased items past such a block returns a cursor too, so the
	 * next one does not walk the block again.
	 *
	 * @since 0.12.1
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return WP_REST_Response
	 */
	public function erase_batch( WP_REST_Request $request ): WP_REST_Response {
		// Erasing skips the trash, so callers say so, the way WordPress asks for `force` on permanent deletes.
		if ( $request->get_param( 'force' ) !== true ) {
			return $this->error_response( __( 'Erasing deletes permanently, so it needs force set to true.', 'fakerpress' ), 'rest_erase_requires_force', 400 );
		}

		$batch_size = (int) $request->get_param( 'batch_size' );

		if ( $batch_size < 1 ) {
			$batch_size = self::DEFAULT_BATCH_SIZE;
		}

		// Resume where the previous request stopped. Modules before this one were already handled there.
		$targets     = $this->registry->get_erase_targets();
		$next_module = $request->get_param( 'next_module' );
		$next_index  = is_string( $next_module ) ? array_search( $next_module, $targets, true ) : false;
		$start_index = $next_index !== false ? (int) $next_index : 0;
		$next_offset = max( 0, (int) $request->get_param( 'next_offset' ) );

		$attempted   = [];
		$deleted     = 0;
		$kept        = 0;
		$unconfirmed = 0;
		$failed      = 0;
		$progressed  = false;
		$next        = null;

		foreach ( array_slice( $targets, $start_index ) as $slug ) {
			$module = $this->modules->get( $slug );

			if ( ! $module instanceof Abstract_Module ) {
				continue;
			}

			$line   = [
				'type'            => $slug,
				'deleted'         => 0,
				'kept'            => 0,
				'unconfirmed'     => 0,
				'kept_ids'        => [],
				'unconfirmed_ids' => [],
				'failed'          => 0,
				'failed_ids'      => [],
			];
			$offset = $next_module === $slug ? $next_offset : 0;

			// delete() drops terms from what fetch() lists, so counting it shows how many
			// left the list, stale IDs included, which have no deletion result.
			$listed  = $slug === 'terms' ? $this->count_items( $slug ) : 0;
			$scanned = 0;
			$size    = 0;
			$count   = 0;
			$walked  = [];

			// One request walks at most SCAN_ITEM_LIMIT items of a module that deletes nothing.
			while ( $scanned < static::SCAN_ITEM_LIMIT ) {
				$size  = min( $batch_size, static::SCAN_ITEM_LIMIT - $scanned );
				$items = $this->fetch_batch( $slug, $module, $size, $offset );

				// A module replaced through the `fakerpress.modules` filter may ignore the paging arguments and list everything.
				if ( $slug !== 'terms' && count( $items ) > $size ) {
					$items = array_slice( $items, $offset, $size );
				}

				// Such a module hands back what was already walked once only kept items are left: the end of its list.
				if ( $slug !== 'terms' ) {
					if ( $items && ! array_diff( $items, $walked ) ) {
						// Counted as a pass, so what the earlier ones found is still reported.
						$scanned += $size;
						$count    = 0;
						break;
					}

					$walked = array_merge( $walked, $items );
				}

				$count    = $this->count_batch( $slug, $items );
				$scanned += $size;

				if ( $count === 0 ) {
					break;
				}

				$results = $module::delete( $items );
				$tally   = $this->tally_deletions( $slug, is_array( $results ) ? $results : [] );

				$line['deleted']        += $tally['count']->deleted;
				$line['kept']           += $tally['count']->kept;
				$line['unconfirmed']    += $tally['count']->unconfirmed;
				$line['failed']         += $tally['count']->failed;
				$line['kept_ids']        = array_merge( $line['kept_ids'], $tally['kept_ids'] );
				$line['unconfirmed_ids'] = array_merge( $line['unconfirmed_ids'], $tally['unconfirmed_ids'] );
				$line['failed_ids']      = array_merge( $line['failed_ids'], $tally['failed_ids'] );

				$left = $tally['count']->deleted;

				if ( $slug === 'terms' ) {
					$now_listed = $this->count_items( $slug );
					$left       = $listed - $now_listed;
					$listed     = $now_listed;

					// Stale IDs dropped from the list are progress, even with nothing erased.
					$progressed = $progressed || $left > 0;
				}

				// What stayed is still in place ahead of the rest, so skip past it.
				$offset += max( 0, $count - $left );

				if ( $tally['count']->deleted > 0 ) {
					break;
				}
			}

			// Nothing listed for this module.
			if ( $scanned <= $size && $count === 0 ) {
				continue;
			}

			$attempted[]  = $line;
			$deleted     += $line['deleted'];
			$kept        += $line['kept'];
			$unconfirmed += $line['unconfirmed'];
			$failed      += $line['failed'];

			// The modules before this one were walked to the end, and what this one skipped stays in
			// place, so the next request starts here instead of walking any of that again.
			if ( $line['deleted'] > 0 ) {
				$next = [
					'module' => $slug,
					'offset' => $offset,
				];
				break;
			}

			// The budget ran out on a page that still had items, so more may follow: hand back a cursor.
			if ( $scanned >= static::SCAN_ITEM_LIMIT && $count > 0 ) {
				$next = [
					'module' => $slug,
					'offset' => $offset,
				];
				break;
			}
		}

		// Clearing stale term IDs is progress: walk the terms again from the start, since the modules
		// before them were already walked to the end.
		if ( $progressed && $next === null ) {
			$next = [
				'module' => 'terms',
				'offset' => 0,
			];
		}

		return $this->success_response(
			[
				'done'        => $deleted === 0 && $next === null,
				'next'        => $next,
				'batch'       => $attempted,
				'deleted'     => $deleted,
				'kept'        => $kept,
				'unconfirmed' => $unconfirmed,
				'failed'      => $failed,
			]
		);
	}

	/**
	 * Count the items the given module holds.
	 *
	 * @since 0.12.1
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

		return $module::count();
	}

	/**
	 * Count the items in a fetch() result.
	 *
	 * Terms are the only module that groups its IDs by taxonomy.
	 *
	 * @since 0.12.1
	 *
	 * @param string $slug  Module slug.
	 * @param array  $items Items returned by `fetch()`.
	 *
	 * @return int
	 */
	private function count_batch( string $slug, array $items ): int {
		if ( $slug !== 'terms' ) {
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
	 * @since 0.12.1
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
			case 'attachments':
				return $module::fetch(
					[
						'nopaging'       => false,
						'posts_per_page' => $batch_size,
						'offset'         => $offset,
						'no_found_rows'  => true,
						// The ID breaks ties, so items with the same date keep their place between pages.
						'orderby'        => [
							'date' => 'DESC',
							'ID'   => 'DESC',
						],
					]
				);
			case 'comments':
				return $module::fetch(
					[
						'number'  => $batch_size,
						'offset'  => $offset,
						'orderby' => [
							'comment_date_gmt' => 'DESC',
							'comment_ID'       => 'DESC',
						],
					]
				);
			case 'users':
				return $module::fetch(
					[
						'number'      => $batch_size,
						'offset'      => $offset,
						'count_total' => false,
						'orderby'     => 'ID',
					]
				);
			case 'terms':
				return $this->fetch_term_batch( $module, $batch_size, $offset );
		}

		// A target an add-on registered.
		return $module::fetch(
			[
				'number' => $batch_size,
				'offset' => $offset,
			]
		);
	}

	/**
	 * Slice the flagged terms, grouped by taxonomy, down to the batch size.
	 *
	 * @since 0.12.1
	 *
	 * @param Abstract_Module $module     Term module instance.
	 * @param int             $batch_size Maximum number of terms.
	 * @param int             $offset     Terms to skip, used to walk past kept or failed ones.
	 *
	 * @return array Term IDs grouped by taxonomy.
	 */
	private function fetch_term_batch( Abstract_Module $module, int $batch_size, int $offset = 0 ): array {
		$batch  = [];
		$listed = $module::fetch();

		// fetch() orders taxonomies and terms by where they were found, which changes as terms go, so the
		// cursor walks them by name and ID instead.
		ksort( $listed );

		foreach ( $listed as $taxonomy => $term_ids ) {
			if ( ! is_array( $term_ids ) ) {
				continue;
			}

			$term_ids = array_map( 'intval', $term_ids );
			sort( $term_ids );

			// Skip whole taxonomies before the offset, then take what is left of the batch.
			if ( $offset >= count( $term_ids ) ) {
				$offset -= count( $term_ids );
				continue;
			}

			$slice  = array_slice( $term_ids, $offset, $batch_size );
			$offset = 0;

			if ( $slice ) {
				$batch[ $taxonomy ] = $slice;
				$batch_size        -= count( $slice );
			}

			if ( $batch_size < 1 ) {
				break;
			}
		}

		return $batch;
	}

	/**
	 * Count how many deletions succeeded, were kept, or could not be erased.
	 *
	 * The modules return their results keyed by ID, some flat and some grouped by taxonomy.
	 * Anything they did not delete is checked: items FakerPress cannot confirm it generated
	 * (and the account running the erase) are unconfirmed, posts and attachments with comments
	 * FakerPress did not create are kept, and the rest failed.
	 *
	 * The IDs of the items that stayed are returned too: a resumed run sees the same items
	 * again, so the page can count each one once instead of by request.
	 *
	 * @since 0.12.1
	 *
	 * @param string $slug    Module slug.
	 * @param array  $results Results from `delete()`.
	 *
	 * @return array{count: Erase_Count, kept_ids: int[], unconfirmed_ids: int[], failed_ids: int[]} Counts and the IDs behind them.
	 */
	private function tally_deletions( string $slug, array $results ): array {
		$count           = [
			'deleted'     => 0,
			'kept'        => 0,
			'unconfirmed' => 0,
			'failed'      => 0,
		];
		$kept_ids        = [];
		$unconfirmed_ids = [];
		$failed_ids      = [];
		$is_post         = in_array( $slug, [ 'posts', 'attachments' ], true );
		$listed_terms    = null;

		array_walk_recursive(
			$results,
			function ( $value, $id ) use ( &$count, &$kept_ids, &$unconfirmed_ids, &$failed_ids, &$listed_terms, $is_post, $slug ) {
				if ( $value && ! ( $value instanceof WP_Error ) ) {
					++$count['deleted'];
					return;
				}

				if ( $this->is_unconfirmed( $slug, (int) $id, $listed_terms ) ) {
					++$count['unconfirmed'];
					$unconfirmed_ids[] = (int) $id;
					return;
				}

				if ( $is_post && Comment::has_unflagged( (int) $id ) ) {
					++$count['kept'];
					$kept_ids[] = (int) $id;
					return;
				}

				++$count['failed'];
				$failed_ids[] = (int) $id;
			}
		);

		return [
			'count'           => new Erase_Count( $count['deleted'], $count['kept'], $count['failed'], $count['unconfirmed'] ),
			'kept_ids'        => $kept_ids,
			'unconfirmed_ids' => $unconfirmed_ids,
			'failed_ids'      => $failed_ids,
		];
	}

	/**
	 * Whether an item erase kept still exists and is one FakerPress cannot confirm it generated.
	 *
	 * The account running the erase is never erased, so it counts as one too.
	 *
	 * @since 0.12.1
	 *
	 * @param string     $slug         Slug of the module the item belongs to.
	 * @param int        $id           Item ID.
	 * @param array|null $listed_terms The legacy term list, read once per batch on the first term that needs them.
	 *
	 * @return bool
	 */
	private function is_unconfirmed( string $slug, int $id, ?array &$listed_terms ): bool {
		switch ( $slug ) {
			case 'users':
				$user = get_userdata( $id );

				return $user && ( $id === get_current_user_id() || ! User::is_generated( $user ) );
			case 'comments':
				$comment = get_comment( $id );

				return $comment instanceof WP_Comment && ! Comment::is_generated( $comment );
			case 'terms':
				$term = get_term( $id );

				if ( ! $term instanceof WP_Term ) {
					return false;
				}

				$listed_terms ??= Term::get_legacy_list();

				return ! Term::is_generated( $term, $listed_terms );
			case 'posts':
			case 'attachments':
				$post = get_post( $id );

				return $post && ! Post::is_generated( $post );
		}

		return false;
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
			'force'       => [
				'description'       => __( 'Must be true: erased items skip the trash and cannot be restored.', 'fakerpress' ),
				'type'              => 'boolean',
				'required'          => true,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'rest_sanitize_boolean',
			],
			'batch_size'  => [
				'description'       => __( 'Maximum number of items to erase in this request.', 'fakerpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => 500,
				'default'           => self::DEFAULT_BATCH_SIZE,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'absint',
			],
			'next_module' => [
				'description'       => __( 'Module to resume from, as returned in `next.module` by the previous request.', 'fakerpress' ),
				'type'              => 'string',
				'enum'              => $this->registry->get_erase_targets(),
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'next_offset' => [
				'description'       => __( 'Items to skip in `next_module`, as returned in `next.offset` by the previous request.', 'fakerpress' ),
				'type'              => 'integer',
				'minimum'           => 0,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'absint',
			],
		];
	}

	/**
	 * Get the schema for the batch response, used by the POST route.
	 *
	 * The request schema for that route is inherited: the base class builds it from the
	 * endpoint args, so `batch_size`, `next_module` and `next_offset` are documented.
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
					'description' => 'Indicates if the request was successful.',
					'examples'    => [ true ],
				],
				'data'    => [
					'type'       => 'object',
					'properties' => [
						'done'        => [
							'type'        => 'boolean',
							'description' => 'Whether nothing is left that can be erased. Items reported as kept, unconfirmed or failed stay, and the run is still done when only they remain.',
							'examples'    => [ false ],
						],
						'next'        => [
							'type'        => [ 'object', 'null' ],
							'description' => 'Where to resume when the previous request ran out of its scan budget. Send these values back as `next_module` and `next_offset`; null when there is nothing to resume.',
							'properties'  => [
								'module' => [
									'type'     => 'string',
									'examples' => [ 'posts' ],
								],
								'offset' => [
									'type'     => 'integer',
									'examples' => [ 1000 ],
								],
							],
						],
						'batch'       => [
							'type'        => 'array',
							'description' => 'Modules processed in this request and their results.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'type'            => [
										'type'     => 'string',
										'examples' => [ 'posts' ],
									],
									'deleted'         => [
										'type'     => 'integer',
										'examples' => [ 100 ],
									],
									'kept'            => [
										'type'        => 'integer',
										'description' => 'Items kept because they have comments FakerPress did not create.',
										'examples'    => [ 0 ],
									],
									'unconfirmed'     => [
										'type'        => 'integer',
										'description' => 'Items kept because FakerPress may not have generated them.',
										'examples'    => [ 0 ],
									],
									'kept_ids'        => [
										'type'        => 'array',
										'description' => 'IDs of the items kept because they have comments FakerPress did not create.',
										'items'       => [
											'type' => 'integer',
										],
									],
									'unconfirmed_ids' => [
										'type'        => 'array',
										'description' => 'IDs of the items kept because FakerPress may not have generated them, or because they are the account running the erase. IDs are unique within one type only.',
										'items'       => [
											'type' => 'integer',
										],
									],
									'failed'          => [
										'type'     => 'integer',
										'examples' => [ 0 ],
									],
									'failed_ids'      => [
										'type'        => 'array',
										'description' => 'IDs of the items that could not be erased. IDs are unique within one type only.',
										'items'       => [
											'type' => 'integer',
										],
									],
								],
							],
						],
						'deleted'     => [
							'type'        => 'integer',
							'description' => 'Items erased in this request.',
							'examples'    => [ 100 ],
						],
						'kept'        => [
							'type'        => 'integer',
							'description' => 'Items kept in this request because they have comments FakerPress did not create.',
							'examples'    => [ 0 ],
						],
						'unconfirmed' => [
							'type'        => 'integer',
							'description' => 'Items kept in this request because FakerPress may not have generated them.',
							'examples'    => [ 0 ],
						],
						'failed'      => [
							'type'        => 'integer',
							'description' => 'Items that could not be erased in this request.',
							'examples'    => [ 0 ],
						],
					],
				],
			],
			'required'   => [ 'success', 'data' ],
		];
	}

	/**
	 * Document each route with its own response.
	 *
	 * The base class uses one response schema for every route, but GET `/erase/status`
	 * answers counts instead of a batch.
	 *
	 * @since 0.12.1
	 *
	 * @param array $config Route configuration.
	 *
	 * @return array
	 */
	protected function build_openapi_path_schema( array $config ): array {
		$paths = parent::build_openapi_path_schema( $config );

		if ( isset( $paths['get']['responses'][200]['content']['application/json']['schema'] ) ) {
			$paths['get']['responses'][200]['content']['application/json']['schema'] = $this->get_status_response_schema();
		}

		return $paths;
	}

	/**
	 * Get the schema for the counts response, used by the GET status route.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	private function get_status_response_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'success' => [
					'type'        => 'boolean',
					'description' => 'Indicates if the request was successful.',
					'examples'    => [ true ],
				],
				'data'    => [
					'type'       => 'object',
					'properties' => [
						'counts' => [
							'type'        => 'object',
							'description' => 'Flagged items per module, keyed by module slug.',
							'examples'    => [
								[
									'comments'    => 400,
									'posts'       => 1200,
									'attachments' => 40,
									'terms'       => 30,
									'users'       => 20,
								],
							],
						],
						'total'  => [
							'type'        => 'integer',
							'description' => 'Sum of every module count.',
							'examples'    => [ 1690 ],
						],
					],
				],
			],
			'required'   => [ 'success', 'data' ],
		];
	}
}
