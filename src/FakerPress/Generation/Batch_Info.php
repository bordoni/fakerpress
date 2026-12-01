<?php
/**
 * How much one batch of a generation request generates and where it starts.
 *
 * @package FakerPress
 */

namespace FakerPress\Generation;

/**
 * Class Batch_Info.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Generation
 */
final class Batch_Info {

	/**
	 * Builds the batch information.
	 *
	 * @since 0.11.2
	 *
	 * @param int  $quantity How many items this batch generates.
	 * @param int  $offset   How many items were generated before this batch.
	 * @param int  $total    How many items the whole request asks for.
	 * @param bool $is_capped Whether the amount allowed per request capped the quantity.
	 */
	public function __construct( private int $quantity, private int $offset, private int $total, private bool $is_capped ) {}

	/**
	 * Gets how many items this batch generates.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_quantity(): int {
		return $this->quantity;
	}

	/**
	 * Gets how many items were generated before this batch.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_offset(): int {
		return $this->offset;
	}

	/**
	 * Gets how many items the whole request asks for.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_total(): int {
		return $this->total;
	}

	/**
	 * Whether the amount allowed per request capped the quantity.
	 *
	 * @since 0.11.2
	 *
	 * @return bool
	 */
	public function is_capped(): bool {
		return $this->is_capped;
	}

	/**
	 * Gets the offset the next batch starts at.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_next_offset(): int {
		return $this->offset + $this->quantity;
	}
}
