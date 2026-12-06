<?php
/**
 * Exception thrown when the OpenAI content source cannot return a post.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use RuntimeException;

/**
 * Class Openai_Exception.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Exceptions
 */
class Openai_Exception extends RuntimeException {
	/**
	 * The site has no API key saved.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const NO_KEY = 1;

	/**
	 * The request did not reach OpenAI, or it answered with a server error.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const NETWORK = 2;

	/**
	 * OpenAI rejected the API key.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const AUTH = 3;

	/**
	 * The account reached its rate limit.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const RATE_LIMIT = 4;

	/**
	 * The reply was not the JSON post that was asked for.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const INVALID_RESPONSE = 5;
}
