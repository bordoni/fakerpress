<?php
/**
 * Exception for a database error while looking at the items of a run.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when the items of a run, or what depends on them, could not be read.
 *
 * An empty answer means an item can be deleted, so a query that failed must not look like one.
 *
 * @since 0.12.2
 */
class Run_Query_Failed extends \RuntimeException {}
