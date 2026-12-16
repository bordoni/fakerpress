<?php
/**
 * FakerPress uninstall cleanup.
 *
 * Runs when the plugin is deleted and removes the FakerPress options and the
 * run index from every site. Generated content and the flags on it are left
 * alone, so leftover fake data can still be erased after a reinstall.
 *
 * @since 0.12.1
 *
 * @package FakerPress
 */

use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Term;
use FakerPress\Provider\Lorem_Text;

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
		'fakerpress.module_flag.terms',
		// The term list's name in older releases.
		'fakerpress.module_flag.term',
	];
}

/**
 * Marks the listed terms erase would still take, so they are not lost with the list.
 *
 * A term on the list alone is not proof FakerPress made it: only terms whose name is
 * Faker's words get the module meta, the same check erase makes before 0.12.0's meta.
 *
 * @since 0.12.1
 *
 * @param array $listed Term IDs grouped by taxonomy, as stored in the term list option.
 *
 * @return bool Whether every term erase would take carries the meta now.
 */
function _fp_uninstall_mark_terms( array $listed ): bool {
	$marked_all = true;

	foreach ( $listed as $taxonomy => $term_ids ) {
		$term_ids = array_filter( array_map( 'intval', (array) $term_ids ) );

		foreach ( array_chunk( $term_ids, 500 ) as $chunk ) {
			// Loads the terms and their meta in two queries, whether or not the taxonomy is registered now.
			_prime_term_caches( $chunk );

			foreach ( $chunk as $term_id ) {
				$term = WP_Term::get_instance( $term_id );

				if (
					! $term instanceof WP_Term
					|| $term->taxonomy !== (string) $taxonomy
					|| get_term_meta( $term_id, Abstract_Module::META_KEY_MODULE, true ) === Term::get_slug()
					|| ! Lorem_Text::matches_words( $term->name )
				) {
					continue;
				}

				if ( ! add_term_meta( $term_id, Abstract_Module::META_KEY_MODULE, Term::get_slug(), true ) ) {
					$marked_all = false;
				}
			}
		}
	}

	return $marked_all;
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

	$term_lists = [ 'fakerpress.module_flag.terms', 'fakerpress.module_flag.term' ];
	$keep_lists = false;

	foreach ( $term_lists as $option ) {
		$listed = get_option( $option, [] );

		if ( is_array( $listed ) && ! _fp_uninstall_mark_terms( $listed ) ) {
			$keep_lists = true;
		}
	}

	foreach ( _fp_uninstall_option_names() as $option ) {
		// A term that could not be marked keeps the list, so erase can still find it.
		if ( $keep_lists && in_array( $option, $term_lists, true ) ) {
			continue;
		}

		delete_option( $option );
	}

	// The activation error keys end with the plugin version, so only their prefix is known.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- There is no API to list option names by prefix.
	$errors = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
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
	// The plugin is not loaded on uninstall; its classes are needed to mark the listed terms.
	require_once __DIR__ . '/vendor/autoload.php';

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
