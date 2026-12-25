<?php
/**
 * Stores generation presets as per-user meta.
 *
 * Every read is scoped to the user passed in by the caller, so one user can never
 * list, save into or delete another user's presets. Presets are grouped by module
 * under a single user-meta key, which keeps each module's list easy to load and
 * update atomically.
 *
 * @package FakerPress\Presets
 */

namespace FakerPress\Presets;

use FakerPress\Exceptions\Invalid_Preset_Exception;
use FakerPress\Exceptions\Preset_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Class Repository.
 *
 * @since 0.11.0
 */
class Repository {

	/**
	 * The user-meta key that holds every preset for a user.
	 *
	 * @since 0.11.0
	 */
	public const META_KEY = 'fakerpress_generation_presets';

	/**
	 * Maximum number of presets one user can store per module.
	 *
	 * Bounds the size of this user-meta row even when a single user saves
	 * repeatedly. Updating an existing preset does not count against the limit.
	 *
	 * @since 0.11.0
	 */
	public const MAX_PER_MODULE = 50;

	/**
	 * Load every preset the user has saved for a module.
	 *
	 * @since 0.11.0
	 *
	 * @param int    $user_id The preset owner's ID.
	 * @param string $module  One of the supported module slugs.
	 *
	 * @return Preset[]
	 *
	 * @throws Invalid_Preset_Exception When the module slug is unknown.
	 */
	public function for_module( int $user_id, string $module ): array {
		Modules::assert_valid( $module );

		$by_module = $this->read_all( $user_id );

		return array_map(
			static fn( array $data ) => Preset::from_storage( $data ),
			array_values( $by_module[ $module ] ?? [] )
		);
	}

	/**
	 * Load one preset by ID, or null when it does not exist for this user.
	 *
	 * @since 0.11.0
	 *
	 * @param int    $user_id The preset owner's ID.
	 * @param string $module  The module the preset must belong to.
	 * @param string $id      The preset identifier.
	 *
	 * @return ?Preset
	 *
	 * @throws Invalid_Preset_Exception When the module slug is unknown.
	 */
	public function get( int $user_id, string $module, string $id ): ?Preset {
		Modules::assert_valid( $module );

		$by_module = $this->read_all( $user_id );
		$stored    = $by_module[ $module ][ $id ] ?? null;

		return null === $stored ? null : Preset::from_storage( $stored );
	}

	/**
	 * Whether a preset in this module already uses the given name (case-insensitive).
	 *
	 * @since 0.11.0
	 *
	 * @param int     $user_id The preset owner's ID.
	 * @param string  $module  The module slug.
	 * @param string  $name    The name to compare against.
	 * @param ?string $exclude_id Preset ID to skip, used when updating a preset.
	 *
	 * @return bool
	 */
	public function name_taken( int $user_id, string $module, string $name, ?string $exclude_id = null ): bool {
		foreach ( $this->for_module( $user_id, $module ) as $preset ) {
			if ( null !== $exclude_id && $preset->get_id() === $exclude_id ) {
				continue;
			}

			// Compare names case-insensitively across Unicode as well, so "CAFÉ" and "café" collide.
			if ( mb_strtolower( $preset->get_name() ) === mb_strtolower( $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Create or update a preset.
	 *
	 * @since 0.11.0
	 *
	 * @param int    $user_id The preset owner's ID.
	 * @param Preset $preset  The validated preset to persist.
	 *
	 * @return Preset The preset as stored.
	 *
	 * @throws Preset_Exception When the name is taken, the per-module limit is hit, or the write fails.
	 */
	public function save( int $user_id, Preset $preset ): Preset {
		$module         = $preset->get_module();
		$by_module      = $this->read_all( $user_id );
		$module_presets = $by_module[ $module ] ?? [];
		$stored         = $module_presets[ $preset->get_id() ] ?? null;

		if ( $this->name_taken( $user_id, $module, $preset->get_name(), $preset->get_id() ) ) {
			throw new Preset_Exception(
				sprintf(
					/* translators: %s: The duplicate preset name. */
					__( 'A preset named "%s" already exists for this module.', 'fakerpress' ),
					$preset->get_name()
				),
				'fakerpress_preset_duplicate_name',
				409
			);
		}

		if ( null === $stored && count( $module_presets ) >= self::MAX_PER_MODULE ) {
			throw new Preset_Exception(
				sprintf(
					/* translators: %d: Maximum number of presets per module. */
					__( 'You already have %d presets for this module. Delete one before saving another.', 'fakerpress' ),
					self::MAX_PER_MODULE
				),
				'fakerpress_preset_limit_reached',
				400
			);
		}

		// Idempotent saves return the stored preset rather than a write failure: WordPress's
		// update_user_meta() returns false when the stored value did not change.
		if ( $stored === $preset->to_array() ) {
			return $preset;
		}

		$module_presets[ $preset->get_id() ] = $preset->to_array();
		$by_module[ $module ]                = $module_presets;

		if ( ! update_user_meta( $user_id, self::META_KEY, $by_module ) ) {
			throw new Preset_Exception(
				__( 'The preset could not be saved.', 'fakerpress' ),
				'fakerpress_preset_save_failed',
				500
			);
		}

		return $preset;
	}

	/**
	 * Delete a preset. Returns false when the preset does not exist.
	 *
	 * @since 0.11.0
	 *
	 * @param int    $user_id The preset owner's ID.
	 * @param string $module  The module the preset must belong to.
	 * @param string $id      The preset identifier.
	 *
	 * @return bool
	 *
	 * @throws Preset_Exception When the module slug is unknown or the write fails.
	 */
	public function delete( int $user_id, string $module, string $id ): bool {
		Modules::assert_valid( $module );

		$by_module = $this->read_all( $user_id );

		if ( ! isset( $by_module[ $module ][ $id ] ) ) {
			return false;
		}

		unset( $by_module[ $module ][ $id ] );

		if ( empty( $by_module[ $module ] ) ) {
			unset( $by_module[ $module ] );
		}

		if ( ! update_user_meta( $user_id, self::META_KEY, $by_module ) ) {
			throw new Preset_Exception(
				__( 'The preset could not be deleted.', 'fakerpress' ),
				'fakerpress_preset_delete_failed',
				500
			);
		}

		return true;
	}

	/**
	 * Generate the identifier for a new preset.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function new_id(): string {
		return wp_generate_uuid4();
	}

	/**
	 * Read every preset group for a user, normalizing anything unreadable to empty.
	 *
	 * @since 0.11.0
	 *
	 * @param int $user_id The preset owner's ID.
	 *
	 * @return array<string, array<string, array>>
	 */
	private function read_all( int $user_id ): array {
		$stored = get_user_meta( $user_id, self::META_KEY, true );

		if ( ! is_array( $stored ) ) {
			return [];
		}

		$by_module = [];

		foreach ( $stored as $module => $presets ) {
			if ( ! is_array( $presets ) ) {
				continue;
			}

			foreach ( $presets as $id => $data ) {
				if ( ! is_array( $data ) || ! is_string( $id ) ) {
					continue;
				}
				$by_module[ $module ][ $id ] = $data;
			}
		}

		return $by_module;
	}
}
