<?php
/**
 * Exception thrown when a CLI config file or generation argument is invalid.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use InvalidArgumentException;

/**
 * Class Invalid_Config_Exception.
 *
 * The CLI reports the message as a command error, so this exception never becomes a WP_Error.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Exceptions
 */
class Invalid_Config_Exception extends InvalidArgumentException {
	// Intentionally empty.
}
