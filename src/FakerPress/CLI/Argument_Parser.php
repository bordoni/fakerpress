<?php
/**
 * Normalises and validates the parameters a generation module accepts.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

use FakerPress\Exceptions\Invalid_Config_Exception;

/**
 * Class Argument_Parser.
 *
 * Modules read comma-separated lists, ranges and nested rules, while a shell only sends strings and
 * a JSON config sends real types. Every CLI entry point goes through here so the aliases, the list
 * conversion and the validation live in one place instead of being repeated per command.
 *
 * @since 0.11.2
 *
 * @package FakerPress\CLI
 */
final class Argument_Parser {

	/**
	 * Module slugs, keyed by the item type they generate.
	 *
	 * @var array<string, string>
	 */
	private const MODULES = [
		'posts'       => 'post',
		'users'       => 'user',
		'terms'       => 'term',
		'comments'    => 'comment',
		'attachments' => 'attachment',
	];

	/**
	 * Names a caller can use for an item type.
	 *
	 * @var array<string, string>
	 */
	private const TYPE_ALIASES = [
		'post'        => 'post',
		'posts'       => 'post',
		'user'        => 'user',
		'users'       => 'user',
		'term'        => 'term',
		'terms'       => 'term',
		'comment'     => 'comment',
		'comments'    => 'comment',
		'attachment'  => 'attachment',
		'attachments' => 'attachment',
		'media'       => 'attachment',
	];

	/**
	 * The parameters each item type accepts, with the shape of their value.
	 *
	 * `comment_status` on comments is normalised into `comment_approved` before values are read.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const PARAMS = [
		'post'       => [
			'post_types'     => 'keylist',
			'post_status'    => 'keystring',
			'author'         => 'intlist',
			'comment_status' => 'keylist',
			'interval_date'  => 'date_range',
			'content_size'   => 'int_or_range',
			'excerpt_size'   => 'int_or_range',
			'use_html'       => 'bool',
			'html_tags'      => 'list',
			'post_parent'    => 'intlist',
			'images_origin'  => 'list',
			'taxonomy'       => 'taxonomy_rules',
			'meta'           => 'meta_list',
		],
		'user'       => [
			'roles'            => 'keylist',
			'description_size' => 'int_or_range',
			'use_html'         => 'bool',
			'html_tags'        => 'list',
			'meta'             => 'meta_list',
		],
		'term'       => [
			'taxonomies' => 'keylist',
			'size'       => 'int_or_range',
			'meta'       => 'meta_list',
		],
		'comment'    => [
			'comment_status'   => 'comment_status',
			'comment_approved' => 'comment_approved',
			'content_size'     => 'int_or_range',
			'use_html'         => 'bool',
			'html_tags'        => 'list',
			'type'             => 'keylist',
			'post_types'       => 'keylist',
			'interval_date'    => 'date_range',
			'meta'             => 'meta_list',
		],
		'attachment' => [
			'provider'             => 'provider',
			'width'                => 'dimension',
			'height'               => 'dimension',
			'aspect_ratio'         => 'float',
			'post_parent'          => 'int_or_intlist',
			'author'               => 'intlist',
			'generate_alt_text'    => 'bool',
			'generate_caption'     => 'bool',
			'generate_description' => 'bool',
			'interval_date'        => 'date_range',
			'date_range'           => 'date_range',
			'meta'                 => 'meta_list',
		],
	];

	/**
	 * Parameter names that resolve to the canonical name a module reads.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const ALIASES = [
		'post'       => [
			'post_type'  => 'post_types',
			'author_ids' => 'author',
		],
		'user'       => [
			'role' => 'roles',
		],
		'term'       => [
			'taxonomy' => 'taxonomies',
		],
		'attachment' => [
			'author_ids' => 'author',
		],
	];

	/**
	 * Gets the module slug for each item type.
	 *
	 * @since 0.11.2
	 *
	 * @return array<string, string>
	 */
	public function get_modules(): array {
		return self::MODULES;
	}

	/**
	 * Resolves a module name or alias to the item type the generation service expects.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the name is not a generation module.
	 *
	 * @param string $module Module name, singular or plural.
	 *
	 * @return string
	 */
	public function normalize_item_type( string $module ): string {
		$name = strtolower( trim( $module ) );

		if ( '' === $name ) {
			throw new Invalid_Config_Exception( __( 'The module name is required.', 'fakerpress' ) );
		}

		if ( ! isset( self::TYPE_ALIASES[ $name ] ) ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: 1: Module name the caller sent, 2: Module names the command accepts. */
					__( 'Unknown module "%1$s". Available modules: %2$s.', 'fakerpress' ),
					$module,
					implode( ', ', array_keys( self::MODULES ) )
				)
			);
		}

		return self::TYPE_ALIASES[ $name ];
	}

	/**
	 * Gets the canonical parameter names an item type accepts.
	 *
	 * @since 0.11.2
	 *
	 * @param string $item_type Item type: post, user, term, comment or attachment.
	 *
	 * @return string[]
	 */
	public function get_parameter_names( string $item_type ): array {
		return array_keys( self::PARAMS[ $item_type ] ?? [] );
	}

	/**
	 * Converts a quantity to an integer above zero.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the quantity is not a whole positive number.
	 *
	 * @param mixed  $quantity Quantity from a flag or a config file.
	 * @param string $label    What the quantity belongs to, for the error message.
	 *
	 * @return int
	 */
	public function parse_quantity( $quantity, string $label = 'quantity' ): int {
		if ( is_string( $quantity ) ) {
			$quantity = trim( $quantity );
		}

		if ( is_string( $quantity ) && ctype_digit( $quantity ) ) {
			$quantity = $this->digits_to_int( $quantity );
		}

		if ( ! is_int( $quantity ) || $quantity < 1 ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: %s: The flag or config field the quantity came from. */
					__( '"%s" must be a whole number above zero.', 'fakerpress' ),
					$label
				)
			);
		}

		return $quantity;
	}

	/**
	 * Resolves parameter aliases to the canonical name, rejecting conflicting names in one source.
	 *
	 * Both the JSON `--params` value and the individual flags are resolved before they are merged, so a
	 * flag can override an equivalent JSON parameter without looking like a conflict.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When an alias and its canonical name appear together.
	 *
	 * @param string               $item_type Item type the parameters belong to.
	 * @param array<string, mixed> $params    Parameters as the caller sent them.
	 *
	 * @return array<string, mixed>
	 */
	public function resolve_parameter_names( string $item_type, array $params ): array {
		$item_type = $this->normalize_item_type( $item_type );
		$resolved  = [];

		foreach ( $params as $name => $value ) {
			$canonical = self::ALIASES[ $item_type ][ $name ] ?? $name;

			if ( $canonical !== $name && array_key_exists( $canonical, $params ) ) {
				throw new Invalid_Config_Exception(
					sprintf(
						/* translators: 1: Accepted parameter name, 2: Alias of that name. */
						__( 'Use either "%1$s" or "%2$s", not both.', 'fakerpress' ),
						$canonical,
						$name
					)
				);
			}

			$resolved[ $canonical ] = $value;
		}

		return $resolved;
	}

	/**
	 * Validates parameters and converts them into the shape the module reads.
	 *
	 * Unknown parameter names and aliases that would override a canonical value are rejected, so a
	 * typo in a config file cannot silently degrade the generated content.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When a parameter is unknown, ambiguous or has a bad value.
	 *
	 * @param string               $item_type Item type, singular or plural.
	 * @param array<string, mixed> $params    Parameters as the caller sent them.
	 *
	 * @return array<string, mixed>
	 */
	public function parse( string $item_type, array $params ): array {
		$item_type = $this->normalize_item_type( $item_type );
		$specs     = self::PARAMS[ $item_type ];
		$aliases   = self::ALIASES[ $item_type ] ?? [];
		$params    = $this->resolve_parameter_names( $item_type, $params );

		$unknown = array_diff( array_keys( $params ), array_keys( $specs ), array_keys( $aliases ) );

		if ( $unknown ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: 1: Item type, 2: Unknown parameter names, 3: Accepted parameter names. */
					__( 'Unknown parameter(s) for "%1$s": %2$s. Accepted parameters: %3$s.', 'fakerpress' ),
					$item_type,
					implode( ', ', $unknown ),
					implode( ', ', $this->get_parameter_names( $item_type ) )
				)
			);
		}

		if ( 'comment' === $item_type ) {
			$params = $this->normalize_comment_status( $params );
		}

		$normalized = [];

		foreach ( $params as $param => $value ) {
			$normalized[ $param ] = $this->normalize_value( $specs[ $param ], $value, $item_type, $param );
			$this->assert_known_values( $item_type, $param, $normalized[ $param ] );
		}

		return $normalized;
	}

	/**
	 * Maps the REST `comment_status` value onto the `comment_approved` value the module reads.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When both names are sent, or the status is unknown.
	 *
	 * @param array<string, mixed> $params Comment parameters.
	 *
	 * @return array<string, mixed>
	 */
	private function normalize_comment_status( array $params ): array {
		if ( ! isset( $params['comment_status'] ) ) {
			return $params;
		}

		if ( array_key_exists( 'comment_approved', $params ) ) {
			throw new Invalid_Config_Exception( __( 'Use either "comment_status" or "comment_approved", not both.', 'fakerpress' ) );
		}

		if ( ! is_string( $params['comment_status'] ) ) {
			throw $this->invalid_value( 'comment', 'comment_status', 'one of approve, hold, spam or trash' );
		}

		$status = strtolower( trim( $params['comment_status'] ) );
		$map    = [
			'approve' => '1',
			'hold'    => '0',
			'spam'    => 'spam',
			'trash'   => 'trash',
		];

		if ( ! isset( $map[ $status ] ) ) {
			throw $this->invalid_value( 'comment', 'comment_status', 'one of approve, hold, spam or trash' );
		}

		$params['comment_approved'] = $map[ $status ];
		unset( $params['comment_status'] );

		return $params;
	}

	/**
	 * Rejects names that the site does not know.
	 *
	 * The modules silently intersect lists such as post types and roles with the registered ones, and
	 * a taxonomy rule for a missing taxonomy makes the provider call array_map() on a WP_Error. A
	 * typo like that should fail validation instead of generating a partial dataset.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When a post type, taxonomy, role or status is not registered.
	 *
	 * @param string $item_type Item type.
	 * @param string $param     Parameter name.
	 * @param mixed  $value     Normalized parameter value.
	 *
	 * @return void
	 */
	private function assert_known_values( string $item_type, string $param, $value ): void {
		$allowed = null;

		if ( 'post_types' === $param && in_array( $item_type, [ 'post', 'comment' ], true ) ) {
			$allowed = array_keys( get_post_types( [ 'public' => true ] ) );
			$label   = 'post type';
		} elseif ( 'taxonomies' === $param && 'term' === $item_type ) {
			$allowed = array_keys( get_taxonomies( [ 'public' => true ] ) );
			$label   = 'taxonomy';
		} elseif ( 'roles' === $param && 'user' === $item_type ) {
			// The user module keeps only editable roles, so a role removed from the list would silently fall back to the default.
			if ( ! function_exists( 'get_editable_roles' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
			}

			$allowed = array_keys( get_editable_roles() );
			$label   = 'role';
		} elseif ( 'post_status' === $param && 'post' === $item_type ) {
			$allowed = array_keys( get_post_stati( [], 'names' ) );
			$label   = 'post status';
		} else {
			return;
		}

		if ( [] === $allowed ) {
			return;
		}

		$values  = array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );
		$unknown = array_diff( $values, $allowed );

		if ( [] === $unknown ) {
			return;
		}

		throw new Invalid_Config_Exception(
			sprintf(
				/* translators: 1: Kind of value, 2: Values the site has not registered, 3: Values it does know. */
				__( 'Unknown %1$s: %2$s. Registered values: %3$s.', 'fakerpress' ),
				$label,
				implode( ', ', $unknown ),
				implode( ', ', $allowed )
			)
		);
	}

	/**
	 * Converts one parameter value.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value does not match the expected shape.
	 *
	 * @param string $kind      Expected value shape.
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return array|int|float|string|bool
	 */
	private function normalize_value( string $kind, $value, string $item_type, string $param ): array|int|float|string|bool {
		switch ( $kind ) {
			case 'list':
				return $this->normalize_list( $value, $item_type, $param, false );
			case 'keylist':
				return $this->normalize_list( $value, $item_type, $param, true );
			case 'intlist':
				return implode( ',', $this->to_int_list( $value, $item_type, $param ) );
			case 'int_or_intlist':
				$ids = $this->to_int_list( $value, $item_type, $param );
				return 1 === count( $ids ) ? $ids[0] : $ids;
			case 'keystring':
				return $this->to_key( $value, $item_type, $param );
			case 'string':
				return $this->to_text( $value, $item_type, $param );
			case 'bool':
				return $this->to_boolean( $value, $item_type, $param );
			case 'int_or_range':
				if ( is_array( $value ) ) {
					return $this->to_int_range( $value, $item_type, $param, 1 );
				}

				return $this->to_positive_int( $value, $item_type, $param );
			case 'dimension':
				return $this->to_dimension( $value, $item_type, $param );
			case 'float':
				// Matches the aspect ratio bounds of the REST endpoint, so the image provider always gets a usable dimension.
				if ( ! is_numeric( $value ) || (float) $value < 0.1 || (float) $value > 10 ) {
					throw $this->invalid_value( $item_type, $param, 'a number between 0.1 and 10' );
				}

				return (float) $value;
			case 'date_range':
				return $this->to_date_range( $value, $item_type, $param );
			case 'provider':
				$provider = $this->to_key( $value, $item_type, $param );

				if ( ! in_array( $provider, [ 'placeholder', 'lorempicsum' ], true ) ) {
					throw $this->invalid_value( $item_type, $param, 'either placeholder or lorempicsum' );
				}

				return $provider;
			case 'comment_approved':
				if ( is_bool( $value ) ) {
					return $value ? '1' : '0';
				}

				$approved = $this->to_text( $value, $item_type, $param );

				if ( ! in_array( $approved, [ '1', '0', 'spam', 'trash' ], true ) ) {
					throw $this->invalid_value( $item_type, $param, 'one of 1, 0, spam or trash' );
				}

				return $approved;
			case 'taxonomy_rules':
				return $this->to_taxonomy_rules( $value, $item_type, $param );
			case 'meta_list':
				return $this->to_meta_list( $value, $item_type, $param );
			default:
				throw $this->invalid_value( $item_type, $param, 'a supported value' );
		}
	}

	/**
	 * Converts a list into the comma-separated string a module splits.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When an entry sanitizes to an empty string.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 * @param bool   $as_keys   Whether each item is a slug such as a post type or a role.
	 *
	 * @return string
	 */
	private function normalize_list( $value, string $item_type, string $param, bool $as_keys ): string {
		$items = $this->to_string_list( $value, $item_type, $param );

		$items = array_map(
			static function ( string $item ) use ( $as_keys ): string {
				return $as_keys ? sanitize_key( $item ) : sanitize_text_field( $item );
			},
			$items
		);

		// A value such as "!!!" sanitizes to an empty key; keeping it out would silently shrink the list.
		if ( in_array( '', $items, true ) ) {
			throw $this->invalid_value( $item_type, $param, 'a comma-separated string or an array of non-empty strings' );
		}

		return implode( ',', $items );
	}

	/**
	 * Converts a value to a list of non-empty strings.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value is not a string or a list.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return string[]
	 */
	private function to_string_list( $value, string $item_type, string $param ): array {
		if ( is_string( $value ) || is_int( $value ) ) {
			$value = explode( ',', (string) $value );
		}

		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			throw $this->invalid_value( $item_type, $param, 'a comma-separated string or an array of strings' );
		}

		$items = [];

		foreach ( $value as $item ) {
			if ( ! is_string( $item ) && ! is_int( $item ) ) {
				throw $this->invalid_value( $item_type, $param, 'a comma-separated string or an array of strings' );
			}

			$item = trim( (string) $item );

			if ( '' !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Converts a value to a list of IDs.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When an item is not a whole number.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return int[]
	 */
	private function to_int_list( $value, string $item_type, string $param ): array {
		$ids = [];

		foreach ( $this->to_string_list( $value, $item_type, $param ) as $item ) {
			$number = ctype_digit( $item ) ? $this->digits_to_int( $item ) : null;

			if ( null === $number ) {
				throw $this->invalid_value( $item_type, $param, 'a list of whole numbers' );
			}

			$ids[] = $number;
		}

		return $ids;
	}

	/**
	 * Converts a string of digits to an integer, refusing values PHP would saturate.
	 *
	 * Casting a number above PHP_INT_MAX silently clamps it, so a typo such as 9223372036854775808 would
	 * otherwise generate a huge number of items instead of failing validation.
	 *
	 * @since 0.11.2
	 *
	 * @param string $digits String of decimal digits.
	 *
	 * @return int|null The number, or null when it does not fit an integer.
	 */
	private function digits_to_int( string $digits ): ?int {
		$digits = ltrim( $digits, '0' );

		if ( '' === $digits ) {
			return 0;
		}

		$max = (string) PHP_INT_MAX;

		if ( strlen( $digits ) > strlen( $max ) || ( strlen( $digits ) === strlen( $max ) && strcmp( $digits, $max ) > 0 ) ) {
			return null;
		}

		return (int) $digits;
	}

	/**
	 * Converts one end of a range to an integer.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value is not a whole number.
	 *
	 * @param mixed  $value     Range bound.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return int
	 */
	private function to_whole_int( $value, string $item_type, string $param ): int {
		if ( is_int( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			$value = trim( $value );

			if ( ctype_digit( $value ) ) {
				$number = $this->digits_to_int( $value );

				if ( null !== $number ) {
					return $number;
				}
			}
		}

		throw $this->invalid_value( $item_type, $param, 'a [min, max] pair of whole numbers' );
	}

	/**
	 * Converts a value to a slug.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value is not a non-empty string.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return string
	 */
	private function to_key( $value, string $item_type, string $param ): string {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			throw $this->invalid_value( $item_type, $param, 'a non-empty string' );
		}

		return sanitize_key( $value );
	}

	/**
	 * Converts a value to a string.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value is not a string or an integer.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return string
	 */
	private function to_text( $value, string $item_type, string $param ): string {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			throw $this->invalid_value( $item_type, $param, 'a string' );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Converts a value to a boolean, accepting the forms a shell sends.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value is not a boolean form.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return bool
	 */
	private function to_boolean( $value, string $item_type, string $param ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( 0 === $value || 1 === $value ) {
			return 1 === $value;
		}

		if ( is_string( $value ) ) {
			$normalized = strtolower( trim( $value ) );

			if ( in_array( $normalized, [ '1', 'true', 'yes', 'on' ], true ) ) {
				return true;
			}

			if ( in_array( $normalized, [ '0', 'false', 'no', 'off', '' ], true ) ) {
				return false;
			}
		}

		throw $this->invalid_value( $item_type, $param, 'a boolean (true, false, 1 or 0)' );
	}

	/**
	 * Converts a value to an integer above zero.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value is not a whole positive number.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return int
	 */
	private function to_positive_int( $value, string $item_type, string $param ): int {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}

		if ( is_int( $value ) ) {
			$number = $value;
		} elseif ( is_string( $value ) && ctype_digit( $value ) ) {
			$number = $this->digits_to_int( $value );

			if ( null === $number ) {
				throw $this->invalid_value( $item_type, $param, 'a whole number above zero' );
			}
		} else {
			throw $this->invalid_value( $item_type, $param, 'a whole number above zero' );
		}

		if ( $number < 1 ) {
			throw $this->invalid_value( $item_type, $param, 'a whole number above zero' );
		}

		return $number;
	}

	/**
	 * Converts a value to an integer of zero or more.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value is not a whole number.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return int
	 */
	private function to_non_negative_int( $value, string $item_type, string $param ): int {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}

		if ( is_int( $value ) && $value >= 0 ) {
			return $value;
		}

		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$number = $this->digits_to_int( $value );

			if ( null !== $number ) {
				return $number;
			}
		}

		throw $this->invalid_value( $item_type, $param, 'a whole number of zero or more' );
	}

	/**
	 * Converts a `[min, max]` pair, or an object with `min` and `max`, to a two-item array.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the range is malformed or has a minimum above the maximum.
	 *
	 * @param array  $value     Range as the caller sent it.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 * @param int    $minimum   Smallest value allowed for either end.
	 *
	 * @return int[]
	 */
	private function to_int_range( array $value, string $item_type, string $param, int $minimum ): array {
		if ( array_is_list( $value ) ) {
			if ( 2 !== count( $value ) ) {
				throw $this->invalid_value( $item_type, $param, 'a [min, max] pair of whole numbers' );
			}

			$pair = $value;
		} else {
			$keys = array_keys( $value );
			sort( $keys );

			// An object with keys such as "minimum" and "maximum" is a typo, not a range to flatten.
			if ( [ 'max', 'min' ] !== $keys ) {
				throw $this->invalid_value( $item_type, $param, 'a [min, max] pair or an object with min and max keys' );
			}

			$pair = [ $value['min'], $value['max'] ];
		}

		$min = $this->to_whole_int( $pair[0], $item_type, $param );
		$max = $this->to_whole_int( $pair[1], $item_type, $param );

		if ( $min < $minimum || $max < $minimum ) {
			throw $this->invalid_value(
				$item_type,
				$param,
				sprintf(
					/* translators: %d: Smallest value the range accepts. */
					__( 'a range whose values are at least %d', 'fakerpress' ),
					$minimum
				)
			);
		}

		if ( $min > $max ) {
			throw $this->invalid_value( $item_type, $param, 'a range whose minimum is not above its maximum' );
		}

		return [ $min, $max ];
	}

	/**
	 * Converts an attachment dimension to the min/max array the module reads.
	 *
	 * The module reads `min` and `max` keys, not a numeric pair, so a scalar becomes a range of one
	 * value and a `[min, max]` pair is rewritten with those keys.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the value is not a dimension or a valid range.
	 *
	 * @param mixed  $value     Value the caller sent.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return array{min: int, max: int}
	 */
	private function to_dimension( $value, string $item_type, string $param ): array {
		if ( is_array( $value ) ) {
			$range = $this->to_int_range( $value, $item_type, $param, 50 );

			return [
				'min' => $range[0],
				'max' => $range[1],
			];
		}

		$dimension = $this->to_positive_int( $value, $item_type, $param );

		if ( $dimension < 50 ) {
			throw $this->invalid_value( $item_type, $param, 'a dimension of at least 50, or a [min, max] pair' );
		}

		return [
			'min' => $dimension,
			'max' => $dimension,
		];
	}

	/**
	 * Converts a date range to the `min` and `max` strings the modules read.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When either end of the range is missing.
	 *
	 * @param mixed  $value     Range as the caller sent it.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return array{min: string, max: string}
	 */
	private function to_date_range( $value, string $item_type, string $param ): array {
		if ( ! is_array( $value ) || array_is_list( $value ) ) {
			throw $this->invalid_value( $item_type, $param, 'an object with min and max dates' );
		}

		foreach ( [ 'min', 'max' ] as $key ) {
			if ( isset( $value[ $key ] ) && is_string( $value[ $key ] ) && '' !== trim( $value[ $key ] ) ) {
				// The providers pass these strings to strtotime(), which silently falls back on a value it cannot parse.
				if ( false !== strtotime( $value[ $key ] ) ) {
					continue;
				}
			}

			throw $this->invalid_value( $item_type, $param, 'an object with min and max dates PHP can parse' );
		}

		return [
			'min' => sanitize_text_field( $value['min'] ),
			'max' => sanitize_text_field( $value['max'] ),
		];
	}

	/**
	 * Validates the taxonomy assignment rules for posts.
	 *
	 * Each rule needs a list of taxonomies and can narrow the terms, the quantity and how often the
	 * terms are applied, which is the same shape the post provider reads.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When a rule is missing taxonomies or has a malformed field.
	 *
	 * @param mixed  $value     Rules as the caller sent them.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return array[]
	 */
	private function to_taxonomy_rules( $value, string $item_type, string $param ): array {
		if ( ! is_array( $value ) || ( [] !== $value && ! array_is_list( $value ) ) ) {
			throw $this->invalid_value( $item_type, $param, 'an array of taxonomy rule objects' );
		}

		$rules = [];

		foreach ( $value as $index => $rule ) {
			if ( ! is_array( $rule ) || array_is_list( $rule ) ) {
				throw $this->invalid_value( $item_type, $param, 'an array of taxonomy rule objects' );
			}

			$unknown = array_diff( array_keys( $rule ), [ 'taxonomies', 'terms', 'qty', 'rate' ] );

			if ( $unknown ) {
				throw $this->invalid_value(
					$item_type,
					$param,
					sprintf(
						/* translators: %s: Unknown keys inside one taxonomy rule. */
						__( 'taxonomy rules with only taxonomies, terms, qty and rate; unknown keys: %s', 'fakerpress' ),
						implode( ', ', $unknown )
					)
				);
			}

			if ( empty( $rule['taxonomies'] ) ) {
				throw $this->invalid_value( $item_type, $param, 'taxonomy rules that each name at least one taxonomy' );
			}

			$taxonomies = $this->normalize_list( $rule['taxonomies'], $item_type, $param . "[{$index}].taxonomies", true );

			if ( '' === $taxonomies ) {
				throw $this->invalid_value( $item_type, $param, 'taxonomy rules that each name at least one taxonomy' );
			}

			foreach ( explode( ',', $taxonomies ) as $taxonomy ) {
				if ( ! taxonomy_exists( $taxonomy ) ) {
					throw new Invalid_Config_Exception(
						sprintf(
							/* translators: %s: Taxonomy name that is not registered. */
							__( 'Unknown taxonomy: %s.', 'fakerpress' ),
							$taxonomy
						)
					);
				}
			}

			$normalized = [ 'taxonomies' => $taxonomies ];

			if ( isset( $rule['terms'] ) ) {
				$normalized['terms'] = implode( ',', $this->to_int_list( $rule['terms'], $item_type, $param . "[{$index}].terms" ) );
			}

			if ( isset( $rule['qty'] ) ) {
				// Utils::get_qty_from_range() drops zero from a range, so a zero lower bound would silently change the rule.
				$normalized['qty'] = is_array( $rule['qty'] )
					? $this->to_int_range( $rule['qty'], $item_type, $param . "[{$index}].qty", 1 )
					: $this->to_non_negative_int( $rule['qty'], $item_type, $param . "[{$index}].qty" );
			}

			if ( isset( $rule['rate'] ) ) {
				$rate = $this->to_non_negative_int( $rule['rate'], $item_type, $param . "[{$index}].rate" );

				if ( $rate > 100 ) {
					throw $this->invalid_value( $item_type, $param . "[{$index}].rate", 'a percentage between 0 and 100' );
				}

				$normalized['rate'] = $rate;
			}

			$rules[] = $normalized;
		}

		return $rules;
	}

	/**
	 * Validates the meta rules, which the modules expand after the item is saved.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When a rule has no type or no name.
	 *
	 * @param mixed  $value     Rules as the caller sent them.
	 * @param string $item_type Item type, for the error message.
	 * @param string $param     Parameter name, for the error message.
	 *
	 * @return array[]
	 */
	private function to_meta_list( $value, string $item_type, string $param ): array {
		if ( ! is_array( $value ) || ( [] !== $value && ! array_is_list( $value ) ) ) {
			throw $this->invalid_value( $item_type, $param, 'an array of meta objects' );
		}

		$rules = [];

		foreach ( $value as $index => $meta ) {
			if ( ! is_array( $meta ) || array_is_list( $meta ) ) {
				throw $this->invalid_value( $item_type, $param, 'an array of meta objects with a type and a name' );
			}

			foreach ( [ 'type', 'name' ] as $key ) {
				if ( isset( $meta[ $key ] ) && is_string( $meta[ $key ] ) && '' !== trim( $meta[ $key ] ) ) {
					continue;
				}

				throw $this->invalid_value(
					$item_type,
					$param,
					sprintf(
						/* translators: 1: Position of the rule in the list, 2: Name of the missing key. */
						__( 'meta rules that each have a string "%2$s" (rule %1$d)', 'fakerpress' ),
						$index + 1,
						$key
					)
				);
			}

			if ( isset( $meta['weight'] ) && ! is_numeric( $meta['weight'] ) ) {
				throw $this->invalid_value( $item_type, $param . "[{$index}].weight", 'a number' );
			}

			$rules[] = $meta;
		}

		return $rules;
	}

	/**
	 * Builds the exception for a value that does not match the expected shape.
	 *
	 * @since 0.11.2
	 *
	 * @param string $item_type Item type.
	 * @param string $param     Parameter name.
	 * @param string $expected  Description of the expected value.
	 *
	 * @return Invalid_Config_Exception
	 */
	private function invalid_value( string $item_type, string $param, string $expected ): Invalid_Config_Exception {
		return new Invalid_Config_Exception(
			sprintf(
				/* translators: 1: Parameter name, 2: Item type, 3: Expected value. */
				__( 'Invalid value for "%1$s" on "%2$s": expected %3$s.', 'fakerpress' ),
				$param,
				$item_type,
				$expected
			)
		);
	}
}
