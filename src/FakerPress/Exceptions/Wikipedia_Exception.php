<?php
/**
 * Exception thrown when a Wikipedia summary cannot be fetched.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Signals a failed, empty or unusable Wikipedia response.
 *
 * The code tells a transport failure apart from an article without a usable
 * summary, so callers can stop a batch on an outage but keep trying other topics.
 *
 * @since 0.11.0
 */
class Wikipedia_Exception extends RuntimeException {
	/**
	 * The request could not reach the API, or the API failed.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const NETWORK = 1;

	/**
	 * The article exists but has no usable summary.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const NO_SUMMARY = 2;
}
