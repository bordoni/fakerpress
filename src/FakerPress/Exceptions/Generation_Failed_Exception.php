<?php
/**
 * Exception thrown when generation stops because a module, provider or hook threw.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use Throwable;

/**
 * Class Generation_Failed_Exception.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Exceptions
 */
class Generation_Failed_Exception extends Generation_Exception {

	/**
	 * Builds the exception from the error that stopped the generation.
	 *
	 * @since 0.11.2
	 *
	 * @param Throwable $previous The error that stopped the generation.
	 */
	public function __construct( Throwable $previous ) {
		parent::__construct(
			sprintf(
				/* translators: %s: Message of the error that stopped the generation. */
				__( 'Generation stopped by an error: %s', 'fakerpress' ),
				$previous->getMessage()
			),
			'fakerpress_generation_failed',
			500,
			$previous
		);
	}
}
