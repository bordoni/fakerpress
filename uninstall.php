<?php
/**
 * FakerPress uninstall cleanup.
 *
 * Runs when the plugin is deleted and removes the FakerPress options and the
 * run index from every site. Generated content and the flags on it are left
 * alone, so leftover fake data can still be erased after a reinstall.
 *
 * @since 0.11.1
 *
 * @package FakerPress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the FakerPress options of the current site.
 *
 * Option names are matched by prefix so legacy keys, the plugin options and
 * the run index are all covered. The activation error keys end with the PHP
 * plugin version, so a prefix is also the only reliable way to match them.
 *
 * The term index option is copied to term meta before it is deleted, so
 * generated terms can still be erased after a reinstall.
 *
 * @since 0.11.1
 *
 * @return void
 */
function _fp_uninstall_site() {
	global $wpdb;

	// The term index is an option, so move its IDs to the term flag meta first.
	$term_index_keys = [ 'fakerpress.module_flag.terms', 'fakerpress.module_flag.term' ];
	$migrated_all    = true;

	foreach ( $term_index_keys as $index_key ) {
		$term_index = get_option( $index_key, [] );

		if ( ! is_array( $term_index ) ) {
			continue;
		}

		foreach ( $term_index as $taxonomy => $term_ids ) {
			foreach ( (array) $term_ids as $term_id ) {
				$term_id = (int) $term_id;

				if ( ! $term_id ) {
					continue;
				}

				// The taxonomy may not be registered on uninstall, so check the stored row.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- There is no API to check a term and taxonomy without registration.
				$stored = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s",
						$term_id,
						(string) $taxonomy
					)
				);

				if ( $wpdb->last_error ) {
					$migrated_all = false;
					continue;
				}

				if ( ! $stored || get_term_meta( $term_id, 'fakerpress_flag', true ) ) {
					continue;
				}

				$added = add_term_meta( $term_id, 'fakerpress_flag', 1, true );

				if ( is_wp_error( $added ) || ! $added ) {
					$migrated_all = false;
				}
			}
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- There is no API to list option names by prefix.
	$option_names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'fakerpress' ) . '%',
			$wpdb->esc_like( '_fp_activation_error_' ) . '%'
		)
	);

	foreach ( (array) $option_names as $option_name ) {
		// Keep the index when a term flag could not be written, so its IDs are not lost.
		if ( ! $migrated_all && in_array( $option_name, $term_index_keys, true ) ) {
			continue;
		}

		delete_option( $option_name );
	}
}

/**
 * Runs the cleanup on every site.
 *
 * @since 0.11.1
 *
 * @return void
 */
function _fp_uninstall() {
	if ( is_multisite() ) {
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

		return;
	}

	_fp_uninstall_site();
}

_fp_uninstall();
