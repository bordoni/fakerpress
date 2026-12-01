<?php
/**
 * Tests for the FakerPress Registry.
 *
 * @since TBD
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Registry;

use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Admin\View\Settings_View;
use FakerPress\Contracts\Container;
use FakerPress\Module\Attachment;
use FakerPress\Module\Factory as Module_Factory;
use FakerPress\Module\Post;
use FakerPress\Registry;
use FakerPress\REST\Controller;
use FakerPress\REST\Endpoints\Documentation;
use FakerPress\Tests\Fixtures\Test_Endpoint;
use FakerPress\Tests\Fixtures\Test_Module;
use FakerPress\Tests\Fixtures\Test_View;

use function FakerPress\make;

/**
 * Class RegistryTest
 *
 * @since TBD
 */
class RegistryTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Reset the boot counters of the fixtures.
	 *
	 * @inheritDoc
	 */
	public function set_up(): void {
		parent::set_up();

		Test_Module::$hook_calls          = 0;
		Test_View::$setup_template_calls  = 0;
		Test_View::$hook_calls            = 0;
	}

	/**
	 * A fresh registry has no entries; defaults are seeded explicitly.
	 *
	 * @test
	 */
	public function it_should_start_empty(): void {
		$registry = new Registry();

		$this->assertSame( [], $registry->get_modules() );
		$this->assertSame( [], $registry->get_pages() );
		$this->assertSame( [], $registry->get_endpoints() );
		$this->assertSame( [], $registry->get_erase_targets() );
	}

	/**
	 * A module class is registered once, even when the same class is passed twice.
	 *
	 * @test
	 */
	public function it_should_register_a_module(): void {
		$registry = new Registry();

		$this->assertTrue( $registry->register_module( Test_Module::class ) );
		$this->assertTrue( $registry->register_module( Test_Module::class ) );
		$this->assertSame( [ Test_Module::class ], $registry->get_modules() );
	}

	/**
	 * Classes that are not modules are not stored.
	 *
	 * @test
	 */
	public function it_should_reject_classes_that_are_not_modules(): void {
		$registry = new Registry();

		$this->assertFalse( $registry->register_module( Test_View::class ) );
		$this->assertFalse( $registry->register_module( 'FakerPress\Tests\Fixtures\Missing_Module' ) );
		$this->assertSame( [], $registry->get_modules() );
	}

	/**
	 * A view class is registered once.
	 *
	 * @test
	 */
	public function it_should_register_a_page(): void {
		$registry = new Registry();

		$this->assertTrue( $registry->register_page( Test_View::class ) );
		$this->assertTrue( $registry->register_page( Test_View::class ) );
		$this->assertSame( [ Test_View::class ], $registry->get_pages() );
	}

	/**
	 * Classes that are not views are not stored.
	 *
	 * @test
	 */
	public function it_should_reject_classes_that_are_not_pages(): void {
		$registry = new Registry();

		$this->assertFalse( $registry->register_page( Test_Module::class ) );
		$this->assertSame( [], $registry->get_pages() );
	}

	/**
	 * An endpoint class is registered once.
	 *
	 * @test
	 */
	public function it_should_register_an_endpoint(): void {
		$registry = new Registry();

		$this->assertTrue( $registry->register_endpoint( Test_Endpoint::class ) );
		$this->assertTrue( $registry->register_endpoint( Test_Endpoint::class ) );
		$this->assertSame( [ Test_Endpoint::class ], $registry->get_endpoints() );
	}

	/**
	 * Classes that are not endpoints are not stored.
	 *
	 * @test
	 */
	public function it_should_reject_classes_that_are_not_endpoints(): void {
		$registry = new Registry();

		$this->assertFalse( $registry->register_endpoint( Test_Module::class ) );
		$this->assertSame( [], $registry->get_endpoints() );
	}

	/**
	 * Erase targets are module slugs and empty ones are ignored.
	 *
	 * @test
	 */
	public function it_should_register_an_erase_target(): void {
		$registry = new Registry();

		$this->assertTrue( $registry->register_erase_target( Test_Module::get_slug() ) );
		$this->assertTrue( $registry->register_erase_target( Test_Module::get_slug() ) );
		$this->assertFalse( $registry->register_erase_target( '   ' ) );
		$this->assertSame( [ Test_Module::get_slug() ], $registry->get_erase_targets() );
	}

	/**
	 * The built-in entries are what FakerPress used to hardcode.
	 *
	 * @test
	 */
	public function it_should_register_the_built_in_defaults(): void {
		$registry = new Registry();
		$registry->register_defaults();

		$this->assertCount( 6, $registry->get_modules() );
		$this->assertCount( 8, $registry->get_pages() );
		$this->assertCount( 6, $registry->get_endpoints() );
		$this->assertCount( 4, $registry->get_erase_targets() );

		$this->assertContains( Post::class, $registry->get_modules() );
		$this->assertContains( Settings_View::class, $registry->get_pages() );
		$this->assertContains( Documentation::class, $registry->get_endpoints() );
		$this->assertContains( Post::get_slug(), $registry->get_erase_targets() );
		$this->assertNotContains(
			Attachment::get_slug(),
			$registry->get_erase_targets(),
			'Attachments were never erased by the Settings page, so they stay out of the defaults.'
		);
	}

	/**
	 * The plugin boots one Registry singleton and fires the register action with it.
	 *
	 * @test
	 */
	public function it_should_be_seeded_and_shared_when_the_plugin_boots(): void {
		$this->assertGreaterThanOrEqual(
			1,
			did_action( 'fakerpress.register' ),
			'The plugin should fire fakerpress.register during boot.'
		);

		$registry = make( Registry::class );

		$this->assertSame( $registry, make( Registry::class ), 'The Registry should be a container singleton.' );
		$this->assertCount( 6, $registry->get_modules(), 'Defaults should be in place before add-ons register.' );
	}

	/**
	 * An add-on can register a module, a page and an endpoint through the Registry,
	 * and each consumer picks it up and boots it once.
	 *
	 * @test
	 */
	public function it_should_let_an_add_on_register_a_module_a_page_and_an_endpoint(): void {
		$registry = new Registry();

		$this->assertTrue( $registry->register_module( Test_Module::class ) );
		$this->assertTrue( $registry->register_page( Test_View::class ) );
		$this->assertTrue( $registry->register_endpoint( Test_Endpoint::class ) );
		$this->assertTrue( $registry->register_erase_target( Test_Module::get_slug() ) );

		$container = Container::init();

		$modules = ( new Module_Factory( $container, $registry ) )->get_all();
		$this->assertCount( 1, $modules );
		$this->assertInstanceOf( Test_Module::class, $modules[0] );

		$views = ( new View_Factory( $container, $registry ) )->get_all();
		$this->assertCount( 1, $views );
		$this->assertInstanceOf( Test_View::class, $views[0] );

		$endpoints = ( new Controller( $container, $registry ) )->get_endpoints();
		$this->assertCount( 1, $endpoints );
		$this->assertInstanceOf( Test_Endpoint::class, $endpoints[0] );

		$this->assertSame( 1, Test_Module::$hook_calls, 'The add-on module should be booted once.' );
		$this->assertSame( 1, Test_View::$setup_template_calls, 'The add-on page should be set up once.' );
		$this->assertSame( 1, Test_View::$hook_calls, 'The add-on page should be hooked once.' );
		$this->assertSame( [ Test_Module::get_slug() ], $registry->get_erase_targets() );
	}
}
