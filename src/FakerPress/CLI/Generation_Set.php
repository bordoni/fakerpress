<?php
/**
 * The ordered list of generation steps a config file describes.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

use FakerPress\Exceptions\Invalid_Config_Exception;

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
	 * @throws Invalid_Config_Exception When the quantities add up to more than an integer can hold.
	 *
	 * @param Generation_Step[] $steps The steps, in the order they run.
	 */
	public function __construct( private array $steps ) {
		$total = 0;

		foreach ( $steps as $step ) {
			$quantity = $step->get_quantity();

			// The sum of several valid quantities can still overflow, and the method below promises an int.
			if ( $quantity > PHP_INT_MAX - $total ) {
				throw new Invalid_Config_Exception( __( 'The config asks for more items than one run can count.', 'fakerpress' ) );
			}

			$total += $quantity;
		}
	}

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
