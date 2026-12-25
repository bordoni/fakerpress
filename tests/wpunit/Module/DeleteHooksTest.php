<?php
/**
 * Tests for the erase hook.
 *
 * @since 0.13.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Attachment;
use FakerPress\Module\Comment;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;

/**
 * Class DeleteHooksTest
 *
 * Tests `fakerpress.module.after_delete`, which fires once for each item a module erased.
 *
 * @since 0.13.0
 */
class DeleteHooksTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Arguments received by the hook, one entry per call.
	 *
	 * @since 0.13.0
	 *
	 * @var array[]
	 */
	private array $delete_calls = [];

	/**
	 * Set up each test.
	 *
	 * @since 0.13.0
	 */
	public function set_up(): void {
		parent::set_up();

		$this->delete_calls = [];

		add_action( 'fakerpress.module.after_delete', [ $this, 'record_delete' ], 10, 3 );
	}

	/**
	 * Remove the listener after each test.
	 *
	 * @since 0.13.0
	 */
	public function tear_down(): void {
		remove_action( 'fakerpress.module.after_delete', [ $this, 'record_delete' ], 10 );

		parent::tear_down();
	}

	/**
	 * Stores the arguments the hook received.
	 *
	 * @since 0.13.0
	 *
	 * @param string     $module_slug Slug of the module that owned the item.
	 * @param int|string $item_id     ID of the erased item.
	 * @param mixed      $result      Result of the WordPress delete function.
	 */
	public function record_delete( $module_slug, $item_id, $result ): void {
		$this->delete_calls[] = [
			'module_slug' => $module_slug,
			'item_id'     => $item_id,
			'result'      => $result,
		];
	}

	/**
	 * A flagged post must fire the hook with its slug, ID and the delete result.
	 *
	 * @test
	 */
	public function it_should_fire_for_a_flagged_post(): void {
		$post_id = static::factory()->post->create();
		update_post_meta( $post_id, Post::get_flag(), true );
		update_post_meta( $post_id, Post::META_KEY_MODULE, Post::get_slug() );

		$this->assertNotFalse( Post::delete( $post_id ) );

		$this->assertCount( 1, $this->delete_calls );
		$this->assertSame( 'posts', $this->delete_calls[0]['module_slug'] );
		$this->assertSame( $post_id, $this->delete_calls[0]['item_id'] );
		$this->assertInstanceOf( \WP_Post::class, $this->delete_calls[0]['result'] );
	}

	/**
	 * A post FakerPress did not create must not fire the hook.
	 *
	 * @test
	 */
	public function it_should_not_fire_for_a_post_without_the_flag(): void {
		$post_id = static::factory()->post->create();

		$this->assertFalse( Post::delete( $post_id ) );
		$this->assertSame( [], $this->delete_calls );
	}

	/**
	 * Deleting a list must fire the hook for each erased post.
	 *
	 * @test
	 */
	public function it_should_fire_for_each_post_of_a_list(): void {
		$first_id  = static::factory()->post->create();
		$second_id = static::factory()->post->create();

		update_post_meta( $first_id, Post::get_flag(), true );
		update_post_meta( $first_id, Post::META_KEY_MODULE, Post::get_slug() );
		update_post_meta( $second_id, Post::get_flag(), true );
		update_post_meta( $second_id, Post::META_KEY_MODULE, Post::get_slug() );

		Post::delete( [ $first_id, $second_id ] );

		$this->assertCount( 2, $this->delete_calls );
		$this->assertSame( [ $first_id, $second_id ], array_column( $this->delete_calls, 'item_id' ) );
	}

	/**
	 * A generated attachment must fire the hook with the attachments slug and the delete result.
	 *
	 * @test
	 */
	public function it_should_fire_for_a_generated_attachment(): void {
		$attachment_id = static::factory()->attachment->create();
		update_post_meta( $attachment_id, Attachment::get_flag(), true );
		update_post_meta( $attachment_id, Attachment::$meta_key_original_url, 'https://placehold.co/10x10.jpg' );

		$this->assertInstanceOf( \WP_Post::class, Attachment::delete( $attachment_id ) );

		$this->assertCount( 1, $this->delete_calls );
		$this->assertSame( 'attachments', $this->delete_calls[0]['module_slug'] );
		$this->assertSame( $attachment_id, $this->delete_calls[0]['item_id'] );
	}

	/**
	 * A flagged comment must fire the hook with the comments slug and the delete result.
	 *
	 * @test
	 */
	public function it_should_fire_for_a_flagged_comment(): void {
		$comment_id = static::factory()->comment->create();
		update_comment_meta( $comment_id, Comment::get_flag(), true );
		update_comment_meta( $comment_id, Comment::META_KEY_MODULE, Comment::get_slug() );

		$this->assertTrue( Comment::delete( $comment_id ) );

		$this->assertCount( 1, $this->delete_calls );
		$this->assertSame( 'comments', $this->delete_calls[0]['module_slug'] );
		$this->assertSame( $comment_id, $this->delete_calls[0]['item_id'] );
		$this->assertTrue( $this->delete_calls[0]['result'] );
	}

	/**
	 * A flagged user must fire the hook with the users slug and the delete result.
	 *
	 * @test
	 */
	public function it_should_fire_for_a_flagged_user(): void {
		$user_id = static::factory()->user->create();
		update_user_meta( $user_id, User::get_flag(), true );
		update_user_meta( $user_id, User::META_KEY_MODULE, User::get_slug() );

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->assertTrue( User::delete( $user_id ) );

		$this->assertCount( 1, $this->delete_calls );
		$this->assertSame( 'users', $this->delete_calls[0]['module_slug'] );
		$this->assertSame( $user_id, $this->delete_calls[0]['item_id'] );
		$this->assertTrue( $this->delete_calls[0]['result'] );
	}

	/**
	 * A term passed to the module must fire the hook with the terms slug and the delete result.
	 *
	 * @test
	 */
	public function it_should_fire_for_a_deleted_term(): void {
		$term_id = static::factory()->term->create( [ 'taxonomy' => 'category' ] );
		update_term_meta( $term_id, Term::META_KEY_MODULE, Term::get_slug() );

		Term::delete( [ 'category' => [ $term_id ] ] );

		$this->assertCount( 1, $this->delete_calls );
		$this->assertSame( 'terms', $this->delete_calls[0]['module_slug'] );
		$this->assertSame( $term_id, $this->delete_calls[0]['item_id'] );
		$this->assertTrue( $this->delete_calls[0]['result'] );
	}

	/**
	 * A mixed list must fire the hook only for the flagged posts.
	 *
	 * @test
	 */
	public function it_should_fire_only_for_the_flagged_posts_of_a_mixed_list(): void {
		$flagged_id = static::factory()->post->create();
		$plain_id   = static::factory()->post->create();

		update_post_meta( $flagged_id, Post::get_flag(), true );
		update_post_meta( $flagged_id, Post::META_KEY_MODULE, Post::get_slug() );

		Post::delete( [ $flagged_id, $plain_id ] );

		$this->assertCount( 1, $this->delete_calls );
		$this->assertSame( $flagged_id, $this->delete_calls[0]['item_id'] );
	}

	/**
	 * A short circuited post delete must not fire the hook.
	 *
	 * @test
	 */
	public function it_should_not_fire_when_the_post_delete_is_short_circuited(): void {
		$post_id = static::factory()->post->create();
		update_post_meta( $post_id, Post::get_flag(), true );
		update_post_meta( $post_id, Post::META_KEY_MODULE, Post::get_slug() );

		$keep_post = static function ( $check, $post ) {
			return $post;
		};
		add_filter( 'pre_delete_post', $keep_post, 10, 2 );

		$result = Post::delete( $post_id );

		remove_filter( 'pre_delete_post', $keep_post, 10 );

		$this->assertInstanceOf( \WP_Post::class, $result );
		$this->assertSame( [], $this->delete_calls );
		$this->assertNotNull( get_post( $post_id ) );
	}

	/**
	 * A term created by an after_delete callback must stay in the registry.
	 *
	 * @test
	 */
	public function it_should_keep_terms_created_by_the_delete_callback(): void {
		$term_id = static::factory()->term->create( [ 'taxonomy' => 'category' ] );
		update_term_meta( $term_id, Term::META_KEY_MODULE, Term::get_slug() );

		$create_term = static function () {
			$module = new Term();
			$module->filter_save_response(
				null,
				[
					'name'        => 'FP replacement ' . wp_generate_password( 6, false ),
					'taxonomy'    => 'category',
					'description' => 'Created by FakerPress test.',
					'parent_term' => 0,
				],
				$module
			);
		};
		add_action( 'fakerpress.module.after_delete', $create_term, 20 );

		Term::delete( [ 'category' => [ $term_id ] ] );

		remove_action( 'fakerpress.module.after_delete', $create_term, 20 );

		$flagged = Term::fetch();

		$this->assertArrayHasKey( 'category', $flagged );
		$this->assertNotEmpty( $flagged['category'] );
		$this->assertNotContains( $term_id, $flagged['category'] );
	}

	/**
	 * A term WordPress could not delete must not fire the hook.
	 *
	 * @test
	 */
	public function it_should_not_fire_when_the_delete_fails(): void {
		Term::delete( [ 'category' => [ 999999 ] ] );

		$this->assertSame( [], $this->delete_calls );
	}
}
