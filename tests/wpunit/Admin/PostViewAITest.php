<?php
/**
 * Tests for the request the deprecated Posts form hands to the module.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\View\Post_View;
use function FakerPress\make;

/**
 * Class PostViewAITest
 *
 * The deprecated form calls the module directly, so it has to strip `use_ai` for users who cannot
 * manage the site, matching the REST endpoint's capability check.
 *
 * Saving a post would define WP_IMPORTING for the rest of the process, so the helper is tested directly.
 *
 * @since 0.11.0
 */
class PostViewAITest extends \Codeception\TestCase\WPTestCase {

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
		];
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		parent::tearDown();
	}

	/**
	 * Users who cannot manage the site cannot ask the deprecated form to spend its provider quota.
	 *
	 * @test
	 */
	public function it_should_drop_use_ai_for_users_who_cannot_manage_options(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->post_form();

		$request = $this->get_module_request();

		$this->assertArrayNotHasKey( 'use_ai', $request );
		$this->assertSame( 'post', $request['post_types'], 'Ordinary settings are untouched.' );
	}

	/**
	 * Site managers keep their AI setting on the legacy form, as on the React page.
	 *
	 * @test
	 */
	public function it_should_keep_use_ai_for_users_who_can_manage_options(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->post_form();

		$request = $this->get_module_request();

		$this->assertSame( '1', $request['use_ai'] );
	}

	/**
	 * Post the form values as if the deprecated generate form was submitted.
	 *
	 * @return void
	 */
	private function post_form(): void {
		$_POST = [
			'fakerpress' => [
				'use_ai'     => '1',
				'post_types' => 'post',
			],
		];
		$_REQUEST = $_POST;
	}

	/**
	 * Read the request the view would pass to the module.
	 *
	 * @return array
	 */
	private function get_module_request(): array {
		$view       = make( Post_View::class );
		$reflection = new \ReflectionMethod( $view, 'get_module_request' );
		$reflection->setAccessible( true );

		return $reflection->invoke( $view );
	}
}
