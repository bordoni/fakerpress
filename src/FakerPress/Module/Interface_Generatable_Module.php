<?php
/**
 * Contract for the modules the generation service can run.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use WP_Error;

/**
 * Describes a module that generates and saves a batch of items.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Module
 */
interface Interface_Generatable_Module extends Interface_Module {

	/**
	 * Generates and saves a batch of items.
	 *
	 * @since 0.11.2
	 *
	 * @param int   $qty     How many items to generate.
	 * @param array $request The request parameters the module reads.
	 *
	 * @return array|WP_Error IDs of the created items, or the error that stopped the batch.
	 */
	public function parse_request( int $qty, array $request = [] ): array|WP_Error;

	/**
	 * Gets the errors of the items that failed to save in the last `parse_request()`.
	 *
	 * @since 0.11.2
	 *
	 * @return WP_Error[] One error per failed item.
	 */
	public function get_errors(): array;
}
