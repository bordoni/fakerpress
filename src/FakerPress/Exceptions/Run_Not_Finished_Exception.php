<?php
/**
 * Thrown when erasing a generation run that still has batches to come.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use RuntimeException;

/**
 * Class Run_Not_Finished_Exception.
 *
 * Erasing an open run would leave items that have not been generated yet behind, so it is refused.
 *
 * @since 0.11.1
 */
class Run_Not_Finished_Exception extends RuntimeException {
	// Intentionally empty.
}
