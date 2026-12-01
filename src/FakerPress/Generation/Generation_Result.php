<?php
/**
 * The outcome of one generation run.
 *
 * @package FakerPress
 */

namespace FakerPress\Generation;

/**
 * Class Generation_Result.
 *
 * Carries the IDs that were created, the ones that failed and why, the links the admin shows and
 * the run identifier, so callers do not have to know how a module reports its work.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Generation
 */
final class Generation_Result {

	/**
	 * Builds the result.
	 *
	 * @since 0.11.2
	 *
	 * @param string         $item_type Item type: post, user, term, comment or attachment.
	 * @param int[]          $ids       IDs of the created items.
	 * @param string[]       $links     Admin links for the created items.
	 * @param float          $time      Seconds the module spent generating.
	 * @param Item_Failure[] $failures  One entry per item that failed to save.
	 * @param Batch_Info     $batch     How much this batch generated and where it starts.
	 * @param string|null    $run_id    Identifier of the generation run, when the caller has one.
	 */
	public function __construct(
		private string $item_type,
		private array $ids,
		private array $links,
		private float $time,
		private array $failures,
		private Batch_Info $batch,
		private ?string $run_id
	) {}

	/**
	 * Gets the item type.
	 *
	 * @since 0.11.2
	 *
	 * @return string
	 */
	public function get_item_type(): string {
		return $this->item_type;
	}

	/**
	 * Gets the IDs of the created items.
	 *
	 * @since 0.11.2
	 *
	 * @return int[]
	 */
	public function get_ids(): array {
		return $this->ids;
	}

	/**
	 * Gets how many items were created.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_generated(): int {
		return count( $this->ids );
	}

	/**
	 * Gets the admin links for the created items.
	 *
	 * @since 0.11.2
	 *
	 * @return string[]
	 */
	public function get_links(): array {
		return $this->links;
	}

	/**
	 * Gets the seconds the module spent generating.
	 *
	 * @since 0.11.2
	 *
	 * @return float
	 */
	public function get_time(): float {
		return $this->time;
	}

	/**
	 * Gets one entry per item that failed to save.
	 *
	 * @since 0.11.2
	 *
	 * @return Item_Failure[]
	 */
	public function get_failures(): array {
		return $this->failures;
	}

	/**
	 * Gets how many items failed to save.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_failed(): int {
		return count( $this->failures );
	}

	/**
	 * Gets how much this batch generated and where it starts.
	 *
	 * @since 0.11.2
	 *
	 * @return Batch_Info
	 */
	public function get_batch(): Batch_Info {
		return $this->batch;
	}

	/**
	 * Gets the identifier of the generation run, when the caller has one.
	 *
	 * @since 0.11.2
	 *
	 * @return string|null
	 */
	public function get_run_id(): ?string {
		return $this->run_id;
	}
}
