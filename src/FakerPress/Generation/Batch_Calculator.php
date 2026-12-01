<?php
/**
 * Works out how many items one batch generates.
 *
 * @package FakerPress
 */

namespace FakerPress\Generation;

use FakerPress\ThirdParty\Faker\Generator;

/**
 * Class Batch_Calculator.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Generation
 */
final class Batch_Calculator {

	/**
	 * Calculates the quantity and offset of one batch.
	 *
	 * The logic is the one the endpoints used, so an existing client sees the same batches.
	 *
	 * @since 0.11.2
	 *
	 * @param Generation_Request $request The generation request.
	 * @param int                $allowed How many items the module allows in one request.
	 * @param Generator          $faker   The generator used to pick a value from a quantity range.
	 *
	 * @return Batch_Info
	 */
	public function calculate( Generation_Request $request, int $allowed, Generator $faker ): Batch_Info {
		$offset = $request->get_offset();
		$total  = $request->get_total();
		$qty    = $total;

		// If no total is set, calculate from quantity or qty range.
		if ( ! $total ) {
			$qty   = $request->get_quantity() ?? 10;
			$range = $request->get_quantity_range();

			// Handle quantity range.
			if ( null !== $range ) {
				$qty = $faker->numberBetween( $range->get_min(), $range->get_max() );
			}

			$total = $qty;
		}

		$is_capped = false;

		// Check if we need to cap the quantity.
		if ( $qty > $allowed ) {
			$is_capped = true;
			$qty       = $allowed;

			// Adjust for final batch.
			if ( $total < $offset + $allowed ) {
				$qty      += $total - ( $offset + $allowed );
				$is_capped = false;
			}
		}

		// Ensure minimum quantity.
		$qty = max( 1, $qty );

		return new Batch_Info( $qty, $offset, $total, $is_capped );
	}
}
