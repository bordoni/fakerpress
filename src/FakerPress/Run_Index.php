<?php
/**
 * Keeps a small history of the generation runs started on the site.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the most recent runs in a non-autoloaded option, keyed by run ID.
 *
 * The index only holds history: the run ID stays on the items after its entry is capped out, but a later batch
 * is only accepted while the entry is still there. Entries are keyed by the lowercase UUID, and version 7 IDs
 * sort by their timestamp, so the keys are also the order the runs started in.
 *
 * The option name and the `_fakerpress_run_id` meta key (`Abstract_Module::RUN_ID_META_KEY`) are stable: add-ons
 * and later releases look runs up by them.
 *
 * @since 0.12.1
 */
class Run_Index {

	/**
	 * The option the index is stored in.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	public const OPTION = 'fakerpress_recent_runs';

	/**
	 * How many runs the index keeps.
	 *
	 * @since 0.12.1
	 *
	 * @var int
	 */
	public const MAX_RUNS = 50;

	/**
	 * Adds a batch to a run, creating the entry on the first batch.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id The run ID.
	 * @param string $module The module slug that generated the batch.
	 * @param int    $items   How many items the batch generated.
	 * @param int    $user_id The user who started the run. Only they can add batches to it or finish it.
	 *
	 * @return array|null The run entry, or null when the ID is not a version 7 UUID.
	 */
	public function record( string $run_id, string $module, int $items, int $user_id ): ?array {
		$run_id = strtolower( $run_id );

		if ( ! UUID::is_v7( $run_id ) ) {
			return null;
		}

		return $this->locked( fn() => $this->add_batch( $run_id, $module, $items, $user_id ) );
	}

	/**
	 * Adds a batch to a run, inside the lock record() holds.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id  The lowercase run ID.
	 * @param string $module  The module slug that generated the batch.
	 * @param int    $items   How many items the batch generated.
	 * @param int    $user_id The user who started the run.
	 *
	 * @return array The run entry.
	 */
	protected function add_batch( string $run_id, string $module, int $items, int $user_id ): array {
		$runs = $this->read_fresh();

		if ( ! isset( $runs[ $run_id ] ) || ! is_array( $runs[ $run_id ] ) ) {
			$runs[ $run_id ] = [
				'run_id'   => $run_id,
				'module'   => sanitize_key( $module ),
				'user_id'  => $user_id,
				'started'  => $this->format_started( $run_id ),
				'items'    => 0,
				'batches'  => 0,
				'finished' => null,
			];
		}

		$runs[ $run_id ]['items']   = (int) $runs[ $run_id ]['items'] + max( 0, $items );
		$runs[ $run_id ]['batches'] = (int) $runs[ $run_id ]['batches'] + 1;

		$entry = $runs[ $run_id ];

		// Newest last, so the cap and the reads can drop the oldest entries.
		ksort( $runs, SORT_STRING );

		if ( count( $runs ) > self::MAX_RUNS ) {
			$runs = array_slice( $runs, -self::MAX_RUNS, null, true );
		}

		$this->write( $runs );

		return $entry;
	}

	/**
	 * Marks a run as finished.
	 *
	 * Finishing twice keeps the first finish time, so a repeated request does not move it.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return array|null The run entry, or null when no run with that ID is in the index.
	 */
	public function finish( string $run_id ): ?array {
		$run_id = strtolower( $run_id );

		return $this->locked( fn() => $this->mark_finished( $run_id ) );
	}

	/**
	 * Marks a run as finished, inside the lock finish() holds.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id The lowercase run ID.
	 *
	 * @return array|null The run entry, or null when no run with that ID is in the index.
	 */
	protected function mark_finished( string $run_id ): ?array {
		$runs = $this->read_fresh();

		if ( ! isset( $runs[ $run_id ] ) || ! is_array( $runs[ $run_id ] ) ) {
			return null;
		}

		if ( empty( $runs[ $run_id ]['finished'] ) ) {
			$runs[ $run_id ]['finished'] = gmdate( 'c' );
			$this->write( $runs );
		}

		return $runs[ $run_id ];
	}

	/**
	 * Gets one run from the index.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return array|null The run entry, or null when it is not in the index.
	 */
	public function get( string $run_id ): ?array {
		$runs = $this->read();
		$run  = $runs[ strtolower( $run_id ) ] ?? null;

		return is_array( $run ) ? $run : null;
	}

	/**
	 * Gets the most recent runs, newest first.
	 *
	 * @since 0.12.1
	 *
	 * @param int $limit Optional. How many runs to return. Defaults to every run the index keeps.
	 *
	 * @return array Run entries keyed by run ID, newest first.
	 */
	public function get_recent( int $limit = self::MAX_RUNS ): array {
		$runs = $this->read();

		krsort( $runs, SORT_STRING );

		if ( $limit > 0 && count( $runs ) > $limit ) {
			$runs = array_slice( $runs, 0, $limit, true );
		}

		return $runs;
	}

	/**
	 * Reads the index option.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	protected function read(): array {
		$runs = get_option( self::OPTION, [] );

		return is_array( $runs ) ? $runs : [];
	}

	/**
	 * Reads the index option straight from the database, skipping the cache.
	 *
	 * Another request may have written the option since this one cached it, so a write starts from this read.
	 *
	 * @since 0.12.1
	 *
	 * @return array
	 */
	protected function read_fresh(): array {
		global $wpdb;

		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The cached copy may be stale, see above.
		$runs  = null === $value ? [] : maybe_unserialize( $value );

		return is_array( $runs ) ? $runs : [];
	}

	/**
	 * Runs a read and write of the index while holding a database lock.
	 *
	 * Two runs can save a batch at the same time; without the lock the second write would drop the first run's
	 * entry and its next batch would be refused. When the database has no named locks, or the wait times out,
	 * the write goes ahead unlocked: the index is history, not content.
	 *
	 * @since 0.12.1
	 *
	 * @param callable $callback Reads, changes and writes the index.
	 *
	 * @return mixed What the callback returns.
	 */
	protected function locked( callable $callback ) {
		global $wpdb;

		// The table prefix keeps sites that share a database, and the sites of a network, apart.
		$name   = $wpdb->prefix . self::OPTION;
		$locked = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, 5 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		try {
			return $callback();
		} finally {
			if ( $locked ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/**
	 * Writes the index option, without autoloading it on every request.
	 *
	 * @since 0.12.1
	 *
	 * @param array $runs Run entries keyed by run ID.
	 *
	 * @return void
	 */
	protected function write( array $runs ): void {
		update_option( self::OPTION, $runs, false );
	}

	/**
	 * Formats the start of a run from the timestamp in its UUID.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return string ISO 8601 date in UTC.
	 */
	protected function format_started( string $run_id ): string {
		$timestamp_ms = UUID::timestamp_ms( $run_id );

		if ( null === $timestamp_ms ) {
			return gmdate( 'c' );
		}

		return gmdate( 'Y-m-d\TH:i:s', intdiv( $timestamp_ms, 1000 ) ) . sprintf( '.%03dZ', $timestamp_ms % 1000 );
	}
}
