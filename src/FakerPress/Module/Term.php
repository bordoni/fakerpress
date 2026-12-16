<?php
/**
 * Generation module for taxonomy terms.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress;
use FakerPress\Provider\Lorem_Text;
use WP_Error;

use function FakerPress\make;
use function FakerPress\get;

defined( 'ABSPATH' ) || exit;

/**
 * Generates terms with the WP_Term provider, marks them with term meta and lists their IDs in an option.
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
	 * Counts the terms `fetch()` lists, from the option that lists them.
	 *
	 * @since 0.12.1
	 *
	 * @return int
	 */
	public static function count(): int {
		return array_sum( array_map( 'count', array_filter( (array) static::fetch(), 'is_array' ) ) );
	}

	/**
	 * Whether FakerPress generated a term, which being on the list alone does not prove.
	 *
	 * @since 0.12.0
	 *
	 * @param \WP_Term $term   Term to check.
	 * @param array    $listed The listed term IDs grouped by taxonomy, as returned by `fetch()`.
	 *
	 * @return bool
	 */
	public static function is_generated( \WP_Term $term, array $listed ): bool {
		if ( get_term_meta( $term->term_id, self::META_KEY_MODULE, true ) === static::get_slug() ) {
			return true;
		}

		$listed = array_map( 'intval', (array) ( $listed[ $term->taxonomy ] ?? [] ) );

		// Terms generated before 0.12.0 have no term meta, but they are on the list and their name is Faker's Latin words.
		return in_array( $term->term_id, $listed, true ) && Lorem_Text::matches_words( $term->name );
	}

	/**
	 * Deletes the given terms and takes them off the option that lists the FakerPress terms.
	 *
	 * Terms that no longer exist in a registered taxonomy (deleted by hand) are skipped and taken off the list.
	 * Terms that could not be deleted, or that FakerPress did not generate (see `is_generated()`), stay on it.
	 *
	 * @since 0.11.0 Skips terms that no longer exist instead of reporting them as failed, and keeps the ones that failed on the list.
	 * @since 0.12.0 Keeps listed terms FakerPress did not generate.
	 *
	 * @param array $items Term IDs grouped by taxonomy, as returned by `fetch()`.
	 *
	 * @return array `wp_delete_term()` results grouped by taxonomy and keyed by term ID.
	 */
	public static function delete( $items ) {
		$option  = 'fakerpress.module_flag.' . static::get_slug();
		$flagged = static::fetch();
		$deleted = [];
		foreach ( $items as $taxonomy => $terms ) {
			$deleted[ $taxonomy ] = [];
			$gone                 = [];

			foreach ( $terms as $term ) {
				// An unregistered taxonomy is not proof the term is gone, so it still reports as failed.
				if ( taxonomy_exists( $taxonomy ) && ! term_exists( (int) $term, $taxonomy ) ) {
					$gone[] = $term;
					continue;
				}

				$object = get_term( (int) $term, $taxonomy );

				if ( ! $object instanceof \WP_Term || ! static::is_generated( $object, $flagged ) ) {
					$deleted[ $taxonomy ][ $term ] = false;
					continue;
				}

				$deleted[ $taxonomy ][ $term ] = wp_delete_term( $term, $taxonomy );

				if ( $deleted[ $taxonomy ][ $term ] === true ) {
					$gone[] = $term;
				}
			}

			$flagged[ $taxonomy ] = array_values( array_diff( $flagged[ $taxonomy ] ?? [], $gone ) );
		}

		$flagged = array_filter( $flagged );

		if ( ! $flagged ) {
			delete_option( $option );

			return $deleted;
		}

		update_option( $option, $flagged );

		return $deleted;
	}

	/**
	 * Inserts the term with `wp_insert_term()`, marks it with term meta and adds its ID to the option that lists the FakerPress terms.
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

		add_term_meta( $term_object['term_id'], self::META_KEY_MODULE, static::get_slug(), true );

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
	 * Gets the taxonomies the generator may create terms in: the public ones whose terms the current user can manage.
	 *
	 * @since 0.12.0
	 *
	 * @return string[] Taxonomy names.
	 */
	public static function get_allowed_taxonomies(): array {
		return array_values(
			array_filter(
				get_taxonomies( [ 'public' => true ] ),
				static fn( $taxonomy ) => current_user_can( get_taxonomy( $taxonomy )->cap->manage_terms )
			)
		);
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
	 * @since 0.12.0 Only uses the taxonomies from get_allowed_taxonomies().
	 *
	 * @return array|WP_Error IDs of the created terms, or a WP_Error when the quantity is below one or no taxonomy is allowed.
	 */
	public function parse_request( int $qty, array $request = [] ) {
		$this->errors = [];

		if ( 0 === $qty || ! is_numeric( $qty ) || $qty < 1 ) {
			return new WP_Error( 'fakerpress_zero_terms', __( 'Zero is not a good number of terms to fake...', 'fakerpress' ) );
		}

		$this->set_locale( get( $request, 'locale', null ) );

		$name_size = get( $request, 'size' );

		// With no taxonomy asked for, the allowed ones with an admin UI; a name that is not allowed never widens the choice.
		$requested  = array_filter( array_map( 'trim', explode( ',', (string) get( $request, 'taxonomies', '' ) ) ), static fn( $taxonomy ) => $taxonomy !== '' );
		$taxonomies = $requested
			? array_intersect( static::get_allowed_taxonomies(), $requested )
			: array_filter( static::get_allowed_taxonomies(), static fn( $taxonomy ) => get_taxonomy( $taxonomy )->show_ui );

		if ( ! $taxonomies ) {
			return new WP_Error( 'fakerpress_no_taxonomy', __( 'None of these taxonomies is public and open for your user to manage its terms.', 'fakerpress' ) );
		}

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
