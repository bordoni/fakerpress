<?php
/**
 * The warnings of one generate request.
 *
 * @since 0.11.1
 * @package FakerPress
 */

namespace FakerPress\REST;

defined( 'ABSPATH' ) || exit;

/**
 * Class Warnings
 *
 * Collects what a generate request asked for and could not be used, so the rest is generated and
 * the response says what was left out and why.
 *
 * @since 0.11.1
 */
class Warnings {
	/**
	 * The warnings, in the order they were added.
	 *
	 * @since 0.11.1
	 *
	 * @var array<int, array{code: string, message: string, data: array{field: string, value: int|string}}>
	 */
	private array $warnings = [];

	/**
	 * Adds a warning about one value of one request field.
	 *
	 * @since 0.11.1
	 *
	 * @param string     $code    Stable code, such as `fakerpress_post_type_not_allowed`.
	 * @param string     $message What was left out and why, in plain words.
	 * @param string     $field   The request field the value came in.
	 * @param int|string $value   The value that was left out.
	 *
	 * @return void
	 */
	public function add( string $code, string $message, string $field, int|string $value ): void {
		$this->warnings[] = [
			'code'    => $code,
			'message' => $message,
			'data'    => [
				'field' => $field,
				'value' => $value,
			],
		];
	}

	/**
	 * Gets every warning, or the ones of one request field.
	 *
	 * @since 0.11.1
	 *
	 * @param ?string $field Request field to get the warnings of. Null for all of them.
	 *
	 * @return array<int, array{code: string, message: string, data: array{field: string, value: int|string}}>
	 */
	public function get( ?string $field = null ): array {
		if ( $field === null ) {
			return $this->warnings;
		}

		return array_values( array_filter( $this->warnings, static fn( array $warning ) => $warning['data']['field'] === $field ) );
	}

	/**
	 * Gets the values left out of one request field.
	 *
	 * @since 0.11.1
	 *
	 * @param string $field The request field.
	 *
	 * @return array<int, int|string>
	 */
	public function get_values( string $field ): array {
		return array_map( static fn( array $warning ) => $warning['data']['value'], $this->get( $field ) );
	}
}
