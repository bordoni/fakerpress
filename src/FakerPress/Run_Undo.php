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
	 * @param string         $run_id   The run ID.
	 * @param int            $limit    How many items to go through.
	 * @param ?Run_Item_Type $type     Type to resume at. Null starts from the beginning.
	 * @param int            $before   Resume below this ID.
	 * @param int[]          $settings IDs of the posts and images the site's settings name, such as the homepage.
	 *
	 * @throws Run_Undo_Stopped When an error stopped the batch, with what it did before that.
	 *
	 * @return Run_Undo_Batch
	 */
	public function undo_batch( string $run_id, int $limit, ?Run_Item_Type $type = null, int $before = PHP_INT_MAX, array $settings = [] ): Run_Undo_Batch {
		$this->deleted = [];
		$this->kept    = [];
		$this->handled = [];

		$types = Run_Item_Type::cases();
		$start = (int) array_search( $type ?? $types[0], $types, true );

		try {
			$this->runs->finish( $run_id );

			foreach ( array_slice( $types, $start ) as $current ) {
				$items = $this->items->find( $current, $run_id, $before, $limit );
				$this->undo_items( $current, $items, $run_id, $settings );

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
	 * Undoes items of one type, each after what the run nested under it.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type      $type     The type of the items.
	 * @param array<int, string> $items    Items from `Run_Items::find()`.
	 * @param string             $run_id   The run ID.
	 * @param int[]              $settings IDs of the posts and images the site's settings name.
	 *
	 * @throws \Throwable When the database or a delete hook failed.
	 *
	 * @return void
	 */
	protected function undo_items( Run_Item_Type $type, array $items, string $run_id, array $settings ): void {
		$items  = array_diff_key( $items, $this->handled[ $type->value ] ?? [] );
		$in_use = $this->find_in_use( $type, array_keys( $items ), $run_id, $settings );

		foreach ( $items as $id => $subtype ) {
			if ( isset( $this->handled[ $type->value ][ $id ] ) ) {
				continue;
			}

			$this->handled[ $type->value ][ $id ] = true;
			$this->undo_items( $type, $this->items->find_children( $type, $run_id, $id ), $run_id, $settings );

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
				continue;
			}

			$this->kept[ $type->value ][ $reason->value ][] = $id;
		}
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
	 * @param Run_Item_Type $type     The type of the items.
	 * @param int[]         $ids      Item IDs.
	 * @param string        $run_id   The run ID.
	 * @param int[]         $settings IDs of the posts and images the site's settings name.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return array<int, Kept_Reason> The reason to keep each item that is referred to, keyed by item ID.
	 */
	protected function find_in_use( Run_Item_Type $type, array $ids, string $run_id, array $settings ): array {
		if ( ! $ids ) {
			return [];
		}

		$found = match ( $type ) {
			Run_Item_Type::COMMENTS    => [],
			Run_Item_Type::POSTS       => array_merge( $this->find_in_menus( 'post_type', $ids ), $settings ),
			Run_Item_Type::TERMS       => $this->find_in_menus( 'taxonomy', $ids ),
			Run_Item_Type::USERS       => $this->find_commenters( $ids ),
			Run_Item_Type::ATTACHMENTS => $this->find_images_in_use( $ids, $run_id, $settings ),
		};

		return array_fill_keys( $found, $type === Run_Item_Type::USERS ? Kept_Reason::OWNS_CONTENT : Kept_Reason::IN_USE );
	}

	/**
	 * Finds the images something uses, those in the meta of another image of the run that stays included.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids      Attachment IDs.
	 * @param string $run_id   The run ID.
	 * @param int[]  $settings IDs of the posts and images the site's settings name.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[] The IDs of the images that are used.
	 */
	protected function find_images_in_use( array $ids, string $run_id, array $settings ): array {
		$images  = $ids;
		$holders = [];

		// An image can hold one that holds another, and each can be in a batch of its own.
		for ( $next = $ids; $next; ) {
			$found    = $this->images->find_holders( $next, $run_id );
			$next     = array_values( array_diff( array_unique( array_merge( [], ...array_values( $found ) ) ), $images ) );
			$images   = array_merge( $images, $next );
			$holders += $found;
		}

		$used  = array_merge( $this->images->find_used( $images, $run_id ), $this->find_in_menus( 'post_type', $images ), $settings );
		$stays = $used;

		foreach ( array_unique( array_merge( [], ...array_values( $holders ) ) ) as $holder ) {
			if ( $this->find_dependents( Run_Item_Type::ATTACHMENTS, $holder, $run_id ) ) {
				$stays[] = $holder;
			}
		}

		do {
			$held  = array_keys( array_filter( $holders, static fn( array $by ): bool => (bool) array_intersect( $by, $stays ) ) );
			$new   = array_diff( $held, $used );
			$used  = array_merge( $used, $new );
			$stays = array_merge( $stays, $new );
		} while ( $new );

		return array_intersect( $ids, $used );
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
		$has_id       = implode( ' OR ', array_fill( 0, count( $ids ), 'post_content LIKE %s' ) );
		$blocks       = $this->items->read(
			"SELECT post_content AS value FROM {$wpdb->posts} WHERE post_type IN ( 'wp_navigation', 'wp_template', 'wp_template_part' ) AND ( {$has_id} )",
			array_map( static fn( int $id ): string => '%"id":' . $id . '%', $ids )
		);

		foreach ( $blocks as $block ) {
			preg_match_all( '/<!-- wp:navigation-(?:link|submenu) (\{.*?\}) \/?-->/s', $block->value, $links );

			foreach ( $links[1] as $link ) {
				$link = json_decode( $link, true );

				if ( ( $link['kind'] ?? '' ) === str_replace( '_', '-', $kind ) ) {
					$linked[] = (int) ( $link['id'] ?? 0 );
				}
			}
		}

		return array_intersect( $ids, $linked );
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
