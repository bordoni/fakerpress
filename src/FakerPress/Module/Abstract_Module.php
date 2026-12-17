<?php
/**
 * Base class shared by all the FakerPress generation modules.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress\ThirdParty\Faker\Factory;
use FakerPress\ThirdParty\Faker\Generator;
use function FakerPress\get_available_locales;
use function FakerPress\is_truthy;

defined( 'ABSPATH' ) || exit;

/**
 * Base module: builds the Faker generator with the module providers, stores the data set for each
 * generator method, generates the values and runs the save flow with its hooks.
 *
 * @since 0.6.0
 *
 * @package FakerPress\Module
 */
abstract class Abstract_Module implements Interface_Module {
	/**
	 * Meta key that stores the slug of the module that generated an item.
	 *
	 * A protected key only FakerPress writes: generator meta rules refuse it. The flag alone is not proof
	 * an item was generated, see each module's `is_generated()`.
	 *
	 * @since 0.11.0
	 * @since 0.12.0 Declared here, and also saved on users, comments and terms.
	 *
	 * @var string
	 */
	public const META_KEY_MODULE = '_fakerpress_module';

	/**
	 * Meta key holding the run ID of the generation run that created an item.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	public const RUN_ID_META_KEY = '_fakerpress_run_id';

	/**
	 * Stores the Faker generator.
	 *
	 * @since 0.6.0
	 *
	 * @var ?Generator Null until get_faker() builds it, and again after a locale change.
	 */
	protected $faker;

	/**
	 * Stores the default set of dependencies.
	 *
	 * @since 0.6.0
	 *
	 * @var string[]
	 */
	protected $dependencies = [];

	/**
	 * Stores the default provider.
	 *
	 * @since 0.6.0
	 *
	 * @var string
	 */
	protected $provider_class;

	/**
	 * Faker locale for generated content.
	 *
	 * @since 0.11.0
	 *
	 * @var ?string
	 */
	protected $locale = null; // Untyped so subclasses that already declare $locale keep loading.

	/**
	 * Stores the generated data.
	 *
	 * @since 0.6.0
	 *
	 * @var array
	 */
	protected $data = [];

	/**
	 * Stores one error per item that failed to save during the last `parse_request()`.
	 *
	 * @since 0.11.0
	 *
	 * @var \WP_Error[]
	 */
	protected $errors = [];

	/**
	 * The run ID the items saved next belong to, empty when they are not part of a run.
	 *
	 * @since 0.12.1
	 *
	 * @var string
	 */
	protected $run_id = '';

	/**
	 * The seed the next generated values use, or null when they stay random.
	 *
	 * @since 0.12.2
	 *
	 * @var ?int
	 */
	protected ?int $seed = null;

	/**
	 * @inheritDoc
	 */
	abstract public static function get_slug(): string;

	/**
	 * @inheritDoc
	 */
	public static function get_permission_required(): string {
		return 'publish_posts';
	}

	/**
	 * @inheritDoc
	 */
	public static function get_flag(): string {
		$slug = static::get_slug();

		// Default flag value.
		$flag = 'fakerpress_flag';

		/**
		 * String holding the flag used to mark items from this module as FakerPress created.
		 *
		 * @since 0.6.0
		 *
		 * @param string $flag Value for the flag.
		 * @param string $module_class Which module class we are using.
		 */
		$flag = apply_filters( 'fakerpress.module.flag', $flag, static::class );

		/**
		 * String holding the flag used to mark items from this module as FakerPress created.
		 *
		 * @since 0.6.0
		 *
		 * @param string $flag Value for the flag.
		 * @param string $module_class Which module class we are using.
		 */
		$flag = apply_filters( "fakerpress.module.{$slug}.flag", $flag, static::class );

		return $flag;
	}

	/**
	 * @inheritDoc
	 */
	public function get_amount_allowed(): int {
		$slug = static::get_slug();

		return apply_filters( "fakerpress.module.{$slug}.amount_allowed", 15, $this );
	}

	/**
	 * Sets the run ID the items saved next belong to.
	 *
	 * The REST endpoints call this once per batch, before generating. Modules save the ID as meta on every
	 * item they create, so items from one run can be found together later. An empty string turns it off.
	 *
	 * @since 0.12.1
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return Interface_Module
	 */
	public function set_run_id( string $run_id ): Interface_Module {
		$this->run_id = $run_id;

		return $this;
	}

	/**
	 * Gets the run ID the items saved next belong to.
	 *
	 * @since 0.12.1
	 *
	 * @return string The run ID, empty when items are not part of a run.
	 */
	public function get_run_id(): string {
		return $this->run_id;
	}

	/**
	 * Sets the seed the next generated values use, or null to make them random again.
	 *
	 * Faker seeds PHP's shared random source, so every generator drawing values after this call follows the
	 * seed, including the ones the module builds when its locale changes.
	 *
	 * @since 0.12.2
	 *
	 * @param ?int $seed The seed, or null for random values.
	 *
	 * @return Interface_Module
	 */
	public function set_seed( ?int $seed ): Interface_Module {
		$this->seed = $seed;

		if ( null === $seed ) {
			if ( $this->faker ) {
				$this->faker->seed( null );
			}

			return $this;
		}

		$this->get_faker()->seed( $seed );

		return $this;
	}

	/**
	 * Gets the seed the next generated values use.
	 *
	 * @since 0.12.2
	 *
	 * @return ?int The seed, or null when values are random.
	 */
	public function get_seed(): ?int {
		return $this->seed;
	}

	/**
	 * Gets the meta type used to store the run ID on a saved item.
	 *
	 * Overridden by the modules whose items have meta. The default stores nothing, so modules without an
	 * item to attach meta to, like the meta module, keep working.
	 *
	 * @since 0.12.1
	 *
	 * @return string One of post, user, term or comment, or an empty string to store nothing.
	 */
	public function get_meta_type(): string {
		return '';
	}

	/**
	 * @inheritDoc
	 */
	public function get_faker(): Generator {
		if ( ! $this->faker ) {
			$this->faker = Factory::create( Factory::DEFAULT_LOCALE );

			// The locale's providers go on top; en_US stays underneath for formatters a locale lacks (suffix(), state(), bs()).
			if ( $this->locale !== null && $this->locale !== Factory::DEFAULT_LOCALE ) {
				// Rebuilt on this generator, so nested formatters ({{firstName}} inside name()) see every provider added here.
				foreach ( array_reverse( Factory::create( $this->locale )->getProviders() ) as $provider ) {
					$class = get_class( $provider );
					$this->faker->addProvider( new $class( $this->faker ) );
				}
			}

			// We need to merge the Provider to the Dependencies, so everything is loaded.
			$providers = array_merge( $this->get_dependencies(), (array) $this->get_provider_class() );
			$providers = array_unique( $providers );
			$providers = array_filter( $providers );

			foreach ( $providers as $provider_class ) {
				$this->faker->addProvider( new $provider_class( $this->faker ) );
			}
		}

		return $this->faker;
	}

	/**
	 * Set the Faker locale for generated content.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $locale Locale code (e.g. 'fr_FR'). Anything that is not an available locale
	 *                      (null, '', an unknown code, a non-string from a raw request) means the default.
	 *
	 * @return self
	 */
	public function set_locale( mixed $locale ): self {
		// Only an allowlisted code may reach Factory::create(), which builds class names from it.
		if ( ! is_string( $locale ) || ! isset( get_available_locales()[ $locale ] ) ) {
			$locale = null;
		}

		// Invalidate any cached faker when the locale changes, so the generator is
		// rebuilt with the new locale on the next get_faker() call. Without this,
		// the first get_faker() pins the locale for the entire request.
		if ( $this->locale !== $locale ) {
			$this->faker = null;
		}

		$this->locale = $locale;

		return $this;
	}

	/**
	 * Get the Faker locale used by this module.
	 *
	 * @since 0.11.0
	 *
	 * @return ?string Locale code, or null when none was set or the value was not an available locale.
	 */
	public function get_locale(): ?string {
		return $this->locale;
	}

	/**
	 * Filters the dependencies classes for this module.
	 *
	 * @since 0.6.0
	 *
	 * @param array $dependencies Which default dependencies classes will be used.
	 *
	 * @return array
	 */
	protected function filter_dependencies( array $dependencies ): array {
		$slug = static::get_slug();

		/**
		 * Allows the modification of the default provider class used.
		 *
		 * @since 0.6.0
		 *
		 * @param array $dependencies Which default dependencies classes will be used.
		 * @param self  $this         Module we are currently getting the provider for.
		 */
		$dependencies = apply_filters( 'fakerpress.module.dependencies', $dependencies, $this );

		/**
		 * Allows the modification of the default reset data set for a specific module.
		 *
		 * @since 0.6.0
		 *
		 * @param array $dependencies Which default dependencies classes will be used.
		 * @param self  $this         Module we are currently getting the provider for.
		 */
		return apply_filters( "fakerpress.module.{$slug}.dependencies", $dependencies, $this );
	}

	/**
	 * @inheritDoc
	 */
	public function get_dependencies(): array {
		return $this->filter_dependencies( $this->dependencies );
	}

	/**
	 * Filters the provider class for this module.
	 *
	 * @since 0.6.0
	 *
	 * @param string $provider Which default provider class used.
	 *
	 * @return string
	 */
	protected function filter_provider_class( string $provider ): string {
		$slug = static::get_slug();

		/**
		 * Allows the modification of the default provider class used.
		 *
		 * @since 0.6.0
		 *
		 * @param string $provider Which default provider class used.
		 * @param self   $this     Module we are currently getting the provider for.
		 */
		$provider = apply_filters( 'fakerpress.module.provider_class', $provider, $this );

		/**
		 * Allows the modification of the default reset data set for a specific module.
		 *
		 * @since 0.6.0
		 *
		 * @param string $provider Which default provider class used.
		 * @param self   $this     Module we are currently getting the provider for.
		 */
		return apply_filters( "fakerpress.module.{$slug}.provider_class", $provider, $this );
	}

	/**
	 * @inheritDoc
	 */
	public function get_provider_class(): string {
		return $this->filter_provider_class( $this->provider_class );
	}

	/**
	 * Deletes a given item created by this module.
	 *
	 * @since 0.6.0
	 *
	 * @param int|string|object|array $item What to delete: an ID, an object, or a list of them as returned by `fetch()`.
	 *
	 * @return mixed The result of deleting it, or the results keyed by ID for a list.
	 */
	abstract public static function delete( $item );

	/**
	 * Fetches all the items created by this module.
	 *
	 * @since 0.6.0
	 *
	 * @param array $args Overwrite the default arguments used to fetch the items.
	 *
	 * @return array IDs of the items this module created.
	 */
	abstract public static function fetch( array $args = [] ): array;

	/**
	 * Counts the items this module created.
	 *
	 * Modules with a query that can count override this, so large sites do not load every ID. A module
	 * that overrides `fetch()` overrides this too, so the two list the same items.
	 *
	 * @since 0.12.1
	 *
	 * @return int
	 */
	public static function count(): int {
		return count( static::fetch() );
	}

	/**
	 * Sets the data for one generator method, or for each string key of an array of methods.
	 *
	 * Any arguments after `$key` are stored and passed to the generator method on `generate()`.
	 *
	 * @since 0.6.4
	 *
	 * @param array|string $key Name of a generator method or a list of names; anything else is ignored.
	 *
	 * @return Interface_Module
	 */
	final public function set( $key ): Interface_Module {
		if ( ! is_string( $key ) && ! is_array( $key ) ) {
			return $this;
		}

		// Allow a bunch of params.
		$arguments = func_get_args();

		/**
		 * This allows the following behavior, both will have the same arguments.
		 *
		 * $module->set( [ 'post_title', 'post_content' ], false, true );
		 */
		if ( is_array( $key ) ) {
			// Remove any non string keys.
			$keys = array_filter( $key, 'is_string' );

			foreach ( $keys as $key ) {
				// Set the key.
				$arguments[0] = $key;

				// Re-call Set with the string key instead of array.
				$this->set( ...$arguments );
			}

			return $this;
		}

		// Remove $key.
		array_shift( $arguments );

		$this->data[ $key ] = (object) [
			'key'       => $key,
			'generator' => $key,
			'arguments' => (array) $arguments,
		];

		return $this;
	}

	/**
	 * Modules extending this Abstract should use this module to make sure their data is properly saved as the actual
	 * save method is final.
	 *
	 * @since 0.6.4
	 *
	 * @param mixed           $response Response so far, `false` when called from `save()`.
	 * @param array           $data     Generated values keyed by generator method name.
	 * @param Abstract_Module $module   Module being saved.
	 *
	 * @return mixed
	 */
	abstract protected function filter_save_response( $response, array $data, Abstract_Module $module );

	/**
	 * Saves the generated data through `filter_save_response()`, firing the before and after save hooks.
	 *
	 * Defines `WP_IMPORTING` (unless filtered off) so WordPress skips the `_encloseme` and `_pingme` meta.
	 *
	 * @since 0.6.0
	 *
	 * @param bool $reset Whether to reset the module data after saving.
	 *
	 * @return mixed The filtered save response, usually the new item ID, a WP_Error or false.
	 */
	final public function save( bool $reset = true ) {
		$slug = static::get_slug();

		/**
		 * Allows the hooking into before the saving of a module.
		 *
		 * @since 0.6.0
		 *
		 * @param bool $reset Will reset the data in this module after save.
		 * @param self $this  Module we are currently saving.
		 */
		do_action( 'fakerpress.module.before_save', $reset, $this );

		/**
		 * Allows the hooking into before the saving of a module specifically.
		 *
		 * @since 0.6.0
		 *
		 * @param bool $reset Will reset the data in this module after save.
		 * @param self $this  Module we are currently saving.
		 */
		do_action( "fakerpress.module.{$slug}.before_save", $reset, $this );

		$data = [];
		foreach ( $this->data as $key => $item ) {
			if ( is_object( $item ) ) {
				$data[ $item->key ] = $item->value;
			} else {
				$data[ $key ] = $item;
			}
		}

		/**
		 * Allows us to prevent `_encloseme` and `_pingme` meta when generating Posts
		 *
		 * @since 0.4.9
		 *
		 * @param bool $prevent_enclose_ping_meta
		 */
		$prevent_enclose_ping_meta = is_truthy( apply_filters( 'fakerpress.module.generate.prevent_enclose_ping_meta', true ) );

		// This will prevent us having `_encloseme` and `_pingme`.
		if ( $prevent_enclose_ping_meta && ! defined( 'WP_IMPORTING' ) ) {
			define( 'WP_IMPORTING', true );
		}

		$response = $this->filter_save_response( false, $data, $this );

		// The run ID goes on the item this module inserted, before the filters below: whatever they return, and if
		// one deletes the item, its meta goes with it.
		$this->store_run_id( $response );

		/**
		 * Allows the modification of the response for modules.
		 *
		 * @since 0.6.0
		 *
		 * @param mixed $response The actual response when saving.
		 * @param array $data     Data generated by this module.
		 * @param bool  $reset    Will reset the data in this module after save.
		 * @param self  $this     Module we are currently saving.
		 */
		$response = apply_filters( 'fakerpress.module.save', $response, $data, $reset, $this );

		/**
		 * Allows the modification of the response for a specific module.
		 *
		 * @since 0.6.0
		 *
		 * @param mixed $response The actual response when saving.
		 * @param array $data     Data generated by this module.
		 * @param bool  $reset    Will reset the data in this module after save.
		 * @param self  $this     Module we are currently saving.
		 */
		$response = apply_filters( "fakerpress.module.{$slug}.save", $response, $data, $reset, $this );

		if ( $reset ) {
			$this->reset();
		}

		/**
		 * Allows the hooking into before the saving of a module.
		 *
		 * @since 0.6.0
		 *
		 * @param mixed $response The actual response when saving.
		 * @param bool  $reset    Will reset the data in this module after save.
		 * @param self  $this     Module we are currently saving.
		 */
		do_action( 'fakerpress.module.after_save', $response, $reset, $this );

		/**
		 * Allows the hooking into before the saving of a module specifically.
		 *
		 * @since 0.6.0
		 *
		 * @param mixed $response The actual response when saving.
		 * @param bool  $reset    Will reset the data in this module after save.
		 * @param self  $this     Module we are currently saving.
		 */
		do_action( "fakerpress.module.{$slug}.after_save", $response, $reset, $this );

		return $response;
	}
	/**
	 * Stores the run ID on the item that was just saved.
	 *
	 * Runs on the ID `filter_save_response()` returned, before the save filters, so the item this module inserted is
	 * the one stamped: a filter that returns another item cannot pull it into the run. An item that already
	 * belongs to a run keeps it. Items without meta, and modules that return no ID, are left alone.
	 *
	 * @since 0.12.1
	 *
	 * @param mixed $item_id The response `filter_save_response()` returned.
	 *
	 * @return void
	 */
	protected function store_run_id( mixed $item_id ): void {
		$meta_type = $this->get_meta_type();

		if ( $this->run_id === '' || $meta_type === '' || ! is_numeric( $item_id ) || (int) $item_id < 1 ) {
			return;
		}

		// Unique: an item that already has a run ID keeps the first one.
		add_metadata( $meta_type, (int) $item_id, self::RUN_ID_META_KEY, $this->run_id, true );
	}

	/**
	 * @inheritDoc
	 */
	public function reset(): Interface_Module {
		$slug = static::get_slug();

		/**
		 * Allows the modification of the default reset data set.
		 *
		 * @since 0.6.0
		 *
		 * @param array $data Which data will be applied when reset.
		 * @param self  $this Module we are currently resetting for.
		 */
		$data = apply_filters( 'fakerpress.module.reset_data', [], $this );

		/**
		 * Allows the modification of the default reset data set for a specific module.
		 *
		 * @since 0.6.0
		 *
		 * @param array $data Which data will be applied when reset.
		 * @param self  $this Module we are currently resetting for.
		 */
		$data = apply_filters( "fakerpress.module.{$slug}.reset_data", $data, $this );

		$this->data = $data;

		return $this;
	}

	/**
	 * Generates a value for every piece of data that was set, calling the matching Faker generator.
	 *
	 * @since 0.6.0
	 * @since 0.6.2 Added the $force parameter.
	 *
	 * @param bool $force Whether to regenerate values that already exist.
	 *
	 * @return Interface_Module
	 */
	public function generate( bool $force = false ): Interface_Module {
		foreach ( $this->data as $name => $item ) {
			if ( ! $force && $this->has_value( $name ) ) {
				continue;
			}

			$this->data[ $name ]->value = $this->apply( $item );
		}

		return $this;
	}

	/**
	 * Applies a set of arguments to the generator method of the provider.
	 *
	 * @since 0.6.0
	 *
	 * @param object $item Data object with `generator` and `arguments` properties, as stored by `set()`.
	 *
	 * @return false|mixed The generated value, or the first argument when there is no generator.
	 */
	protected function apply( $item ) {
		// Where there is no generator just return the first argument.
		if ( ! isset( $item->generator ) ) {
			return reset( $item->arguments );
		}

		return call_user_func_array( [ $this->get_faker(), $item->generator ], ( isset( $item->arguments ) ? (array) $item->arguments : [] ) );
	}

	/**
	 * @inheritDoc
	 */
	public function get_values(): array {
		$values = [];

		foreach ( $this->data as $name => $item ) {
			$values[ $name ] = $this->data[ $name ]->value;
		}

		return $values;
	}

	/**
	 * Gets the errors of the items that failed to save during the last `parse_request()`.
	 *
	 * @since 0.11.0
	 *
	 * @return \WP_Error[] One error per failed item.
	 */
	public function get_errors(): array {
		return $this->errors;
	}

	/**
	 * Gets the data object stored for a given key.
	 *
	 * @param string $key Name of the generator method the data was set for.
	 *
	 * @return object|null The stored data object, or null when not set.
	 */
	public function get( string $key ): ?object {
		return $this->data[ $key ] ?? null;
	}

	/**
	 * Gets the generated value for a given key.
	 *
	 * @param string $key Name of the generator method the data was set for.
	 *
	 * @return mixed The generated value, or null when there is none.
	 */
	public function get_value( string $key ) {
		$data = $this->get( $key );
		return $data->value ?? null;
	}

	/**
	 * Determines if a value was generated for a given key.
	 *
	 * @param string $key Name of the generator method the data was set for.
	 *
	 * @return bool
	 */
	public function has_value( string $key ): bool {
		$data = $this->get( $key );
		return isset( $data->value );
	}
}
