<?php
/**
 * Tests for Wikipedia content in the Post module.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Post;

use function FakerPress\make;

/**
 * Class PostWikipediaTest
 *
 * @since 0.11.0
 */
class PostWikipediaTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Removes the HTTP mock between tests.
	 *
	 * @since 0.11.0
	 */
	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );

		parent::tear_down();
	}

	/**
	 * Mocks the Wikipedia API with a usable Helium summary.
	 *
	 * @since 0.11.0
	 */
	private function mock_helium(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'headers'  => [],
					'body'     => wp_json_encode(
						[
							'type'         => 'standard',
							'title'        => 'Helium',
							'extract'      => 'Helium is a chemical element with the symbol He.',
							'content_urls' => [
								'desktop' => [
									'page' => 'https://en.wikipedia.org/wiki/Helium',
								],
							],
						]
					),
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'cookies'  => [],
				];
			}
		);
	}

	/**
	 * Verify that generated posts take their title and content from Wikipedia.
	 *
	 * @test
	 */
	public function it_should_generate_posts_from_wikipedia_summaries(): void {
		$this->mock_helium();

		$ids = make( Post::class )->parse_request(
			2,
			[
				'post_types'       => 'post',
				'post_status'      => 'draft',
				'use_html'         => 1,
				'use_wikipedia'    => true,
				'wikipedia_topics' => 'Helium',
			]
		);

		$this->assertCount( 2, $ids );

		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );

			$this->assertSame( 'Helium', $post->post_title );
			$this->assertStringContainsString( 'Helium is a chemical element', $post->post_content );
			$this->assertStringContainsString( 'fakerpress-wikipedia-source', $post->post_content );
		}
	}

	/**
	 * Verify that generation still succeeds with lorem ipsum when Wikipedia is unreachable.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_lorem_when_wikipedia_is_unreachable(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return new \WP_Error( 'http_request_failed', 'Connection refused.' );
			}
		);

		$ids = make( Post::class )->parse_request(
			1,
			[
				'post_types'    => 'post',
				'post_status'   => 'draft',
				'use_wikipedia' => true,
			]
		);

		$this->assertCount( 1, $ids );

		$post = get_post( $ids[0] );

		$this->assertNotEmpty( $post->post_title );
		$this->assertNotEmpty( $post->post_content );
		$this->assertStringNotContainsString( 'fakerpress-wikipedia-source', $post->post_content );
	}

	/**
	 * Verify that Wikipedia is not contacted when the option is off.
	 *
	 * @test
	 */
	public function it_should_not_contact_wikipedia_when_the_option_is_off(): void {
		$requests = 0;

		add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				$requests++;

				return new \WP_Error( 'unexpected_request', 'No request expected.' );
			}
		);

		$ids = make( Post::class )->parse_request(
			1,
			[
				'post_types'  => 'post',
				'post_status' => 'draft',
			]
		);

		$this->assertCount( 1, $ids );
		$this->assertSame( 0, $requests );
	}
}
