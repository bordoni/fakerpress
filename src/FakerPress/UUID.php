<?php
/**
 * UUID helpers, including the version 7 layout used for generation runs.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and reads UUIDs.
 *
 * A version 7 UUID (RFC 9562) starts with the Unix time in milliseconds, so a list of them sorts oldest to newest.
 * WordPress only ships `wp_generate_uuid4()`, which has no time in it.
 *
 * @since 0.12.1
 */
final class UUID {

	/**
	 * Builds a version 7 UUID.
	 *
	 * The first 48 bits are the Unix time in milliseconds, then a 4-bit version, 2-bit variant and 74 random bits.
	 * Two IDs built in the same millisecond only ever differ in the random part, so callers that need a strict
	 * order should let a millisecond pass between them.
	 *
	 * @since 0.12.1
	 *
	 * @param int|null $timestamp_ms Optional. Unix time in milliseconds. Defaults to the current time; tests pass a fixed value.
	 *
	 * @return string The UUID in lowercase canonical form.
	 */
	public static function v7( ?int $timestamp_ms = null ): string {
		$timestamp_ms = max( 0, $timestamp_ms ?? (int) floor( microtime( true ) * 1000 ) );

		$bytes = random_bytes( 16 );

		// 48-bit timestamp, big endian, in bytes 0 to 5.
		$bytes[0] = chr( ( $timestamp_ms >> 40 ) & 0xff );
		$bytes[1] = chr( ( $timestamp_ms >> 32 ) & 0xff );
		$bytes[2] = chr( ( $timestamp_ms >> 24 ) & 0xff );
		$bytes[3] = chr( ( $timestamp_ms >> 16 ) & 0xff );
		$bytes[4] = chr( ( $timestamp_ms >> 8 ) & 0xff );
		$bytes[5] = chr( $timestamp_ms & 0xff );
		// Version 7 in the high nibble of byte 6.
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x70 );
		// RFC 9562 variant (10) in the two high bits of byte 8.
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );

		$hex = bin2hex( $bytes );

		return sprintf(
			'%s-%s-%s-%s-%s',
			substr( $hex, 0, 8 ),
			substr( $hex, 8, 4 ),
			substr( $hex, 12, 4 ),
			substr( $hex, 16, 4 ),
			substr( $hex, 20, 12 )
		);
	}

	/**
	 * Checks whether a string is a version 7 UUID in canonical form.
	 *
	 * @since 0.12.1
	 *
	 * @param string $uuid The value to check.
	 *
	 * @return bool
	 */
	public static function is_v7( string $uuid ): bool {
		return preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $uuid ) === 1;
	}

	/**
	 * Reads the Unix time in milliseconds out of a version 7 UUID.
	 *
	 * @since 0.12.1
	 *
	 * @param string $uuid The UUID to read.
	 *
	 * @return int|null The timestamp, or null when the value is not a version 7 UUID.
	 */
	public static function timestamp_ms( string $uuid ): ?int {
		if ( ! self::is_v7( $uuid ) ) {
			return null;
		}

		return (int) hexdec( substr( str_replace( '-', '', $uuid ), 0, 12 ) );
	}
}
