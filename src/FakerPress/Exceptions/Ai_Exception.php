<?php
/**
 * Exception thrown when the AI content source cannot return a post.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Class Ai_Exception.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Exceptions
 */
class Ai_Exception extends RuntimeException {
	/**
	 * No AI provider is available on this site.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const UNAVAILABLE = 1;

	/**
	 * The provider request failed.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const REQUEST_FAILED = 2;

	/**
	 * The reply was not the JSON post that was asked for.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const INVALID_RESPONSE = 3;
}
