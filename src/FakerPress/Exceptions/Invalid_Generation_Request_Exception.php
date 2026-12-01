<?php
/**
 * Exception thrown when a generation request carries an invalid value.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

/**
 * Class Invalid_Generation_Request_Exception.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Exceptions
 */
class Invalid_Generation_Request_Exception extends Generation_Exception {

	/**
	 * Builds the exception.
	 *
	 * @since 0.11.2
	 *
	 * @param string $message What is wrong with the request.
	 */
	public function __construct( string $message ) {
		parent::__construct( $message, 'fakerpress_invalid_request', 400 );
	}
}
