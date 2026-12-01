<?php
/**
 * Tests for the admin view factory and its legacy filter.
 *
 * @since TBD
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\View\Factory;
use FakerPress\Admin\View\Settings_View;
use FakerPress\Contracts\Container;
use FakerPress\Registry;
use FakerPress\Tests\Fixtures\Test_Filter_View;
use FakerPress\Tests\Fixtures\Test_Reentrant_View;
use FakerPress\Tests\Fixtures\Test_View;

use function FakerPress\make;

/**
 * Class ViewFactoryTest
 *
 * @since TBD
 */
class ViewFactoryTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Reset the fixture boot counters.
	 *
	 * @inheritDoc
	 */
	public function set_up(): void {
		parent::set_up();

		Test_Filter_View::$setup_template_calls = 0;
		Test_Filter_View::$hook_calls           = 0;
		Test_Reentrant_View::$hook_calls        = 0;
		Test_Reentrant_View::$factory           = null;
	}

	/**
	 * The factory the plugin boots still has the eight built-in views.
	 *
	 * @test
	 */
	public function it_should_boot_the_built_in_views(): void {
		$views = make( Factory::class )->get_all();

		$this->assertCount( 8, $views );
		$this->assertInstanceOf( Settings_View::class, make( Factory::class )->get( 'settings' ) );
	}

	/**
	 * Views registered on the Registry are built, set up and hooked.
	 *
	 * @test
	 */
	public function it_should_boot_views_from_the_registry(): void {
		$registry = new Registry();
		$registry->register_page( Test_View::class );

		$views = ( new Factory( Container::init(), $registry ) )->get_all();

		$this->assertCount( 1, $views );
		$this->assertInstanceOf( Test_View::class, $views[0] );
		$this->assertSame( 1, Test_View::$setup_template_calls );
		$this->assertSame( 1, Test_View::$hook_calls );
	}

	/**
	 * Views added through the legacy filter are booted, not just listed.
	 *
	 * @test
	 */
	public function it_should_boot_views_added_by_the_legacy_filter(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$filter  = static function ( array $views ) {
			$views[] = new Test_Filter_View();

			return $views;
		};

		add_filter( 'fakerpress.admin.views', $filter );
		$views = $factory->get_all();
		remove_filter( 'fakerpress.admin.views', $filter );

		$this->assertCount( 1, $views );
		$this->assertInstanceOf( Test_Filter_View::class, $views[0] );
		$this->assertSame( 1, Test_Filter_View::$setup_template_calls );
		$this->assertSame( 1, Test_Filter_View::$hook_calls );
	}

	/**
	 * Filter entries that are not views are skipped.
	 *
	 * @test
	 */
	public function it_should_skip_filter_entries_that_are_not_views(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$filter  = static function ( array $views ) {
			$views[] = new \stdClass();

			return $views;
		};

		add_filter( 'fakerpress.admin.views', $filter );
		$views = $factory->get_all();
		remove_filter( 'fakerpress.admin.views', $filter );

		$this->assertSame( [], $views );
	}

	/**
	 * A filter that builds a new instance on every call keeps getting the booted one.
	 *
	 * @test
	 */
	public function it_should_keep_returning_the_booted_instance_for_repeated_filter_calls(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$filter  = static function ( array $views ) {
			$views[] = new Test_Filter_View();

			return $views;
		};

		add_filter( 'fakerpress.admin.views', $filter );
		$first  = $factory->get_all();
		$second = $factory->get_all();
		remove_filter( 'fakerpress.admin.views', $filter );

		$this->assertSame( $first[0], $second[0] );
		$this->assertSame( 1, Test_Filter_View::$setup_template_calls );
		$this->assertSame( 1, Test_Filter_View::$hook_calls );
	}

	/**
	 * Views registered after the first get_all() call are still picked up.
	 *
	 * @test
	 */
	public function it_should_pick_up_views_registered_after_the_first_call(): void {
		$registry = new Registry();
		$factory  = new Factory( Container::init(), $registry );

		$this->assertSame( [], $factory->get_all() );

		$registry->register_page( Test_View::class );

		$this->assertInstanceOf( Test_View::class, $factory->get( Test_View::get_slug() ) );
	}

	/**
	 * A view hook that reads the factory back does not make it boot forever.
	 *
	 * @test
	 */
	public function it_should_not_loop_when_a_view_hook_reads_the_factory(): void {
		$registry = new Registry();
		$registry->register_page( Test_Reentrant_View::class );

		$factory = new Factory( Container::init(), $registry );

		Test_Reentrant_View::$factory = $factory;

		try {
			$views = $factory->get_all();
		} finally {
			Test_Reentrant_View::$factory = null;
		}

		$this->assertCount( 1, $views );
		$this->assertInstanceOf( Test_Reentrant_View::class, $views[0] );
		$this->assertSame( 1, Test_Reentrant_View::$hook_calls );
	}

	/**
	 * A filtered view can still be found by its slug.
	 *
	 * @test
	 */
	public function it_should_get_a_filtered_view_by_slug(): void {
		$factory = new Factory( Container::init(), new Registry() );
		$filter  = static function ( array $views ) {
			$views[] = new Test_Filter_View();

			return $views;
		};

		add_filter( 'fakerpress.admin.views', $filter );
		$view = $factory->get( Test_Filter_View::get_slug() );
		remove_filter( 'fakerpress.admin.views', $filter );

		$this->assertInstanceOf( Test_Filter_View::class, $view );
	}
}
