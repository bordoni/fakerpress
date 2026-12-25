<?php
/**
 * How many items of one kind a run has.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * How many items of one kind a run has on the site.
 *
 * @since 0.12.2
 */
final class Run_Item_Count {

	/**
	 * Builds a count.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type    The type of the items.
	 * @param string        $subtype The post type or taxonomy, empty for comments and users.
	 * @param int           $count   How many items.
	 */
	public function __construct(
		public readonly Run_Item_Type $type,
		public readonly string $subtype,
		public readonly int $count
	) {}
}
