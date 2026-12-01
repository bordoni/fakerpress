<?php
/**
 * A validated request to generate one kind of item.
 *
 * @package FakerPress
 */

namespace FakerPress\Generation;

use FakerPress\Exceptions\Invalid_Generation_Request_Exception;

/**
 * Class Generation_Request.
 *
 * Callers outside REST (WP-CLI, add-ons, tests) build this from the same parameters the REST
 * endpoints accept and hand it to the generation service.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Generation
 */
final class Generation_Request {

	/**
	 * Builds the request.
	 *
	 * @since 0.11.2
	 *
	 * @param string              $item_type      Item type: post, user, term, comment or attachment.
	 * @param array               $params         Parameters the module reads.
	 * @param int|null            $quantity       How many items to generate, when set.
	 * @param Quantity_Range|null $quantity_range A range to pick the quantity from, when set.
	 * @param int                 $offset         How many items were generated before this batch.
	 * @param int                 $total          How many items the whole request asks for.
	 * @param string|null         $run_id         Identifier of the generation run, when the caller has one.
	 */
	private function __construct(
		private string $item_type,
		private array $params,
		private ?int $quantity,
		private ?Quantity_Range $quantity_range,
		private int $offset,
		private int $total,
		private ?string $run_id
	) {}

	/**
	 * Builds a request from the parameters a REST endpoint or a CLI command receives.
	 *
	 * Values are validated here, once, so the service and the modules never see a malformed request.
	 * The parameters are in the shape the module reads, so a list value is the comma-separated string
	 * the modules split; the REST endpoints do that conversion in sanitize_request().
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Generation_Request_Exception When the quantity is not a whole number, or is negative.
	 *
	 * @param string $item_type Item type: post, user, term, comment or attachment.
	 * @param array  $params    Parameters the module reads.
	 *
	 * @return self
	 */
	public static function from_params( string $item_type, array $params ): self {
		$quantity = null;

		if ( isset( $params['quantity'] ) && '' !== $params['quantity'] ) {
			$value = is_string( $params['quantity'] ) ? trim( $params['quantity'] ) : $params['quantity'];

			if ( is_int( $value ) ) {
				$quantity = $value;
			} elseif ( is_string( $value ) && ctype_digit( $value ) ) {
				$quantity = (int) $value;
			} else {
				$quantity = false;
			}

			if ( false === $quantity || $quantity < 0 ) {
				throw new Invalid_Generation_Request_Exception( __( 'The quantity must be a whole number.', 'fakerpress' ) );
			}
		}

		$quantity_range = null;

		if ( isset( $params['qty'] ) && is_array( $params['qty'] ) ) {
			$quantity_range = Quantity_Range::from_array( $params['qty'] );
		}

		return new self(
			$item_type,
			$params,
			$quantity,
			$quantity_range,
			absint( $params['offset'] ?? 0 ),
			absint( $params['total'] ?? 0 ),
			isset( $params['run_id'] ) && is_string( $params['run_id'] ) ? $params['run_id'] : null
		);
	}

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
	 * @return array
	 */
	public function get_params(): array {
		return $this->params;
	}

	/**
	 * Gets how many items to generate, when the caller set a number.
	 *
	 * @since 0.11.2
	 *
	 * @return int|null
	 */
	public function get_quantity(): ?int {
		return $this->quantity;
	}

	/**
	 * Gets the range to pick the quantity from, when the caller set one.
	 *
	 * @since 0.11.2
	 *
	 * @return Quantity_Range|null
	 */
	public function get_quantity_range(): ?Quantity_Range {
		return $this->quantity_range;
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
