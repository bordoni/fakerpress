<?php
/**
 * FakerPress uninstall cleanup.
 *
 * Runs when the plugin is deleted and removes the FakerPress options from every
 * site. Generated content, the flags on it and the list of generated terms are
 * left alone, so leftover fake data can still be erased after a reinstall.
 *
 * Plain WordPress functions only: the plugin is not loaded here, and this file
 * also has to run where the plugin never could (an older PHP, no `vendor/`).
 *
 * @since 0.12.1
 *
 * @package FakerPress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * The options FakerPress stores, by name.
 *
 * Listed one by one, not by prefix, so options an add-on keeps under a similar name survive.
 *
 * @since 0.12.1
 *
 * @return string[]
 */
function _fp_uninstall_option_names(): array {
	return [
		'fakerpress-plugin-options',
		'fakerpress_generate_capability',
		// The term list's name in older releases, which erase no longer reads.
		'fakerpress.module_flag.term',
	];
}

/**
 * Deletes the FakerPress options of the current site.
 *
 * @since 0.12.1
 *
 * @return void
 */
function _fp_uninstall_site(): void {
	global $wpdb;

	foreach ( _fp_uninstall_option_names() as $option ) {
		delete_option( $option );
	}

	// Erase finds generated terms through this list, so it stays while it lists any.
	$listed = get_option( 'fakerpress.module_flag.terms' );

	if ( ! is_array( $listed ) || array_filter( $listed ) === [] ) {
		delete_option( 'fakerpress.module_flag.terms' );
	}

	// The activation error keys end with the plugin version, so only their prefix is known.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- There is no API to list option names by prefix.
	$errors = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT option_name FROM %i WHERE option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( '_fp_activation_error_' ) . '%'
		)
	);

	foreach ( (array) $errors as $option ) {
		delete_option( $option );
	}
}

/**
 * Runs the cleanup on every site.
 *
 * @since 0.12.1
 *
 * @return void
 */
function _fp_uninstall(): void {
	if ( ! is_multisite() ) {
		_fp_uninstall_site();

		return;
	}

	$offset = 0;

	do {
		/** @var int[] $site_ids */
		$site_ids = get_sites(
			[
				'fields' => 'ids',
				'number' => 100,
				'offset' => $offset,
			]
		);

		$found = count( $site_ids );

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			_fp_uninstall_site();
			restore_current_blog();
		}

		$offset += 100;
	} while ( $found === 100 );
}

_fp_uninstall();
