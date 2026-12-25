<?php
/**
 * The generation modules presets can be saved for, and their capabilities.
 *
 * Each preset is tied to the module whose form it was saved from, and reading or
 * writing presets for a module needs the same capability that generating that
 * kind of content already needs.
 *
 * @package FakerPress\Presets
 */

namespace FakerPress\Presets;

use FakerPress\Exceptions\Invalid_Preset_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Class Modules.
 *
 * @since 0.11.0
 */
class Modules {

	/**
	 * Module slug => the capability its generate endpoint requires.
	 *
	 * Keep these in sync with `FakerPress\REST\Endpoints\*::$permission_required`.
	 *
	 * @since 0.11.0
	 */
	public const CAPABILITIES = [
		'posts'       => 'publish_posts',
		'users'       => 'create_users',
		'terms'       => 'manage_categories',
		'comments'    => 'moderate_comments',
		'attachments' => 'upload_files',
	];

	/**
	 * Whether the given module slug is one presets can be saved for.
	 *
	 * @since 0.11.0
	 *
	 * @param string $module The module slug from a request.
	 *
	 * @return bool
	 */
	public static function is_valid( string $module ): bool {
		return array_key_exists( $module, self::CAPABILITIES );
	}

	/**
	 * Return the capability required to manage presets for a module.
	 *
	 * @since 0.11.0
	 *
	 * @param string $module The module slug.
	 *
	 * @return string
	 *
	 * @throws Invalid_Preset_Exception When the module slug is unknown.
	 */
	public static function capability_for( string $module ): string {
		self::assert_valid( $module );

		return self::CAPABILITIES[ $module ];
	}

	/**
	 * Reject a module slug presets do not support.
	 *
	 * @since 0.11.0
	 *
	 * @param string $module The module slug.
	 *
	 * @return void
	 *
	 * @throws Invalid_Preset_Exception When the module slug is unknown.
	 */
	public static function assert_valid( string $module ): void {
		if ( ! self::is_valid( $module ) ) {
			throw new Invalid_Preset_Exception(
				sprintf(
					/* translators: %s: The unsupported module slug. */
					__( 'Presets are not supported for the "%s" module.', 'fakerpress' ),
					$module
				),
				'fakerpress_preset_invalid_module',
				400
			);
		}
	}

	/**
	 * The list of supported module slugs, in menu order.
	 *
	 * @since 0.11.0
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_keys( self::CAPABILITIES );
	}
}
