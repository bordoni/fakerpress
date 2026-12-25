<?php
/**
 * Admin view for the settings page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin;
use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Plugin;
use FakerPress\Provider\Image\Pixabay_Client;
use function FakerPress\get_generate_capability;
use function FakerPress\get_request_var;
use function FakerPress\is_role_capability;
use function FakerPress\make;
use const FakerPress\GENERATE_CAPABILITY_OPTION;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the settings page.
 *
 * @since 0.6.4
 *
 * @package FakerPress\Admin\View
 */
class Settings_View extends Abstract_View {
	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'settings';
	}

	/**
	 * @inheritDoc
	 */
	public static function get_menu_slug(): string {
		return Plugin::$slug;
	}

	/**
	 * @inheritDoc
	 */
	public function is_top_menu(): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'FakerPress', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Settings', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function has_menu(): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	public function get_capability_required(): string {
		return 'manage_options';
	}

	/**
	 * Gets the capability for the FakerPress top menu, which every FakerPress page sits under.
	 *
	 * Administrators always reach it, whatever the generate capability is. Other users need a page in the menu
	 * they can open, and get that page's capability; the Settings page itself stays for administrators.
	 *
	 * @since 0.12.0
	 *
	 * @return string
	 */
	public function get_menu_capability(): string {
		if ( current_user_can( $this->get_capability_required() ) ) {
			return $this->get_capability_required();
		}

		foreach ( make( View_Factory::class )->get_all() as $view ) {
			if ( $view !== $this && $view instanceof Abstract_View && $view->has_menu() && $view->current_user_can_access() ) {
				return $view->get_capability_required();
			}
		}

		return 'do_not_allow';
	}

	/**
	 * @inheritDoc
	 */
	public function get_menu_priority(): int {
		return 0;
	}

	/**
	 * @inheritDoc
	 *
	 * @since 0.12.0 Adds the generate capability setting and the capabilities it offers.
	 */
	protected function get_page_data(): array {
		$pixabay_key = Plugin::get( Pixabay_Client::OPTION_KEY, '' );

		$saved   = get_option( GENERATE_CAPABILITY_OPTION );
		$saved   = is_role_capability( $saved ) ? $saved : 'manage_options';
		$options = [
			'manage_options'    => __( 'Administrators', 'fakerpress' ),
			'edit_others_posts' => __( 'Editors and Administrators', 'fakerpress' ),
			'publish_posts'     => __( 'Authors, Editors and Administrators', 'fakerpress' ),
			'edit_posts'        => __( 'Everyone who can edit posts and has the capability of a generator', 'fakerpress' ),
		];

		// A capability saved by other means still shows as the current choice.
		$options += [ $saved => __( 'Custom capability', 'fakerpress' ) ];

		return [
			'erase_phrase'                  => 'Let it Go!',
			'has_pixabay_key'               => is_string( $pixabay_key ) && trim( $pixabay_key ) !== '',
			'generate_capability'           => $saved,
			'generate_capability_effective' => get_generate_capability(),
			'generate_capabilities'         => array_map(
				static function ( $capability, $roles ) {
					return [
						'value' => $capability,
						'label' => $roles,
					];
				},
				array_keys( $options ),
				$options
			),
		];
	}

	/**
	 * Saves the capability required to generate.
	 *
	 * Only administrators change it, and only to a capability one of the site's roles has: anything else
	 * would lock every user out of the generators.
	 *
	 * @since 0.12.0
	 *
	 * @param mixed $capability The posted capability.
	 *
	 * @return object The admin message that was added.
	 */
	protected function save_generate_capability( mixed $capability ): object {
		if ( ! current_user_can( $this->get_capability_required() ) ) {
			return Admin::add_message( __( 'You do not have the permissions to change this setting.', 'fakerpress' ), 'error' );
		}

		if ( ! is_role_capability( $capability ) ) {
			return Admin::add_message( __( 'That is not a capability any role on this site has, so the setting was not changed.', 'fakerpress' ), 'error' );
		}

		update_option( GENERATE_CAPABILITY_OPTION, $capability );

		return Admin::add_message( __( 'Settings saved.', 'fakerpress' ), 'success' );
	}

	/**
	 * @inheritDoc
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return null;
		}

		if ( get_request_var( [ 'fakerpress', 'actions', 'save_pixabay_key' ] ) ) {
			if ( ! current_user_can( $this->get_capability_required() ) ) {
				return Admin::add_message( __( 'You do not have permission to update API keys.', 'fakerpress' ), 'error' );
			}

			$value = get_request_var( [ 'fakerpress', 'pixabay_api_key' ], '' );

			if ( ! is_string( $value ) || trim( $value ) === '' ) {
				return Admin::add_message( __( 'Enter a Pixabay API key to save it.', 'fakerpress' ), 'error' );
			}

			$api_key = sanitize_text_field( $value );

			if ( trim( $api_key ) === '' ) {
				return Admin::add_message( __( 'Enter a valid Pixabay API key.', 'fakerpress' ), 'error' );
			}

			if ( strlen( $api_key ) > 200 ) {
				return Admin::add_message( __( 'The Pixabay API key is too long.', 'fakerpress' ), 'error' );
			}

			Plugin::update( Pixabay_Client::OPTION_KEY, $api_key );

			return Admin::add_message( __( 'The Pixabay API key has been saved.', 'fakerpress' ) );
		}

		if ( is_string( get_request_var( [ 'fakerpress', 'actions', 'save' ] ) ) ) {
			return $this->save_generate_capability( get_request_var( [ 'fakerpress', 'generate_capability' ] ) );
		}

		return false;
	}
}
