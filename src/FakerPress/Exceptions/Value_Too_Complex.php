<?php
/**
 * Exception for a stored value that takes too much to read.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when finding out what a stored value uses takes too much work.
 *
 * @since 0.12.2
 */
class Value_Too_Complex extends \RuntimeException {}
