<?php
/**
 * Migration of the generated term list from the legacy option to term meta.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress\Contracts\Service_Provider;
use WP_Term;

use function FakerPress\singleton;

/**
 * Copies the terms listed in the legacy `fakerpress.module_flag.terms` option into term meta, one
 * chunk per admin request, so the option can stop autoloading on every page load.
 *
 * The option is kept around after the migration finishes so an older plugin version can still
 * erase the terms; it is only switched to non-autoloaded.
 *
 * @since TBD
 */
class Term_Migration extends Service_Provider {

	/**
	 * Option that stores how far the migration got.
	 *
	 * @since TBD
	 *
	 * @var string
	 */
	public const STATE_OPTION = 'fakerpress.term_flag_migration';

	/**
	 * How many terms are copied per run.
	 *
	 * @since TBD
	 *
	 * @var int
	 */
	public const CHUNK_SIZE = 100;

	/**
	 * Registers the migration on `admin_init`, which runs before the erase request handler.
	 *
	 * @since TBD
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
	 * @since TBD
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
	 * @since TBD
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
	 * @since TBD
	 *
	 * @param int $limit How many terms to copy in this run.
	 *
	 * @return int How many terms were processed.
	 */
	public function run_step( int $limit = self::CHUNK_SIZE ): int {
		if ( $this->is_done() ) {
			return 0;
		}

		$state  = get_option( static::STATE_OPTION, [] );
		$offset = is_array( $state ) && isset( $state['offset'] ) ? max( 0, (int) $state['offset'] ) : 0;

		$pairs = $this->get_legacy_terms();
		$total = count( $pairs );

		if ( $offset >= $total ) {
			$this->finish();

			return 0;
		}

		$chunk = array_slice( $pairs, $offset, max( 1, $limit ) );
		$flag  = Term::get_flag();

		$processed = 0;
		foreach ( $chunk as $pair ) {
			[ $taxonomy, $term_id ] = $pair;

			$term = get_term( $term_id, $taxonomy );
			if ( $term instanceof WP_Term ) {
				// Terms shared between taxonomies reject term meta; fetch() still finds them in the legacy option.
				update_term_meta( $term_id, $flag, 1 );
			}

			++$processed;
		}

		$offset += $processed;

		if ( $offset >= $total ) {
			$this->finish();

			return $processed;
		}

		update_option(
			static::STATE_OPTION,
			[
				'offset' => $offset,
				'total'  => $total,
				'done'   => false,
			],
			false
		);

		return $processed;
	}

	/**
	 * Marks the migration as done and turns off autoload for the legacy option.
	 *
	 * When the autoload change does not stick the migration stays pending, so the next
	 * request tries again instead of leaving the option loading on every request.
	 *
	 * @since TBD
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
				'offset' => 0,
				'total'  => 0,
				'done'   => true,
			],
			false
		);
	}

	/**
	 * Flattens the legacy option into a list of taxonomy and term ID pairs.
	 *
	 * @since TBD
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_legacy_terms(): array {
		$legacy = get_option( Term::get_legacy_option_name(), [] );
		if ( ! is_array( $legacy ) ) {
			return [];
		}

		$pairs = [];
		foreach ( $legacy as $taxonomy => $term_ids ) {
			if ( ! is_array( $term_ids ) ) {
				continue;
			}

			foreach ( $term_ids as $term_id ) {
				$term_id = absint( $term_id );
				if ( $term_id > 0 ) {
					$pairs[] = [ (string) $taxonomy, $term_id ];
				}
			}
		}

		return $pairs;
	}
}
