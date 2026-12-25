<?php
/**
 * Finds the items one generation run made.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Exceptions\Run_Query_Failed;
use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Factory;

defined( 'ABSPATH' ) || exit;

/**
 * Finds and counts the items that have the FakerPress flag and the ID of a run.
 *
 * @since 0.12.2
 */
class Run_Items {

	/**
	 * Builds the finder.
	 *
	 * @since 0.12.2
	 *
	 * @param Factory $modules Module registry.
	 */
	public function __construct( protected readonly Factory $modules ) {}

	/**
	 * Finds items of a run, newest first.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type   The type of the items.
	 * @param string        $run_id The run ID.
	 * @param int           $before Only items with a lower ID.
	 * @param int           $limit  How many items at most.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return array<int, string> The post type or taxonomy of each item, empty for comments and users, keyed by item ID.
	 */
	public function find( Run_Item_Type $type, string $run_id, int $before, int $limit ): array {
		$module = $this->modules->get( $type->value );

		if ( ! $module ) {
			return [];
		}

		[ $meta, $id, $join, $subtype ] = $this->get_source( $type );

		$rows = $this->read(
			"SELECT DISTINCT run.{$id} AS id, {$subtype} AS subtype FROM {$meta} run
				INNER JOIN {$meta} flag ON flag.{$id} = run.{$id} AND flag.meta_key = %s AND flag.meta_value = '1'
				{$join}
				WHERE run.meta_key = %s AND run.meta_value = %s AND run.{$id} < %d
				ORDER BY id DESC LIMIT %d",
			[
				$module::get_flag(),
				Abstract_Module::RUN_ID_META_KEY,
				strtolower( $run_id ),
				$before,
				$limit,
			]
		);

		return array_map( 'strval', array_column( $rows, 'subtype', 'id' ) );
	}

	/**
	 * Counts the items of a run that are on the site.
	 *
	 * @since 0.12.2
	 *
	 * @param string $run_id The run ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return Run_Item_Count[] One count per type, post type and taxonomy the run has items of.
	 */
	public function count( string $run_id ): array {
		$counts = [];

		foreach ( Run_Item_Type::cases() as $type ) {
			$module = $this->modules->get( $type->value );

			if ( ! $module ) {
				continue;
			}

			[ $meta, $id, $join, $subtype ] = $this->get_source( $type );

			$rows = $this->read(
				"SELECT {$subtype} AS subtype, COUNT( DISTINCT run.{$id} ) AS items FROM {$meta} run
					INNER JOIN {$meta} flag ON flag.{$id} = run.{$id} AND flag.meta_key = %s AND flag.meta_value = '1'
					{$join}
					WHERE run.meta_key = %s AND run.meta_value = %s
					GROUP BY subtype ORDER BY items DESC, subtype",
				[
					$module::get_flag(),
					Abstract_Module::RUN_ID_META_KEY,
					strtolower( $run_id ),
				]
			);

			foreach ( $rows as $row ) {
				$counts[] = new Run_Item_Count( $type, (string) $row->subtype, (int) $row->items );
			}
		}

		return $counts;
	}

	/**
	 * Finds which of some values the items of a run have in their meta, under any key.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type   The type of the items.
	 * @param string        $run_id The run ID.
	 * @param string[]      $values Meta values to look for.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return string[] The values that were found.
	 */
	public function find_meta_values( Run_Item_Type $type, string $run_id, array $values ): array {
		[ $meta, $id, $join ] = $this->get_source( $type );

		$placeholders = implode( ', ', array_fill( 0, count( $values ), '%s' ) );

		$rows = $this->read(
			"SELECT DISTINCT found.meta_value AS value FROM {$meta} run
				INNER JOIN {$meta} found ON found.{$id} = run.{$id}
				{$join}
				WHERE run.meta_key = %s AND run.meta_value = %s AND found.meta_value IN ( {$placeholders} )",
			[
				Abstract_Module::RUN_ID_META_KEY,
				strtolower( $run_id ),
				...array_values( $values ),
			]
		);

		return array_column( $rows, 'value' );
	}

	/**
	 * Finds the items of a run directly under another one. Images and users have none that count.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type      The type of the items.
	 * @param string        $run_id    The run ID.
	 * @param int           $parent_id The item they are under.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return array<int, string> Items as `find()` returns them.
	 */
	public function find_children( Run_Item_Type $type, string $run_id, int $parent_id ): array {
		$parent = match ( $type ) {
			Run_Item_Type::COMMENTS => 'item.comment_parent',
			Run_Item_Type::POSTS    => 'item.post_parent',
			Run_Item_Type::TERMS    => 'item.parent',
			Run_Item_Type::ATTACHMENTS, Run_Item_Type::USERS => null,
		};
		$module = $this->modules->get( $type->value );

		if ( ! $parent || ! $module ) {
			return [];
		}

		[ $meta, $id, $join, $subtype ] = $this->get_source( $type );

		$rows = $this->read(
			"SELECT DISTINCT run.{$id} AS id, {$subtype} AS subtype FROM {$meta} run
				INNER JOIN {$meta} flag ON flag.{$id} = run.{$id} AND flag.meta_key = %s AND flag.meta_value = '1'
				{$join}
				WHERE run.meta_key = %s AND run.meta_value = %s AND {$parent} = %d
				ORDER BY id DESC",
			[ $module::get_flag(), Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ), $parent_id ]
		);

		return array_map( 'strval', array_column( $rows, 'subtype', 'id' ) );
	}

	/**
	 * Whether a post has child pages or uploads that are not images of the run. Revisions are part of the post.
	 *
	 * @since 0.12.2
	 *
	 * @param int    $post_id Post ID.
	 * @param string $run_id  The run ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return bool
	 */
	public function has_other_posts_under( int $post_id, string $run_id ): bool {
		global $wpdb;

		return (bool) $this->read(
			"SELECT child.ID FROM {$wpdb->posts} child
				LEFT JOIN {$wpdb->postmeta} run ON run.post_id = child.ID AND run.meta_key = %s AND run.meta_value = %s
				WHERE child.post_parent = %d AND child.post_type <> 'revision' AND ( run.meta_id IS NULL OR child.post_type <> 'attachment' ) LIMIT 1",
			[ Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ), $post_id ]
		);
	}

	/**
	 * Whether an item is in the database, past what is cached. On a network, a user who left the site is not.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type The type of the item.
	 * @param int           $id   Item ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return bool
	 */
	public function exists( Run_Item_Type $type, int $id ): bool {
		global $wpdb;

		return (bool) $this->read(
			match ( $type ) {
				Run_Item_Type::COMMENTS => "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_ID = %d",
				Run_Item_Type::POSTS, Run_Item_Type::ATTACHMENTS => "SELECT ID FROM {$wpdb->posts} WHERE ID = %d",
				Run_Item_Type::TERMS    => "SELECT term_id FROM {$wpdb->terms} WHERE term_id = %d",
				Run_Item_Type::USERS    => is_multisite()
					? "SELECT user_id FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = '{$wpdb->get_blog_prefix()}capabilities'"
					: "SELECT ID FROM {$wpdb->users} WHERE ID = %d", // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.user_meta__wpdb__users -- Only checks that the user still exists.
			},
			[ $id ]
		);
	}

	/**
	 * Runs a query and makes sure it was answered.
	 *
	 * @since 0.12.2
	 *
	 * @param string            $query A query with placeholders for `wpdb::prepare()`.
	 * @param array<int|string> $args  The value of each placeholder.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return object[] Rows.
	 */
	public function read( string $query, array $args ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( $query, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- The answer decides what gets deleted, so it is never cached. The callers only put table and column names in the query itself.

		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			throw new Run_Query_Failed( __( 'The database could not say what this run made or what uses it.', 'fakerpress' ) );
		}

		return $rows;
	}

	/**
	 * Gets the parts of the SQL that differ per type.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type The type of the items.
	 *
	 * @return string[] The meta table, its column with the item ID, the join on the items, and the column with the post type or taxonomy.
	 */
	protected function get_source( Run_Item_Type $type ): array {
		global $wpdb;

		return match ( $type ) {
			Run_Item_Type::COMMENTS    => [ $wpdb->commentmeta, 'comment_id', "INNER JOIN {$wpdb->comments} item ON item.comment_ID = run.comment_id", "''" ],
			Run_Item_Type::POSTS       => [ $wpdb->postmeta, 'post_id', "INNER JOIN {$wpdb->posts} item ON item.ID = run.post_id AND item.post_type <> 'attachment'", 'item.post_type' ],
			Run_Item_Type::ATTACHMENTS => [ $wpdb->postmeta, 'post_id', "INNER JOIN {$wpdb->posts} item ON item.ID = run.post_id AND item.post_type = 'attachment'", 'item.post_type' ],
			Run_Item_Type::TERMS       => [ $wpdb->termmeta, 'term_id', "INNER JOIN {$wpdb->term_taxonomy} item ON item.term_id = run.term_id", 'item.taxonomy' ],
			Run_Item_Type::USERS       => [
				$wpdb->usermeta,
				'user_id',
				"INNER JOIN {$wpdb->users} item ON item.ID = run.user_id" // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.user_meta__wpdb__users -- Only checks that the user still exists.
				// A network shares its users: only the members of this site count.
				. ( is_multisite() ? " INNER JOIN {$wpdb->usermeta} member ON member.user_id = run.user_id AND member.meta_key = '{$wpdb->get_blog_prefix()}capabilities'" : '' ),
				"''",
			],
		};
	}
}
