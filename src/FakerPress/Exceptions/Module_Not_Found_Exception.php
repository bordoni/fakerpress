<?php
/**
 * Exception thrown when the requested module is not registered.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

/**
 * Class Module_Not_Found_Exception.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Exceptions
 */
class Module_Not_Found_Exception extends Generation_Exception {

	/**
	 * Builds the exception.
	 *
	 * @since 0.11.2
	 *
	 * @param string $item_type The item type that has no module.
	 */
	public function __construct( string $item_type ) {
		parent::__construct(
			sprintf(
				/* translators: %s: Item type, such as "posts". */
				__( '%s module not found.', 'fakerpress' ),
				ucfirst( $item_type )
			),
			'module_not_found',
			404
		);
	}
}
