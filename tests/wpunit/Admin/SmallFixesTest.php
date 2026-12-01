<?php
/**
 * Tests for small admin fixes.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin;
use FakerPress\Admin\Menu;
use FakerPress\Admin\View\Factory as View_Factory;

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

	/**
	 * Post a legacy generate form to a view.
	 *
	 * @param string $view    View slug.
	 * @param array  $request Fields posted under the `fakerpress` key.
	 *
	 * @return mixed What the view's parse_request() returned.
	 */
	private function post_to_view( string $view, array $request ) {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$view_object = make( View_Factory::class )->get( $view );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET                      = [
			'page' => 'fakerpress',
			'view' => $view,
		];
		$_POST                     = [
			'_wpnonce'   => wp_create_nonce( $view_object::get_request_nonce_action() ),
			'fakerpress' => $request,
		];
		$_REQUEST                  = array_merge( $_GET, $_POST );

		return $view_object->parse_request();
	}

	/**
	 * The legacy post form generates the posted quantity instead of a TypeError on a null one.
	 *
	 * @test
	 */
	public function it_should_generate_the_posted_quantity_from_the_post_view(): void {
		$before = (int) wp_count_posts()->publish;

		$message = $this->post_to_view(
			'posts',
			[
				'qty'        => [
					'min' => 2,
					'max' => 2,
				],
				'post_types' => 'post',
			]
		);

		$this->assertSame( 'success', $message->type );
		wp_cache_flush();
		$this->assertSame( $before + 2, (int) wp_count_posts()->publish );
	}

	/**
	 * A module error shows as an error notice, not as a list of bogus links.
	 *
	 * @test
	 */
	public function it_should_show_a_module_error_from_a_legacy_view(): void {
		$message = $this->post_to_view( 'posts', [ 'post_types' => 'post' ] );

		$this->assertSame( 'error', $message->type );
	}

	/**
	 * A FakerPress page with an unknown view falls back instead of fataling on a null view.
	 *
	 * @test
	 */
	public function it_should_not_fatal_when_the_current_view_is_null(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$_GET     = [
			'page' => 'fakerpress',
			'view' => 'not-a-view',
		];
		$_REQUEST = $_GET;

		$this->assertNull( make( View_Factory::class )->get_current_view() );

		$this->assertSame( 'submenu.php', make( Menu::class )->filter_submenu_file( 'submenu.php' ) );
		$this->assertSame( 'Title', make( Admin::class )->_filter_set_admin_page_title( 'Title', 'Title' ) );

		ob_start();
		$html = make( View_Factory::class )->get( 'settings' )->render_view();
		ob_end_clean();

		$this->assertIsString( $html );
	}
}
