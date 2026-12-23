<?php
/**
 * Undoes one generation run.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Exceptions\Run_Query_Failed;
use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Comment;
use FakerPress\Module\Factory;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes what one run made, in batches, and keeps what the rest of the site depends on.
 *
 * The modules delete the items, so everything they refuse to delete stays here too. On top of that, an item
 * stays when deleting it would change something outside the run: WordPress deletes the comments of a post with
 * it, takes a deleted image off the posts that feature it, and moves the children of whatever it deletes.
 *
 * Items go newest first, and what depends on something goes before it. So whatever still depends on an item
 * when its turn comes is there to stay.
 *
 * @since 0.12.2
 */
class Run_Undo {

	/**
	 * Builds the undoer.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Items $items   Finds the items of a run.
	 * @param Factory   $modules Module registry.
	 * @param Run_Index $runs    The index the runs are kept in.
	 */
	public function __construct( protected Run_Items $items, protected Factory $modules, protected Run_Index $runs ) {}

	/**
	 * Undoes one batch of a run.
	 *
	 * Call it again with the `next_type` and `next_before` of the result until `next_type` is null. It keeps no
	 * state, so an undo that stopped halfway can start over.
	 *
	 * @since 0.12.2
	 *
	 * @param string         $run_id The run ID.
	 * @param int            $limit  How many items to go through.
	 * @param ?Run_Item_Type $type   Type to resume at. Null starts from the beginning.
	 * @param int            $before Resume below this ID.
	 *
	 * @throws Run_Query_Failed When the database could not say what the run made or what uses it.
	 *
	 * @return Run_Undo_Batch
	 */
	public function undo_batch( string $run_id, int $limit, ?Run_Item_Type $type = null, int $before = PHP_INT_MAX ): Run_Undo_Batch {
		// A closed run takes no more batches, so a tab that still generates cannot add to it meanwhile.
		$this->runs->finish( $run_id );

		$deleted = [];
		$kept    = [];
		$types   = Run_Item_Type::cases();
		$start   = (int) array_search( $type ?? $types[0], $types, true );

		foreach ( array_slice( $types, $start ) as $current ) {
			$items  = $this->items->find( $current, $run_id, $before, $limit );
			$in_use = $this->find_in_use( $current, array_keys( $items ), $run_id );

			foreach ( $items as $id => $subtype ) {
				$reason = $in_use[ $id ] ?? $this->find_dependents( $current, $id, $run_id ) ?? $this->delete( $current, $id, $subtype );

				if ( $reason === null ) {
					$deleted[ $current->value ] = ( $deleted[ $current->value ] ?? 0 ) + 1;
					continue;
				}

				$kept[ $current->value ][ $reason->value ][] = $id;
			}

			$limit -= count( $items );

			if ( $limit < 1 ) {
				return new Run_Undo_Batch( $deleted, $kept, $current, (int) array_key_last( $items ) );
			}

			$before = PHP_INT_MAX;
		}

		return new Run_Undo_Batch( $deleted, $kept );
	}

	/**
	 * Deletes one item through its module.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type    The type of the item.
	 * @param int           $id      Item ID.
	 * @param string        $subtype The taxonomy of a term.
	 *
	 * @return ?Kept_Reason Why the item is still there, or null when it is gone.
	 */
	protected function delete( Run_Item_Type $type, int $id, string $subtype ): ?Kept_Reason {
		$module = $this->modules->get( $type->value );
		$module::delete( $type === Run_Item_Type::TERMS ? [ $subtype => [ $id ] ] : $id );

		// Whether the item is gone, not what delete() returned: plugins can filter that.
		$item = match ( $type ) {
			Run_Item_Type::COMMENTS             => get_comment( $id ),
			Run_Item_Type::POSTS, Run_Item_Type::ATTACHMENTS => get_post( $id ),
			Run_Item_Type::TERMS                => get_term( $id, $subtype ),
			Run_Item_Type::USERS                => is_user_member_of_blog( $id ) ? get_userdata( $id ) : null,
		};

		if ( $type === Run_Item_Type::USERS && $id === get_current_user_id() ) {
			return Kept_Reason::CURRENT_USER;
		}

		$is_generated = match ( true ) {
			$item instanceof \WP_Comment => Comment::is_generated( $item ),
			$item instanceof \WP_Post    => Post::is_generated( $item ),
			$item instanceof \WP_Term    => Term::is_generated( $item, [] ),
			$item instanceof \WP_User    => User::is_generated( $item ),
			// A term of a taxonomy whose plugin is off cannot be loaded, but it is still there.
			is_wp_error( $item )         => true,
			default                      => null,
		};

		return match ( $is_generated ) {
			null  => null,
			true  => Kept_Reason::FAILED,
			false => Kept_Reason::NOT_CONFIRMED,
		};
	}

	/**
	 * Finds what is attached to an item or nested under it, and stays.
	 *
	 * A child from this run with a higher ID already had its turn, so it stays as well.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type   The type of the item.
	 * @param int           $id     Item ID.
	 * @param string        $run_id The run ID.
	 *
	 * @return ?Kept_Reason The reason to keep the item, or null when nothing depends on it.
	 */
	protected function find_dependents( Run_Item_Type $type, int $id, string $run_id ): ?Kept_Reason {
		global $wpdb;

		$run = [ Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ), $id, $id ];

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Decides what gets deleted right after, so it has to match what is in the tables.
		switch ( $type ) {
			case Run_Item_Type::COMMENTS:
				$child = $this->items->read(
					$wpdb->prepare(
						"SELECT child.comment_ID FROM {$wpdb->comments} child
						LEFT JOIN {$wpdb->commentmeta} run ON run.comment_id = child.comment_ID AND run.meta_key = %s AND run.meta_value = %s
						WHERE child.comment_parent = %d AND ( run.meta_id IS NULL OR child.comment_ID > %d ) LIMIT 1",
						$run
					)
				);

				return $child ? Kept_Reason::HAS_CHILDREN : null;
			case Run_Item_Type::POSTS:
			case Run_Item_Type::ATTACHMENTS:
				// The comments of this run had their turn, so any that is left stays.
				if ( $this->items->read( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d LIMIT 1", $id ) ) ) {
					return Kept_Reason::HAS_COMMENTS;
				}

				// Revisions are part of the post, and the images of this run have their turn after the posts.
				$child = $this->items->read(
					$wpdb->prepare(
						"SELECT child.ID FROM {$wpdb->posts} child
						LEFT JOIN {$wpdb->postmeta} run ON run.post_id = child.ID AND run.meta_key = %s AND run.meta_value = %s
						WHERE child.post_parent = %d AND child.post_type <> 'revision' AND ( run.meta_id IS NULL OR ( child.ID > %d AND child.post_type <> 'attachment' ) ) LIMIT 1",
						$run
					)
				);

				return $child ? Kept_Reason::HAS_CHILDREN : null;
			case Run_Item_Type::TERMS:
				$used = $this->items->read(
					$wpdb->prepare(
						"SELECT used.object_id FROM {$wpdb->term_relationships} used
						INNER JOIN {$wpdb->term_taxonomy} term ON term.term_taxonomy_id = used.term_taxonomy_id
						WHERE term.term_id = %d LIMIT 1",
						$id
					)
				);

				if ( $used ) {
					return Kept_Reason::IN_USE;
				}

				$child = $this->items->read(
					$wpdb->prepare(
						"SELECT child.term_id FROM {$wpdb->term_taxonomy} child
						LEFT JOIN {$wpdb->termmeta} run ON run.term_id = child.term_id AND run.meta_key = %s AND run.meta_value = %s
						WHERE child.parent = %d AND ( run.meta_id IS NULL OR child.term_id > %d ) LIMIT 1",
						$run
					)
				);

				return $child ? Kept_Reason::HAS_CHILDREN : null;
			case Run_Item_Type::USERS:
				$owned = $this->items->read( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_author = %d LIMIT 1", $id ) );

				return $owned ? Kept_Reason::OWNS_CONTENT : null;
		}
		// phpcs:enable
	}

	/**
	 * Finds the images and users that content on the site refers to.
	 *
	 * The columns searched here have no index, so each is searched once per batch, not once per item.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type   The type of the item.
	 * @param int[]         $ids    Item IDs.
	 * @param string        $run_id The run ID.
	 *
	 * @return array<int, Kept_Reason> The reason to keep each item that is referred to, keyed by item ID.
	 */
	protected function find_in_use( Run_Item_Type $type, array $ids, string $run_id ): array {
		global $wpdb;

		if ( ! $ids || ! in_array( $type, [ Run_Item_Type::ATTACHMENTS, Run_Item_Type::USERS ], true ) ) {
			return [];
		}

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Decides what gets deleted right after, so it has to match what is in the tables. $placeholders only holds placeholders.
		if ( $type === Run_Item_Type::USERS ) {
			$authors = $this->items->read( $wpdb->prepare( "SELECT DISTINCT user_id AS id FROM {$wpdb->comments} WHERE user_id IN ( {$placeholders} )", $ids ) );

			return array_fill_keys( array_map( 'intval', array_column( $authors, 'id' ) ), Kept_Reason::OWNS_CONTENT );
		}

		$featured = $this->items->read( $wpdb->prepare( "SELECT DISTINCT meta_value AS id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ( {$placeholders} )", $ids ) );
		$in_use   = array_fill_keys( array_map( 'intval', array_column( $featured, 'id' ) ), Kept_Reason::IN_USE );
		$names    = [];

		// What the run made on the side for an item that stays, such as the avatar of a user, stays with it.
		$values = array_combine( $ids, $ids ) + array_flip( array_filter( array_combine( $ids, array_map( 'wp_get_attachment_url', $ids ) ) ) );

		foreach ( Run_Item_Type::cases() as $holder ) {
			// The images themselves have their turn now, so none of them is a reason to keep another.
			if ( $holder === Run_Item_Type::ATTACHMENTS ) {
				continue;
			}

			foreach ( $this->items->find_meta_values( $holder, $run_id, array_map( 'strval', array_keys( $values ) ) ) as $value ) {
				// The database compares text more loosely than PHP does.
				if ( isset( $values[ $value ] ) ) {
					$in_use[ $values[ $value ] ] = Kept_Reason::IN_USE;
				}
			}
		}

		foreach ( array_diff( $ids, array_keys( $in_use ) ) as $id ) {
			// The part of the file name every size of the image has.
			$name = preg_replace( '/(?:-(?:scaled|rotated|e\d+))+$/D', '', pathinfo( (string) get_post_meta( $id, '_wp_attached_file', true ), PATHINFO_FILENAME ) );

			if ( $name !== '' ) {
				$names[ $id ] = '%' . $wpdb->esc_like( $name ) . '%';
			}
		}

		if ( ! $names ) {
			return $in_use;
		}

		// Generated posts reuse the images of earlier runs. Only posts made or changed since the images can have them.
		$columns = implode( ', ', array_map( static fn( int $id ): string => "MAX( post_content LIKE %s ) AS image_{$id}", array_keys( $names ) ) );
		$found   = $this->items->read(
			$wpdb->prepare(
				"SELECT {$columns} FROM {$wpdb->posts} WHERE ID > %d OR post_modified_gmt >= %s",
				...array_values( $names ),
				...[ min( array_keys( $names ) ), gmdate( 'Y-m-d H:i:s', intdiv( (int) UUID::timestamp_ms( $run_id ), 1000 ) ) ]
			)
		);

		foreach ( array_keys( $names ) as $id ) {
			if ( ! empty( $found[0]->{"image_{$id}"} ) ) {
				$in_use[ $id ] = Kept_Reason::IN_USE;
			}
		}
		// phpcs:enable

		return $in_use;
	}
}
