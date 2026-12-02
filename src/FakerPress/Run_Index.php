<?php
/**
 * Keeps a small history of the generation runs started on the site.
 *
 * @package FakerPress
 */

namespace FakerPress;

/**
 * Stores the most recent runs in a non-autoloaded option, keyed by run ID.
 *
 * The index only holds history: the run ID stays on the items after its entry is capped out, but a later batch
 * is only accepted while the entry is still there. Entries are keyed by the lowercase UUID, and version 7 IDs
 * sort by their timestamp, so the keys are also the order the runs started in.
 *
 * @since 0.11.1
 */
class Run_Index {

	/**
	 * The option the index is stored in.
	 *
	 * @since 0.11.1
	 *
	 * @var string
	 */
	public const OPTION = 'fakerpress_recent_runs';

	/**
	 * How many runs the index keeps.
	 *
	 * @since 0.11.1
	 *
	 * @var int
	 */
	public const MAX_RUNS = 50;

	/**
	 * Adds a batch to a run, creating the entry on the first batch.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 * @param string $module The module slug that generated the batch.
	 * @param int    $items  How many items the batch generated.
	 *
	 * @return array|null The run entry, or null when the ID is not a version 7 UUID.
	 */
	public function record( string $run_id, string $module, int $items ): ?array {
		$run_id = strtolower( $run_id );

		if ( ! UUID::is_v7( $run_id ) ) {
			return null;
		}

		$runs = $this->read();

		if ( ! isset( $runs[ $run_id ] ) || ! is_array( $runs[ $run_id ] ) ) {
			$runs[ $run_id ] = [
				'run_id'   => $run_id,
				'module'   => sanitize_key( $module ),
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
		ksort( $runs );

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
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return array|null The run entry, or null when no run with that ID is in the index.
	 */
	public function finish( string $run_id ): ?array {
		$run_id = strtolower( $run_id );
		$runs   = $this->read();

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
	 * Drops a run from the index.
	 *
	 * The run ID stays on the items themselves; only the history entry is gone.
	 *
	 * @since 0.11.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return bool Whether the entry was there to remove.
	 */
	public function remove( string $run_id ): bool {
		$run_id = strtolower( $run_id );
		$runs   = $this->read();

		if ( ! isset( $runs[ $run_id ] ) || ! is_array( $runs[ $run_id ] ) ) {
			return false;
		}

		unset( $runs[ $run_id ] );

		$this->write( $runs );

		return true;
	}

	/**
	 * Gets one run from the index.
	 *
	 * @since 0.11.1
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
	 * @since 0.11.1
	 *
	 * @param int $limit Optional. How many runs to return. Defaults to every run the index keeps.
	 *
	 * @return array Run entries keyed by run ID, newest first.
	 */
	public function get_recent( int $limit = self::MAX_RUNS ): array {
		$runs = $this->read();

		krsort( $runs );

		if ( $limit > 0 && count( $runs ) > $limit ) {
			$runs = array_slice( $runs, 0, $limit, true );
		}

		return $runs;
	}

	/**
	 * Reads the index option.
	 *
	 * @since 0.11.1
	 *
	 * @return array
	 */
	protected function read(): array {
		$runs = get_option( self::OPTION, [] );

		return is_array( $runs ) ? $runs : [];
	}

	/**
	 * Writes the index option, without autoloading it on every request.
	 *
	 * @since 0.11.1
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
	 * @since 0.11.1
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
