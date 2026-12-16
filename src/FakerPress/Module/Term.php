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
 * Generates terms with the WP_Term provider and flags each one with term meta, the same way posts,
 * users and comments are flagged.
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
	public function hook(): void {
	}

	/**
	 * Returns the option that older versions used to list the generated terms.
	 *
	 * @since 0.12.1
	 *
	 * @return string Option name.
	 */
	public static function get_legacy_option_name(): string {
		return 'fakerpress.module_flag.' . static::get_slug();
	}

	/**
	 * Returns the term IDs older versions listed in the legacy option, grouped by taxonomy.
	 *
	 * @since 0.12.1
	 *
	 * @return array<string, array<int, int|string>> Term IDs grouped by taxonomy, empty when there is no list.
	 */
	public static function get_legacy_list(): array {
		$listed = get_option( static::get_legacy_option_name(), [] );

		return is_array( $listed ) ? array_filter( $listed, 'is_array' ) : [];
	}

	/**
	 * Fetches the terms created by FakerPress.
	 *
	 * Terms are found through the flag term meta. While the legacy option that older versions
	 * filled with generated term IDs still exists, its entries are merged in so terms created
	 * before the upgrade stay erasable.
	 *
	 * @param array $args Overwrite the default arguments used to query the terms.
	 *
	 * @return array Term IDs grouped by taxonomy.
	 */
	public static function fetch( array $args = [] ): array {
		$defaults = [
			'taxonomy'   => array_values( get_taxonomies() ),
			'hide_empty' => false,
			'fields'     => 'all',
			'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Lists every term FakerPress generated, found by its flag meta (bulk delete).
				[
					'key'   => static::get_flag(),
					'value' => true,
					'type'  => 'BINARY',
				],
			],
		];

		$query_args           = wp_parse_args( $args, $defaults );
		$query_args['fields'] = 'all'; // The IDs are grouped by taxonomy below, which needs the term objects.
		$terms                = get_terms( $query_args );

		$flagged = [];
		$seen    = [];
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$taxonomy = $term->taxonomy;
				$term_id  = (int) $term->term_id;

				$flagged[ $taxonomy ][]        = $term_id;
				$seen[ $taxonomy ][ $term_id ] = true;
			}
		}

		// Listed terms of a taxonomy that is no longer registered are kept, so delete() reports them as failed.
		$taxonomies = isset( $args['taxonomy'] ) ? (array) $args['taxonomy'] : null;

		foreach ( static::get_legacy_list() as $taxonomy => $term_ids ) {
			if ( $taxonomies !== null && ! in_array( $taxonomy, $taxonomies, true ) ) {
				continue;
			}

			foreach ( $term_ids as $term_id ) {
				$term_id = absint( $term_id );

				if ( $term_id > 0 && ! isset( $seen[ $taxonomy ][ $term_id ] ) ) {
					$flagged[ $taxonomy ][]        = $term_id;
					$seen[ $taxonomy ][ $term_id ] = true;
				}
			}
		}

		return $flagged;
	}

	/**
	 * Whether FakerPress generated a term, which being flagged or on the legacy list alone does not prove.
	 *
	 * @since 0.12.0
	 * @since 0.12.1 A term with the flag term meta counts as listed, since the legacy list was copied into it.
	 *
	 * @param \WP_Term $term   Term to check.
	 * @param array    $listed The listed term IDs grouped by taxonomy, as returned by `fetch()` or `get_legacy_list()`.
	 *
	 * @return bool
	 */
	public static function is_generated( \WP_Term $term, array $listed ): bool {
		if ( get_term_meta( $term->term_id, self::META_KEY_MODULE, true ) === static::get_slug() ) {
			return true;
		}

		$listed = array_map( 'intval', (array) ( $listed[ $term->taxonomy ] ?? [] ) );
		$known  = in_array( $term->term_id, $listed, true ) || get_term_meta( $term->term_id, static::get_flag(), true );

		// Terms generated before 0.12.0 have no module meta, but they are flagged or listed and their name is Faker's Latin words.
		return $known && Lorem_Text::matches_words( $term->name );
	}

	/**
	 * Deletes the given terms and takes them off the legacy option that listed the FakerPress terms.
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
		$option  = static::get_legacy_option_name();
		$flagged = static::get_legacy_list();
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
	 * Inserts the term with `wp_insert_term()` and flags it with term meta.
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

		update_term_meta( $term_object['term_id'], static::get_flag(), 1 );
		add_term_meta( $term_object['term_id'], self::META_KEY_MODULE, static::get_slug(), true );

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
