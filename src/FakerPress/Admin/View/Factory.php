<?php
/**
 * Registry of FakerPress admin views.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Contracts\Container;
use FakerPress\Plugin;
use FakerPress\Contracts\Service_Provider;
use FakerPress\Registry;
use function FakerPress\get_query_string_var;
use function FakerPress\singleton;
use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin views, resolves the current one from the request and fires its request hooks.
 *
 * @since 0.6.0
 *
 * @package FakerPress\Admin\View
 */
class Factory extends Service_Provider {
	/**
	 * Store the views that were initialized.
	 *
	 * @since 0.6.0
	 *
	 * @var array
	 */
	protected $views = [];

	/**
	 * Views that already had `setup_template()` and `hook()` called, keyed by class name.
	 *
	 * @since TBD
	 *
	 * @var array<class-string, bool>
	 */
	protected array $booted_classes = [];

	/**
	 * Booted view instances keyed by class name.
	 *
	 * The instance that had `setup_template()` called is the one callers get back, so a
	 * filter that builds a new instance on every call cannot return a view without its
	 * template configured.
	 *
	 * @since TBD
	 *
	 * @var array<class-string, Interface_View>
	 */
	protected array $instances = [];

	/**
	 * Views currently being built, keyed by class name.
	 *
	 * A view `hook()` that calls back into `get_all()` must not make the factory
	 * build the same view again while the container is still building it.
	 *
	 * @since TBD
	 *
	 * @var array<class-string, bool>
	 */
	protected array $building = [];

	/**
	 * Registry the admin views are read from.
	 *
	 * @since TBD
	 *
	 * @var Registry
	 */
	protected Registry $registry;

	/**
	 * Constructor.
	 *
	 * @since TBD
	 *
	 * @param Container $container The FakerPress container.
	 * @param Registry  $registry  Registry of modules, pages, endpoints and erase targets.
	 */
	public function __construct( Container $container, Registry $registry ) {
		parent::__construct( $container );

		$this->registry = $registry;
	}

	/**
	 * Fetches all admin views used by FakerPress
	 *
	 * Views registered on the Registry are booted here. Views added through the
	 * `fakerpress.admin.views` filter are booted too, unless they were already
	 * booted by the Registry.
	 *
	 * @since 0.6.0
	 * @since TBD Reads the view list from the Registry and boots filtered views.
	 *
	 * @return Interface_View[]
	 */
	public function get_all(): array {
		foreach ( $this->registry->get_pages() as $view_class ) {
			$view = $this->boot_view( $view_class );

			if ( $view instanceof Interface_View ) {
				$this->views[ get_class( $view ) ] = $view;
			}
		}

		/**
		 * Allows the filtering of the FakerPress available modules.
		 *
		 * @since 0.6.0
		 *
		 * @param Interface_View[] $views Which views are available.
		 */
		return $this->boot_filtered( apply_filters( 'fakerpress.admin.views', array_values( $this->views ) ) );
	}

	/**
	 * Register all the Admin Views as Singletons and initializes them.
	 *
	 * @since 0.6.0
	 */
	public function register() {
		// Register the provider as a singleton.
		singleton( static::class, $this );

		// When fetching all items it will initialize.
		$this->get_all();
	}

	/**
	 * Fetches the current FakerPress view.
	 *
	 * @since 0.6.4
	 * @since 0.12.0 Only reads `page` from the query string.
	 *
	 * @return Interface_View|null
	 */
	public function get_current_view() {
		$page = get_query_string_var( 'page' );
		if ( Plugin::$slug !== $page ) {
			return null;
		}

		$views = array_filter(
			$this->get_all(),
			static function ( $view ) {
				return $view->is_current_view();
			} 
		);

		if ( empty( $views ) ) {
			return null;
		}

		// Return the first view that has current view as true.
		return reset( $views );
	}

	/**
	 * Gets a specific view based on its slug.
	 *
	 * @since 0.6.4
	 *
	 * @param string $slug Which view we are looking for.
	 *
	 * @return Interface_View|null
	 */
	public function get( string $slug ) {
		$views = array_filter(
			$this->get_all(),
			static function ( $view ) use ( $slug ) {
				return $view::get_slug() === $slug;
			} 
		);

		if ( empty( $views ) ) {
			return null;
		}

		return reset( $views );
	}

	/**
	 * If we are in a particular view of FakerPress we trigger the parse of that request.
	 *
	 * Nothing runs for users without the capability the view requires.
	 *
	 * @since 0.6.4
	 * @since 0.10.3 Skips users without the view's capability.
	 */
	public function parse_current_view_request(): void {
		$view = $this->get_current_view();

		if ( empty( $view ) ) {
			return;
		}

		if ( ! current_user_can( $view->get_capability_required() ) ) {
			return;
		}

		$slug = $view::get_slug();

		/**
		 * Allow third-party hooking of the admin view request level.
		 *
		 * @since 0.6.0
		 *
		 * @param Interface_View $view Which view we are parsing the request from.
		 */
		do_action( 'fakerpress.admin.view.request', $view );

		/**
		 * Allow third-party hooking of the admin view request level.
		 *
		 * @since 0.6.0
		 *
		 * @param Interface_View $view Which view we are parsing the request from.
		 */
		do_action( "fakerpress.admin.view.{$slug}.request", $view );

		// Parse the request from the view object.
		$view->parse_request();
	}

	/**
	 * Boots a view class once and returns its instance.
	 *
	 * @since TBD
	 *
	 * @param string $view_class Fully qualified view class name.
	 *
	 * @return Interface_View|null The view instance, null when the class is not a view.
	 */
	protected function boot_view( string $view_class ): ?Interface_View {
		if ( ! class_exists( $view_class ) || ! is_subclass_of( $view_class, Interface_View::class ) ) {
			return null;
		}

		if ( isset( $this->building[ $view_class ] ) ) {
			return null;
		}

		$this->building[ $view_class ] = true;

		try {
			if ( ! isset( $this->booted_classes[ $view_class ] ) ) {
				singleton( $view_class, $view_class, [ 'setup_template', 'hook' ] );
				$this->booted_classes[ $view_class ] = true;
			}

			$view = make( $view_class );
		} finally {
			unset( $this->building[ $view_class ] );
		}

		if ( ! $view instanceof Interface_View ) {
			return null;
		}

		$this->instances[ $view_class ] = $view;

		return $view;
	}

	/**
	 * Boots views that were added through the legacy filter.
	 *
	 * Filter entries that are not views are skipped. A view class is only booted
	 * once, so passing the same instance twice does not register its hooks twice and
	 * the same instance is returned on later calls even when the filter builds a new one.
	 *
	 * @since TBD
	 *
	 * @param mixed $views Views returned by the `fakerpress.admin.views` filter.
	 *
	 * @throws \Throwable When a filtered view's `setup_template()` or `hook()` throws.
	 *
	 * @return Interface_View[]
	 */
	protected function boot_filtered( $views ): array {
		$filtered = [];

		foreach ( (array) $views as $view ) {
			if ( ! $view instanceof Interface_View ) {
				continue;
			}

			$view_class = get_class( $view );

			if ( isset( $this->building[ $view_class ] ) ) {
				continue;
			}

			if ( ! isset( $this->booted_classes[ $view_class ] ) ) {
				// Mark it before booting so a hook() that re-enters get_all() does not loop forever.
				$this->booted_classes[ $view_class ] = true;
				$this->instances[ $view_class ]      = $view;

				try {
					$view->setup_template();
					$view->hook();
				} catch ( \Throwable $exception ) {
					unset( $this->booted_classes[ $view_class ], $this->instances[ $view_class ] );

					throw $exception;
				}
			}

			$filtered[ $view_class ] = $this->instances[ $view_class ] ?? $view;
		}

		return array_values( $filtered );
	}
}
