<?php
/**
 * Exception raised for Openverse API failures.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Class Openverse_Exception.
 *
 * @since TBD
 *
 * @package FakerPress\Exceptions
 */
class Openverse_Exception extends RuntimeException {
	/**
	 * Error code returned through the REST API.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * HTTP status code used by the REST response.
	 *
	 * @var int
	 */
	private int $http_status;

	/**
	 * Sets up an exception ready for the REST boundary.
	 *
	 * @param string $error_code  Machine-readable error code.
	 * @param string $message     User-facing error message.
	 * @param int    $http_status HTTP status code.
	 */
	private function __construct( string $error_code, string $message, int $http_status ) {
		parent::__construct( $message );
		$this->error_code  = $error_code;
		$this->http_status = $http_status;
	}

	/**
	 * Openverse rejected the request.
	 *
	 * @since TBD
	 *
	 * @return self Invalid-request exception.
	 */
	public static function request_rejected(): self {
		return new self(
			'fakerpress_openverse_request_rejected',
			__( 'Openverse rejected the request. Check the search settings, then try again.', 'fakerpress' ),
			400
		);
	}

	/**
	 * Openverse has limited anonymous requests from this site.
	 *
	 * @since TBD
	 *
	 * @return self Rate-limit exception.
	 */
	public static function rate_limited(): self {
		return new self(
			'fakerpress_openverse_rate_limit',
			__( 'Openverse rate limit reached. Wait before trying again, or reuse an existing search term.', 'fakerpress' ),
			429
		);
	}

	/**
	 * The remote request could not reach Openverse.
	 *
	 * @since TBD
	 *
	 * @return self Connection exception.
	 */
	public static function request_failed(): self {
		return new self(
			'fakerpress_openverse_request_failed',
			__( 'Could not reach Openverse. Check the server connection and try again.', 'fakerpress' ),
			502
		);
	}

	/**
	 * The remote response was not a supported search result.
	 *
	 * @since TBD
	 *
	 * @return self Response-format exception.
	 */
	public static function invalid_response(): self {
		return new self(
			'fakerpress_openverse_invalid_response',
			__( 'Openverse returned an invalid response. Try again later.', 'fakerpress' ),
			502
		);
	}

	/**
	 * The current search has no usable images.
	 *
	 * @since TBD
	 *
	 * @return self Empty-result exception.
	 */
	public static function no_results(): self {
		return new self(
			'fakerpress_openverse_no_results',
			__( 'No Openverse images matched the search. Try a different search term or fewer size limits.', 'fakerpress' ),
			400
		);
	}

	/**
	 * Gets the error code for REST responses.
	 *
	 * @since TBD
	 *
	 * @return string Error code.
	 */
	public function get_error_code(): string {
		return $this->error_code;
	}

	/**
	 * Gets the HTTP status for REST responses.
	 *
	 * @since TBD
	 *
	 * @return int HTTP status.
	 */
	public function get_http_status(): int {
		return $this->http_status;
	}
}
