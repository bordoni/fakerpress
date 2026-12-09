<?php
/**
 * Tests for the admin view request dispatch and the request reader.
 *
 * @since 0.10.3
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Hooks;
use function FakerPress\get_request_var;
use function FakerPress\make;

/**
 * Class ViewRequestTest
 *
 * @since 0.10.3
 */
class ViewRequestTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Request globals saved before each test.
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
		];

		// A site that lets authors generate: by default the FakerPress pages are for administrators.
		update_option( 'fakerpress_generate_capability', 'publish_posts' );
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_GET     = $this->saved['get'];
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		parent::tearDown();
	}

	/**
	 * Point the request at a FakerPress view.
	 *
	 * @param string $view View slug.
	 *
	 * @return void
	 */
	private function visit( string $view ): void {
		$_GET     = [
			'page' => 'fakerpress',
			'view' => $view,
		];
		$_REQUEST = $_GET;
	}

	/**
	 * Count the view request actions fired by one `admin_init` dispatch.
	 *
	 * @return int
	 */
	private function dispatch(): int {
		$before = did_action( 'fakerpress.admin.view.request' );
		make( Hooks::class )->parse_view_request();

		return did_action( 'fakerpress.admin.view.request' ) - $before;
	}

	/**
	 * The view request is dispatched for users who can see the view.
	 *
	 * @test
	 */
	public function it_should_dispatch_the_view_request_for_users_with_the_view_capability(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'author' ] ) );
		$this->visit( 'posts' );

		$this->assertNotNull( make( View_Factory::class )->get_current_view() );
		$this->assertSame( 1, $this->dispatch() );
	}

	/**
	 * Nothing is dispatched for users below the view's capability.
	 *
	 * @test
	 */
	public function it_should_not_dispatch_the_view_request_without_the_view_capability(): void {
		foreach ( [ 'subscriber', 'contributor' ] as $role ) {
			wp_set_current_user( static::factory()->user->create( [ 'role' => $role ] ) );

			foreach ( [ 'posts', 'users', 'terms', 'comments', 'attachments' ] as $view ) {
				$this->visit( $view );
				$this->assertSame( 0, $this->dispatch(), "{$role} on {$view}" );
			}
		}

		// Settings needs `manage_options`, which an editor lacks.
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->visit( 'settings' );
		$this->assertSame( 0, $this->dispatch() );

		wp_set_current_user( 0 );
		$this->visit( 'posts' );
		$this->assertSame( 0, $this->dispatch() );
	}

	/**
	 * Request values come back without the slashes WordPress adds to the superglobals.
	 *
	 * @test
	 */
	public function it_should_unslash_request_values(): void {
		$_GET     = [];
		$_POST    = [
			'title'  => wp_slash( "O'Brien \"quoted\" C:\\path" ),
			'nested' => wp_slash( [ 'name' => "D'Arcy" ] ),
		];
		$_REQUEST = $_POST;

		$this->assertSame( "O'Brien \"quoted\" C:\\path", get_request_var( 'title' ) );
		$this->assertSame( "D'Arcy", get_request_var( [ 'nested', 'name' ] ) );
		$this->assertSame( [ 'name' => "D'Arcy" ], get_request_var( 'nested' ) );
	}

	/**
	 * A missing value returns the default untouched.
	 *
	 * @test
	 */
	public function it_should_return_the_default_untouched_when_missing(): void {
		$_GET     = [];
		$_POST    = [];
		$_REQUEST = [];

		$this->assertNull( get_request_var( 'missing' ) );
		$this->assertSame( 'C:\\default', get_request_var( 'missing', 'C:\\default' ) );
	}
}
