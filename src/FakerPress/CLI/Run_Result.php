<?php
/**
 * The outcome of a whole generation run.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

/**
 * Class Run_Result.
 *
 * @since 0.11.2
 *
 * @package FakerPress\CLI
 */
final class Run_Result {

	/**
	 * Builds the result.
	 *
	 * @since 0.11.2
	 *
	 * @param Step_Result[] $steps One result per step that ran.
	 * @param string|null   $error Reason the run stopped, when a step could not complete.
	 */
	public function __construct( private array $steps, private ?string $error = null ) {}

	/**
	 * Gets the reason the run stopped, if any.
	 *
	 * @since 0.11.2
	 *
	 * @return string|null
	 */
	public function get_error(): ?string {
		return $this->error;
	}

	/**
	 * Gets one result per step that ran.
	 *
	 * @since 0.11.2
	 *
	 * @return Step_Result[]
	 */
	public function get_steps(): array {
		return $this->steps;
	}

	/**
	 * Gets how many items were created in total.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_generated(): int {
		$generated = 0;

		foreach ( $this->steps as $step ) {
			$generated += $step->get_generated();
		}

		return $generated;
	}

	/**
	 * Gets how many items failed to save in total.
	 *
	 * @since 0.11.2
	 *
	 * @return int
	 */
	public function get_failed(): int {
		$failed = 0;

		foreach ( $this->steps as $step ) {
			$failed += $step->get_failed();
		}

		return $failed;
	}

	/**
	 * Gets the IDs of every created item, in generation order.
	 *
	 * @since 0.11.2
	 *
	 * @return int[]
	 */
	public function get_ids(): array {
		$ids = [];

		foreach ( $this->steps as $step ) {
			$ids[] = $step->get_ids();
		}

		return $ids ? array_merge( ...$ids ) : [];
	}

	/**
	 * Gets the seconds the whole run took.
	 *
	 * @since 0.11.2
	 *
	 * @return float
	 */
	public function get_time(): float {
		$time = 0.0;

		foreach ( $this->steps as $step ) {
			$time += $step->get_time();
		}

		return $time;
	}

	/**
	 * Whether every step created all of its requested items.
	 *
	 * @since 0.11.2
	 *
	 * @return bool
	 */
	public function is_success(): bool {
		if ( null !== $this->error ) {
			return false;
		}

		foreach ( $this->steps as $step ) {
			if ( ! $step->is_success() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Serialises the run for the JSON output.
	 *
	 * @since 0.11.2
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return [
			'success'   => $this->is_success(),
			'generated' => $this->get_generated(),
			'failed'    => $this->get_failed(),
			'error'     => $this->error,
			'time'      => round( $this->get_time(), 3 ),
			'steps'     => array_map(
				static fn( Step_Result $step ): array => $step->to_array(),
				$this->steps
			),
		];
	}
}
