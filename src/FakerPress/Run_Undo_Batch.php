<?php
/**
 * What one batch of undoing a run did.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * What one batch of undoing a run deleted and kept, and where the next one starts.
 *
 * @since 0.12.2
 */
final class Run_Undo_Batch {

	/**
	 * Builds a batch result.
	 *
	 * @since 0.12.2
	 *
	 * @param array<string, int>                  $deleted     How many items were deleted, by type.
	 * @param array<string, array<string, int[]>> $kept        IDs of the items that stay, by type and `Kept_Reason` value.
	 * @param ?Run_Item_Type                      $next_type   The type the next batch starts at, or null when the run is done.
	 * @param int                                 $next_before The next batch only looks at items of that type with a lower ID.
	 */
	public function __construct(
		public readonly array $deleted,
		public readonly array $kept,
		public readonly ?Run_Item_Type $next_type = null,
		public readonly int $next_before = 0
	) {}
}
