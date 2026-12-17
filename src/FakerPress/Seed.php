<?php
/**
 * Seed values for reproducible generation.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a run seed into the seed one batch uses.
 *
 * @since 0.12.2
 */
final class Seed {

	/**
	 * Derives one seed from a run seed and the parts that name the batch.
	 *
	 * @since 0.12.2
	 *
	 * @param int    $seed       The run seed.
	 * @param string ...$parts   Values that name the batch, such as `batch`, its number and the module slug.
	 *
	 * @return int A non-negative seed in 0..268435455.
	 */
	public static function derive( int $seed, string ...$parts ): int {
		return (int) hexdec( substr( hash( 'sha256', implode( ':', [ (string) $seed, ...$parts ] ) ), 0, 7 ) );
	}
}
