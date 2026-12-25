<?php
/**
 * A named generation preset belonging to one user and one module.
 *
 * A preset only stores form values: saving or loading it never generates content.
 * The value object validates its shape at construction time, so anything past this
 * boundary can be trusted to have a well-formed name, module and settings payload.
 *
 * @package FakerPress\Presets
 */

namespace FakerPress\Presets;

use FakerPress\Exceptions\Invalid_Preset_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Class Preset.
 *
 * @since 0.11.0
 */
class Preset {

	/**
	 * Longest allowed preset name, in characters.
	 *
	 * @since 0.11.0
	 */
	public const NAME_MAX_LENGTH = 100;

	/**
	 * Longest allowed JSON-encoded settings payload, in bytes.
	 *
	 * Bound to 64 KB so a single preset cannot grow the user-meta row without limit.
	 *
	 * @since 0.11.0
	 */
	public const SETTINGS_MAX_BYTES = 65536;

	/**
	 * Deepest nesting allowed inside the settings payload.
	 *
	 * Current forms nest at most four levels deep; the headroom also keeps recursive
	 * sanitization from being handed a hostile deeply-nested structure.
	 *
	 * @since 0.11.0
	 */
	public const SETTINGS_MAX_DEPTH = 8;

	/**
	 * Build a preset from its stored or submitted parts, validating each one.
	 *
	 * Only the constructor is allowed to create instances, so any Preset object the
	 * rest of the code sees is already validated.
	 *
	 * @since 0.11.0
	 *
	 * @param string $id       Opaque preset identifier (UUID).
	 * @param string $module   One of the supported module slugs.
	 * @param string $name     Human-readable preset name.
	 * @param array  $settings Form values keyed by field name.
	 *
	 * @throws Invalid_Preset_Exception When any part fails validation.
	 */
	private function __construct(
		private readonly string $id,
		private readonly string $module,
		private readonly string $name,
		private readonly array $settings
	) {
		Modules::assert_valid( $module );

		if ( ! self::is_valid_id( $id ) ) {
			throw new Invalid_Preset_Exception(
				__( 'The preset ID must be a valid UUID.', 'fakerpress' ),
				'fakerpress_preset_invalid_id',
				400
			);
		}

		if ( '' === $name || mb_strlen( $name ) > self::NAME_MAX_LENGTH ) {
			throw new Invalid_Preset_Exception(
				sprintf(
					/* translators: %d: Maximum number of characters allowed. */
					__( 'The preset name must be between 1 and %d characters.', 'fakerpress' ),
					self::NAME_MAX_LENGTH
				),
				'fakerpress_preset_invalid_name',
				400
			);
		}

		if ( empty( $settings ) ) {
			throw new Invalid_Preset_Exception(
				__( 'The preset settings cannot be empty.', 'fakerpress' ),
				'fakerpress_preset_empty_settings',
				400
			);
		}
	}

	/**
	 * Whether the given identifier is shaped like the UUIDs the server generates.
	 *
	 * @since 0.11.0
	 *
	 * @param string $id The preset identifier.
	 *
	 * @return bool
	 */
	public static function is_valid_id( string $id ): bool {
		return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id );
	}

	/**
	 * Create a preset from a request payload after schema-level validation.
	 *
	 * Strings inside the settings are sanitized on input. The rest of the shape is
	 * left intact (numbers, booleans, arrays, nested objects) so the admin form can
	 * restore the values exactly as the user typed them.
	 *
	 * @since 0.11.0
	 *
	 * @param string $id       Opaque preset identifier (UUID).
	 * @param string $module   Module slug.
	 * @param string $name     Preset name, will be trimmed and sanitized.
	 * @param mixed  $settings Raw settings payload from the request.
	 *
	 * @return self
	 *
	 * @throws Invalid_Preset_Exception When the payload fails validation.
	 */
	public static function create( string $id, string $module, string $name, $settings ): self {
		Modules::assert_valid( $module );

		return new self(
			$id,
			$module,
			trim( sanitize_text_field( $name ) ),
			self::sanitize_settings( $settings )
		);
	}

	/**
	 * Rehydrate a preset that was already validated when it was stored.
	 *
	 * @since 0.11.0
	 *
	 * @param array $data Stored preset data.
	 *
	 * @return self
	 *
	 * @throws Invalid_Preset_Exception When the stored data is malformed.
	 */
	public static function from_storage( array $data ): self {
		foreach ( [ 'id', 'module', 'name', 'settings' ] as $required ) {
			if ( ! array_key_exists( $required, $data ) ) {
				throw new Invalid_Preset_Exception(
					sprintf(
						/* translators: %s: Missing preset field name. */
						__( 'The stored preset is missing its %s field.', 'fakerpress' ),
						$required
					),
					'fakerpress_preset_corrupt',
					500
				);
			}
		}

		return new self(
			(string) $data['id'],
			(string) $data['module'],
			(string) $data['name'],
			(array) $data['settings']
		);
	}

	/**
	 * Recursively validate and sanitize the settings payload.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $settings Raw settings.
	 *
	 * @return array
	 *
	 * @throws Invalid_Preset_Exception When the payload is not a usable settings object.
	 */
	private static function sanitize_settings( $settings ): array {
		if ( $settings instanceof \stdClass ) {
			$settings = get_object_vars( $settings );
		}

		if ( ! is_array( $settings ) ) {
			throw new Invalid_Preset_Exception(
				__( 'The preset settings must be an object keyed by field name.', 'fakerpress' ),
				'fakerpress_preset_invalid_settings',
				400
			);
		}

		$sanitized = self::sanitize_level( $settings, 1 );

		$encoded = wp_json_encode( $sanitized );
		if ( false === $encoded ) {
			throw new Invalid_Preset_Exception(
				__( 'The preset settings could not be encoded.', 'fakerpress' ),
				'fakerpress_preset_invalid_settings',
				400
			);
		}

		if ( strlen( $encoded ) > self::SETTINGS_MAX_BYTES ) {
			throw new Invalid_Preset_Exception(
				sprintf(
					/* translators: %d: Maximum number of bytes allowed. */
					__( 'The preset settings exceed the %d byte limit.', 'fakerpress' ),
					self::SETTINGS_MAX_BYTES
				),
				'fakerpress_preset_settings_too_large',
				400
			);
		}

		return $sanitized;
	}

	/**
	 * Sanitize one level of the settings tree, recursing into arrays.
	 *
	 * @since 0.11.0
	 *
	 * @param array $values Values at this level.
	 * @param int   $depth  Current depth, starting at 1.
	 *
	 * @return array
	 *
	 * @throws Invalid_Preset_Exception When an unsupported value or too-deep nesting is found.
	 */
	private static function sanitize_level( array $values, int $depth ): array {
		if ( $depth > self::SETTINGS_MAX_DEPTH ) {
			throw new Invalid_Preset_Exception(
				sprintf(
					/* translators: %d: Maximum allowed nesting depth. */
					__( 'The preset settings are nested more than %d levels deep.', 'fakerpress' ),
					self::SETTINGS_MAX_DEPTH
				),
				'fakerpress_preset_settings_too_deep',
				400
			);
		}

		$sanitized = [];

		foreach ( $values as $key => $value ) {
			// PHP array keys are always int or string; strip control bytes from string keys.
			$key = is_string( $key ) ? preg_replace( '/[\x00-\x1F\x7F]/', '', $key ) : $key;

			if ( is_string( $value ) ) {
				// Settings are opaque form values, so preserve their content apart from
				// control bytes. sanitize_text_field() would eat percent-escapes and
				// markup used by meta templates and query args; output is escaped on
				// render instead.
				$sanitized[ $key ] = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value );
				continue;
			}

			if ( is_int( $value ) || is_bool( $value ) || null === $value ) {
				$sanitized[ $key ] = $value;
				continue;
			}

			if ( is_float( $value ) ) {
				if ( ! is_finite( $value ) ) {
					throw new Invalid_Preset_Exception(
						__( 'The preset settings contain a non-finite number.', 'fakerpress' ),
						'fakerpress_preset_invalid_settings',
						400
					);
				}
				$sanitized[ $key ] = $value;
				continue;
			}

			if ( $value instanceof \stdClass ) {
				$value = get_object_vars( $value );
			}

			if ( is_array( $value ) ) {
				$sanitized[ $key ] = self::sanitize_level( $value, $depth + 1 );
				continue;
			}

			throw new Invalid_Preset_Exception(
				__( 'The preset settings contain an unsupported value type.', 'fakerpress' ),
				'fakerpress_preset_invalid_settings',
				400
			);
		}

		return $sanitized;
	}

	/**
	 * The preset identifier.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_id(): string {
		return $this->id;
	}

	/**
	 * The module this preset belongs to.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_module(): string {
		return $this->module;
	}

	/**
	 * The human-readable preset name.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * The stored settings, ready to be handed back to the admin form.
	 *
	 * @since 0.11.0
	 *
	 * @return array
	 */
	public function get_settings(): array {
		return $this->settings;
	}

	/**
	 * Flatten the preset for storage or for a REST response.
	 *
	 * @since 0.11.0
	 *
	 * @return array{id:string,module:string,name:string,settings:array}
	 */
	public function to_array(): array {
		return [
			'id'       => $this->id,
			'module'   => $this->module,
			'name'     => $this->name,
			'settings' => $this->settings,
		];
	}
}
