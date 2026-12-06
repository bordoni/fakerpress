<?php
/**
 * Tests for the AI parameters of the Posts generation REST endpoint.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Tests\Traits\REST_Test_Case;
use FakerPress\Module\Factory as Module_Factory;
use FakerPress\Module\Post;
use FakerPress\Utils\Openai;
use function FakerPress\make;

/**
 * Class PostsAITest
 *
 * Tests POST /fakerpress/v1/posts/generate with `use_ai`, `ai_prompt` and `ai_model`.
 *
 * @since 0.11.0
 */
class PostsAITest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The route being tested.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	private string $route = '/fakerpress/v1/posts/generate';

	/**
	 * Set up each test.
	 *
	 * @since 0.11.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		// The module is built once at plugin boot, so give it the OpenAI client this test needs.
		$this->use_module_with_key( '' );
	}

	/**
	 * Swap the booted Post module for one with the given OpenAI API key.
	 *
	 * At plugin boot no key is saved yet, so the module the Factory holds would otherwise keep the empty one.
	 *
	 * @param string $key API key for the module's client.
	 *
	 * @return void
	 */
	private function use_module_with_key( string $key ): void {
		$factory  = make( Module_Factory::class );
		$property = new \ReflectionProperty( Module_Factory::class, 'modules' );
		$property->setAccessible( true );
		$modules = $property->getValue( $factory );

		foreach ( $modules as $index => $module ) {
			if ( $module instanceof Post ) {
				$modules[ $index ] = new Post( new Openai( $key ) );
			}
		}

		$property->setValue( $factory, $modules );
	}

	/**
	 * @inheritDoc
	 */
	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		// Leave the shared module without a key, so a later test never sees this one's client.
		$this->use_module_with_key( '' );

		parent::tear_down();
	}

	/**
	 * The AI arguments are declared, so the form values reach the module.
	 *
	 * @test
	 */
	public function it_should_declare_the_ai_arguments(): void {
		$routes = $this->server->get_routes();
		$args   = $routes[ $this->route ][0]['args'];

		$this->assertSame( 'boolean', $args['use_ai']['type'] );
		$this->assertFalse( $args['use_ai']['default'] );
		$this->assertSame( 500, $args['ai_prompt']['maxLength'] );
		$this->assertSame( Openai::DEFAULT_MODEL, $args['ai_model']['default'] );
		$this->assertSame( '^[A-Za-z0-9._:-]{1,64}$', $args['ai_model']['pattern'] );
	}

	/**
	 * Asking for AI without a saved key answers 400, not lorem posts.
	 *
	 * @test
	 */
	public function it_should_reject_ai_when_no_key_is_saved(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1, 'use_ai' => true ] );

		$this->assert_error_response( $response, 'fakerpress_openai_key', 400 );
	}

	/**
	 * Users who cannot manage the site cannot spend its key.
	 *
	 * @test
	 */
	public function it_should_require_manage_options_for_ai(): void {
		$this->set_user_with_role( 'editor' );

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1, 'use_ai' => true ] );

		$this->assert_error_response( $response, 'openai_insufficient_permissions', 403 );
	}

	/**
	 * A saved key is used for the request, and the reply supplies the title and body.
	 *
	 * @test
	 */
	public function it_should_generate_a_post_from_openai(): void {
		$calls = 0;

		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( &$calls ) {
				++$calls;

				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode(
						[
							'output_text' => wp_json_encode(
								[
									'title'   => 'From OpenAI',
									'content' => 'Written by OpenAI.',
								]
							),
						]
					),
					'headers'  => [],
				];
			},
			10,
			3
		);
		\FakerPress\Plugin::update( [ 'openai', 'api_key' ], 'sk-rest-test' );
		$this->use_module_with_key( 'sk-rest-test' );

		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity'   => 1,
				'use_ai'     => true,
				'ai_prompt'  => 'gardens',
				'use_html'   => 0,
				'post_types' => 'post',
			]
		);

		$this->assertSame( 1, $calls, 'OpenAI should be called once for one post.' );

		$data = $response->get_data();

		$this->assertTrue( $data['success'] ?? false, wp_json_encode( $data ) );
		$id = $data['data']['ids'][0];
		$this->assertSame( 'From OpenAI', get_post( $id )->post_title );
		$this->assertSame( 'Written by OpenAI.', get_post( $id )->post_content );
	}

	/**
	 * A prompt longer than the schema allows is a 400, not a request to OpenAI.
	 *
	 * @test
	 */
	public function it_should_reject_a_prompt_that_is_too_long(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity'  => 1,
				'ai_prompt' => str_repeat( 'a', 501 ),
			]
		);

		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * A model name with characters the API does not accept is a 400.
	 *
	 * @test
	 */
	public function it_should_reject_an_invalid_model_name(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity' => 1,
				'ai_model' => 'not a model!',
			]
		);

		$this->assertSame( 400, $response->get_status() );
	}
}
