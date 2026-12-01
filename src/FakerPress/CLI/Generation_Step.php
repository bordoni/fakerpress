<?php
/**
 * One validated generation step from a CLI invocation or a config file.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

/**
 * Class Generation_Step.
 *
 * Values are normalised by the argument parser before the step is built, so the runner never has to
 * guess whether a list is a string or an array.
 *
 * @since 0.11.2
 *
 * @package FakerPress\CLI
 */
final class Generation_Step {

	/**
	 * Builds the step.
	 *
	 * @since 0.11.2
	 *
	 * @param string               $item_type Item type: post, user, term, comment or attachment.
	 * @param array<string, mixed> $params    Parameters the module reads, already normalised.
	 * @param int                  $quantity  How many items the step generates in total.
	 */
	public function __construct(
		private string $item_type,
		private array $params,
		private int $quantity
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
	 * Gets the parameters the module reads.
	 *
	 * @since 0.11.2
	 *
	 * @return array<string, mixed>
	 */
	public function get_params(): array {
		return $this->params;
	}

	/**
	 * Gets how many items the step generates in total, across every batch.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_quantity(): int {
		return $this->quantity;
	}
}
