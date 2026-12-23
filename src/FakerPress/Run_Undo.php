<?php
/**
 * Undoes one generation run.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Exceptions\Run_Query_Failed;
use FakerPress\Exceptions\Run_Undo_Stopped;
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
	 * How many items of the current batch were deleted, by type.
	 *
	 * @since 0.12.2
	 *
	 * @var array<string, int>
	 */
	protected array $deleted = [];

	/**
	 * IDs of the items the current batch kept, by type and `Kept_Reason` value.
	 *
	 * @since 0.12.2
	 *
	 * @var array<string, array<string, int[]>>
	 */
	protected array $kept = [];

	/**
	 * The items that had their turn in the current batch, by type and ID.
	 *
	 * @since 0.12.2
	 *
	 * @var array<string, array<int, true>>
	 */
	protected array $handled = [];

	/**
	 * Builds the undoer.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Items   $items   Finds the items of a run.
	 * @param Factory     $modules Module registry.
	 * @param Run_Index   $runs    The index the runs are kept in.
	 * @param Image_Usage $images  Finds the images something uses.
	 */
	public function __construct(
		protected readonly Run_Items $items,
		protected readonly Factory $modules,
		protected readonly Run_Index $runs,
		protected readonly Image_Usage $images
	) {}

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
	 * @throws Run_Undo_Stopped When an error stopped the batch, with what it did before that.
	 *
	 * @return Run_Undo_Batch
	 */
	public function undo_batch( string $run_id, int $limit, ?Run_Item_Type $type = null, int $before = PHP_INT_MAX ): Run_Undo_Batch {
		$this->deleted = [];
		$this->kept    = [];
		$this->handled = [];

		$types = Run_Item_Type::cases();
		$start = (int) array_search( $type ?? $types[0], $types, true );

		try {
			$this->runs->finish( $run_id );

			foreach ( array_slice( $types, $start ) as $current ) {
				$items = $this->items->find( $current, $run_id, $before, $limit );
				$this->undo_items( $current, $items, $run_id );

				$limit -= count( $items );

				if ( $limit < 1 ) {
					return new Run_Undo_Batch( $this->deleted, $this->kept, $current, (int) array_key_last( $items ) );
				}

				$before = PHP_INT_MAX;
			}
		} catch ( \Throwable $error ) {
			throw new Run_Undo_Stopped( new Run_Undo_Batch( $this->deleted, $this->kept ), $error );
		}

		return new Run_Undo_Batch( $this->deleted, $this->kept );
	}

	/**
	 * Undoes items of one type.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type      $type   The type of the items.
	 * @param array<int, string> $items  Items from `Run_Items::find()`.
	 * @param string             $run_id The run ID.
	 *
	 * @throws \Throwable When the database or a delete hook failed.
	 *
	 * @return void
	 */
	protected function undo_items( Run_Item_Type $type, array $items, string $run_id ): void {
		$items   = array_diff_key( $items, $this->handled[ $type->value ] ?? [] );
		$ids     = array_keys( $items );
		$shown   = [];
		$holders = [];

		if ( $ids && $type === Run_Item_Type::POSTS ) {
			$galleries = $this->images->find_shown_posts( $ids, $run_id );
			$shown     = $galleries->used;
			$holders   = $galleries->holders;
		}

		if ( $ids && $type === Run_Item_Type::ATTACHMENTS ) {
			$holders = $this->images->find_holders( $ids, $run_id );
		}

		$items += array_fill_keys( array_merge( [], ...array_values( $holders ) ), '' );
		$in_use = $this->find_in_use( $type, array_keys( $items ), $run_id ) + array_fill_keys( $shown, Kept_Reason::IN_USE );

		foreach ( $items as $id => $subtype ) {
			$this->undo_item( $type, $id, $subtype, $run_id, $in_use, $holders );
		}
	}

	/**
	 * Undoes one item, after the images that hold it, the posts that show its uploads and what the run nested under
	 * it. If one of those is still there, for whatever reason, the item stays too.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type           $type    The type of the item.
	 * @param int                     $id      Item ID.
	 * @param string                  $subtype Its post type or taxonomy.
	 * @param string                  $run_id  The run ID.
	 * @param array<int, Kept_Reason> $in_use  Reasons from `find_in_use()`.
	 * @param array<int, int[]>       $holders Items of the run that hold or show another one, from `Image_Usage`.
	 *
	 * @throws \Throwable When the database or a delete hook failed.
	 *
	 * @return void
	 */
	protected function undo_item( Run_Item_Type $type, int $id, string $subtype, string $run_id, array $in_use, array $holders ): void {
		if ( isset( $this->handled[ $type->value ][ $id ] ) ) {
			return;
		}

		$this->handled[ $type->value ][ $id ] = true;

		foreach ( $holders[ $id ] ?? [] as $holder ) {
			$this->undo_item( $type, $holder, $subtype, $run_id, $in_use, $holders );

			if ( $this->items->exists( $type, $holder ) ) {
				$in_use[ $id ] = Kept_Reason::IN_USE;
			}
		}

		$this->undo_items( $type, $this->items->find_children( $type, $run_id, $id ), $run_id );

		try {
			$reason = $in_use[ $id ] ?? $this->find_dependents( $type, $id, $run_id ) ?? $this->delete( $type, $id, $subtype );
		} catch ( \Throwable $error ) {
			// A hook can fail after WordPress deleted the item.
			if ( ! $this->items->exists( $type, $id ) ) {
				$this->deleted[ $type->value ] = ( $this->deleted[ $type->value ] ?? 0 ) + 1;
			}

			throw $error;
		}

		if ( $reason === null ) {
			$this->deleted[ $type->value ] = ( $this->deleted[ $type->value ] ?? 0 ) + 1;
			return;
		}

		$this->kept[ $type->value ][ $reason->value ][] = $id;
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
		if ( $type === Run_Item_Type::USERS && $id === get_current_user_id() ) {
			return Kept_Reason::CURRENT_USER;
		}

		$module = $this->modules->get( $type->value );
		$module::delete( $type === Run_Item_Type::TERMS ? [ $subtype => [ $id ] ] : $id );

		// Whether the item is gone, not what delete() returned: plugins can filter that.
		$item = match ( $type ) {
			Run_Item_Type::COMMENTS => get_comment( $id ),
			Run_Item_Type::POSTS, Run_Item_Type::ATTACHMENTS => get_post( $id ),
			Run_Item_Type::TERMS    => get_term( $id, $subtype ),
			Run_Item_Type::USERS    => is_user_member_of_blog( $id ) ? get_userdata( $id ) : null,
		};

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
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return ?Kept_Reason The reason to keep the item, or null when nothing depends on it.
	 */
	protected function find_dependents( Run_Item_Type $type, int $id, string $run_id ): ?Kept_Reason {
		global $wpdb;

		switch ( $type ) {
			case Run_Item_Type::COMMENTS:
				return $this->items->read( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_parent = %d LIMIT 1", [ $id ] ) ? Kept_Reason::HAS_CHILDREN : null;
			case Run_Item_Type::POSTS:
			case Run_Item_Type::ATTACHMENTS:
				if ( $this->items->read( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d LIMIT 1", [ $id ] ) ) {
					return Kept_Reason::HAS_COMMENTS;
				}

				return $this->items->has_other_posts_under( $id, $run_id ) ? Kept_Reason::HAS_CHILDREN : null;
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

				return $this->items->read( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE parent = %d LIMIT 1", [ $id ] ) ? Kept_Reason::HAS_CHILDREN : null;
			case Run_Item_Type::USERS:
				if ( $this->items->read( "SELECT ID FROM {$wpdb->posts} WHERE post_author = %d LIMIT 1", [ $id ] ) ) {
					return Kept_Reason::OWNS_CONTENT;
				}

				return $this->items->read( "SELECT link_id FROM {$wpdb->links} WHERE link_owner = %d LIMIT 1", [ $id ] ) ? Kept_Reason::OWNS_CONTENT : null;
		}
	}

	/**
	 * Finds the items that something on the site refers to, for the lookups that go through a whole table.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type   The type of the items.
	 * @param int[]         $ids    Item IDs.
	 * @param string        $run_id The run ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return array<int, Kept_Reason> The reason to keep each item that is referred to, keyed by item ID.
	 */
	protected function find_in_use( Run_Item_Type $type, array $ids, string $run_id ): array {
		if ( ! $ids ) {
			return [];
		}

		$found = match ( $type ) {
			Run_Item_Type::COMMENTS    => [],
			Run_Item_Type::POSTS       => array_merge( $this->find_in_menus( 'post_type', $ids ), $this->find_in_page_settings( $ids ) ),
			Run_Item_Type::TERMS       => $this->find_in_menus( 'taxonomy', $ids ),
			Run_Item_Type::USERS       => $this->find_commenters( $ids ),
			Run_Item_Type::ATTACHMENTS => array_merge( $this->images->find_used( $ids, $run_id ), $this->find_in_menus( 'post_type', $ids ) ),
		};

		return array_fill_keys( $found, $type === Run_Item_Type::USERS ? Kept_Reason::OWNS_CONTENT : Kept_Reason::IN_USE );
	}

	/**
	 * Finds the pages the site's settings name, such as the homepage or a page a plugin asks for. WordPress resets
	 * its own settings when the page is deleted.
	 *
	 * @since 0.12.2
	 *
	 * @param int[] $ids Post IDs.
	 *
	 * @return int[] The IDs a setting names.
	 */
	protected function find_in_page_settings( array $ids ): array {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%s' ) );
		$rows         = $this->items->read(
			"SELECT option_value AS id FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_value IN ( {$placeholders} )",
			[ '%page%', '%per_page%', ...$ids ]
		);

		return array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * Finds the items a navigation menu links to. WordPress deletes the item of a classic menu with what it links to,
	 * and leaves the link of a Navigation block out of the page.
	 *
	 * @since 0.12.2
	 *
	 * @param string $kind What the menu items link to, `post_type` or `taxonomy`.
	 * @param int[]  $ids  Item IDs.
	 *
	 * @return int[] The IDs a menu links to.
	 */
	protected function find_in_menus( string $kind, array $ids ): array {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%s' ) );
		$rows         = $this->items->read(
			"SELECT DISTINCT target.meta_value AS id FROM {$wpdb->postmeta} target
				INNER JOIN {$wpdb->postmeta} kind ON kind.post_id = target.post_id AND kind.meta_key = '_menu_item_type' AND kind.meta_value = %s
				WHERE target.meta_key = '_menu_item_object_id' AND target.meta_value IN ( {$placeholders} )",
			[ $kind, ...$ids ]
		);
		$linked       = array_map( 'intval', array_column( $rows, 'id' ) );
		$blocks       = $this->items->read(
			"SELECT post_content AS value FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_content LIKE CAST( %s AS BINARY )",
			[ '%<!-- wp:navigation-%' ]
		);

		foreach ( $blocks as $block ) {
			$linked = array_merge( $linked, $this->get_navigation_links( parse_blocks( $block->value ), str_replace( '_', '-', $kind ) ) );
		}

		return array_values( array_intersect( $ids, $linked ) );
	}

	/**
	 * Gets the IDs the links of Navigation blocks go to, those inside other blocks included.
	 *
	 * @since 0.12.2
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @param string  $kind   What the links go to, `post-type` or `taxonomy`.
	 *
	 * @return int[]
	 */
	protected function get_navigation_links( array $blocks, string $kind ): array {
		$ids = [];

		foreach ( $blocks as $block ) {
			$is_link = in_array( $block['blockName'], [ 'core/navigation-link', 'core/navigation-submenu' ], true );

			if ( $is_link && ( $block['attrs']['kind'] ?? $kind ) === $kind ) {
				$ids[] = (int) ( $block['attrs']['id'] ?? 0 );
			}

			$ids = array_merge( $ids, $this->get_navigation_links( $block['innerBlocks'], $kind ) );
		}

		return $ids;
	}

	/**
	 * Finds the users who wrote a comment while signed in.
	 *
	 * @since 0.12.2
	 *
	 * @param int[] $ids User IDs.
	 *
	 * @return int[] The IDs of the users who did.
	 */
	protected function find_commenters( array $ids ): array {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $this->items->read( "SELECT DISTINCT user_id AS id FROM {$wpdb->comments} WHERE user_id IN ( {$placeholders} )", $ids );

		return array_map( 'intval', array_column( $rows, 'id' ) );
	}
}
