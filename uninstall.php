<?php
/**
 * FakerPress uninstall cleanup.
 *
 * Runs when the plugin is deleted and removes the FakerPress options, the run index
 * included, from every site. Generated content, the flags and run IDs on it and the
 * list of generated terms are left alone, so leftover fake data can still be erased
 * after a reinstall. Sites where another copy of FakerPress is still active keep their options.
 *
 * Plain WordPress functions only: the plugin is not loaded here, and this file
 * also has to run where the plugin never could (an older PHP, no `vendor/`).
 * It declares no functions or classes, so two copies of the plugin can be deleted in one request.
 *
 * @since 0.12.1
 *
 * @package FakerPress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Whether another copy of FakerPress is among the given active plugins.
 *
 * Every copy reads the same options, so they stay while one is still in use.
 *
 * @since 0.12.1
 *
 * @param array<int|string, mixed> $plugins Active plugin files.
 *
 * @return bool
 */
$fakerpress_other_copy_active = static function ( array $plugins ): bool {
	// This copy's own file, not WP_UNINSTALL_PLUGIN: a bulk delete keeps that constant at the first plugin it uninstalls.
	$self = plugin_basename( __DIR__ . '/fakerpress.php' );

	foreach ( $plugins as $plugin ) {
		if ( is_string( $plugin ) && $plugin !== $self && basename( $plugin ) === 'fakerpress.php' ) {
			return true;
		}
	}

	return false;
};

/**
 * Deletes the FakerPress options of the current site, unless another copy of FakerPress is active on it or on its network.
 *
 * The options are listed one by one, not by prefix, so options an add-on keeps under a similar name survive.
 *
 * @since 0.12.1
 *
 * @param int|null $network_id The network the site belongs to, which is not always the one the request runs on. Null on a single site.
 *
 * @return void
 */
$fakerpress_uninstall_site = static function ( ?int $network_id = null ) use ( $fakerpress_other_copy_active ): void {
	global $wpdb;

	$active = (array) get_option( 'active_plugins', [] );

	if ( $network_id !== null ) {
		$active = array_merge( $active, array_keys( (array) get_network_option( $network_id, 'active_sitewide_plugins', [] ) ) );
	}

	if ( $fakerpress_other_copy_active( $active ) ) {
		return;
	}

	$options = [
		'fakerpress-plugin-options',
		'fakerpress_generate_capability',
		// The run index; the run IDs on generated items stay.
		'fakerpress_recent_runs',
		// How far the copy of the term list into term meta got; after a reinstall it starts over from the list.
		'fakerpress.term_flag_migration',
		// The term list's name in older releases, which erase no longer reads.
		'fakerpress.module_flag.term',
	];

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Erase still reads this list for terms generated before 0.12.1, and older versions read only it, so it stays while it lists any.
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
};

if ( ! is_multisite() ) {
	$fakerpress_uninstall_site();

	return;
}

$fakerpress_offset = 0;

do {
	/** @var WP_Site[] $fakerpress_sites */
	$fakerpress_sites = get_sites(
		[
			'number' => 100,
			'offset' => $fakerpress_offset,
		]
	);

	$fakerpress_found = count( $fakerpress_sites );

	foreach ( $fakerpress_sites as $fakerpress_site ) {
		switch_to_blog( (int) $fakerpress_site->blog_id );
		$fakerpress_uninstall_site( (int) $fakerpress_site->network_id );
		restore_current_blog();
	}

	$fakerpress_offset += 100;
} while ( $fakerpress_found === 100 );
