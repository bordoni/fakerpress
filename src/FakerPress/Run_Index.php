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
 * The index holds history, and a later batch is only accepted while its run is in it. The run ID stays on the
 * items after the entry is capped out. Entries are keyed by the lowercase UUID, and version 7 IDs sort by their
 * timestamp, so the keys are also the order the runs started in.
 *
 * The option name and the `_fakerpress_run_id` meta key (`Abstract_Module::RUN_ID_META_KEY`) are stable: add-ons
 * and later releases look runs up by them. This class is the storage for the index, so it is the one place that
 * reads and writes the option.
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
	 * How many times a write is tried again after another request changed the index first.
	 *
	 * @since 0.12.1
	 *
	 * @var int
	 */
	public const WRITE_ATTEMPTS = 5;

	/**
	 * Adds a batch to a run, creating the entry on the first batch.
	 *
	 * A run that was finished while the batch ran still counts it: its items already carry the run ID.
	 *
	 * @since 0.12.1
	 * @since 0.12.2 Stores the seed the run was started with, only on the first batch.
	 *
	 * @param string $run_id  The run ID.
	 * @param string $module  The module slug that generated the batch.
	 * @param int    $items   How many items the batch generated.
	 * @param int    $user_id The user who started the run. Only they can add batches to it or finish it.
	 * @param ?int   $seed    Optional. The seed the run was started with, or null when it was not seeded.
	 *
	 * @return ?Run The run, or null when the ID is not a version 7 UUID, the run belongs to another user or
	 *              module, or the index could not be written.
	 */
	public function record( string $run_id, string $module, int $items, int $user_id, ?int $seed = null ): ?Run {
		$run_id = strtolower( $run_id );
		$module = sanitize_key( $module );

		if ( ! UUID::is_v7( $run_id ) ) {
			return null;
		}

		return $this->change(
			function ( array $runs ) use ( $run_id, $module, $items, $user_id, $seed ): array {
				$run = Run::from_array( $runs[ $run_id ] ?? null );

				if ( $run !== null && ( $run->module !== $module || ! $run->is_owned_by( $user_id ) ) ) {
					return [ null, null ];
				}

				$run ??= new Run( $run_id, $module, $user_id, $this->format_time( (int) UUID::timestamp_ms( $run_id ) ), 0, 0, null, $seed );
				$run   = new Run( $run->run_id, $run->module, $run->user_id, $run->started, $run->items + max( 0, $items ), $run->batches + 1, $run->finished, $run->seed );

				$runs[ $run_id ] = $run->to_array();

				return [ $this->cap( $runs ), $run ];
			}
		);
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
	 * @return ?Run The run, or null when no run with that ID is in the index or the index could not be written.
	 */
	public function finish( string $run_id ): ?Run {
		$run_id = strtolower( $run_id );

		return $this->change(
			function ( array $runs ) use ( $run_id ): array {
				$run = Run::from_array( $runs[ $run_id ] ?? null );

				if ( $run === null || $run->finished !== null ) {
					return [ null, $run ];
				}

				$run             = new Run( $run->run_id, $run->module, $run->user_id, $run->started, $run->items, $run->batches, $this->format_time( (int) floor( microtime( true ) * 1000 ) ), $run->seed );
				$runs[ $run_id ] = $run->to_array();

				return [ $runs, $run ];
			}
		);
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
	 * Reads the index from the database, changes it and writes it back only if no other request wrote it since.
	 *
	 * Two runs can save a batch at the same time. The write is a compare-and-swap: it only replaces the value
	 * that was read, so a write that lost the race changes nothing and starts over from the new value. It works
	 * the same on every database WordPress runs on, and never drops another run's entry.
	 *
	 * @since 0.12.1
	 *
	 * @param callable $change Gets the stored entries and returns `[ ?array $entries_to_write, ?Run $result ]`.
	 *                         Null entries write nothing.
	 *
	 * @return ?Run The callback's result, or null when the index could not be read or written.
	 */
	protected function change( callable $change ): ?Run {
		global $wpdb;

		for ( $attempt = 0; $attempt < self::WRITE_ATTEMPTS; $attempt++ ) {
			// Straight from the database: the cached copy may be older than another request's write.
			$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See above.

			// A failed read must not look like an empty index, or the write would wipe it.
			if ( $wpdb->last_error !== '' ) {
				return null;
			}

			$runs = $stored === null ? [] : maybe_unserialize( $stored );

			[ $write, $result ] = $change( is_array( $runs ) ? $runs : [] );

			if ( $write === null || $this->swap( $stored, $write ) ) {
				return $result;
			}
		}

		return null;
	}

	/**
	 * Writes the index if it still holds the value that was read.
	 *
	 * @since 0.12.1
	 *
	 * @param ?string $stored The raw value that was read, or null when the option did not exist.
	 * @param array   $runs   Run entries keyed by run ID.
	 *
	 * @return bool Whether the write happened.
	 */
	protected function swap( ?string $stored, array $runs ): bool {
		global $wpdb;

		$value = maybe_serialize( $runs );

		// Nothing changed, such as a run old enough to be capped out at once: MySQL would report no row updated.
		if ( $value === $stored ) {
			return true;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The options API has no compare-and-swap.
		$written = $stored === null
			// Not autoloaded: 'off' is what WordPress writes for that since 6.6, and older versions only autoload 'yes'.
			? $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", self::OPTION, $value ) )
			: $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, self::OPTION, $stored ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		if ( $written !== 1 ) {
			return false;
		}

		// The options cache did not see this write.
		wp_cache_delete( self::OPTION, 'options' );

		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ self::OPTION ] ) ) {
			unset( $notoptions[ self::OPTION ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}

		return true;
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
