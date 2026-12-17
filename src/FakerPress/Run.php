<?php
/**
 * One generation run, as the run index keeps it.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * A generation run: who started it, with which module, and what it made.
 *
 * @since 0.12.1
 */
final class Run {

	/**
	 * Builds a run.
	 *
	 * @since 0.12.1
	 * @since 0.12.2 Added the optional seed.
	 *
	 * @param string  $run_id   The run ID, a lowercase version 7 UUID.
	 * @param string  $module   The slug of the module that started the run.
	 * @param int     $user_id  The user who started the run.
	 * @param string  $started  When the run started, ISO 8601 in UTC with milliseconds.
	 * @param int     $items    How many items the run generated.
	 * @param int     $batches  How many batches the run took.
	 * @param ?string $finished When the client finished the run, in the same format, or null while it is open.
	 * @param ?int    $seed     Optional. The seed the run was started with, or null when it was not seeded.
	 */
	public function __construct(
		public readonly string $run_id,
		public readonly string $module,
		public readonly int $user_id,
		public readonly string $started,
		public readonly int $items,
		public readonly int $batches,
		public readonly ?string $finished,
		public readonly ?int $seed = null
	) {}

	/**
	 * Builds a run from an entry of the index option.
	 *
	 * @since 0.12.1
	 *
	 * @param mixed $entry The stored entry.
	 *
	 * @return ?Run The run, or null when the entry is not a well-formed run.
	 */
	public static function from_array( mixed $entry ): ?Run {
		if (
			! is_array( $entry )
			|| ! is_string( $entry['run_id'] ?? null ) || ! UUID::is_v7( $entry['run_id'] )
			|| ! is_string( $entry['module'] ?? null )
			|| ! is_int( $entry['user_id'] ?? null )
			|| ! is_string( $entry['started'] ?? null )
			|| ! is_int( $entry['items'] ?? null )
			|| ! is_int( $entry['batches'] ?? null )
			|| ! ( is_string( $entry['finished'] ?? null ) || ( $entry['finished'] ?? null ) === null )
			|| ! ( is_int( $entry['seed'] ?? null ) || ( $entry['seed'] ?? null ) === null )
		) {
			return null;
		}

		return new self(
			strtolower( $entry['run_id'] ),
			$entry['module'],
			$entry['user_id'],
			$entry['started'],
			$entry['items'],
			$entry['batches'],
			$entry['finished'] ?? null,
			$entry['seed'] ?? null
		);
	}

	/**
	 * The run as stored in the index option and returned over REST.
	 *
	 * @since 0.12.1
	 * @since 0.12.2 Includes the seed the run was started with, null when it was not seeded.
	 *
	 * @return array{run_id: string, module: string, user_id: int, started: string, items: int, batches: int, finished: ?string, seed: ?int}
	 */
	public function to_array(): array {
		return [
			'run_id'   => $this->run_id,
			'module'   => $this->module,
			'user_id'  => $this->user_id,
			'started'  => $this->started,
			'items'    => $this->items,
			'batches'  => $this->batches,
			'finished' => $this->finished,
			'seed'     => $this->seed,
		];
	}

	/**
	 * Whether a user started this run.
	 *
	 * @since 0.12.1
	 *
	 * @param int $user_id The user ID.
	 *
	 * @return bool
	 */
	public function is_owned_by( int $user_id ): bool {
		return $user_id > 0 && $this->user_id === $user_id;
	}

	/**
	 * Whether a batch of a module, sent by a user, may join this run.
	 *
	 * @since 0.12.1
	 *
	 * @param string $module  The slug of the module the batch runs.
	 * @param int    $user_id The user sending the batch.
	 *
	 * @return bool
	 */
	public function accepts_batch( string $module, int $user_id ): bool {
		return $this->module === $module && $this->is_owned_by( $user_id ) && $this->finished === null;
	}
}
