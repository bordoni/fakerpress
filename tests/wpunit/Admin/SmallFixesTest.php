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
	 * Post a legacy generate form to a view.
	 *
	 * @param string $view    View slug.
	 * @param array  $request Fields posted under the `fakerpress` key.
	 * @param string $role    Role of the user posting the form.
	 *
	 * @return mixed What the view's parse_request() returned.
	 */
	private function post_to_view( string $view, array $request, string $role = 'administrator' ) {
		wp_set_current_user( static::factory()->user->create( [ 'role' => $role ] ) );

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
	 * The legacy generate views and the request fields each one needs.
	 *
	 * @return array<string, array{0: string, 1: array}>
	 */
	public function view_provider(): array {
		return [
			'posts'    => [ 'posts', [ 'post_types' => 'post' ] ],
			'users'    => [ 'users', [] ],
			'terms'    => [ 'terms', [ 'taxonomies' => 'category' ] ],
			'comments' => [ 'comments', [ 'post_types' => 'post' ] ],
		];
	}

	/**
	 * Each legacy form generates the posted quantity instead of a TypeError on a null one.
	 *
	 * @test
	 * @dataProvider view_provider
	 *
	 * @param string $view    View slug.
	 * @param array  $request Fields the view needs.
	 */
	public function it_should_generate_the_posted_quantity_from_a_legacy_view( string $view, array $request ): void {
		static::factory()->post->create();

		$request['qty'] = [
			'min' => 2,
			'max' => 2,
		];

		$message = $this->post_to_view( $view, $request );

		$this->assertSame( 'success', $message->type );
		$this->assertStringContainsString( 'Faked 2 new', $message->html );
	}

	/**
	 * A module error shows as an error notice, not as a list of bogus links.
	 *
	 * @test
	 * @dataProvider view_provider
	 *
	 * @param string $view    View slug.
	 * @param array  $request Fields the view needs, posted without a quantity.
	 */
	public function it_should_show_a_module_error_from_a_legacy_view( string $view, array $request ): void {
		$message = $this->post_to_view( $view, $request );

		$this->assertSame( 'error', $message->type );
	}

	/**
	 * The legacy attachments form downloads the posted quantity.
	 *
	 * @test
	 */
	public function it_should_generate_the_posted_quantity_from_the_attachment_view(): void {
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				++$requests;

				return new \WP_Error( 'fakerpress-test', 'No network in tests.' );
			}
		);

		$this->post_to_view(
			'attachments',
			[
				'qty' => [
					'min' => 3,
					'max' => 3,
				],
			]
		);

		$this->assertSame( 3, $requests );
	}

	/**
	 * The legacy form needs the same capability as the REST endpoint: an editor can't create users.
	 *
	 * @test
	 */
	public function it_should_not_generate_users_without_the_rest_endpoint_capability(): void {
		$before = count_users()['total_users'];

		$result = $this->post_to_view(
			'users',
			[
				'qty' => [
					'min' => 2,
					'max' => 2,
				],
			],
			'editor'
		);

		$this->assertNull( $result );
		// Only the editor posting the form was added.
		$this->assertSame( $before + 1, count_users()['total_users'] );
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
	 * An unknown view renders the 404 page, with a 404 status and links to the pages that exist.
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

		// Menu items register on admin_menu, which the suite does not run.
		make( View_Factory::class )->get( 'posts' )->register_menu();
		Menu::add( 'fp-test-260-label', 'Test', 'Posts & "Pages"', 'manage_options', 10, null, 'fakerpress' );

		$data = ( new \ReflectionMethod( $error, 'get_page_data' ) );
		$data->setAccessible( true );
		$data = $data->invoke( $error );

		$this->assertSame( 'not-a-view', $data['requested'] );
		$this->assertContains( 'posts', wp_list_pluck( $data['pages'], 'slug' ) );
		// Labels reach React unescaped, since React escapes text itself.
		$this->assertContains( 'Posts & "Pages"', wp_list_pluck( $data['pages'], 'label' ) );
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
