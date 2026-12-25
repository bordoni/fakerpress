<?php
/**
 * Base class for FakerPress admin views.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin\Menu;
use FakerPress\Module\Factory as Module_Factory;
use FakerPress\Plugin;
use FakerPress\REST\Controller as REST_Controller;
use FakerPress\REST\Interface_Endpoint;
use FakerPress\Template;
use function FakerPress\get_available_locales;
use function FakerPress\get_generate_capability;
use function FakerPress\get_query_string_var;
use function FakerPress\is_post_request;
use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Base admin view: menu registration, page data for the React app and nonce-checked POST handling.
 *
 * @since 0.6.0
 *
 * @package FakerPress\Admin\View
 */
abstract class Abstract_View extends Template implements Interface_View {

	/**
	 * @inheritDoc
	 */
	abstract public static function get_slug(): string;

	/**
	 * @inheritDoc
	 */
	public static function get_menu_slug(): string {
		return static::get_slug();
	}

	/**
	 * @inheritDoc
	 */
	abstract public function get_label(): string;

	/**
	 * @inheritDoc
	 */
	abstract public function get_title(): string;

	/**
	 * @inheritDoc
	 *
	 * @since 0.12.0 Only reads `page` and `view` from the query string.
	 */
	public function is_current_view(): bool {
		$page = get_query_string_var( 'page' );
		if ( Plugin::$slug !== $page ) {
			return false;
		}

		$view = get_query_string_var( 'view', Settings_View::get_slug() );
		if ( $view !== static::get_slug() ) {
			return false;
		}

		return true;
	}

	/**
	 * Register this particular view on the Admin menu.
	 *
	 * @since 0.6.0
	 * @since 0.7.1 - Moved to a public method register_menu with a hook.
	 */
	public function register_menu(): void {
		if ( ! $this->has_menu() ) {
			return;
		}

		make( Menu::class )->add(
			static::get_menu_slug(),
			$this->get_title(),
			$this->get_label(),
			$this->get_menu_capability(),
			$this->get_menu_priority(),
			[ $this, 'render_view' ],
			$this->get_menu_parent()
		);
	}

	/**
	 * @inheritDoc
	 */
	public function has_menu(): bool {
		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function is_top_menu(): bool {
		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function get_menu_parent() {
		if ( $this->is_top_menu() ) {
			return null;
		}

		return Settings_View::get_menu_slug();
	}

	/**
	 * @inheritDoc
	 */
	public function get_menu() {
		return make( Menu::class )->get( static::get_menu_slug() );
	}

	/**
	 * @inheritDoc
	 *
	 * @since 0.12.0 The capability get_generate_capability() returns, `manage_options` by default, no longer `publish_posts`.
	 */
	public function get_capability_required(): string {
		// The filter can answer for each endpoint, so a page asks with the endpoint it posts to.
		return get_generate_capability( $this->get_endpoint() );
	}

	/**
	 * Gets the REST endpoint that generates this view's items.
	 *
	 * @since 0.12.0
	 *
	 * @return Interface_Endpoint|null The endpoint, null for a view that generates nothing.
	 */
	protected function get_endpoint(): ?Interface_Endpoint {
		foreach ( make( REST_Controller::class )->get_endpoints() as $endpoint ) {
			if ( $endpoint->get_base_route() === '/' . static::get_slug() ) {
				return $endpoint;
			}
		}

		return null;
	}

	/**
	 * Gets the capability WordPress checks for this view's menu item.
	 *
	 * A menu item takes one capability and a generator needs two, the generate capability and its module's
	 * own, so a user missing either gets the capability WordPress grants to nobody.
	 *
	 * @since 0.12.0
	 *
	 * @return string
	 */
	public function get_menu_capability(): string {
		return $this->current_user_can_access() ? $this->get_capability_required() : 'do_not_allow';
	}

	/**
	 * Whether the current user may open this view: its capability and, for a generator, what generating needs.
	 *
	 * @since 0.12.0
	 *
	 * @return bool
	 */
	public function current_user_can_access(): bool {
		if ( ! current_user_can( $this->get_capability_required() ) ) {
			return false;
		}

		$endpoint   = $this->get_endpoint();
		$permission = $endpoint ? $endpoint->get_permission_required() : null;

		if ( $permission !== null && ! current_user_can( $permission ) ) {
			return false;
		}

		$module = make( Module_Factory::class )->get( static::get_slug() );

		return ! $module || current_user_can( $module::get_permission_required() );
	}

	/**
	 * @inheritDoc
	 */
	public function get_menu_priority(): int {
		return 10;
	}

	/**
	 * @inheritDoc
	 */
	protected function get_rendering_arguments(): array {
		return [];
	}

	/**
	 * @inheritDoc
	 */
	public function render_view(): string {
		// WordPress bug forces us to check if we are in a top view since unregistered menu items won't use the correct filtering method.
		if ( $this->is_top_menu() ) {
			$view = make( Factory::class )->get_current_view();

			// Only do anything in case we are in a diff view from the current one.
			if ( $view && $view::get_slug() !== static::get_slug() ) {
				return $view->render_view();
			}
		}

		// The top menu opens for everyone who can generate, so each view checks its own access.
		if ( ! $this->current_user_can_access() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'fakerpress' ), 403 );
		}

		return $this->render( static::get_slug(), $this->get_rendering_arguments() );
	}

	/**
	 * @inheritDoc
	 */
	public function setup_template(): void {
		// Builds the template object for usage.
		$this->set_template_origin( make( Plugin::class ) )
			->set_template_folder( 'src/templates/pages' )
			->set_template_context_extract( true );
	}

	/**
	 * @inheritDoc
	 */
	public function hook(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'localize_page_config' ] );
	}

	/**
	 * Localize the React admin script with page configuration data.
	 *
	 * Each View subclass can override `get_page_data()` to provide
	 * page-specific data (taxonomies, post types, roles, etc.).
	 *
	 * @since 0.9.0
	 * @since 0.12.0 Prints nothing for a user without the view's capability.
	 *
	 * @return void
	 */
	public function localize_page_config(): void {
		if ( ! $this->is_current_view() || ! $this->current_user_can_access() ) {
			return;
		}

		if ( ! current_user_can( $this->get_capability_required() ) ) {
			return;
		}

		if ( ! wp_script_is( 'fakerpress-admin-react', 'registered' ) ) {
			return;
		}

		wp_localize_script(
			'fakerpress-admin-react',
			'fakerpressPageConfig',
			[
				'page'         => static::get_slug(),
				'restRoot'     => esc_url_raw( rest_url() ),
				'restNonce'    => wp_create_nonce( 'wp_rest' ),
				'requestNonce' => wp_create_nonce( static::get_request_nonce_action() ),
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'ajaxNonces'   => $this->get_ajax_nonces(),
				'data'         => array_merge(
					[ 'locales' => get_available_locales() ],
					$this->get_page_data()
				),
			] 
		);
	}

	/**
	 * Get the nonce action that guards form POSTs to this view.
	 *
	 * The React page gets a nonce for it as `requestNonce`, and `parse_request()` checks it.
	 *
	 * @since 0.10.1
	 *
	 * @return string Nonce action, e.g. `fakerpress.request.settings`.
	 */
	public static function get_request_nonce_action(): string {
		return Plugin::$slug . '.request.' . static::get_slug();
	}

	/**
	 * Get AJAX nonces for this page.
	 *
	 * @since 0.9.0
	 *
	 * @return array<string, string> Nonce map keyed by action.
	 */
	protected function get_ajax_nonces(): array {
		return [
			'search_authors' => wp_create_nonce( Plugin::$slug . '-select2-search_authors' ),
			'search_terms'   => wp_create_nonce( Plugin::$slug . '-select2-search_terms' ),
			'wp_query'       => wp_create_nonce( Plugin::$slug . '-select2-WP_Query' ),
		];
	}

	/**
	 * Get page-specific data for the React interface.
	 *
	 * Subclasses should override this method to provide data
	 * such as taxonomies, post types, roles, etc.
	 *
	 * @since 0.9.0
	 *
	 * @return array<string, mixed> Page-specific data.
	 */
	protected function get_page_data(): array {
		return [];
	}

	/**
	 * Whether the current user may post this view's form.
	 *
	 * Settings and Scramble are the views that still post a form, and they are not generators, so opening the view is enough.
	 * Generator views have had no posted form since 0.12.0 (generating goes through the REST endpoints, which check
	 * what a request asks for against the user), so for one of those this only lets administrators through.
	 *
	 * @since 0.11.0
	 * @since 0.12.0 A posted generate form is for administrators (`manage_options`) who can open the view.
	 *
	 * @return bool
	 */
	protected function current_user_can_generate(): bool {
		if ( ! make( Module_Factory::class )->get( static::get_slug() ) ) {
			return true;
		}

		return current_user_can( 'manage_options' ) && $this->current_user_can_access();
	}

	/**
	 * @inheritDoc
	 *
	 * @since 0.11.0 Also requires the capabilities the matching REST generate endpoint requires.
	 */
	public function parse_request() {
		// When dealing with a GET request return true since a nonce check is not required.
		if ( ! is_post_request() ) {
			return false;
		}

		if ( ! check_admin_referer( static::get_request_nonce_action() ) ) {
			return false;
		}

		return $this->current_user_can_generate();
	}
}
