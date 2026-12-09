<?php
/**
 * Capability helpers for FakerPress.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\REST\Interface_Endpoint;

defined( 'ABSPATH' ) || exit;

/**
 * Name of the option that stores the capability required to generate.
 *
 * @since 0.12.0
 */
const GENERATE_CAPABILITY_OPTION = 'fakerpress_generate_capability';

/**
 * Whether a string names a capability one of the site's roles has.
 *
 * @since 0.12.0
 *
 * @param mixed $capability Value to check.
 *
 * @return bool
 */
function is_role_capability( mixed $capability ): bool {
	if ( ! is_string( $capability ) || $capability === '' ) {
		return false;
	}

	foreach ( wp_roles()->roles as $role ) {
		if ( ! empty( $role['capabilities'][ $capability ] ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Gets the capability a user needs to generate with FakerPress, on top of each module's own.
 *
 * It is the FakerPress setting, `manage_options` until an administrator changes it, passed through the
 * `fakerpress.rest.access_capability` filter. The generate REST endpoints, the `wp_query` meta type and
 * the FakerPress admin pages that generate all ask for it.
 *
 * @since 0.12.0
 *
 * @param Interface_Endpoint|null $endpoint The REST endpoint being accessed or the one a page posts to, null anywhere else.
 *
 * @return string
 */
function get_generate_capability( ?Interface_Endpoint $endpoint = null ): string {
	$setting = get_option( GENERATE_CAPABILITY_OPTION );

	// A stored value no role has would lock everyone out, administrators included.
	if ( ! is_role_capability( $setting ) ) {
		$setting = 'manage_options';
	}

	/**
	 * Filters the capability a user needs to generate with FakerPress, on top of each module's own.
	 *
	 * Whoever has it can fill the site with content and write any meta key on what they generate, so
	 * lower it only to roles you trust with that.
	 *
	 * @since 0.12.0
	 *
	 * @param string                  $capability The capability from the FakerPress setting, `manage_options` by default.
	 * @param Interface_Endpoint|null $endpoint   The REST endpoint being accessed or the one a page posts to, null anywhere else.
	 */
	return (string) apply_filters( 'fakerpress.rest.access_capability', $setting, $endpoint );
}
