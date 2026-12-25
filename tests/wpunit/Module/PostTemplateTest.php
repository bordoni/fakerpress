<?php
/**
 * Tests for iterator and variable templates in generated posts.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Post;

use function FakerPress\make;

/**
 * Class PostTemplateTest
 *
 * @since 0.11.0
 */
class PostTemplateTest extends \Codeception\TestCase\WPTestCase {
	/**
	 * Generates posts through the module.
	 *
	 * @since 0.11.0
	 *
	 * @param int   $qty     Number of posts.
	 * @param array $request Request values.
	 *
	 * @return int[]
	 */
	private function generate_posts( int $qty, array $request = [] ): array {
		$request = wp_parse_args(
			$request,
			[
				'post_types'     => 'page',
				'use_html'       => 0,
				'content_size'   => [ 1, 1 ],
				'excerpt_size'   => [ 1, 1 ],
				'post_status'    => 'publish',
				'locale'         => 'en_US',
			]
		);

		$results = make( Post::class )->parse_request( $qty, $request );

		$this->assertIsArray( $results );

		return array_values( $results );
	}

	/**
	 * Templates use a one-based index and can reference values from the same post.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_generate_posts_with_iterator_and_variables(): void {
		$ids = $this->generate_posts(
			3,
			[
				'title_template'   => 'Lesson {% index %}',
				'content_template' => '<p>{% post_title %} on {% post_type %}</p>',
				'excerpt_template' => 'Summary {% index %} for {% post_title %}',
			]
		);

		$this->assertCount( 3, $ids );

		foreach ( $ids as $index => $post_id ) {
			$number = $index + 1;
			$post   = get_post( $post_id );

			$this->assertSame( "Lesson {$number}", $post->post_title );
			$this->assertSame( "<p>Lesson {$number} on page</p>", $post->post_content );
			$this->assertSame( "Summary {$number} for Lesson {$number}", $post->post_excerpt );
		}
	}

	/**
	 * Scalar generated values are available inside content templates.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_expose_generated_scalar_post_values(): void {
		$parent_id = static::factory()->post->create();

		$ids = $this->generate_posts(
			1,
			[
				'post_parent'      => (string) $parent_id,
				'content_template' => '<p>{% post_title %}|{% post_status %}|{% post_type %}|{% post_date %}|{% post_author %}|{% post_parent %}</p>',
			]
		);

		$post = get_post( $ids[0] );

		$this->assertSame(
			"<p>{$post->post_title}|{$post->post_status}|{$post->post_type}|{$post->post_date}|{$post->post_author}|{$post->post_parent}</p>",
			$post->post_content
		);
	}

	/**
	 * The index continues from the batch offset and resets on the next run.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_continue_index_from_batch_offset(): void {
		$ids = $this->generate_posts(
			2,
			[
				'offset'         => 15,
				'title_template' => 'Lesson {% index %}',
			]
		);

		$this->assertSame( 'Lesson 16', get_post( $ids[0] )->post_title );
		$this->assertSame( 'Lesson 17', get_post( $ids[1] )->post_title );

		$ids = $this->generate_posts( 1, [ 'title_template' => 'Lesson {% index %}' ] );

		$this->assertSame( 'Lesson 1', get_post( $ids[0] )->post_title );
	}

	/**
	 * Unknown tokens stay visible and generated markup is sanitized.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_keep_unknown_tokens_and_sanitize_templates(): void {
		$ids = $this->generate_posts(
			1,
			[
				'title_template'   => '{% missing %} <strong>Lesson {% index %}</strong>',
				'content_template' => '<p>Allowed</p><script>alert("bad")</script>',
			]
		);

		$post = get_post( $ids[0] );

		$this->assertStringContainsString( '{% missing %}', $post->post_title );
		$this->assertStringContainsString( 'Lesson 1', $post->post_title );
		$this->assertStringNotContainsString( '<strong>', $post->post_title );
		$this->assertStringContainsString( '<p>Allowed</p>', $post->post_content );
		$this->assertStringNotContainsString( '<script>', $post->post_content );
	}

	/**
	 * Exceptions during generation leave no template state for later saves.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_clear_templates_after_generation_exception(): void {
		$provider = new class( \FakerPress\ThirdParty\Faker\Factory::create() ) extends \FakerPress\Provider\WP_Post {
			public function post_title( $qty_words = 5 ): string {
				throw new \RuntimeException( 'Forced generation exception.' );
			}
		};

		$provider_class = $provider::class;
		$filter         = static function () use ( $provider_class ): string {
			return $provider_class;
		};
		$module         = new Post();

		add_filter( 'fakerpress.module.posts.provider_class', $filter );

		try {
			$module->parse_request(
				1,
				[
					'post_types'     => 'page',
					'title_template' => 'Lesson {% index %}',
				]
			);
			$this->fail( 'The provider exception should stop generation.' );
		} catch ( \RuntimeException $exception ) {
			$this->assertSame( 'Forced generation exception.', $exception->getMessage() );
		} finally {
			remove_filter( 'fakerpress.module.posts.provider_class', $filter );
		}

		$post_id = $module->filter_save_response( null, [ 'post_title' => 'Original title' ], $module );

		$this->assertIsInt( $post_id );
		$this->assertSame( 'Original title', get_post( $post_id )->post_title );
	}

	/**
	 * Empty templates leave the generated values unchanged.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_keep_random_values_when_templates_are_empty(): void {
		$ids = $this->generate_posts( 1 );

		$post = get_post( $ids[0] );

		$this->assertNotEmpty( $post->post_title );
		$this->assertStringNotContainsString( '{%', $post->post_title );
		$this->assertStringNotContainsString( '{%', $post->post_content );
	}
}
