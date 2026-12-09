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
use FakerPress\Admin\View\Error_View;
use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Admin\View\Post_View;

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
	 * Point the request at a FakerPress view that does not exist, as an administrator.
	 *
	 * @return void
	 */
	private function visit_unknown_view(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$_GET     = [
			'page' => 'fakerpress',
			'view' => 'not-a-view',
		];
		$_REQUEST = $_GET;
	}

	/**
	 * An unknown view renders the 404 page with a 404 status and the requested slug.
	 *
	 * @test
	 */
	public function it_should_render_the_not_found_page_for_an_unknown_view(): void {
		$this->visit_unknown_view();

		$error = make( View_Factory::class )->get_current_view();
		$this->assertInstanceOf( Error_View::class, $error );
		$this->assertFalse( make( View_Factory::class )->get( 'posts' )->is_current_view() );

		$status = null;
		add_filter(
			'status_header',
			static function ( $header, $code ) use ( &$status ) {
				$status = $code;

				return $header;
			},
			10,
			2
		);
		$error->send_not_found_status();
		$this->assertSame( 404, $status );

		ob_start();
		$html = make( View_Factory::class )->get( 'settings' )->render_view();
		ob_end_clean();
		$this->assertStringContainsString( 'data-page="error"', $html );

		$data = ( new \ReflectionMethod( $error, 'get_page_data' ) );
		$data->setAccessible( true );

		$this->assertSame( [ 'requested' => 'not-a-view' ], $data->invoke( $error ) );
	}

	/**
	 * A known view still wins over the 404 page.
	 *
	 * @test
	 */
	public function it_should_not_send_a_not_found_status_for_a_known_view(): void {
		$_GET     = [
			'page' => 'fakerpress',
			'view' => 'posts',
		];
		$_REQUEST = $_GET;

		$this->assertFalse( make( View_Factory::class )->get( 'error' )->is_current_view() );
		$this->assertInstanceOf( Post_View::class, make( View_Factory::class )->get_current_view() );
	}

	/**
	 * With no view at all (the 404 view filtered out), the admin title, submenu and top view don't fatal.
	 *
	 * @test
	 */
	public function it_should_not_fatal_when_the_current_view_is_null(): void {
		$this->visit_unknown_view();
		add_filter(
			'fakerpress.admin.views',
			static function ( $views ) {
				return array_values(
					array_filter(
						$views,
						static function ( $view ) {
							return ! $view instanceof Error_View;
						}
					)
				);
			}
		);

		$this->assertNull( make( View_Factory::class )->get_current_view() );

		$this->assertSame( 'submenu.php', make( Menu::class )->filter_submenu_file( 'submenu.php' ) );
		$this->assertSame( 'Title', make( Admin::class )->_filter_set_admin_page_title( 'Title', 'Title' ) );

		ob_start();
		$html = make( View_Factory::class )->get( 'settings' )->render_view();
		ob_end_clean();

		$this->assertIsString( $html );
	}
}
