<?php
/**
 * Migration of the generated term list from the legacy option to term meta.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress\Contracts\Service_Provider;

use function FakerPress\singleton;

defined( 'ABSPATH' ) || exit;

/**
 * Copies the terms listed in the legacy `fakerpress.module_flag.terms` option into term meta, one
 * chunk per admin request, so the option can stop autoloading on every page load.
 *
 * The option is kept around after the migration finishes so an older plugin version can still
 * erase the terms; it is only switched to non-autoloaded.
 *
 * @since 0.12.1
 */
class Term_Migration extends Service_Provider {

	/**
	 * Option that stores how far the migration got.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	public const STATE_OPTION = 'fakerpress.term_flag_migration';

	/**
	 * How many terms are copied per run.
	 *
	 * @since 0.12.1
	 *
	 * @var int
	 */
	public const CHUNK_SIZE = 100;

	/**
	 * Registers the migration on `admin_init`, which runs before the erase request handler.
	 *
	 * @since 0.12.1
	 *
	 * @return void
	 */
	public function register(): void {
		singleton( static::class, $this );

		add_action( 'admin_init', [ $this, 'maybe_run' ] );
	}

	/**
	 * Runs one migration chunk when there is something left to migrate.
	 *
	 * @since 0.12.1
	 *
	 * @return void
	 */
	public function maybe_run(): void {
		if ( $this->is_done() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$this->run_step( static::CHUNK_SIZE );
	}

	/**
	 * Tells whether the migration finished.
	 *
	 * @since 0.12.1
	 *
	 * @return bool
	 */
	public function is_done(): bool {
		$state = get_option( static::STATE_OPTION, [] );

		return is_array( $state ) && ! empty( $state['done'] );
	}

	/**
	 * Copies one chunk of legacy terms into term meta and saves the progress.
	 *
	 * @since 0.12.1
	 *
	 * @param int $limit How many terms to copy in this run.
	 *
	 * @return int How many terms were processed.
	 */
	public function run_step( int $limit = self::CHUNK_SIZE ): int {
		if ( $this->is_done() ) {
			return 0;
		}

		$state = get_option( static::STATE_OPTION, [] );
		$after = is_array( $state ) && isset( $state['last_term_id'] ) ? max( 0, (int) $state['last_term_id'] ) : 0;

		// Resume after the last term ID copied, not at a position, so terms erased between runs do not make it skip any.
		$pairs = array_values(
			array_filter(
				$this->get_legacy_terms(),
				static function ( array $pair ) use ( $after ): bool {
					return $pair[1] > $after;
				}
			)
		);
		usort(
			$pairs,
			static function ( array $a, array $b ): int {
				return $a[1] <=> $b[1];
			}
		);

		$chunk = array_slice( $pairs, 0, max( 1, $limit ) );
		if ( $chunk ) {
			// An ID listed under two taxonomies is copied in one run, so the cursor never passes half of it.
			$last  = $chunk[ count( $chunk ) - 1 ][1];
			$chunk = array_values(
				array_filter(
					$pairs,
					static function ( array $pair ) use ( $last ): bool {
						return $pair[1] <= $last;
					}
				)
			);
		}

		$existing = $this->get_existing_terms( array_column( $chunk, 1 ) );
		if ( $existing === null ) {
			return 0; // The lookup failed: keep the cursor, the next run tries the same chunk.
		}

		$flag = Term::get_flag();

		foreach ( $chunk as [ $taxonomy, $term_id ] ) {
			// Only a term that is still in the taxonomy it was listed under, registered or not, gets the flag.
			// Terms shared between taxonomies reject term meta; fetch() still finds them in the legacy option.
			if ( isset( $existing[ $term_id ][ $taxonomy ] ) ) {
				update_term_meta( $term_id, $flag, 1 );
			}

			$after = $term_id;
		}

		if ( count( $chunk ) === count( $pairs ) ) {
			$this->finish();

			return count( $chunk );
		}

		update_option(
			static::STATE_OPTION,
			[
				'last_term_id' => $after,
				'done'         => false,
			],
			false
		);

		return count( $chunk );
	}

	/**
	 * Marks the migration as done and turns off autoload for the legacy option.
	 *
	 * When the autoload change does not stick the migration stays pending, so the next
	 * request tries again instead of leaving the option loading on every request.
	 *
	 * @since 0.12.1
	 *
	 * @return void
	 */
	protected function finish(): void {
		$legacy_option = Term::get_legacy_option_name();

		wp_set_option_autoload( $legacy_option, false );

		$autoloaded_options = wp_load_alloptions( true );
		if ( array_key_exists( $legacy_option, $autoloaded_options ) ) {
			return;
		}

		update_option(
			static::STATE_OPTION,
			[
				'last_term_id' => 0,
				'done'         => true,
			],
			false
		);
	}

	/**
	 * Reads which taxonomies the given terms are in, from the tables, so taxonomies that are not registered count too.
	 *
	 * @since 0.12.1
	 *
	 * @param int[] $term_ids Term IDs.
	 *
	 * @return array<int, array<string, true>>|null Taxonomy names keyed by term ID, null when the query failed.
	 */
	protected function get_existing_terms( array $term_ids ): ?array {
		global $wpdb;

		$term_ids = array_values( array_unique( array_map( 'intval', $term_ids ) ) );
		if ( ! $term_ids ) {
			return [];
		}

		$placeholders = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
		$rows         = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One bounded lookup per migration chunk.
			$wpdb->prepare( "SELECT term_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE term_id IN ($placeholders)", $term_ids ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The interpolated part is only %d placeholders, one per ID.
		);

		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			return null;
		}

		$existing = [];
		foreach ( $rows as $row ) {
			$existing[ (int) $row->term_id ][ $row->taxonomy ] = true;
		}

		return $existing;
	}

	/**
	 * Flattens the legacy option into a list of taxonomy and term ID pairs.
	 *
	 * @since 0.12.1
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_legacy_terms(): array {
		$pairs = [];
		foreach ( Term::get_legacy_list() as $taxonomy => $term_ids ) {
			foreach ( $term_ids as $term_id ) {
				$pairs[] = [ (string) $taxonomy, $term_id ];
			}
		}

		return $pairs;
	}
}
