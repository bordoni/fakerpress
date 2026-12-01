<?php
/**
 * Tests for the module factory and its legacy filter.
 *
 * @since TBD
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Contracts\Container;
use FakerPress\Module\Factory;
use FakerPress\Module\Post;
use FakerPress\Registry;
use FakerPress\Tests\Fixtures\Test_Filter_Module;
use FakerPress\Tests\Fixtures\Test_Module;
use FakerPress\Tests\Fixtures\Test_Reentrant_Module;

use function FakerPress\make;

/**
 * Class FactoryTest
 *
 * @since TBD
 */
class FactoryTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Reset the fixture boot counter.
	 *
	 * @inheritDoc
	 */
	public function set_up(): void {
		parent::set_up();

		Test_Filter_Module::$hook_calls = 0;
		Test_Reentrant_Module::$hook_calls = 0;
		Test_Reentrant_Module::$factory    = null;
	}

	/**
	 * The factory the plugin boots still has the six built-in modules.
	 *
	 * @test
	 */
	public function it_should_boot_the_built_in_modules(): void {
		$modules = make( Factory::class )->get_all();

		$this->assertCount( 6, $modules );
		$this->assertInstanceOf( Post::class, make( Factory::class )->get( 'posts' ) );
	}

	/**
	 * Modules added through the legacy filter are booted, not just listed.
	 *
	 * @test
	 */
	public function it_should_boot_modules_added_by_the_legacy_filter(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$filter  = static function ( array $modules ) {
			$modules[] = new Test_Filter_Module();

			return $modules;
		};

		add_filter( 'fakerpress.modules', $filter );
		$modules = $factory->get_all();
		remove_filter( 'fakerpress.modules', $filter );

		$this->assertCount( 1, $modules );
		$this->assertInstanceOf( Test_Filter_Module::class, $modules[0] );
		$this->assertSame( 1, Test_Filter_Module::$hook_calls, 'A filtered module has to be booted.' );
	}

	/**
	 * The same filtered class is not booted twice and not listed twice.
	 *
	 * @test
	 */
	public function it_should_not_boot_a_filtered_module_twice(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$module  = new Test_Filter_Module();
		$filter  = static function ( array $modules ) use ( $module ) {
			$modules[] = $module;
			$modules[] = $module;

			return $modules;
		};

		add_filter( 'fakerpress.modules', $filter );
		$modules = $factory->get_all();
		remove_filter( 'fakerpress.modules', $filter );

		$this->assertCount( 1, $modules );
		$this->assertSame( 1, Test_Filter_Module::$hook_calls );
	}

	/**
	 * Filter entries that are not modules are skipped instead of breaking the page.
	 *
	 * @test
	 */
	public function it_should_skip_filter_entries_that_are_not_modules(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$filter  = static function ( array $modules ) {
			$modules[] = new \stdClass();
			$modules[] = 'Not_A_Module_Class';

			return $modules;
		};

		add_filter( 'fakerpress.modules', $filter );
		$modules = $factory->get_all();
		remove_filter( 'fakerpress.modules', $filter );

		$this->assertSame( [], $modules );
	}

	/**
	 * A filter that builds a new instance on every call keeps getting the booted one.
	 *
	 * @test
	 */
	public function it_should_keep_returning_the_booted_instance_for_repeated_filter_calls(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$filter  = static function ( array $modules ) {
			$modules[] = new Test_Filter_Module();

			return $modules;
		};

		add_filter( 'fakerpress.modules', $filter );
		$first  = $factory->get_all();
		$second = $factory->get_all();
		remove_filter( 'fakerpress.modules', $filter );

		$this->assertSame( $first[0], $second[0] );
		$this->assertSame( 1, Test_Filter_Module::$hook_calls );
	}

	/**
	 * Modules registered after the first get_all() call are still picked up.
	 *
	 * @test
	 */
	public function it_should_pick_up_modules_registered_after_the_first_call(): void {
		$registry = new Registry();
		$factory  = new Factory( Container::init(), $registry );

		$this->assertSame( [], $factory->get_all() );

		$registry->register_module( Test_Module::class );

		$this->assertInstanceOf( Test_Module::class, $factory->get( Test_Module::get_slug() ) );
	}

	/**
	 * A module hook that reads the factory back does not make it boot forever.
	 *
	 * @test
	 */
	public function it_should_not_loop_when_a_module_hook_reads_the_factory(): void {
		$registry = new Registry();
		$registry->register_module( Test_Reentrant_Module::class );

		$factory = new Factory( Container::init(), $registry );

		Test_Reentrant_Module::$factory = $factory;

		try {
			$modules = $factory->get_all();
		} finally {
			Test_Reentrant_Module::$factory = null;
		}

		$this->assertCount( 1, $modules );
		$this->assertInstanceOf( Test_Reentrant_Module::class, $modules[0] );
		$this->assertSame( 1, Test_Reentrant_Module::$hook_calls );
	}

	/**
	 * A filtered module can still be found by its slug.
	 *
	 * @test
	 */
	public function it_should_get_a_filtered_module_by_slug(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$filter  = static function ( array $modules ) {
			$modules[] = new Test_Filter_Module();

			return $modules;
		};

		add_filter( 'fakerpress.modules', $filter );
		$module = $factory->get( Test_Filter_Module::get_slug() );
		remove_filter( 'fakerpress.modules', $filter );

		$this->assertInstanceOf( Test_Filter_Module::class, $module );
	}
}
