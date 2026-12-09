<?php
/**
 * A stand-in for the WordPress AI Client prompt builder.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Utils
 */

namespace FakerPress\Tests\Utils;

use WP_Error;

/**
 * Records the fluent configuration calls and serves one canned reply.
 *
 * @since 0.11.0
 */
class Fake_Prompt_Builder {
	/**
	 * The reply or error `generate_text()` returns.
	 *
	 * @since 0.11.0
	 *
	 * @var string|WP_Error
	 */
	public $result;

	/**
	 * System instruction passed to the builder.
	 *
	 * @since 0.11.0
	 *
	 * @var string|null
	 */
	public $system_instruction;

	/**
	 * Schema passed to `as_json_response()`.
	 *
	 * @since 0.11.0
	 *
	 * @var array|null
	 */
	public $schema;

	/**
	 * Request options passed to the builder.
	 *
	 * @since 0.11.0
	 *
	 * @var object|null
	 */
	public $request_options;

	/**
	 * Builds the fake with one canned result.
	 *
	 * @since 0.11.0
	 *
	 * @param string|WP_Error $result Reply or error for `generate_text()`.
	 */
	public function __construct( $result ) {
		$this->result = $result;
	}

	/**
	 * Records the system instruction.
	 *
	 * @since 0.11.0
	 *
	 * @param string $instruction System instruction.
	 *
	 * @return static
	 */
	public function using_system_instruction( string $instruction ) {
		$this->system_instruction = $instruction;

		return $this;
	}

	/**
	 * Records the JSON schema.
	 *
	 * @since 0.11.0
	 *
	 * @param array|null $schema Output schema.
	 *
	 * @return static
	 */
	public function as_json_response( ?array $schema = null ) {
		$this->schema = $schema;

		return $this;
	}

	/**
	 * Records the request options.
	 *
	 * @since 0.11.0
	 *
	 * @param object $options Transport options.
	 *
	 * @return static
	 */
	public function using_request_options( object $options ) {
		$this->request_options = $options;

		return $this;
	}

	/**
	 * Returns the canned reply.
	 *
	 * @since 0.11.0
	 *
	 * @return string|WP_Error
	 */
	public function generate_text() {
		return $this->result;
	}
}
