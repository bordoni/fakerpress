<?php
/**
 * The min and max quantity a request can ask the module to generate.
 *
 * @package FakerPress
 */

namespace FakerPress\Generation;

/**
 * Class Quantity_Range.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Generation
 */
final class Quantity_Range {

	/**
	 * Builds the range.
	 *
	 * @since 0.11.2
	 *
	 * @param int $min Lowest quantity.
	 * @param int $max Highest quantity.
	 */
	public function __construct( private int $min, private int $max ) {}

	/**
	 * Builds the range from the `qty` request parameter.
	 *
	 * @since 0.11.2
	 *
	 * @param array $range The `min` and `max` values, both optional.
	 *
	 * @return self
	 */
	public static function from_array( array $range ): self {
		$min = absint( $range['min'] ?? 1 );
		$max = max( absint( $range['max'] ?? $min ), $min );

		return new self( $min, $max );
	}

	/**
	 * Gets the lowest quantity.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_min(): int {
		return $this->min;
	}

	/**
	 * Gets the highest quantity.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_max(): int {
		return $this->max;
	}
}
