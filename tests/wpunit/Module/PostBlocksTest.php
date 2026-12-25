<?php
/**
 * Tests for generating posts with native Gutenberg blocks.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Post;
use FakerPress\Provider\Blocks;
use FakerPress\ThirdParty\Faker\Factory;
use FakerPress\ThirdParty\Faker\Generator;
use function FakerPress\make;

/**
 * End-to-end checks that the blocks mode stores valid block markup as post_content.
 *
 * @since 0.11.0
 */
class PostBlocksTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Build a Faker generator with the Blocks provider attached.
	 *
	 * @since 0.11.0
	 *
	 * @return Generator
	 */
	private function make_generator(): Generator {
		$faker = Factory::create();
		$faker->addProvider( new Blocks( $faker ) );

		return $faker;
	}

	/**
	 * parse_request() with use_blocks must store block markup in the generated post.
	 *
	 * @test
	 */
	public function it_should_generate_posts_with_native_blocks(): void {
		$results = make( Post::class )->parse_request(
			2,
			[
				'use_blocks'  => true,
				'content_size' => [ 4, 4 ],
				'html_tags'   => 'p,h2,blockquote',
			]
		);

		$this->assertNotInstanceOf( \WP_Error::class, $results );
		$this->assertCount( 2, $results );

		foreach ( $results as $post_id ) {
			$post = get_post( $post_id );

			$this->assertNotNull( $post, "Generated post {$post_id} should exist." );
			$this->assertStringContainsString( '<!-- wp:', $post->post_content, 'Stored content is serialized blocks.' );

			$blocks = parse_blocks( $post->post_content );
			$this->assertNotEmpty( $blocks );
		}
	}

	/**
	 * Existing callers without use_blocks keep generating raw HTML.
	 *
	 * @test
	 */
	public function it_should_keep_html_generation_without_use_blocks(): void {
		$results = make( Post::class )->parse_request(
			1,
			[
				'use_html'    => true,
				'html_tags'   => 'p',
				'content_size' => [ 2, 2 ],
			]
		);

		$this->assertNotInstanceOf( \WP_Error::class, $results );
		$this->assertCount( 1, $results );

		$post = get_post( $results[0] );

		$this->assertNotNull( $post );
		$this->assertStringNotContainsString( '<!-- wp:', $post->post_content, 'HTML mode stays raw HTML.' );
		$this->assertStringContainsString( '<p', $post->post_content );
	}

	/**
	 * The Blocks provider is registered on the module generator used by parse_request().
	 *
	 * @test
	 */
	public function it_should_attach_the_blocks_provider(): void {
		$module = make( Post::class );

		$this->assertStringContainsString( '<!-- wp:', $module->get_faker()->block_content( [ 'qty' => 2, 'elements' => [ 'p' ] ] ) );
	}

	/**
	 * Blocks::get_supported_elements() lists the tag to block mapping inputs.
	 *
	 * @test
	 */
	public function it_should_list_supported_elements(): void {
		$supported = Blocks::get_supported_elements();

		$this->assertContains( 'p', $supported );
		$this->assertContains( 'blockquote', $supported );
		$this->assertContains( '!--more--', $supported );
	}
}
