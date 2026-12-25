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

	/**
	 * Verify that generated comments use a registered user and their details as the author.
	 *
	 * @test
	 */
	public function it_should_author_comments_with_existing_users_when_requested(): void {
		static::factory()->post->create();
		static::factory()->user->create_many( 2 );

		// The pool the module picks from: the users created here plus the site administrator.
		$user_ids = array_map( 'intval', get_users( [ 'fields' => 'ID' ] ) );

		$module   = new Comment();
		$comments = $module->parse_request( 3, $this->request( [ 'use_existing_users' => 'on' ] ) );

		$this->assertCount( 3, $comments );

		foreach ( $comments as $comment_id ) {
			$comment = get_comment( $comment_id );
			$user    = get_userdata( (int) $comment->user_id );

			$this->assertContains( (int) $comment->user_id, $user_ids );
			$this->assertInstanceOf( \WP_User::class, $user );
			$this->assertSame( $user->display_name, $comment->comment_author );
			$this->assertSame( $user->user_email, $comment->comment_author_email );
			$this->assertSame( $user->user_url, $comment->comment_author_url );
		}
	}

	/**
	 * Verify that comments stay anonymous unless existing users are requested.
	 *
	 * @test
	 */
	public function it_should_keep_anonymous_authors_by_default(): void {
		static::factory()->post->create();

		$module   = new Comment();
		$comments = $module->parse_request( 1, $this->request() );

		$comment = get_comment( $comments[0] );

		$this->assertSame( 0, (int) $comment->user_id );
		$this->assertNotSame( '', $comment->comment_author );
		$this->assertNotSame( '', $comment->comment_author_email );
		$this->assertNotSame( '', $comment->comment_author_url );
	}

	/**
	 * Verify that a site without users falls back to anonymous authors.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_anonymous_authors_when_the_site_has_no_users(): void {
		static::factory()->post->create();

		// An empty users query makes the module's user pool empty.
		add_filter( 'users_pre_query', '__return_empty_array' );

		$module   = new Comment();
		$comments = $module->parse_request( 1, $this->request( [ 'use_existing_users' => 'on' ] ) );

		remove_filter( 'users_pre_query', '__return_empty_array' );

		$comment = get_comment( $comments[0] );

		$this->assertSame( 0, (int) $comment->user_id );
		$this->assertNotSame( '', $comment->comment_author );
	}

	/**
	 * Request parameters shared by the generation tests.
	 *
	 * @param array $overrides Parameters to replace or add.
	 *
	 * @return array The request data.
	 */
	private function request( array $overrides = [] ): array {
		return array_merge(
			[
				'type'          => 'default',
				'post_types'    => 'post',
				'use_html'      => 'off',
				'html_tags'     => 'p',
				'interval_date' => [
					'min' => '2026-01-01 00:00:00',
					'max' => '2026-01-02 00:00:00',
				],
			],
			$overrides
		);
	}
}
