<?php
/**
 * Why one item of a generation run failed to save.
 *
 * @package FakerPress
 */

namespace FakerPress\Generation;

use WP_Error;

/**
 * Class Item_Failure.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Generation
 */
final class Item_Failure {

	/**
	 * Builds the failure.
	 *
	 * @since 0.11.2
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 */
	private function __construct( private string $code, private string $message ) {}

	/**
	 * Builds the failure from the error a module kept for the item.
	 *
	 * @since 0.11.2
	 *
	 * @param WP_Error $error The error of the failed item.
	 *
	 * @return self
	 */
	public static function from_wp_error( WP_Error $error ): self {
		return new self( (string) $error->get_error_code(), $error->get_error_message() );
	}

	/**
	 * Gets the error code.
	 *
	 * @since 0.11.2
	 *
	 * @return string
	 */
	public function get_code(): string {
		return $this->code;
	}

	/**
	 * Gets the error message.
	 *
	 * @since 0.11.2
	 *
	 * @return string
	 */
	public function get_message(): string {
		return $this->message;
	}
}
