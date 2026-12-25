<?php
/**
 * Exception for an undo that stopped inside a batch.
 *
 * @package FakerPress
 */

namespace FakerPress\Exceptions;

use FakerPress\Run_Undo_Batch;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when an error stops an undo. What it deleted before that is gone, so the exception carries it.
 *
 * @since 0.12.2
 */
class Run_Undo_Stopped extends \RuntimeException {

	/**
	 * Builds the exception.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Undo_Batch $batch    What the batch did before it stopped.
	 * @param \Throwable     $previous The error that stopped it.
	 */
	public function __construct( public readonly Run_Undo_Batch $batch, \Throwable $previous ) {
		parent::__construct(
			sprintf(
				/* translators: %s: Message of the error that stopped the undo. */
				__( 'Undoing stopped by an error: %s', 'fakerpress' ),
				$previous->getMessage()
			),
			0,
			$previous
		);
	}
}
