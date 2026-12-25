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
use FakerPress\Utils\AI_Content;
use FakerPress\Tests\Utils\Fake_Prompt_Builder;
use function FakerPress\make;
use function FakerPress\singleton;

/**
 * Class PostsAITest
 *
 * Tests POST /fakerpress/v1/posts/generate with `use_ai` and `ai_prompt`.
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
	 * The module is built once at plugin boot, so give it the AI source this test needs.
	 *
	 * @since 0.11.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->use_module_with_source( new AI_Content( static fn() => null ) );
	}

	/**
	 * @inheritDoc
	 */
	public function tear_down(): void {
		// Leave the shared module without a working provider, so a later test never sees this one's client.
		$this->use_module_with_source( new AI_Content( static fn() => null ) );

		parent::tear_down();
	}

	/**
	 * Swap the booted Post module for one with the given AI content source.
	 *
	 * At plugin boot the Factory builds the module with the site's default source, which a test cannot steer.
	 *
	 * @param AI_Content $ai_content AI content source for the module's client.
	 *
	 * @return void
	 */
	private function use_module_with_source( AI_Content $ai_content ): void {
		$factory  = make( Module_Factory::class );
		$property = new \ReflectionProperty( Module_Factory::class, 'modules' );
		$property->setAccessible( true );
		$modules = $property->getValue( $factory );

		foreach ( $modules as $index => $module ) {
			if ( $module instanceof Post ) {
				$modules[ $index ] = new Post( $ai_content );
			}
		}

		$property->setValue( $factory, $modules );
		// The endpoint and the module must see the same source; set_up/tear_down reset both, so no test leaks it.
		$this->share_source( $ai_content );
	}

	/**
	 * Bind an available AI source as the shared one, so the endpoint's own check passes.
	 *
	 * The endpoint asks the container for the source, while the module holds the one this test swapped in.
	 * Both must agree, or the endpoint answers 400 before the module runs.
	 *
	 * @param AI_Content $ai_content AI content source to share.
	 *
	 * @return void
	 */
	private function share_source( AI_Content $ai_content ): void {
		singleton( AI_Content::class, static function () use ( $ai_content ) {
			return $ai_content;
		} );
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
		$this->assertArrayNotHasKey( 'ai_model', $args, 'The connected provider picks the model.' );
	}

	/**
	 * Asking for AI where no provider is connected answers 400, not lorem posts.
	 *
	 * @test
	 */
	public function it_should_reject_ai_without_a_provider(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1, 'use_ai' => true ] );

		$this->assert_error_response( $response, 'fakerpress_ai_unavailable', 400 );
	}

	/**
	 * Users who cannot manage the site cannot spend its provider quota.
	 *
	 * @test
	 */
	public function it_should_require_manage_options_for_ai(): void {
		// Let editors generate, so only the AI check can stop them.
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'edit_posts' );
		$this->set_user_with_role( 'editor' );

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1, 'use_ai' => true ] );

		$this->assert_error_response( $response, 'ai_insufficient_permissions', 403 );
	}

	/**
	 * The provider is asked for each post, and the reply supplies the title and body.
	 *
	 * @test
	 */
	public function it_should_generate_a_post_from_the_provider(): void {
		$generated = 0;

		$source = new AI_Content(
			static function ( string $prompt ) use ( &$generated ) {
				// The availability probe builds without a prompt, so only real prompts count as asks.
				if ( '' !== $prompt ) {
					++$generated;
				}

				return new Fake_Prompt_Builder(
					wp_json_encode(
						[
							'title'   => 'From the provider',
							'content' => 'Written by the provider.',
						]
					)
				);
			}
		);
		$this->use_module_with_source( $source );
		$this->share_source( $source );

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

		$this->assertSame( 1, $generated, 'The provider should be asked once for one post.' );

		$data = $response->get_data();

		$this->assertTrue( $data['success'] ?? false, wp_json_encode( $data ) );
		$id = $data['data']['ids'][0];
		$this->assertSame( 'From the provider', get_post( $id )->post_title );
		$this->assertSame( 'Written by the provider.', get_post( $id )->post_content );
	}

	/**
	 * A prompt longer than the schema allows is a 400, not a request to the provider.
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
}
