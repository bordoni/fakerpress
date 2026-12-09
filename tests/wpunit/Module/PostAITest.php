<?php
/**
 * Tests for the optional OpenAI content source of the Post module.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Post;
use FakerPress\Utils\Openai;

/**
 * Class PostAITest
 *
 * @since 0.11.0
 */
class PostAITest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Requests the module sent to OpenAI during a test.
	 *
	 * @var int
	 */
	private int $calls = 0;

	/**
	 * @inheritDoc
	 */
	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		$this->calls = 0;

		parent::tear_down();
	}

	/**
	 * Serve a different post on every call, or fail from the given call on.
	 *
	 * @param int      $fail_from   Call number that starts failing; 0 never fails.
	 * @param int|null $fail_status Status used for the failing calls.
	 *
	 * @return void
	 */
	private function mock_posts( int $fail_from = 0, ?int $fail_status = 500 ): void {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $fail_from, $fail_status ) {
				++$this->calls;

				if ( $fail_from > 0 && $this->calls >= $fail_from ) {
					return [
						'response' => [ 'code' => $fail_status ],
						'body'     => wp_json_encode( [ 'error' => 'boom' ] ),
						'headers'  => [],
					];
				}

				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode(
						[
							'output_text' => wp_json_encode(
								[
									'title'   => 'AI Post ' . $this->calls,
									'content' => 'Body number ' . $this->calls . '.',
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
	}

	/**
	 * A request with the AI switch on gets its title and body from OpenAI.
	 *
	 * @test
	 */
	public function it_should_use_ai_titles_and_content(): void {
		$this->mock_posts();
		$module = new Post( new Openai( 'sk-test' ) );

		$ids = $module->parse_request(
			2,
			[
				'use_ai'    => true,
				'ai_prompt' => 'balcony gardens',
				'ai_model'  => 'gpt-4o-mini',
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
	 * A missing key stops the run with a 400 error instead of writing lorem posts.
	 *
	 * @test
	 */
	public function it_should_stop_without_a_key(): void {
		$module = new Post( new Openai( '' ) );
		$result = $module->parse_request( 2, [ 'use_ai' => true ] );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_openai_key', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * A rejected key stops the run too, because retrying will not fix it.
	 *
	 * @test
	 */
	public function it_should_stop_when_the_key_is_rejected(): void {
		$this->mock_posts( 1, 401 );

		$module = new Post( new Openai( 'sk-wrong' ) );
		$result = $module->parse_request( 2, [ 'use_ai' => true ] );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_openai_key', $result->get_error_code() );
	}

	/**
	 * A failure after the first post falls back to lorem for the posts left, so the run still finishes.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_lorem_after_a_failure(): void {
		$this->mock_posts( 2 );
		$module = new Post( new Openai( 'sk-test' ) );

		$ids = $module->parse_request( 3, [ 'use_ai' => true ] );

		$this->assertIsArray( $ids );
		$this->assertCount( 3, $ids );
		$this->assertSame( 2, $this->calls, 'The run stops asking as soon as OpenAI fails.' );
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
		$this->mock_posts( 1, 500 );

		$module = new Post( new Openai( 'sk-test' ) );
		$result = $module->parse_request( 2, [ 'use_ai' => true ] );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_openai_unavailable', $result->get_error_code() );
		$this->assertSame( 502, $result->get_error_data()['status'] );
	}

	/**
	 * AI text is sanitized before it is saved, and HTML is stripped unless the form allows it.
	 *
	 * @test
	 */
	public function it_should_sanitize_ai_text(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode(
						[
							'output_text' => wp_json_encode(
								[
									'title'   => 'Title <script>alert(1)</script>',
									'content' => 'Body <script>alert(1)</script> with <strong>markup</strong>.',
								]
							),
						]
					),
					'headers'  => [],
				];
			}
		);

		$module = new Post( new Openai( 'sk-test' ) );
		$ids    = $module->parse_request( 1, [ 'use_ai' => true, 'use_html' => 0 ] );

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
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode(
						[
							'output_text' => wp_json_encode(
								[
									'title'   => 'A Title',
									'content' => '<p>Useful paragraph.</p><script>alert(1)</script>',
								]
							),
						]
					),
					'headers'  => [],
				];
			}
		);

		$module = new Post( new Openai( 'sk-test' ) );
		$ids    = $module->parse_request( 1, [ 'use_ai' => true, 'use_html' => 1 ] );

		$content = get_post( $ids[0] )->post_content;

		$this->assertStringContainsString( '<p>Useful paragraph.</p>', $content );
		$this->assertStringNotContainsString( '<script>', $content );
	}

	/**
	 * The API is not called at all when the switch is off.
	 *
	 * @test
	 */
	public function it_should_not_call_openai_when_the_switch_is_off(): void {
		add_filter(
			'pre_http_request',
			static function () {
				throw new \RuntimeException( 'OpenAI must not be called when use_ai is off.' );
			}
		);

		$module = new Post( new Openai( 'sk-test' ) );
		$ids    = $module->parse_request( 1, [ 'use_ai' => false ] );

		$this->assertIsArray( $ids );
		$this->assertCount( 1, $ids );
	}
}
