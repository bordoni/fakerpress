<?php
/**
 * Exception raised for Pixabay API failures.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Class Pixabay_Exception.
 *
 * @since TBD
 *
 * @package FakerPress\Exceptions
 */
class Pixabay_Exception extends RuntimeException {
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
	 * @param string $error_code Machine-readable error code.
	 * @param string $message    User-facing error message.
	 * @param int    $http_status HTTP status code.
	 */
	private function __construct( string $error_code, string $message, int $http_status ) {
		parent::__construct( $message );
		$this->error_code  = $error_code;
		$this->http_status = $http_status;
	}

	/**
	 * The site needs an API key before Pixabay can be used.
	 *
	 * @since TBD
	 *
	 * @return self Missing-key exception.
	 */
	public static function missing_api_key(): self {
		return new self(
			'fakerpress_pixabay_key_missing',
			__( 'Pixabay requires an API key. Add it in FakerPress Settings, then try again.', 'fakerpress' ),
			400
		);
	}

	/**
	 * Pixabay rejected the credentials or another request parameter.
	 *
	 * @since TBD
	 *
	 * @return self Invalid-request exception.
	 */
	public static function request_rejected(): self {
		return new self(
			'fakerpress_pixabay_request_rejected',
			__( 'Pixabay rejected the request. Check the API key and search settings, then try again.', 'fakerpress' ),
			400
		);
	}

	/**
	 * Pixabay has limited this key.
	 *
	 * @since TBD
	 *
	 * @return self Rate-limit exception.
	 */
	public static function rate_limited(): self {
		return new self(
			'fakerpress_pixabay_rate_limit',
			__( 'Pixabay rate limit reached. Wait a minute before trying again.', 'fakerpress' ),
			429
		);
	}

	/**
	 * The remote request could not reach Pixabay.
	 *
	 * @since TBD
	 *
	 * @return self Connection exception.
	 */
	public static function request_failed(): self {
		return new self(
			'fakerpress_pixabay_request_failed',
			__( 'Could not reach Pixabay. Check the server connection and try again.', 'fakerpress' ),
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
			'fakerpress_pixabay_invalid_response',
			__( 'Pixabay returned an invalid response. Try again or contact Pixabay support if this continues.', 'fakerpress' ),
			502
		);
	}

	/**
	 * The current filters have no usable photos.
	 *
	 * @since TBD
	 *
	 * @return self Empty-result exception.
	 */
	public static function no_results(): self {
		return new self(
			'fakerpress_pixabay_no_results',
			__( 'No Pixabay photos matched the search. Try fewer size limits or a different search term.', 'fakerpress' ),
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
