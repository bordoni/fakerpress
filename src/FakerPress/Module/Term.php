<?php
/**
 * Generation module for taxonomy terms.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress;
use WP_Error;

use function FakerPress\make;
use function FakerPress\get;

/**
 * Generates terms with the WP_Term provider and records their IDs in an option, since terms have no flag meta here.
 */
class Term extends Abstract_Module {
	/**
	 * Faker providers this module needs besides the WP_Term provider.
	 *
	 * @var string[]
	 */
	protected $dependencies = [
		FakerPress\ThirdParty\Faker\Provider\Lorem::class,
	];

	/**
	 * Unused flag, kept for backwards compatibility.
	 *
	 * @var bool
	 */
	public $meta = false;

	/**
	 * Faker provider that generates the term fields.
	 *
	 * @var string
	 */
	protected $provider_class = FakerPress\Provider\WP_Term::class;

	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'terms';
	}

	/**
	 * @inheritDoc
	 */
	public function get_meta_type(): string {
		return 'term';
	}

	/**
	 * @inheritDoc
	 */
	public function hook(): void {
	}

	/**
	 * Fetches the terms created by FakerPress from the `fakerpress.module_flag.terms` option.
	 *
	 * @param array $args Unused, the list always comes from the option.
	 *
	 * @return array Term IDs grouped by taxonomy.
	 */
	public static function fetch( array $args = [] ): array {
		return get_option( 'fakerpress.module_flag.' . static::get_slug(), [] );
	}

	/**
	 * Maps every FakerPress term to its taxonomy.
	 *
	 * Terms have no flag meta, so the option that `filter_save_response()` keeps is the flag.
	 *
	 * @since 0.11.1
	 *
	 * @return array<int, string> Taxonomies keyed by term ID.
	 */
	public static function get_flagged_terms(): array {
		$flagged = get_option( 'fakerpress.module_flag.' . static::get_slug(), [] );

		if ( ! is_array( $flagged ) ) {
			return [];
		}

		$terms = [];

		foreach ( $flagged as $taxonomy => $term_ids ) {
			if ( ! is_string( $taxonomy ) || ! is_array( $term_ids ) ) {
				continue;
			}

			foreach ( $term_ids as $term_id ) {
				if ( ! is_numeric( $term_id ) ) {
					continue;
				}

				$terms[ (int) $term_id ] = $taxonomy;
			}
		}

		return $terms;
	}

	/**
	 * Forgets terms in the option that lists the FakerPress terms, keeping the others flagged.
	 *
	 * Used when only some of the generated terms are deleted, for instance one generation run.
	 *
	 * @since 0.11.1
	 *
	 * @param int[] $term_ids Term IDs to forget.
	 *
	 * @return void
	 */
	public static function remove_flagged_terms( array $term_ids ): void {
		$option   = 'fakerpress.module_flag.' . static::get_slug();
		$flagged  = get_option( $option, [] );
		$term_ids = array_map( 'absint', $term_ids );

		if ( ! is_array( $flagged ) ) {
			return;
		}

		$changed = false;

		foreach ( $flagged as $taxonomy => $ids ) {
			if ( ! is_array( $ids ) ) {
				continue;
			}

			$remaining = array_diff( array_map( 'absint', $ids ), $term_ids );

			if ( count( $remaining ) === count( $ids ) ) {
				continue;
			}

			$flagged[ $taxonomy ] = array_values( $remaining );
			$changed              = true;
		}

		if ( $changed ) {
			update_option( $option, array_filter( $flagged ) );
		}
	}

	/**
	 * Deletes the given terms and then clears the option that lists the FakerPress terms.
	 *
	 * Terms that no longer exist in a registered taxonomy (deleted by hand) are skipped.
	 *
	 * @since 0.11.0 Skips terms that no longer exist instead of reporting them as failed.
	 *
	 * @param array $items Term IDs grouped by taxonomy, as returned by `fetch()`.
	 *
	 * @return array `wp_delete_term()` results grouped by taxonomy and keyed by term ID.
	 */
	public static function delete( $items ) {
		$deleted = [];
		foreach ( $items as $taxonomy => $terms ) {
			$deleted[ $taxonomy ] = [];

			foreach ( $terms as $term ) {
				// An unregistered taxonomy is not proof the term is gone, so it still reports as failed.
				if ( taxonomy_exists( $taxonomy ) && ! term_exists( (int) $term, $taxonomy ) ) {
					continue;
				}

				$deleted[ $taxonomy ][ $term ] = wp_delete_term( $term, $taxonomy );
			}
		}

		delete_option( 'fakerpress.module_flag.' . static::get_slug() );

		return $deleted;
	}

	/**
	 * Inserts the term with `wp_insert_term()` and adds its ID to the option that lists the FakerPress terms.
	 *
	 * @param mixed           $response Response so far, ignored.
	 * @param array           $data     Generated `name`, `taxonomy`, `description` and `parent_term`.
	 * @param Abstract_Module $module   Module being saved.
	 *
	 * @since 0.11.0 Returns the insert error instead of false.
	 *
	 * @return int|WP_Error The new term ID, or the error when the insert failed.
	 */
	public function filter_save_response( $response, array $data, Abstract_Module $module ) {
		$args = [
			'description' => $data['description'],
			'parent'      => $data['parent_term'],
		];

		$term_object = wp_insert_term( $data['name'], $data['taxonomy'], $args );
		if ( is_wp_error( $term_object ) ) {
			return $term_object;
		}

		$flagged = get_option( 'fakerpress.module_flag.' . $this::get_slug(), [] );

		// Ensure that this option is an Array by resetting the variable.
		if ( ! is_array( $flagged ) ) {
			$flagged = [];
		}

		if ( ! isset( $flagged[ $data['taxonomy'] ] ) || ! is_array( $flagged[ $data['taxonomy'] ] ) ) {
			$flagged[ $data['taxonomy'] ] = [];
		}
		$flagged[ $data['taxonomy'] ] = array_merge( $flagged[ $data['taxonomy'] ], (array) $term_object['term_id'] );

		// When in posts relating is harder so we store in the Options Table.
		update_option( 'fakerpress.module_flag.' . $this::get_slug(), $flagged );

		return $term_object['term_id'];
	}


	/**
	 * Parse the request data and generate the terms.
	 *
	 * @since 0.6.4
	 *
	 * @throws \Exception Exceptions from the Faker generators are not caught.
	 *
	 * @param int   $qty      The quantity of terms to generate.
	 * @param array $request  The request data.
	 *
	 * @since 0.11.0 Terms that fail to save are left out and their errors kept, see `get_errors()`.
	 *
	 * @return array|WP_Error IDs of the created terms, or a WP_Error when the quantity is below one.
	 */
	public function parse_request( int $qty, array $request = [] ) {
		$this->errors = [];

		if ( 0 === $qty || ! is_numeric( $qty ) || $qty < 1 ) {
			return new WP_Error( 'fakerpress_zero_terms', __( 'Zero is not a good number of terms to fake...', 'fakerpress' ) );
		}

		$this->set_locale( get( $request, 'locale', null ) );

		$name_size = get( $request, 'size' );

		// Fetch taxonomies.
		$taxonomies = get( $request, 'taxonomies', '' );
		$taxonomies = array_map( 'trim', explode( ',', $taxonomies ) );
		$taxonomies = array_intersect( get_taxonomies( [ 'public' => true ] ), $taxonomies );

		$metas   = get( $request, 'meta', [] );
		$results = [];

		for ( $i = 0; $i < $qty; $i++ ) {
			$this->set( 'taxonomy', $taxonomies );
			if ( null !== $name_size ) {
				$this->set( 'name', $name_size );
			} else {
				$this->set( 'name' );
			}
			$this->set( 'description' );
			$this->set( 'parent_term' );

			$term_id = $this->generate()->save();

			if ( is_wp_error( $term_id ) ) {
				$this->errors[] = $term_id;
				continue;
			}

			if ( $term_id && is_numeric( $term_id ) ) {
				foreach ( $metas as $meta_index => $meta ) {
					if ( ! isset( $meta['type'], $meta['name'] ) ) {
						continue;
					}

					$type = get( $meta, 'type' );
					$name = get( $meta, 'name' );
					unset( $meta['type'], $meta['name'] );

					if ( isset( $meta['weight'] ) ) {
						$meta['weight'] = absint( $meta['weight'] );
						$meta['weight'] = $meta['weight'] > 0 ? $meta['weight'] : 100;
					} else {
						$meta['weight'] = 100;
					}

					make( Meta::class )->set_locale( $this->get_locale() )->object( $term_id, 'term' )->with( $type, $name, $meta )->generate()->save();
				}
			}

			$results[] = $term_id;
		}

		$results = array_filter( (array) $results );

		return $results;
	}
}
