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
	 * @param string $run_id  The run ID.
	 * @param string $module  The module slug that generated the batch.
	 * @param int    $items   How many items the batch generated.
	 * @param int    $user_id The user who started the run. Only they can add batches to it or finish it.
	 *
	 * @return ?Run The run, or null when the ID is not a version 7 UUID or the index could not be read.
	 */
	public function record( string $run_id, string $module, int $items, int $user_id ): ?Run {
		$run_id = strtolower( $run_id );

		if ( ! UUID::is_v7( $run_id ) ) {
			return null;
		}

		return $this->locked( fn(): ?Run => $this->add_batch( $run_id, $module, $items, $user_id ) );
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
	 * @return ?Run The run, or null when the index could not be read.
	 */
	protected function add_batch( string $run_id, string $module, int $items, int $user_id ): ?Run {
		$runs = $this->read_fresh();

		if ( $runs === null ) {
			return null;
		}

		$module = sanitize_key( $module );
		$run    = Run::from_array( $runs[ $run_id ] ?? null );

		// Checked again under the lock: the run may have been finished since the batch was let in.
		if ( $run !== null && ! $run->accepts_batch( $module, $user_id ) ) {
			return null;
		}

		$run ??= new Run( $run_id, $module, $user_id, $this->format_time( (int) UUID::timestamp_ms( $run_id ) ), 0, 0, null );
		$run   = new Run( $run->run_id, $run->module, $run->user_id, $run->started, $run->items + max( 0, $items ), $run->batches + 1, $run->finished );

		$runs[ $run_id ] = $run->to_array();

		$runs = $this->cap( $runs );

		$this->write( $runs );

		return $run;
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
	 * @return ?Run The run, or null when no run with that ID is in the index.
	 */
	public function finish( string $run_id ): ?Run {
		$run_id = strtolower( $run_id );

		return $this->locked( fn(): ?Run => $this->mark_finished( $run_id ) );
	}

	/**
	 * Marks a run as finished, inside the lock finish() holds.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id The lowercase run ID.
	 *
	 * @return ?Run The run, or null when no run with that ID is in the index or the index could not be read.
	 */
	protected function mark_finished( string $run_id ): ?Run {
		$runs = $this->read_fresh();

		if ( $runs === null ) {
			return null;
		}

		$run = Run::from_array( $runs[ $run_id ] ?? null );

		if ( $run === null || $run->finished !== null ) {
			return $run;
		}

		$run             = new Run( $run->run_id, $run->module, $run->user_id, $run->started, $run->items, $run->batches, $this->format_time( (int) floor( microtime( true ) * 1000 ) ) );
		$runs[ $run_id ] = $run->to_array();

		$this->write( $runs );

		return $run;
	}

	/**
	 * Gets one run from the index.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return ?Run The run, or null when it is not in the index.
	 */
	public function get( string $run_id ): ?Run {
		return Run::from_array( $this->read()[ strtolower( $run_id ) ] ?? null );
	}

	/**
	 * Gets the most recent runs, newest first.
	 *
	 * @since 0.12.1
	 *
	 * @param int $limit Optional. How many runs to return, at least one. Defaults to every run the index keeps.
	 *
	 * @return array<string, Run> Runs keyed by run ID, newest first.
	 */
	public function get_recent( int $limit = self::MAX_RUNS ): array {
		$runs = array_filter( array_map( [ Run::class, 'from_array' ], $this->read() ) );

		krsort( $runs, SORT_STRING );

		return array_slice( $runs, 0, max( 1, $limit ), true );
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
	 * @return ?array The stored entries, or null when the query failed, so the caller does not overwrite them.
	 */
	protected function read_fresh(): ?array {
		global $wpdb;

		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The cached copy may be stale, see above.

		if ( $wpdb->last_error !== '' ) {
			return null;
		}

		$runs = $value === null ? [] : maybe_unserialize( $value );

		return is_array( $runs ) ? $runs : [];
	}

	/**
	 * Keeps the index at MAX_RUNS entries, oldest first out, finished runs before open ones.
	 *
	 * A later batch is only accepted while its run is in the index, so an open run, such as a long generation
	 * in another tab, is the last thing dropped.
	 *
	 * @since 0.12.1
	 *
	 * @param array $runs Run entries keyed by run ID.
	 *
	 * @return array The entries to keep, oldest first.
	 */
	protected function cap( array $runs ): array {
		ksort( $runs, SORT_STRING );

		$over = count( $runs ) - self::MAX_RUNS;

		foreach ( [ true, false ] as $finished ) {
			foreach ( $runs as $id => $entry ) {
				if ( $over <= 0 ) {
					return $runs;
				}

				if ( ! empty( $entry['finished'] ) === $finished ) {
					unset( $runs[ $id ] );
					--$over;
				}
			}
		}

		return $runs;
	}

	/**
	 * Runs a read and write of the index while holding a database lock.
	 *
	 * Two runs can save a batch at the same time; without the lock the second write would drop the first run's
	 * entry and its next batch would be refused. When the lock is held elsewhere past the wait, nothing is
	 * written and the callback is not run, so this request's entry is the one lost, not another run's. A database
	 * without named locks, such as SQLite, runs the callback unlocked.
	 *
	 * @since 0.12.1
	 *
	 * @param callable $callback Reads, changes and writes the index.
	 *
	 * @return mixed What the callback returns.
	 */
	protected function locked( callable $callback ): mixed {
		global $wpdb;

		// The table prefix keeps sites that share a database, and the sites of a network, apart; the hash keeps
		// the name under MySQL's 64 characters whatever the prefix.
		$name = 'fakerpress_runs_' . md5( $wpdb->prefix );

		// Databases without named locks, such as SQLite, answer with an error that must not reach the response.
		$suppressed = $wpdb->suppress_errors();
		$lock       = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, 5 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppressed );

		// 0 is a timeout: another request holds the lock. Null means the database has no named locks.
		if ( (string) $lock === '0' ) {
			return null;
		}

		$locked = (string) $lock === '1';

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
	 * Formats a Unix time in milliseconds the way the index stores times.
	 *
	 * Start and finish use the same precision, so a run never seems to finish before it started.
	 *
	 * @since 0.12.1
	 *
	 * @param int $timestamp_ms Unix time in milliseconds.
	 *
	 * @return string ISO 8601 date in UTC with milliseconds.
	 */
	protected function format_time( int $timestamp_ms ): string {
		return gmdate( 'Y-m-d\TH:i:s', intdiv( $timestamp_ms, 1000 ) ) . sprintf( '.%03dZ', $timestamp_ms % 1000 );
	}
}
