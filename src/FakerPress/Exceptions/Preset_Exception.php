<?php
/**
 * Base exception for generation preset operations.
 *
 * Carries a stable error code and an HTTP status so the REST layer can turn the
 * exception into a WP_Error without the service knowing anything about REST.
 *
 * @package FakerPress\Exceptions
 */

namespace FakerPress\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Class Preset_Exception.
 *
 * @since 0.11.0
 */
class Preset_Exception extends \RuntimeException {

	/**
	 * HTTP status that matches the error, for the REST boundary.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	protected int $status;

	/**
	 * Build the exception.
	 *
	 * @since 0.11.0
	 *
	 * @param string $message Human-readable explanation.
	 * @param string $code    Stable error code, safe to expose over REST.
	 * @param int    $status  HTTP status the REST layer should respond with.
	 */
	public function __construct( string $message, string $code, int $status = 400 ) {
		parent::__construct( $message );
		$this->code   = $code;
		$this->status = $status;
	}

	/**
	 * The error code, exposed over REST.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * HTTP status for the REST response.
	 *
	 * @since 0.11.0
	 *
	 * @return int
	 */
	public function get_status(): int {
		return $this->status;
	}
}
