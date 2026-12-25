<?php
/**
 * Tests for the Comment module.
 *
 * @since 0.9.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Comment;

/**
 * Class CommentTest
 *
 * @since 0.9.0
 */
class CommentTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Verify that filter_save_response stores the FakerPress flag in comment meta.
	 *
	 * @test
	 */
	public function it_should_store_flag_in_comment_meta(): void {
		$post_id = static::factory()->post->create();

		$comment_data = [
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Test Author',
			'comment_author_email' => 'test@example.com',
			'comment_content'      => 'Test comment content.',
			'comment_approved'     => 1,
		];

		$module     = new Comment();
		$comment_id = $module->filter_save_response( null, $comment_data, $module );

		$this->assertIsInt( $comment_id );
		$this->assertGreaterThan( 0, $comment_id );

		// Verify the flag is in comment_meta, not post_meta.
		$flag = Comment::get_flag();
		$this->assertSame( '1', get_comment_meta( $comment_id, $flag, true ) );
		$this->assertEmpty( get_post_meta( $comment_id, $flag, true ) );
	}

	/**
	 * Verify that the Comment::fetch method can find flagged comments.
	 *
	 * @test
	 */
	public function it_should_fetch_flagged_comments(): void {
		$post_id = static::factory()->post->create();

		$comment_data = [
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Test Author',
			'comment_author_email' => 'test@example.com',
			'comment_content'      => 'Flagged comment content.',
			'comment_approved'     => 1,
		];

		$module     = new Comment();
		$comment_id = $module->filter_save_response( null, $comment_data, $module );

		$flagged = Comment::fetch();
		$this->assertContains( $comment_id, $flagged );
	}

	/**
	 * Verify that Comment::fetch can find and delete flagged notes.
	 *
	 * Notes are a separate comment type, so a query that only asks for comments misses them.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_fetch_and_delete_flagged_notes(): void {
		$post_id = static::factory()->post->create();

		$comment_data = [
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Test Author',
			'comment_author_email' => 'test@example.com',
			'comment_content'      => 'Deletable note.',
			'comment_approved'     => 1,
			'comment_type'         => 'note',
		];

		$module  = new Comment();
		$note_id = $module->filter_save_response( null, $comment_data, $module );

		$this->assertContains( $note_id, Comment::fetch() );
		$this->assertTrue( Comment::delete( $note_id ) );
		$this->assertNull( get_comment( $note_id ) );
	}

	/**
	 * Verify that erasing only takes flagged comments, whatever the type, and leaves replies people wrote to them.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_only_erase_flagged_comments_of_any_type(): void {
		$post_id   = static::factory()->post->create();
		$generated = [];
		$real      = [];

		foreach ( [ 'comment', 'note', 'pingback', 'order_note', 'review' ] as $type ) {
			$comment = [
				'comment_post_ID' => $post_id,
				'comment_type'    => $type,
			];

			$generated[ $type ] = static::factory()->comment->create( $comment );
			update_comment_meta( $generated[ $type ], Comment::get_flag(), 1 );
			update_comment_meta( $generated[ $type ], Comment::META_KEY_MODULE, Comment::get_slug() );

			$real[] = static::factory()->comment->create( $comment );
			$real[] = static::factory()->comment->create( $comment + [ 'comment_parent' => $generated[ $type ] ] );
		}

		$this->assertEqualsCanonicalizing( array_values( $generated ), Comment::fetch() );

		Comment::delete( Comment::fetch() );

		$left = get_comments(
			[
				'post_id' => $post_id,
				'type'    => 'all',
				'fields'  => 'ids',
			]
		);
		$this->assertEqualsCanonicalizing( $real, $left );
	}

	/**
	 * Verify that Comment::delete can remove flagged comments.
	 *
	 * @test
	 */
	public function it_should_delete_flagged_comments(): void {
		$post_id = static::factory()->post->create();

		$comment_data = [
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Test Author',
			'comment_author_email' => 'test@example.com',
			'comment_content'      => 'Deletable comment.',
			'comment_approved'     => 1,
		];

		$module     = new Comment();
		$comment_id = $module->filter_save_response( null, $comment_data, $module );

		$result = Comment::delete( $comment_id );
		$this->assertTrue( $result );
		$this->assertNull( get_comment( $comment_id ) );
	}
}
