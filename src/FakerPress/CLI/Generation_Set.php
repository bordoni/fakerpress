<?php
/**
 * The ordered list of generation steps a config file describes.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

/**
 * Class Generation_Set.
 *
 * @since 0.11.2
 *
 * @package FakerPress\CLI
 */
final class Generation_Set {

	/**
	 * Builds the set.
	 *
	 * @since 0.11.2
	 *
	 * @param Generation_Step[] $steps The steps, in the order they run.
	 */
	public function __construct( private array $steps ) {}

	/**
	 * Gets the steps, in the order they run.
	 *
	 * @since 0.11.2
	 *
	 * @return Generation_Step[]
	 */
	public function get_steps(): array {
		return $this->steps;
	}

	/**
	 * Gets how many items the whole set generates.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_total_quantity(): int {
		$total = 0;

		foreach ( $this->steps as $step ) {
			$total += $step->get_quantity();
		}

		return $total;
	}
}
