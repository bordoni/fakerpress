<?php
/**
 * Tests for the Post module comment and ping statuses.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Post;

use function FakerPress\make;

/**
 * Class PostTest
 *
 * @since 0.11.0
 */
class PostTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Post types registered by the tests, removed again on teardown.
	 *
	 * @since 0.11.0
	 *
	 * @var string[]
	 */
	private array $post_types = [];

	/**
	 * Unregister the custom post types used by a test.
	 *
	 * @since 0.11.0
	 */
	public function tear_down(): void {
		foreach ( $this->post_types as $post_type ) {
			unregister_post_type( $post_type );
		}

		parent::tear_down();
	}

	/**
	 * Register a public post type with a controlled list of supports.
	 *
	 * @since 0.11.0
	 *
	 * @param string   $name     Post type name.
	 * @param string[] $supports Features the post type supports.
	 */
	private function register_type( string $name, array $supports ): void {
		register_post_type(
			$name,
			[
				'public'   => true,
				'supports' => $supports,
			]
		);

		$this->post_types[] = $name;
	}

	/**
	 * Generate posts and return the stored post objects.
	 *
	 * @since 0.11.0
	 *
	 * @param int   $qty     Number of posts to generate.
	 * @param array $request Request passed to the module.
	 *
	 * @return \WP_Post[]
	 */
	private function generate( int $qty, array $request ): array {
		$ids = make( Post::class )->parse_request( $qty, $request );

		$this->assertCount( $qty, $ids );

		return array_map( 'get_post', $ids );
	}

	/**
	 * A post type without comments support ignores the requested status entirely.
	 *
	 * @test
	 */
	public function it_should_close_comments_and_pings_when_the_post_type_does_not_support_comments(): void {
		$this->register_type( 'fp_no_comments', [ 'title' ] );

		foreach ( [ 'open', 'closed' ] as $requested_status ) {
			$posts = $this->generate(
				1,
				[
					'post_types'     => 'fp_no_comments',
					'comment_status' => $requested_status,
				]
			);

			$this->assertSame( 'fp_no_comments', $posts[0]->post_type );
			$this->assertSame( 'closed', $posts[0]->comment_status );
			$this->assertSame( 'closed', $posts[0]->ping_status );
		}
	}

	/**
	 * Comments follow the request, but pings stay closed when trackbacks are unsupported.
	 *
	 * @test
	 */
	public function it_should_close_pings_when_the_post_type_supports_comments_but_not_trackbacks(): void {
		$this->register_type( 'fp_comments_only', [ 'title', 'comments' ] );

		$posts = $this->generate(
			1,
			[
				'post_types'     => 'fp_comments_only',
				'comment_status' => 'open',
			]
		);

		$this->assertSame( 'fp_comments_only', $posts[0]->post_type );
		$this->assertSame( 'open', $posts[0]->comment_status );
		$this->assertSame( 'closed', $posts[0]->ping_status );
	}

	/**
	 * When comments and trackbacks are supported, pings follow the selected comment status.
	 *
	 * @test
	 */
	public function it_should_match_ping_status_to_the_selected_comment_status(): void {
		$open = $this->generate(
			1,
			[
				'post_types'     => 'post',
				'comment_status' => 'open',
			]
		);

		$this->assertSame( 'open', $open[0]->comment_status );
		$this->assertSame( 'open', $open[0]->ping_status );

		$closed = $this->generate(
			1,
			[
				'post_types'     => 'post',
				'comment_status' => 'closed',
			]
		);

		$this->assertSame( 'closed', $closed[0]->comment_status );
		$this->assertSame( 'closed', $closed[0]->ping_status );
	}

	/**
	 * Each item in a mixed batch uses the supports of its own post type.
	 *
	 * @test
	 */
	public function it_should_resolve_statuses_per_item_in_a_mixed_post_type_batch(): void {
		$this->register_type( 'fp_no_comments', [ 'title' ] );

		$posts = $this->generate(
			20,
			[
				'post_types'     => 'post,fp_no_comments',
				'comment_status' => 'open',
			]
		);

		foreach ( $posts as $post ) {
			$this->assertContains( $post->post_type, [ 'post', 'fp_no_comments' ] );

			if ( 'fp_no_comments' === $post->post_type ) {
				$this->assertSame( 'closed', $post->comment_status );
				$this->assertSame( 'closed', $post->ping_status );

				continue;
			}

			$this->assertSame( 'open', $post->comment_status );
			$this->assertSame( 'open', $post->ping_status );
		}
	}

	/**
	 * An unrecognized comment status falls back to the WordPress default for the post type.
	 *
	 * @test
	 */
	public function it_should_use_the_default_comment_status_for_an_unrecognized_requested_status(): void {
		update_option( 'default_comment_status', 'closed' );

		$posts = $this->generate(
			1,
			[
				'post_types'     => 'post',
				'comment_status' => 'bogus',
			]
		);

		$this->assertSame( 'closed', $posts[0]->comment_status );
		$this->assertSame( 'closed', $posts[0]->ping_status );
	}

	/**
	 * A request without a comment status uses the WordPress default for the post type.
	 *
	 * @test
	 */
	public function it_should_use_the_default_comment_status_when_the_request_omits_one(): void {
		update_option( 'default_comment_status', 'closed' );

		$posts = $this->generate( 1, [ 'post_types' => 'post' ] );

		$this->assertSame( 'closed', $posts[0]->comment_status );
		$this->assertSame( 'closed', $posts[0]->ping_status );

		update_option( 'default_comment_status', 'open' );

		$posts = $this->generate( 1, [ 'post_types' => 'post' ] );

		$this->assertSame( 'open', $posts[0]->comment_status );
		$this->assertSame( 'open', $posts[0]->ping_status );
	}
}
