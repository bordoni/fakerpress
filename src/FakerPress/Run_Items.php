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
 * Reads the tables directly: the WordPress queries leave out some statuses, post types and taxonomies, and any
 * plugin can filter them. The ID on the items is all it needs, so it also works for a run the index dropped.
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
	public function __construct( protected Factory $modules ) {}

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
		global $wpdb;

		$module = $this->modules->get( $type->value );

		if ( ! $module ) {
			return [];
		}

		[ $meta, $id, $join, $subtype ] = $this->get_source( $type );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- The names all come from get_source(), and the result decides what gets deleted, so it is never cached.
		$rows = $this->read(
			$wpdb->prepare(
				"SELECT DISTINCT run.{$id} AS id, {$subtype} AS subtype FROM {$meta} run
				INNER JOIN {$meta} flag ON flag.{$id} = run.{$id} AND flag.meta_key = %s AND flag.meta_value = '1'
				{$join}
				WHERE run.meta_key = %s AND run.meta_value = %s AND run.{$id} < %d
				ORDER BY id DESC LIMIT %d",
				$module::get_flag(),
				Abstract_Module::RUN_ID_META_KEY,
				strtolower( $run_id ),
				$before,
				$limit
			)
		);
		// phpcs:enable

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
		global $wpdb;

		$counts = [];

		foreach ( Run_Item_Type::cases() as $type ) {
			$module = $this->modules->get( $type->value );

			if ( ! $module ) {
				continue;
			}

			[ $meta, $id, $join, $subtype ] = $this->get_source( $type );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- The names all come from get_source(), and the count changes with every batch of an undo.
			$rows = $this->read(
				$wpdb->prepare(
					"SELECT {$subtype} AS subtype, COUNT( DISTINCT run.{$id} ) AS items FROM {$meta} run
					INNER JOIN {$meta} flag ON flag.{$id} = run.{$id} AND flag.meta_key = %s AND flag.meta_value = '1'
					{$join}
					WHERE run.meta_key = %s AND run.meta_value = %s
					GROUP BY subtype ORDER BY items DESC, subtype",
					$module::get_flag(),
					Abstract_Module::RUN_ID_META_KEY,
					strtolower( $run_id )
				)
			);
			// phpcs:enable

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
		global $wpdb;

		[ $meta, $id, $join ] = $this->get_source( $type );

		$placeholders = implode( ', ', array_fill( 0, count( $values ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- The names all come from get_source(), and $placeholders only holds placeholders.
		$rows = $this->read(
			$wpdb->prepare(
				"SELECT DISTINCT found.meta_value AS value FROM {$meta} run
				INNER JOIN {$meta} found ON found.{$id} = run.{$id}
				{$join}
				WHERE run.meta_key = %s AND run.meta_value = %s AND found.meta_value IN ( {$placeholders} )",
				Abstract_Module::RUN_ID_META_KEY,
				strtolower( $run_id ),
				...array_values( $values )
			)
		);
		// phpcs:enable

		return array_column( $rows, 'value' );
	}

	/**
	 * Runs a prepared query and makes sure it was answered.
	 *
	 * @since 0.12.2
	 *
	 * @param string $sql A prepared query.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return object[] Rows.
	 */
	public function read( string $sql ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Every caller prepares its query, and the answer decides what gets deleted, so it is never cached.

		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			throw new Run_Query_Failed( __( 'The database could not say what this run made or what uses it.', 'fakerpress' ) );
		}

		return $rows;
	}

	/**
	 * Gets the parts of the SQL that differ per type.
	 *
	 * The join makes sure the item itself is still there, since meta can outlive it.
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
