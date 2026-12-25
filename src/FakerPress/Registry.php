<?php
/**
 * Registry of the modules, admin pages, REST endpoints and erase targets FakerPress boots.
 *
 * @since TBD
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Admin\View\Attachment_View;
use FakerPress\Admin\View\Changelog_View;
use FakerPress\Admin\View\Comment_View;
use FakerPress\Admin\View\Error_View;
use FakerPress\Admin\View\Interface_View;
use FakerPress\Admin\View\Post_View;
use FakerPress\Admin\View\Scramble_View;
use FakerPress\Admin\View\Settings_View;
use FakerPress\Admin\View\Term_View;
use FakerPress\Admin\View\User_View;
use FakerPress\Module\Attachment;
use FakerPress\Module\Comment;
use FakerPress\Module\Interface_Module;
use FakerPress\Module\Meta;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;
use FakerPress\REST\Interface_Endpoint;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the modules, admin pages, REST endpoints and erase targets for a FakerPress request.
 *
 * The built-in entries are added by `register_defaults()` and add-ons can add their own by
 * hooking the `fakerpress.register` action. The Module factory, the admin View factory, the
 * REST Controller and the erase endpoint all read their lists from here.
 *
 * @since TBD
 *
 * @package FakerPress
 */
class Registry {

	/**
	 * Module classes keyed by class name.
	 *
	 * @since TBD
	 *
	 * @var array<class-string<Interface_Module>, class-string<Interface_Module>>
	 */
	protected array $modules = [];

	/**
	 * Admin view classes keyed by class name.
	 *
	 * @since TBD
	 *
	 * @var array<class-string<Interface_View>, class-string<Interface_View>>
	 */
	protected array $pages = [];

	/**
	 * REST endpoint classes keyed by class name.
	 *
	 * @since TBD
	 *
	 * @var array<class-string<Interface_Endpoint>, class-string<Interface_Endpoint>>
	 */
	protected array $endpoints = [];

	/**
	 * Erase target module slugs keyed by slug.
	 *
	 * @since TBD
	 *
	 * @var array<string, string>
	 */
	protected array $erase_targets = [];

	/**
	 * Registers a generation module.
	 *
	 * The class is only stored, the Module factory boots it later, once.
	 *
	 * @since TBD
	 *
	 * @param string $module_class Fully qualified module class name.
	 *
	 * @return bool Whether the class implements `Interface_Module` and was registered.
	 */
	public function register_module( string $module_class ): bool {
		if ( ! $this->implements_contract( $module_class, Interface_Module::class ) ) {
			return false;
		}

		$this->modules[ $module_class ] = $module_class;

		return true;
	}

	/**
	 * Registers an admin page.
	 *
	 * The class is only stored, the admin View factory builds it and calls
	 * `setup_template()` and `hook()` on it later, once.
	 *
	 * @since TBD
	 *
	 * @param string $view_class Fully qualified view class name.
	 *
	 * @return bool Whether the class implements `Interface_View` and was registered.
	 */
	public function register_page( string $view_class ): bool {
		if ( ! $this->implements_contract( $view_class, Interface_View::class ) ) {
			return false;
		}

		$this->pages[ $view_class ] = $view_class;

		return true;
	}

	/**
	 * Registers a REST endpoint.
	 *
	 * The class is only stored, the REST Controller builds it and calls
	 * `register_routes()` on it when WordPress initializes the REST API.
	 *
	 * @since TBD
	 *
	 * @param string $endpoint_class Fully qualified endpoint class name.
	 *
	 * @return bool Whether the class implements `Interface_Endpoint` and was registered.
	 */
	public function register_endpoint( string $endpoint_class ): bool {
		if ( ! $this->implements_contract( $endpoint_class, Interface_Endpoint::class ) ) {
			return false;
		}

		$this->endpoints[ $endpoint_class ] = $endpoint_class;

		return true;
	}

	/**
	 * Registers a module slug as a target of the erase endpoint, which the Settings page calls.
	 *
	 * The slug has to match the `get_slug()` of a module that is available when the
	 * erase request runs, either a built-in module or one added by an add-on, and the
	 * module has to extend `Abstract_Module`. On erase, the module receives lists of the
	 * IDs `fetch()` returns, in batches, and its `delete()` returns the results keyed by ID.
	 * `fetch()` gets the batch as the `number` and `offset` arguments.
	 *
	 * @since TBD
	 *
	 * @param string $module_slug Slug of the module, for example `posts`.
	 *
	 * @return bool Whether the slug is not empty and was registered.
	 */
	public function register_erase_target( string $module_slug ): bool {
		$module_slug = trim( $module_slug );

		if ( '' === $module_slug ) {
			return false;
		}

		$this->erase_targets[ $module_slug ] = $module_slug;

		return true;
	}

	/**
	 * Returns the registered module classes.
	 *
	 * @since TBD
	 *
	 * @return class-string<Interface_Module>[]
	 */
	public function get_modules(): array {
		return array_values( $this->modules );
	}

	/**
	 * Returns the registered admin view classes.
	 *
	 * @since TBD
	 *
	 * @return class-string<Interface_View>[]
	 */
	public function get_pages(): array {
		return array_values( $this->pages );
	}

	/**
	 * Returns the registered REST endpoint classes.
	 *
	 * @since TBD
	 *
	 * @return class-string<Interface_Endpoint>[]
	 */
	public function get_endpoints(): array {
		return array_values( $this->endpoints );
	}

	/**
	 * Returns the registered erase target module slugs.
	 *
	 * @since TBD
	 *
	 * @return string[]
	 */
	public function get_erase_targets(): array {
		return array_values( $this->erase_targets );
	}

	/**
	 * Registers the modules, admin pages, REST endpoints and erase targets that ship with FakerPress.
	 *
	 * @since TBD
	 *
	 * @return void
	 */
	public function register_defaults(): void {
		$module_classes = [
			Attachment::class,
			Comment::class,
			Meta::class,
			Post::class,
			Term::class,
			User::class,
		];

		foreach ( $module_classes as $module_class ) {
			$this->register_module( $module_class );
		}

		$page_classes = [
			Attachment_View::class,
			Comment_View::class,
			Post_View::class,
			Settings_View::class,
			Scramble_View::class,
			Error_View::class,
			Changelog_View::class,
			Term_View::class,
			User_View::class,
		];

		foreach ( $page_classes as $page_class ) {
			$this->register_page( $page_class );
		}

		$endpoint_classes = [
			REST\Endpoints\Documentation::class,
			REST\Endpoints\Posts::class,
			REST\Endpoints\Users::class,
			REST\Endpoints\Terms::class,
			REST\Endpoints\Comments::class,
			REST\Endpoints\Attachments::class,
			REST\Endpoints\Erase::class,
			REST\Endpoints\Runs::class,
			REST\Endpoints\Run_Items::class,
			REST\Endpoints\Run_Undo::class,
		];

		foreach ( $endpoint_classes as $endpoint_class ) {
			$this->register_endpoint( $endpoint_class );
		}

		// Comments go first so the ones on generated posts are counted as comments, not lost with their post.
		$erase_targets = [
			Comment::get_slug(),
			Post::get_slug(),
			Attachment::get_slug(),
			Term::get_slug(),
			User::get_slug(),
		];

		foreach ( $erase_targets as $module_slug ) {
			$this->register_erase_target( $module_slug );
		}
	}

	/**
	 * Checks that a class exists and implements a FakerPress contract.
	 *
	 * @since TBD
	 *
	 * @param string $class_name Fully qualified class name.
	 * @param string $contract   Fully qualified interface name.
	 *
	 * @return bool
	 */
	protected function implements_contract( string $class_name, string $contract ): bool {
		return class_exists( $class_name ) && is_subclass_of( $class_name, $contract );
	}
}
