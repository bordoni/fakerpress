<?php
/**
 * Exception for a meta value a generator may not save.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Class Meta_Value_Refused.
 *
 * The message is the reason, written to follow "... was not saved: ".
 *
 * @since 0.11.1
 *
 * @package FakerPress\Exceptions
 */
class Meta_Value_Refused extends \InvalidArgumentException {
	// Intentionally empty.
}
