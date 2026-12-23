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

		switch ( $type ) {
			case Run_Item_Type::COMMENTS:
				$child = $this->items->read(
					"SELECT child.comment_ID FROM {$wpdb->comments} child
						LEFT JOIN {$wpdb->commentmeta} run ON run.comment_id = child.comment_ID AND run.meta_key = %s AND run.meta_value = %s
						WHERE child.comment_parent = %d AND ( run.meta_id IS NULL OR child.comment_ID > %d ) LIMIT 1",
					$run
				);

				return $child ? Kept_Reason::HAS_CHILDREN : null;
			case Run_Item_Type::POSTS:
			case Run_Item_Type::ATTACHMENTS:
				if ( $this->items->read( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d LIMIT 1", [ $id ] ) ) {
					return Kept_Reason::HAS_COMMENTS;
				}

				$child = $this->items->read(
					"SELECT child.ID FROM {$wpdb->posts} child
						LEFT JOIN {$wpdb->postmeta} run ON run.post_id = child.ID AND run.meta_key = %s AND run.meta_value = %s
						WHERE child.post_parent = %d AND child.post_type <> 'revision' AND ( run.meta_id IS NULL OR ( child.ID > %d AND child.post_type <> 'attachment' ) ) LIMIT 1",
					$run
				);

				return $child ? Kept_Reason::HAS_CHILDREN : null;
			case Run_Item_Type::TERMS:
				$used = $this->items->read(
					"SELECT used.object_id FROM {$wpdb->term_relationships} used
						INNER JOIN {$wpdb->term_taxonomy} term ON term.term_taxonomy_id = used.term_taxonomy_id
						WHERE term.term_id = %d LIMIT 1",
					[ $id ]
				);

				if ( $used ) {
					return Kept_Reason::IN_USE;
				}

				$child = $this->items->read(
					"SELECT child.term_id FROM {$wpdb->term_taxonomy} child
						LEFT JOIN {$wpdb->termmeta} run ON run.term_id = child.term_id AND run.meta_key = %s AND run.meta_value = %s
						WHERE child.parent = %d AND ( run.meta_id IS NULL OR child.term_id > %d ) LIMIT 1",
					$run
				);

				return $child ? Kept_Reason::HAS_CHILDREN : null;
			case Run_Item_Type::USERS:
				$owned = $this->items->read( "SELECT ID FROM {$wpdb->posts} WHERE post_author = %d LIMIT 1", [ $id ] );

				return $owned ? Kept_Reason::OWNS_CONTENT : null;
		}
	}

	/**
	 * Finds the images and users that content on the site refers to.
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

		if ( $type === Run_Item_Type::USERS ) {
			$authors = $this->items->read( "SELECT DISTINCT user_id AS id FROM {$wpdb->comments} WHERE user_id IN ( {$placeholders} )", $ids );

			return array_fill_keys( array_map( 'intval', array_column( $authors, 'id' ) ), Kept_Reason::OWNS_CONTENT );
		}

		$featured = $this->items->read( "SELECT DISTINCT meta_value AS id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ( {$placeholders} )", $ids );
		$in_use   = array_fill_keys( array_map( 'intval', array_column( $featured, 'id' ) ), Kept_Reason::IN_USE );
		$names    = [];

		$values = $this->get_meta_values_of_images( $ids );

		foreach ( Run_Item_Type::cases() as $holder ) {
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
			$name = $this->get_name_all_sizes_share( $id );

			if ( $name !== '' ) {
				$names[ $id ] = '%' . $wpdb->esc_like( $name ) . '%';
			}
		}

		if ( ! $names ) {
			return $in_use;
		}

		$first_image_id  = min( array_keys( $names ) );
		$run_started_gmt = gmdate( 'Y-m-d H:i:s', intdiv( (int) UUID::timestamp_ms( $run_id ), 1000 ) );

		$columns = implode( ', ', array_map( static fn( int $id ): string => "MAX( post_content LIKE %s ) AS image_{$id}", array_keys( $names ) ) );
		$found   = $this->items->read(
			"SELECT {$columns} FROM {$wpdb->posts} WHERE ID > %d OR post_modified_gmt >= %s",
			[ ...array_values( $names ), $first_image_id, $run_started_gmt ]
		);

		foreach ( array_keys( $names ) as $id ) {
			if ( ! empty( $found[0]->{"image_{$id}"} ) ) {
				$in_use[ $id ] = Kept_Reason::IN_USE;
			}
		}

		return $in_use;
	}

	/**
	 * Gets the part of the file name that every size of an image has.
	 *
	 * @since 0.12.2
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return string The name without its extension, empty when the attachment has no file.
	 */
	protected function get_name_all_sizes_share( int $id ): string {
		$name = pathinfo( (string) get_post_meta( $id, '_wp_attached_file', true ), PATHINFO_FILENAME );

		return (string) preg_replace( '/(?:-(?:scaled|rotated|e\d+))+$/D', '', $name );
	}

	/**
	 * Gets the values a meta field that holds one of these images can have: its ID or its address.
	 *
	 * @since 0.12.2
	 *
	 * @param int[] $ids Attachment IDs.
	 *
	 * @return array<int|string, int> Attachment IDs keyed by meta value.
	 */
	protected function get_meta_values_of_images( array $ids ): array {
		$values = array_combine( $ids, $ids );

		foreach ( $ids as $id ) {
			$url = wp_get_attachment_url( $id );

			if ( $url ) {
				$values[ $url ] = $id;
			}
		}

		return $values;
	}
}
