<?php
/**
 * Exception thrown when a module cannot generate items.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

/**
 * Class Module_Cannot_Generate_Exception.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Exceptions
 */
class Module_Cannot_Generate_Exception extends Generation_Exception {

	/**
	 * Builds the exception.
	 *
	 * @since 0.11.2
	 */
	public function __construct() {
		parent::__construct(
			__( 'This module cannot generate items.', 'fakerpress' ),
			'fakerpress_module_cannot_generate',
			500
		);
	}
}
