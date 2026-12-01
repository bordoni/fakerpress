<?php
/**
 * Base exception for failures while generating items.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use RuntimeException;
use Throwable;
use WP_Error;

/**
 * Class Generation_Exception.
 *
 * Carries the error code and HTTP status the REST layer reports, so the generation service can throw
 * and the endpoints stay free of WP_Error handling.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Exceptions
 */
class Generation_Exception extends RuntimeException {

	/**
	 * The error code reported to the caller.
	 *
	 * @since 0.11.2
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * The HTTP status the REST layer reports.
	 *
	 * @since 0.11.2
	 *
	 * @var int
	 */
	private int $status;

	/**
	 * Builds the exception.
	 *
	 * @since 0.11.2
	 *
	 * @param string         $message    Human readable message.
	 * @param string         $error_code Error code reported to the caller.
	 * @param int            $status     HTTP status the REST layer reports.
	 * @param Throwable|null $previous   The error that caused this one, if any.
	 */
	public function __construct( string $message, string $error_code = 'fakerpress_generation_failed', int $status = 500, ?Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );

		$this->error_code = $error_code;
		$this->status     = $status;
	}

	/**
	 * Gets the error code reported to the caller.
	 *
	 * @since 0.11.2
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->error_code;
	}

	/**
	 * Gets the HTTP status the REST layer reports.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_status(): int {
		return $this->status;
	}

	/**
	 * Builds an exception from a WP_Error the module returned.
	 *
	 * The module keeps using WP_Error, and this is the only place where it crosses into the typed
	 * exceptions the service throws. A WP_Error without a status is treated as a bad request.
	 *
	 * @since 0.11.2
	 *
	 * @param WP_Error $error The error the module returned.
	 *
	 * @return self
	 */
	public static function from_wp_error( WP_Error $error ): self {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;

		return new self( $error->get_error_message(), (string) $error->get_error_code(), $status );
	}
}
