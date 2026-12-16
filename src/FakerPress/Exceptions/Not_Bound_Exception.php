<?php
/**
 * Exception for container lookups of an unbound slug.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Class Not_Bound_Exception.
 *
 * @since 0.6.4
 *
 * @package FakerPress\Exceptions
 */
class Not_Bound_Exception extends Container_Exception {
	// Intentionally empty.
}
