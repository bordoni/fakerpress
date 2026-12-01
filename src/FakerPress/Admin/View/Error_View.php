<?php
/**
 * Admin view shown when a FakerPress page cannot be found.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin\Menu;
use FakerPress\Plugin;
use function FakerPress\get_request_var;
use function FakerPress\make;

/**
 * Admin view for missing FakerPress pages.
 *
 * @since 0.6.4
 *
 * @package FakerPress\Admin\View
 */
class Error_View extends Abstract_View {
	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'error';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'Error', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Not Found (404)', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function has_menu(): bool {
		return false;
	}

	/**
	 * The error view is current for its own slug and for any FakerPress view that does not exist.
	 *
	 * @since 0.11.0
	 *
	 * @return bool
	 */
	public function is_current_view(): bool {
		if ( get_request_var( 'page' ) !== Plugin::$slug ) {
			return false;
		}

		$view  = get_request_var( 'view', Settings_View::get_slug() );
		$match = is_string( $view ) ? make( Factory::class )->get( $view ) : null;

		return ! $match || $match instanceof self;
	}

	/**
	 * @inheritDoc
	 *
	 * @since 0.11.0 Also sends the 404 status for the error page.
	 */
	public function hook(): void {
		parent::hook();

		add_action( 'admin_init', [ $this, 'send_not_found_status' ] );
	}

	/**
	 * Sends a 404 status when the error page is the one being shown.
	 *
	 * @since 0.11.0
	 *
	 * @return void
	 */
	public function send_not_found_status(): void {
		if ( ! $this->is_current_view() ) {
			return;
		}

		status_header( 404 );
	}

	/**
	 * Gives the 404 page the view that was asked for and links to the pages that exist.
	 *
	 * @since 0.11.0
	 *
	 * @return array<string, mixed> The requested view slug, the settings URL, and the FakerPress submenu pages the user can open.
	 */
	protected function get_page_data(): array {
		$pages = [];

		// The same items, order and capabilities as the FakerPress admin menu.
		foreach ( make( Menu::class )->get_all() as $menu ) {
			if ( empty( $menu->parent ) || ! current_user_can( $menu->capability ) ) {
				continue;
			}

			// Menu::add() stores escaped labels, and React escapes text on its own.
			$pages[] = [
				'slug'  => $menu->slug,
				'label' => html_entity_decode( $menu->label, ENT_QUOTES, get_bloginfo( 'charset' ) ),
				'url'   => add_query_arg( 'view', $menu->slug, $this->get_settings_url() ),
			];
		}

		$requested = get_request_var( 'view', '' );

		return [
			'requested'   => is_string( $requested ) ? sanitize_key( $requested ) : '',
			'settingsUrl' => $this->get_settings_url(),
			'pages'       => $pages,
		];
	}

	/**
	 * The URL of the main FakerPress page.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	protected function get_settings_url(): string {
		return admin_url( 'admin.php?page=' . Plugin::$slug );
	}
}
