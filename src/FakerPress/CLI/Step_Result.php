<?php
/**
 * The outcome of running one generation step.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

use FakerPress\Generation\Item_Failure;

/**
 * Class Step_Result.
 *
 * Aggregates every batch of a step, so the CLI reports the whole step instead of the per-request
 * batch the REST endpoints return.
 *
 * @since 0.11.2
 *
 * @package FakerPress\CLI
 */
final class Step_Result {

	/**
	 * Builds the result.
	 *
	 * @since 0.11.2
	 *
	 * @param string               $item_type Item type that was generated.
	 * @param array<string, mixed> $params    Parameters the step ran with.
	 * @param int[]                $ids       IDs of the created items, across every batch.
	 * @param Item_Failure[]       $failures  One entry per item that failed to save.
	 * @param float                $time      Seconds the step took.
	 * @param int                  $batches   How many batches the step needed.
	 * @param int                  $requested How many items the step asked for.
	 */
	public function __construct(
		private string $item_type,
		private array $params,
		private array $ids,
		private array $failures,
		private float $time,
		private int $batches,
		private int $requested
	) {}

	/**
	 * Gets the item type that was generated.
	 *
	 * @since 0.11.2
	 *
	 * @return string
	 */
	public function get_item_type(): string {
		return $this->item_type;
	}

	/**
	 * Gets the parameters the step ran with.
	 *
	 * @since 0.11.2
	 *
	 * @return array<string, mixed>
	 */
	public function get_params(): array {
		return $this->params;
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
	 * Gets how many items the step asked for.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_requested(): int {
		return $this->requested;
	}

	/**
	 * Gets how many batches the step needed.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_batches(): int {
		return $this->batches;
	}

	/**
	 * Gets the seconds the step took.
	 *
	 * @since 0.11.2
	 *
	 * @return float
	 */
	public function get_time(): float {
		return $this->time;
	}

	/**
	 * Whether the step created every requested item without a failure.
	 *
	 * @since 0.11.2
	 *
	 * @return bool
	 */
	public function is_success(): bool {
		return 0 === $this->get_failed() && $this->get_generated() >= $this->requested;
	}

	/**
	 * Serialises the step for the JSON output.
	 *
	 * @since 0.11.2
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return [
			'module'    => $this->item_type,
			'requested' => $this->requested,
			'generated' => $this->get_generated(),
			'failed'    => $this->get_failed(),
			'batches'   => $this->batches,
			'ids'       => $this->ids,
			'time'      => round( $this->time, 3 ),
			'errors'    => array_map(
				static fn( Item_Failure $failure ): array => [
					'code'    => $failure->get_code(),
					'message' => $failure->get_message(),
				],
				$this->failures
			),
		];
	}
}
