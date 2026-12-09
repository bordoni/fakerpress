<?php
/**
 * Result of erasing the generated items of one module.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * How many generated items of one module were erased, kept on purpose, or could not be erased.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Admin
 */
final class Erase_Count {
	/**
	 * Erase_Count constructor.
	 *
	 * @since 0.11.0
	 *
	 * @param int $deleted     Items erased.
	 * @param int $kept        Items kept because they have comments without the FakerPress flag.
	 * @param int $failed      Items WordPress could not delete.
	 * @param int $unconfirmed Items kept because they have the FakerPress flag but nothing else shows it generated them.
	 */
	public function __construct(
		public readonly int $deleted = 0,
		public readonly int $kept = 0,
		public readonly int $failed = 0,
		public readonly int $unconfirmed = 0
	) {
	}
}
