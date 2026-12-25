<?php
/**
 * Tests for saving the Pixabay API key from the Settings page.
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\View\Settings_View;
use FakerPress\Plugin;
use FakerPress\Provider\Image\Pixabay_Client;
use function FakerPress\make;

/**
 * Covers capability checks, nonce handling, and keeping the key out of page data.
 *
 * @since TBD
 */
class SettingsPixabayTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Request globals saved before each test.
	 *
	 * @var array
	 */
	private $saved = [];

	/**
	 * @inheritDoc
	 */
	public function set_up(): void {
		parent::set_up();

		$this->saved = [
			'post'    => $_POST,
			'request' => $_REQUEST,
			'method'  => $_SERVER['REQUEST_METHOD'] ?? null,
		];

		Plugin::update( Pixabay_Client::OPTION_KEY, '' );
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * @inheritDoc
	 */
	public function tear_down(): void {
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		if ( null === $this->saved['method'] ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->saved['method'];
		}

		parent::tear_down();
	}

	/**
	 * An administrator can save a sanitized API key.
	 *
	 * @test
	 */
	public function it_should_save_the_pixabay_api_key(): void {
		$this->post_key( ' test-key ' );

		make( Settings_View::class )->parse_request();

		$this->assertSame( 'test-key', Plugin::get( Pixabay_Client::OPTION_KEY, '' ) );
	}

	/**
	 * An empty value never overwrites a saved key.
	 *
	 * @test
	 */
	public function it_should_reject_an_empty_api_key(): void {
		Plugin::update( Pixabay_Client::OPTION_KEY, 'existing-key' );
		$this->post_key( '   ' );

		make( Settings_View::class )->parse_request();

		$this->assertSame( 'existing-key', Plugin::get( Pixabay_Client::OPTION_KEY, '' ) );
	}

	/**
	 * A value that sanitizes to an empty string does not replace the saved key.
	 *
	 * @test
	 */
	public function it_should_reject_a_key_that_sanitizes_to_empty(): void {
		Plugin::update( Pixabay_Client::OPTION_KEY, 'existing-key' );
		$this->post_key( '<b></b>' );

		make( Settings_View::class )->parse_request();

		$this->assertSame( 'existing-key', Plugin::get( Pixabay_Client::OPTION_KEY, '' ) );
	}

	/**
	 * Overlong keys are rejected before they reach the options table.
	 *
	 * @test
	 */
	public function it_should_reject_an_overlong_api_key(): void {
		Plugin::update( Pixabay_Client::OPTION_KEY, 'existing-key' );
		$this->post_key( str_repeat( 'a', 201 ) );

		make( Settings_View::class )->parse_request();

		$this->assertSame( 'existing-key', Plugin::get( Pixabay_Client::OPTION_KEY, '' ) );
	}

	/**
	 * Users without manage_options cannot change the key.
	 *
	 * @test
	 */
	public function it_should_require_manage_options(): void {
		Plugin::update( Pixabay_Client::OPTION_KEY, 'existing-key' );
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->post_key( 'replacement-key' );

		make( Settings_View::class )->parse_request();

		$this->assertSame( 'existing-key', Plugin::get( Pixabay_Client::OPTION_KEY, '' ) );
	}

	/**
	 * Page data exposes only whether a key exists, never the value.
	 *
	 * @test
	 */
	public function it_should_not_expose_the_saved_key(): void {
		Plugin::update( Pixabay_Client::OPTION_KEY, 'private-key' );

		$method = new \ReflectionMethod( make( Settings_View::class ), 'get_page_data' );
		$method->setAccessible( true );
		$data = $method->invoke( make( Settings_View::class ) );

		$this->assertTrue( $data['has_pixabay_key'] );
		$this->assertArrayNotHasKey( 'pixabay_api_key', $data );
	}

	/**
	 * Fills the POST globals used by the Settings page.
	 *
	 * @param string $key API key value.
	 *
	 * @return void
	 */
	private function post_key( string $key ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [
			'_wpnonce'   => wp_create_nonce( Settings_View::get_request_nonce_action() ),
			'fakerpress' => [
				'pixabay_api_key' => $key,
				'actions'         => [ 'save_pixabay_key' => '1' ],
			],
		];
		$_REQUEST                  = $_POST;
	}
}
