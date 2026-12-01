<?php
/**
 * Tests for small admin fixes.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\Menu;

use function FakerPress\make;

/**
 * Class SmallFixesTest
 *
 * @since 0.11.0
 */
class SmallFixesTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Request globals and menu items saved before each test.
	 *
	 * @var array
	 */
	private $saved = [];

	/**
	 * @inheritDoc
	 */
	public function setUp(): void {
		parent::setUp();

		$this->saved = [
			'get'     => $_GET,
			'post'    => $_POST,
			'request' => $_REQUEST,
			'server'  => $_SERVER,
			'menu'    => make( Menu::class )->get_all(),
		];
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_GET     = $this->saved['get'];
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];
		$_SERVER  = $this->saved['server'];

		$items = new \ReflectionProperty( Menu::class, 'items' );
		$items->setAccessible( true );
		$items->setValue( null, $this->saved['menu'] );

		parent::tearDown();
	}

	/**
	 * A menu item added without a callback renders instead of calling a missing method.
	 *
	 * @test
	 */
	public function it_should_render_a_menu_item_added_without_a_callback(): void {
		Menu::add( 'fp-test-260', 'Test', 'Test' );

		$callback = make( Menu::class )->get( 'fp-test-260' )->callback;

		// No template exists for this slug, so the render returns false rather than fatal.
		$this->assertFalse( $callback() );
	}
}
