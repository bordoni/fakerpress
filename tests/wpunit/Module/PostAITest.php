<?php
/**
 * Tests for the optional AI content source of the Post module.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Post;
use FakerPress\Utils\AI_Content;
use FakerPress\Tests\Utils\Fake_Prompt_Builder;
use WP_Error;

/**
 * Class PostAITest
 *
 * @since 0.11.0
 */
class PostAITest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Prompts the module sent to the provider during a test.
	 *
	 * @var int
	 */
	private int $calls = 0;

	/**
	 * @inheritDoc
	 */
	public function tear_down(): void {
		$this->calls = 0;

		parent::tear_down();
	}

	/**
	 * Serves a different post on every call, or fails from the given call on.
	 *
	 * @param int $fail_from Call number that starts failing; 0 never fails.
	 *
	 * @return AI_Content The adapter the module should use.
	 */
	private function mock_posts( int $fail_from = 0 ): AI_Content {
		return new AI_Content(
			function () use ( $fail_from ) {
				++$this->calls;

				if ( $fail_from > 0 && $this->calls >= $fail_from ) {
					return new Fake_Prompt_Builder( new WP_Error( 'provider_down', 'The provider is down.' ) );
				}

				return new Fake_Prompt_Builder(
					wp_json_encode(
						[
							'title'   => 'AI Post ' . $this->calls,
							'content' => 'Body number ' . $this->calls . '.',
						]
					)
				);
			}
		);
	}

	/**
	 * A request with the AI switch on gets its title and body from the provider.
	 *
	 * @test
	 */
	public function it_should_use_ai_titles_and_content(): void {
		$module = new Post( $this->mock_posts() );

		$ids = $module->parse_request(
			2,
			[
				'use_ai'    => true,
				'ai_prompt' => 'balcony gardens',
				'use_html'  => 0,
			]
		);

		$this->assertIsArray( $ids );
		$this->assertCount( 2, $ids );
		$this->assertSame( 2, $this->calls );
		$this->assertSame( 'AI Post 1', get_post( $ids[0] )->post_title );
		$this->assertSame( 'AI Post 2', get_post( $ids[1] )->post_title );
		$this->assertSame( 'Body number 1.', get_post( $ids[0] )->post_content );
		$this->assertSame( 'Body number 2.', get_post( $ids[1] )->post_content );
	}

	/**
	 * A site without a usable provider stops the run with a 400 error instead of writing lorem posts.
	 *
	 * @test
	 */
	public function it_should_stop_without_a_provider(): void {
		$module = new Post( new AI_Content( static fn() => null ) );
		$result = $module->parse_request( 2, [ 'use_ai' => true ] );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_ai_unavailable', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * A failure after the first post falls back to lorem for the posts left, so the run still finishes.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_lorem_after_a_failure(): void {
		$module = new Post( $this->mock_posts( 2 ) );

		$ids = $module->parse_request( 3, [ 'use_ai' => true ] );

		$this->assertIsArray( $ids );
		$this->assertCount( 3, $ids );
		$this->assertSame( 2, $this->calls, 'The run stops asking as soon as the provider fails.' );
		$this->assertSame( 'AI Post 1', get_post( $ids[0] )->post_title );
		$this->assertNotSame( '', get_post( $ids[1] )->post_title );
		$this->assertNotSame( 'AI Post 2', get_post( $ids[1] )->post_title );
	}

	/**
	 * A failure on the first call stops the run instead of saving lorem posts the user did not ask for.
	 *
	 * @test
	 */
	public function it_should_stop_when_the_first_call_fails(): void {
		$module = new Post( $this->mock_posts( 1 ) );
		$result = $module->parse_request( 2, [ 'use_ai' => true ] );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_ai_request_failed', $result->get_error_code() );
		$this->assertSame( 502, $result->get_error_data()['status'] );
	}

	/**
	 * AI text is sanitized before it is saved, and HTML is stripped unless the form allows it.
	 *
	 * @test
	 */
	public function it_should_sanitize_ai_text(): void {
		$module = new Post(
			new AI_Content(
				static function () {
					return new Fake_Prompt_Builder(
						wp_json_encode(
							[
								'title'   => 'Title <script>alert(1)</script>',
								'content' => 'Body <script>alert(1)</script> with <strong>markup</strong>.',
							]
						)
					);
				}
			)
		);

		$ids = $module->parse_request( 1, [ 'use_ai' => true, 'use_html' => 0 ] );

		$post = get_post( $ids[0] );

		$this->assertStringNotContainsString( '<script>', $post->post_title );
		$this->assertStringNotContainsString( '<script>', $post->post_content );
		$this->assertStringNotContainsString( '<strong>', $post->post_content );
	}

	/**
	 * With HTML allowed, safe tags are kept and scripts are removed.
	 *
	 * @test
	 */
	public function it_should_keep_allowed_html_and_drop_scripts(): void {
		$module = new Post(
			new AI_Content(
				static function () {
					return new Fake_Prompt_Builder(
						wp_json_encode(
							[
								'title'   => 'A Title',
								'content' => '<p>Useful paragraph.</p><script>alert(1)</script>',
							]
						)
					);
				}
			)
		);

		$ids = $module->parse_request( 1, [ 'use_ai' => true, 'use_html' => 1 ] );

		$content = get_post( $ids[0] )->post_content;

		$this->assertStringContainsString( '<p>Useful paragraph.</p>', $content );
		$this->assertStringNotContainsString( '<script>', $content );
	}

	/**
	 * The provider is not called at all when the switch is off.
	 *
	 * @test
	 */
	public function it_should_not_call_the_provider_when_the_switch_is_off(): void {
		$module = new Post(
			new AI_Content(
				function () {
					throw new \RuntimeException( 'The provider must not be called when use_ai is off.' );
				}
			)
		);

		$ids = $module->parse_request( 1, [ 'use_ai' => false ] );

		$this->assertIsArray( $ids );
		$this->assertCount( 1, $ids );
	}
}
