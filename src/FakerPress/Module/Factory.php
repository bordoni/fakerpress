<?php
/**
 * Service provider that registers and lists the FakerPress generation modules.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress\Contracts\Container;
use FakerPress\Contracts\Service_Provider;
use FakerPress\Registry;
use function FakerPress\singleton;
use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Class Factory
 *
 * @since 0.6.0
 *
 * @package FakerPress\Module
 */
class Factory extends Service_Provider {
	/**
	 * Store the modules that were initialized.
	 *
	 * @since 0.6.0
	 *
	 * @var array
	 */
	protected $modules = [];

	/**
	 * Modules that already had `hook()` called, keyed by class name.
	 *
	 * @since TBD
	 *
	 * @var array<class-string, bool>
	 */
	protected array $booted_classes = [];

	/**
	 * Booted module instances keyed by class name.
	 *
	 * The instance that received `hook()` is the one callers get back, so a filter
	 * that builds a new instance on every call cannot slip an uninitialized module out.
	 *
	 * @since TBD
	 *
	 * @var array<class-string, Interface_Module>
	 */
	protected array $instances = [];

	/**
	 * Modules currently being built, keyed by class name.
	 *
	 * A module `hook()` that calls back into `get_all()` must not make the factory
	 * build the same module again while the container is still building it.
	 *
	 * @since TBD
	 *
	 * @var array<class-string, bool>
	 */
	protected array $building = [];

	/**
	 * Registry the modules are read from.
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
	 * Fetches all modules used by FakerPress
	 *
	 * Modules registered on the Registry are booted here. Modules added through the
	 * `fakerpress.modules` filter are booted too, unless they were already booted by
	 * the Registry.
	 *
	 * @since 0.6.0
	 * @since TBD Reads the module list from the Registry and boots filtered modules.
	 *
	 * @return Interface_Module[]
	 */
	public function get_all(): array {
		foreach ( $this->registry->get_modules() as $module_class ) {
			$module = $this->boot_module( $module_class );

			if ( $module instanceof Interface_Module ) {
				$this->modules[ get_class( $module ) ] = $module;
			}
		}

		/**
		 * Allows the filtering of the FakerPress available modules.
		 *
		 * @since 0.6.0
		 *
		 * @param Interface_Module[] $modules Which modules are available.
		 */
		return $this->boot_filtered( apply_filters( 'fakerpress.modules', array_values( $this->modules ) ) );
	}

	/**
	 * Gets a specific module based on its slug.
	 *
	 * @since 0.6.0
	 *
	 * @param string $slug Which module we are looking for.
	 *
	 * @return Interface_Module|null
	 */
	public function get( string $slug ) {
		$modules = array_filter(
			$this->get_all(),
			static function ( $module ) use ( $slug ) {
				return $module::get_slug() === $slug;
			}
		);

		if ( empty( $modules ) ) {
			return null;
		}

		return reset( $modules );
	}

	/**
	 * Register all the Modules as Singletons and initializes them.
	 *
	 * @since 0.6.0
	 */
	public function register() {
		// Register the provider as a singleton.
		singleton( static::class, $this );

		// Initializes all modules.
		$this->get_all();
	}

	/**
	 * Boots a module class once and returns its instance.
	 *
	 * @since TBD
	 *
	 * @param string $module_class Fully qualified module class name.
	 *
	 * @return Interface_Module|null The module instance, null when the class is not a module.
	 */
	protected function boot_module( string $module_class ): ?Interface_Module {
		if ( ! class_exists( $module_class ) || ! is_subclass_of( $module_class, Interface_Module::class ) ) {
			return null;
		}

		if ( isset( $this->building[ $module_class ] ) ) {
			return null;
		}

		$this->building[ $module_class ] = true;

		try {
			if ( ! isset( $this->booted_classes[ $module_class ] ) ) {
				singleton( $module_class, $module_class, [ 'hook' ] );
				$this->booted_classes[ $module_class ] = true;
			}

			$module = make( $module_class );
		} finally {
			unset( $this->building[ $module_class ] );
		}

		if ( ! $module instanceof Interface_Module ) {
			return null;
		}

		$this->instances[ $module_class ] = $module;

		return $module;
	}

	/**
	 * Boots modules that were added through the legacy filter.
	 *
	 * Filter entries that are not modules are skipped. A module class is only booted
	 * once, so passing the same instance twice does not register its hooks twice the
	 * same instance is returned on later calls even when the filter builds a new one.
	 *
	 * @since TBD
	 *
	 * @param mixed $modules Modules returned by the `fakerpress.modules` filter.
	 *
	 * @throws \Throwable When a filtered module's `hook()` throws.
	 *
	 * @return Interface_Module[]
	 */
	protected function boot_filtered( $modules ): array {
		$filtered = [];

		foreach ( (array) $modules as $module ) {
			if ( ! $module instanceof Interface_Module ) {
				continue;
			}

			$module_class = get_class( $module );

			if ( isset( $this->building[ $module_class ] ) ) {
				continue;
			}

			if ( ! isset( $this->booted_classes[ $module_class ] ) ) {
				// Mark it before booting so a hook() that re-enters get_all() does not loop forever.
				$this->booted_classes[ $module_class ] = true;
				$this->instances[ $module_class ]      = $module;

				try {
					$module->hook();
				} catch ( \Throwable $exception ) {
					unset( $this->booted_classes[ $module_class ], $this->instances[ $module_class ] );

					throw $exception;
				}
			}

			$filtered[ $module_class ] = $this->instances[ $module_class ] ?? $module;
		}

		return array_values( $filtered );
	}
}
