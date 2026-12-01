<?php
/**
 * Deletes the items one generation run created.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Exceptions\Run_Not_Found_Exception;
use FakerPress\Exceptions\Run_Not_Finished_Exception;
use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Attachment;
use FakerPress\Module\Comment;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;

/**
 * Finds the items stamped with a run ID and deletes them in bounded batches.
 *
 * Only items that also carry the FakerPress flag are considered, so content made by hand is never touched.
 * A batch is spread over every content type, so the client can repeat the call until nothing is left.
 *
 * @since 0.11.1
 */
class Run_Eraser {

	/**
	 * The smallest batch the client may ask for.
	 *
	 * @since 0.11.1
	 *
	 * @var int
	 */
	public const MIN_BATCH_SIZE = 1;

	/**
	 * The largest batch the client may ask for.
	 *
	 * One request deletes at most this many items of each content type, so five times this at most.
	 *
	 * @since 0.11.1
	 *
	 * @var int
	 */
	public const MAX_BATCH_SIZE = 100;

	/**
	 * How many items of each content type a request deletes when the client asks for no size.
	 *
	 * @since 0.11.1
	 *
	 * @var int
	 */
	public const DEFAULT_BATCH_SIZE = 20;

	/**
	 * The run history.
	 *
	 * @since 0.11.1
	 *
	 * @var Run_Index
	 */
	protected Run_Index $run_index;

	/**
	 * Builds the eraser around the run history.
	 *
	 * @since 0.11.1
	 *
	 * @param Run_Index $run_index The run history.
	 */
	public function __construct( Run_Index $run_index ) {
		$this->run_index = $run_index;
	}

	/**
	 * Deletes one batch of the items a run created.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id     The run ID.
	 * @param int    $batch_size How many items of each content type to delete at most.
	 *
	 * @throws Run_Not_Found_Exception    When the run is not in the history.
	 * @throws Run_Not_Finished_Exception When the run still has batches to come.
	 *
	 * @return array{run_id: string, deleted: array<string, int>, deleted_total: int, remaining: int, complete: bool}
	 */
	public function erase( string $run_id, int $batch_size = self::DEFAULT_BATCH_SIZE ): array {
		$run_id = strtolower( $run_id );
		$run    = UUID::is_v7( $run_id ) ? $this->run_index->get( $run_id ) : null;

		if ( null === $run ) {
			throw new Run_Not_Found_Exception( __( 'No run matches this ID.', 'fakerpress' ) );
		}

		if ( empty( $run['finished'] ) ) {
			throw new Run_Not_Finished_Exception( __( 'This run has not finished yet, so it cannot be erased.', 'fakerpress' ) );
		}

		$batch_size = max( self::MIN_BATCH_SIZE, min( self::MAX_BATCH_SIZE, $batch_size ) );

		// Attachments and comments first: deleting a post takes its comments with it, which would make those
		// deletions fail without adding anything.
		$deleted                = [];
		$deleted['attachments'] = $this->erase_attachments( $run_id, $batch_size );
		$deleted['comments']    = $this->erase_comments( $run_id, $batch_size );
		$deleted['terms']       = $this->erase_terms( $run_id, $batch_size );
		$deleted['posts']       = $this->erase_posts( $run_id, $batch_size );
		$deleted['users']       = $this->erase_users( $run_id, $batch_size );

		$remaining = $this->count_remaining( $run_id );
		$complete  = 0 === $remaining;

		if ( $complete ) {
			$this->run_index->remove( $run_id );
		}

		return [
			'run_id'        => $run_id,
			'deleted'       => $deleted,
			'deleted_total' => array_sum( $deleted ),
			'remaining'     => $remaining,
			'complete'      => $complete,
		];
	}

	/**
	 * Counts every item the run still has, across all content types.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return int
	 */
	public function count_remaining( string $run_id ): int {
		return count( $this->find_attachments( $run_id ) )
			+ count( $this->find_comments( $run_id ) )
			+ count( $this->find_terms( $run_id ) )
			+ count( $this->find_posts( $run_id ) )
			+ count( $this->find_users( $run_id ) );
	}

	/**
	 * Deletes up to a batch of generated posts.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id     The run ID.
	 * @param int    $batch_size How many to delete at most.
	 *
	 * @return int How many were deleted.
	 */
	protected function erase_posts( string $run_id, int $batch_size ): int {
		$deleted = 0;

		foreach ( array_slice( $this->find_posts( $run_id ), 0, $batch_size ) as $post_id ) {
			if ( Post::delete( $post_id ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Deletes up to a batch of generated attachments.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id     The run ID.
	 * @param int    $batch_size How many to delete at most.
	 *
	 * @return int How many were deleted.
	 */
	protected function erase_attachments( string $run_id, int $batch_size ): int {
		$deleted = 0;

		foreach ( array_slice( $this->find_attachments( $run_id ), 0, $batch_size ) as $attachment_id ) {
			// The find query already checks both metas, but deletion is final, so check again.
			$flag = (bool) get_post_meta( $attachment_id, Attachment::get_flag(), true );
			$run  = (string) get_post_meta( $attachment_id, Abstract_Module::RUN_ID_META_KEY, true );

			if ( ! $flag || $run !== $run_id ) {
				continue;
			}

			if ( wp_delete_attachment( $attachment_id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Deletes up to a batch of generated comments.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id     The run ID.
	 * @param int    $batch_size How many to delete at most.
	 *
	 * @return int How many were deleted.
	 */
	protected function erase_comments( string $run_id, int $batch_size ): int {
		$deleted = 0;

		foreach ( array_slice( $this->find_comments( $run_id ), 0, $batch_size ) as $comment_id ) {
			if ( Comment::delete( $comment_id ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Deletes up to a batch of generated users.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id     The run ID.
	 * @param int    $batch_size How many to delete at most.
	 *
	 * @return int How many were deleted.
	 */
	protected function erase_users( string $run_id, int $batch_size ): int {
		$deleted = 0;

		foreach ( array_slice( $this->find_users( $run_id ), 0, $batch_size ) as $user_id ) {
			if ( User::delete( $user_id ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Deletes up to a batch of generated terms and forgets them in the flag option.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id     The run ID.
	 * @param int    $batch_size How many to delete at most.
	 *
	 * @return int How many were deleted.
	 */
	protected function erase_terms( string $run_id, int $batch_size ): int {
		$deleted = 0;
		$ids     = [];

		foreach ( array_slice( $this->find_terms( $run_id ), 0, $batch_size, true ) as $term_id => $taxonomy ) {
			if ( wp_delete_term( $term_id, $taxonomy ) ) {
				$ids[] = $term_id;
				++$deleted;
			}
		}

		if ( ! empty( $ids ) ) {
			Term::remove_flagged_terms( $ids );
		}

		return $deleted;
	}

	/**
	 * Finds the generated posts of a run.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return int[]
	 */
	protected function find_posts( string $run_id ): array {
		return $this->query_posts( 'any', Post::get_flag(), $run_id );
	}

	/**
	 * Finds the generated attachments of a run.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return int[]
	 */
	protected function find_attachments( string $run_id ): array {
		return $this->query_posts( 'attachment', Attachment::get_flag(), $run_id );
	}

	/**
	 * Finds the generated comments of a run.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return int[]
	 */
	protected function find_comments( string $run_id ): array {
		$query = new \WP_Comment_Query();

		$ids = $query->query(
			[
				'fields'     => 'ids',
				'number'     => 0,
				'orderby'    => 'comment_ID',
				'order'      => 'ASC',
				'meta_query' => $this->get_meta_query( Comment::get_flag(), $run_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Finds one run of generated items by its flag and run ID metas.
			]
		);

		return array_map( 'absint', $ids );
	}

	/**
	 * Finds the generated users of a run.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return int[]
	 */
	protected function find_users( string $run_id ): array {
		$query = new \WP_User_Query(
			[
				'fields'     => 'ID',
				'meta_query' => $this->get_meta_query( User::get_flag(), $run_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Finds one run of generated items by its flag and run ID metas.
			]
		);

		return array_map( 'absint', $query->get_results() );
	}

	/**
	 * Finds the generated terms of a run.
	 *
	 * Terms have no flag meta, so the run meta is narrowed down to the terms the flag option still lists.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return array<int, string> Taxonomies keyed by term ID.
	 */
	protected function find_terms( string $run_id ): array {
		$flagged = Term::get_flagged_terms();

		if ( empty( $flagged ) ) {
			return [];
		}

		$term_ids = get_terms(
			[
				'taxonomy'   => array_values( array_unique( $flagged ) ),
				'fields'     => 'ids',
				'hide_empty' => false,
				'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Finds one run of generated items by its run ID meta.
					[
						'key'   => Abstract_Module::RUN_ID_META_KEY,
						'value' => $run_id,
					],
				],
			]
		);

		if ( is_wp_error( $term_ids ) ) {
			return [];
		}

		$terms = [];

		foreach ( $term_ids as $term_id ) {
			$term_id = (int) $term_id;

			if ( isset( $flagged[ $term_id ] ) ) {
				$terms[ $term_id ] = $flagged[ $term_id ];
			}
		}

		return $terms;
	}

	/**
	 * Finds the posts of one or more post types that carry both metas.
	 *
	 * @since 0.11.1
	 *
	 * @param string $post_type The post type, or `any`.
	 * @param string $flag      The FakerPress flag meta key.
	 * @param string $run_id    The run ID.
	 *
	 * @return int[]
	 */
	protected function query_posts( string $post_type, string $flag, string $run_id ): array {
		$query = new \WP_Query(
			[
				'post_type'              => $post_type,
				'post_status'            => 'any',
				'nopaging'               => true, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.nopaging_nopaging -- One run of generated items has to be listed in full to count and delete it.
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => $this->get_meta_query( $flag, $run_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Finds one run of generated items by its flag and run ID metas.
			]
		);

		return array_map( 'absint', $query->posts );
	}

	/**
	 * Builds the meta query that matches a flagged item of a given run.
	 *
	 * @since 0.11.1
	 *
	 * @param string $flag   The FakerPress flag meta key.
	 * @param string $run_id The run ID.
	 *
	 * @return array
	 */
	protected function get_meta_query( string $flag, string $run_id ): array {
		return [
			'relation' => 'AND',
			[
				'key'   => $flag,
				'value' => true,
				'type'  => 'BINARY',
			],
			[
				'key'   => Abstract_Module::RUN_ID_META_KEY,
				'value' => $run_id,
			],
		];
	}
}
