<?php
/**
 * Loads a generation config file for WP-CLI.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

use FakerPress\Exceptions\Invalid_Config_Exception;
use JsonException;

/**
 * Class Config_File.
 *
 * The whole file is read, parsed and normalised before a single item is generated, so a bad step at
 * the bottom of a config cannot leave half a dataset behind.
 *
 * @since 0.11.2
 *
 * @package FakerPress\CLI
 */
final class Config_File {

	/**
	 * Builds the loader.
	 *
	 * @since 0.11.2
	 *
	 * @param Argument_Parser $argument_parser Resolves module names and validates their parameters.
	 */
	public function __construct( private Argument_Parser $argument_parser ) {}

	/**
	 * Reads a JSON file into a validated generation set.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the file is missing, unreadable or not valid JSON.
	 *
	 * @param string $path Path to the JSON config file.
	 *
	 * @return Generation_Set
	 */
	public function load( string $path ): Generation_Set {
		if ( '' === trim( $path ) ) {
			throw new Invalid_Config_Exception( __( 'The --config path is required.', 'fakerpress' ) );
		}

		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Path to the config file. */
					__( 'The config file "%s" does not exist or is not readable.', 'fakerpress' ),
					$path
				)
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- Reads a local config file, not a remote resource.
		$contents = file_get_contents( $path );

		if ( false === $contents ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Path to the config file. */
					__( 'The config file "%s" could not be read.', 'fakerpress' ),
					$path
				)
			);
		}

		return $this->parse( $contents );
	}

	/**
	 * Parses JSON config contents into a validated generation set.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the JSON is malformed or a step is invalid.
	 *
	 * @param string $json Config contents.
	 *
	 * @return Generation_Set
	 */
	public function parse( string $json ): Generation_Set {
		try {
			$data = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $exception ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Reason the JSON parser rejected the config. */
					__( 'The config is not valid JSON: %s.', 'fakerpress' ),
					$exception->getMessage()
				),
				0,
				$exception
			);
		}

		return $this->from_array( $data );
	}

	/**
	 * Validates decoded config contents.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the structure or a step is invalid.
	 *
	 * @param mixed $data Decoded config contents.
	 *
	 * @return Generation_Set
	 */
	public function from_array( $data ): Generation_Set {
		if ( ! is_array( $data ) || ( [] !== $data && array_is_list( $data ) ) ) {
			throw new Invalid_Config_Exception( __( 'The config must be a JSON object with a "steps" array.', 'fakerpress' ) );
		}

		$unknown = array_diff( array_keys( $data ), [ 'steps' ] );

		if ( $unknown ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Unknown top-level keys in the config. */
					__( 'The config only accepts a "steps" array. Unknown keys: %s.', 'fakerpress' ),
					implode( ', ', $unknown )
				)
			);
		}

		if ( ! isset( $data['steps'] ) || ! is_array( $data['steps'] ) || ! array_is_list( $data['steps'] ) ) {
			throw new Invalid_Config_Exception( __( 'The config "steps" entry must be a non-empty array of steps.', 'fakerpress' ) );
		}

		if ( [] === $data['steps'] ) {
			throw new Invalid_Config_Exception( __( 'The config must list at least one step.', 'fakerpress' ) );
		}

		$steps = [];

		foreach ( $data['steps'] as $index => $step ) {
			$steps[] = $this->parse_step( $step, (int) $index );
		}

		return new Generation_Set( $steps );
	}

	/**
	 * Validates one step of the config.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the step has an unknown key, no quantity or bad parameters.
	 *
	 * @param mixed $step  Decoded step.
	 * @param int   $index Position of the step, zero based.
	 *
	 * @return Generation_Step
	 */
	private function parse_step( $step, int $index ): Generation_Step {
		$label = sprintf( 'steps[%d]', $index );

		if ( ! is_array( $step ) || array_is_list( $step ) ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Position of the step in the config. */
					__( '"%s" must be an object with module, quantity and optional params.', 'fakerpress' ),
					$label
				)
			);
		}

		$unknown = array_diff( array_keys( $step ), [ 'module', 'quantity', 'params' ] );

		if ( $unknown ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: 1: Position of the step, 2: Unknown keys on that step. */
					__( '"%1$s" accepts only module, quantity and params. Unknown keys: %2$s.', 'fakerpress' ),
					$label,
					implode( ', ', $unknown )
				)
			);
		}

		if ( ! isset( $step['module'] ) || ! is_string( $step['module'] ) ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Position of the step in the config. */
					__( '"%s" needs a module name.', 'fakerpress' ),
					$label
				)
			);
		}

		if ( ! array_key_exists( 'quantity', $step ) ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Position of the step in the config. */
					__( '"%s" needs a quantity of items to generate.', 'fakerpress' ),
					$label
				)
			);
		}

		$quantity = $this->argument_parser->parse_quantity( $step['quantity'], $label . ' quantity' );

		// Only an omitted params key gets the default. A present null is a typo, not an empty rule set.
		// An empty object decodes to an empty array, which is valid and indistinguishable from [] here.
		if ( array_key_exists( 'params', $step ) && ! is_array( $step['params'] ) ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Position of the step in the config. */
					__( '"%s" params must be an object of module parameters.', 'fakerpress' ),
					$label
				)
			);
		}

		$params = $step['params'] ?? [];

		if ( ! is_array( $params ) || ( [] !== $params && array_is_list( $params ) ) ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: Position of the step in the config. */
					__( '"%s" params must be an object of module parameters.', 'fakerpress' ),
					$label
				)
			);
		}

		$reserved = array_intersect( array_keys( $params ), [ 'quantity', 'qty', 'offset', 'total', 'run_id' ] );

		if ( $reserved ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: 1: Position of the step, 2: Reserved names found inside params. */
					__( '"%1$s" params contain reserved names: %2$s. Put "quantity" on the step itself.', 'fakerpress' ),
					$label,
					implode( ', ', $reserved )
				)
			);
		}

		try {
			$item_type  = $this->argument_parser->normalize_item_type( $step['module'] );
			$normalized = $this->argument_parser->parse( $item_type, $params );
		} catch ( Invalid_Config_Exception $exception ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: 1: Position of the step, 2: Reason the step is invalid. */
					__( '"%1$s": %2$s', 'fakerpress' ),
					$label,
					$exception->getMessage()
				),
				0,
				$exception
			);
		}

		return new Generation_Step( $item_type, $normalized, $quantity );
	}
}
