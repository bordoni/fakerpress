<?php
/**
 * Exception raised when a preset fails validation.
 *
 * @package FakerPress\Exceptions
 */

namespace FakerPress\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Class Invalid_Preset_Exception.
 *
 * @since 0.11.0
 */
class Invalid_Preset_Exception extends Preset_Exception {
	// Intentionally empty; the base class carries the code and status.
}
