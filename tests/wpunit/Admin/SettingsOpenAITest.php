<?php
/**
 * Tests for saving the OpenAI API key on the Settings page.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin;
use FakerPress\Admin\View\Settings_View;
use FakerPress\Plugin;
use function FakerPress\make;

/**
 * Class SettingsOpenAITest
 *
 * @since 0.11.0
 */
class SettingsOpenAITest extends \Codeception\TestCase\WPTestCase {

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
			'post'    => $_POST,
			'request' => $_REQUEST,
			'method'  => $_SERVER['REQUEST_METHOD'] ?? null,
		];

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// Queued notices are static; start each test without the earlier ones.
		( new \ReflectionProperty( Admin::class, 'messages' ) )->setValue( null, [] );
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		if ( null === $this->saved['method'] ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->saved['method'];
		}

		parent::tearDown();
	}

	/**
	 * A posted key is stored, and the page only says that a key exists.
	 *
	 * @test
	 */
	public function it_should_save_the_key_without_exposing_it(): void {
		$this->post_save( 'fakerpress[actions][save_openai]', [ 'fakerpress' => [ 'openai_api_key' => '  sk-abc123  ' ] ] );

		$message = make( Settings_View::class )->parse_request();

		$this->assertSame( 'success', $message->type );
		$this->assertSame( 'sk-abc123', Plugin::get( [ 'openai', 'api_key' ] ) );

		$data = $this->get_page_data();
		$this->assertTrue( $data['has_openai_key'] );
		$this->assertStringNotContainsString( 'sk-abc123', wp_json_encode( $data ) );
	}

	/**
	 * The factory the container binds reads the saved key, not a copy built before it.
	 *
	 * @test
	 */
	public function it_should_build_the_client_from_the_saved_key(): void {
		Plugin::update( [ 'openai', 'api_key' ], 'sk-from-option' );

		$this->assertTrue( Plugin::make_openai()->has_api_key() );

		Plugin::update( [ 'openai', 'api_key' ], '' );

		$this->assertFalse( Plugin::make_openai()->has_api_key() );
	}

	/**
	 * The remove button clears the saved key.
	 *
	 * @test
	 */
	public function it_should_remove_the_key(): void {
		Plugin::update( [ 'openai', 'api_key' ], 'sk-old' );

		$this->post_save( 'fakerpress[actions][clear_openai]' );

		make( Settings_View::class )->parse_request();

		$this->assertSame( '', Plugin::get( [ 'openai', 'api_key' ] ) );
		$this->assertFalse( $this->get_page_data()['has_openai_key'] );
	}

	/**
	 * An empty field changes nothing, so submitting the form by accident cannot wipe the key.
	 *
	 * @test
	 */
	public function it_should_keep_the_key_when_the_field_is_empty(): void {
		Plugin::update( [ 'openai', 'api_key' ], 'sk-keep' );

		$this->post_save( 'fakerpress[actions][save_openai]', [ 'fakerpress' => [ 'openai_api_key' => '   ' ] ] );

		$message = make( Settings_View::class )->parse_request();

		$this->assertSame( 'warning', $message->type );
		$this->assertSame( 'sk-keep', Plugin::get( [ 'openai', 'api_key' ] ) );
	}

	/**
	 * Users who cannot manage the site cannot change the key, even with a valid nonce.
	 *
	 * @test
	 */
	public function it_should_require_manage_options(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->post_save( 'fakerpress[actions][save_openai]', [ 'fakerpress' => [ 'openai_api_key' => 'sk-editor' ] ] );

		$message = make( Settings_View::class )->parse_request();

		$this->assertSame( 'error', $message->type );
		$this->assertSame( '', Plugin::get( [ 'openai', 'api_key' ], '' ) );
	}

	/**
	 * Overlong values are rejected instead of filling the options table.
	 *
	 * @test
	 */
	public function it_should_reject_a_key_that_is_too_long(): void {
		$this->post_save( 'fakerpress[actions][save_openai]', [ 'fakerpress' => [ 'openai_api_key' => str_repeat( 'k', 201 ) ] ] );

		$message = make( Settings_View::class )->parse_request();

		$this->assertSame( 'error', $message->type );
		$this->assertSame( '', Plugin::get( [ 'openai', 'api_key' ], '' ) );
	}

	/**
	 * Read the Settings page data the React app receives.
	 *
	 * @return array
	 */
	private function get_page_data(): array {
		$view       = make( Settings_View::class );
		$reflection = new \ReflectionMethod( $view, 'get_page_data' );
		$reflection->setAccessible( true );

		return $reflection->invoke( $view );
	}

	/**
	 * Fill the request globals the way the Settings page form posts them.
	 *
	 * @param string $action Field that tells `parse_request()` what to do.
	 * @param array  $extra  Extra request values.
	 *
	 * @return void
	 */
	private function post_save( string $action, array $extra = [] ): void {
		parse_str( $action . '=1&_wpnonce=' . rawurlencode( wp_create_nonce( Settings_View::get_request_nonce_action() ) ), $action_data );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array_replace_recursive( $action_data, $extra );
		$_REQUEST                  = $_POST;
	}
}
