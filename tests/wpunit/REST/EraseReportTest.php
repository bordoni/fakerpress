<?php
/**
 * Tests for what a whole erase over REST removes, keeps and reports, ported from the Settings form handler it replaced.
 *
 * @since 0.12.1
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Admin\Erase_Count;
use FakerPress\Admin\View\Settings_View;
use FakerPress\Module\Attachment;
use FakerPress\Module\Comment;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;
use FakerPress\Tests\Traits\Erases_Over_REST;

/**
 * Class EraseReportTest
 *
 * @since 0.12.1
 */
class EraseReportTest extends \Codeception\TestCase\WPTestCase {
	use Erases_Over_REST;

	/**
	 * @inheritDoc
	 */
	public function setUp(): void {
		parent::setUp();

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * The Settings view still checks its own request nonce for the posts it handles, and a REST nonce does not pass.
	 *
	 * @test
	 */
	public function it_should_use_the_settings_request_nonce_action(): void {
		$action = Settings_View::get_request_nonce_action();

		$this->assertSame( 'fakerpress.request.settings', $action );
		$this->assertNotFalse( wp_verify_nonce( wp_create_nonce( $action ), $action ) );
		$this->assertFalse( wp_verify_nonce( wp_create_nonce( 'wp_rest' ), $action ) );
	}

	/**
	 * Erase removes every flagged type, keeps what the user made, and reports real counts per type.
	 *
	 * Comments go first, so a generated comment on a generated post counts as a comment.
	 *
	 * @test
	 */
	public function it_should_erase_every_type_and_report_counts_per_type(): void {
		$fake_post       = $this->flag_post( static::factory()->post->create() );
		$fake_attachment = $this->flag_attachment();
		$fake_comment    = $this->flag_comment( static::factory()->comment->create( [ 'comment_post_ID' => $fake_post ] ) );
		$spam_comment    = $this->flag_comment( static::factory()->comment->create( [ 'comment_approved' => 'spam' ] ) );
		$fake_user       = static::factory()->user->create();
		$fake_term       = $this->create_flagged_term();
		update_user_meta( $fake_user, User::get_flag(), 1 );
		$real_post       = static::factory()->post->create();
		$real_attachment = static::factory()->attachment->create_object( 'real.png', 0, [ 'post_mime_type' => 'image/png' ] );
		$real_user       = static::factory()->user->create();
		$real_term       = static::factory()->category->create();

		$this->assertEquals(
			[
				'comments'    => new Erase_Count( 2 ),
				'posts'       => new Erase_Count( 1 ),
				'attachments' => new Erase_Count( 1 ),
				'terms'       => new Erase_Count( 1 ),
				'users'       => new Erase_Count( 1 ),
			],
			$this->erase_all( [ 'batch_size' => 1 ] )
		);
		$this->assertNull( get_post( $fake_post ) );
		$this->assertNull( get_comment( $fake_comment ) );
		$this->assertNull( get_comment( $spam_comment ), 'Generated comments marked as spam are erased too.' );
		$this->assertNull( get_post( $fake_attachment ) );
		$this->assertNull( get_term( $fake_term ) );
		// On Multisite, wp_delete_user() only removes the user from this site.
		$this->assertFalse( is_multisite() ? is_user_member_of_blog( $fake_user ) : get_userdata( $fake_user ) );
		$this->assertNotNull( get_post( $real_post ) );
		$this->assertNotNull( get_post( $real_attachment ) );
		$this->assertNotFalse( get_userdata( $real_user ) );
		$this->assertNotNull( get_term( $real_term ) );
	}

	/**
	 * Deletions WordPress refuses are counted as failed; a term already deleted by hand is dropped, not failed.
	 *
	 * @test
	 */
	public function it_should_count_failed_deletions(): void {
		$attachment = $this->flag_attachment();
		add_filter( 'pre_delete_attachment', '__return_false' );

		// WordPress refuses to delete the default category.
		$default_term = $this->create_flagged_term();
		$gone_term    = $this->create_flagged_term();
		update_option( 'default_category', $default_term );
		wp_delete_term( $gone_term, 'category' );

		// A term in a taxonomy that is no longer registered can't be deleted.
		$flagged                     = Term::fetch();
		$flagged['fp_gone_taxonomy'] = [ 999999 ];
		update_option( 'fakerpress.module_flag.' . Term::get_slug(), $flagged );

		$counts = $this->erase_all();

		$this->assertEquals( new Erase_Count( 0, 0, 1 ), $counts['attachments'] );
		$this->assertEquals( new Erase_Count( 0, 0, 2 ), $counts['terms'] );
		$this->assertNotNull( get_post( $attachment ) );
		$this->assertNotNull( get_term( $default_term ) );
		$this->assertSame(
			[
				'category'         => [ $default_term ],
				'fp_gone_taxonomy' => [ 999999 ],
			],
			Term::fetch(),
			'Failed terms stay listed so a later erase retries them; the gone one is dropped.'
		);
	}

	/**
	 * Generated posts and attachments with comments people wrote are kept and counted as kept; generated comments
	 * next to them are still erased.
	 *
	 * @test
	 */
	public function it_should_keep_items_with_real_comments(): void {
		$post       = $this->flag_post( static::factory()->post->create() );
		$attachment = $this->flag_attachment();
		$real       = [
			static::factory()->comment->create( [ 'comment_post_ID' => $post ] ),
			static::factory()->comment->create( [ 'comment_post_ID' => $attachment ] ),
		];
		$generated  = $this->flag_comment( static::factory()->comment->create( [ 'comment_post_ID' => $post ] ) );

		$counts = $this->erase_all();

		$this->assertEquals( new Erase_Count( 1 ), $counts['comments'] );
		$this->assertEquals( new Erase_Count( 0, 1 ), $counts['posts'] );
		$this->assertEquals( new Erase_Count( 0, 1 ), $counts['attachments'] );
		$this->assertNull( get_comment( $generated ) );

		foreach ( $real as $comment_id ) {
			$this->assertNotNull( get_comment( $comment_id ) );
		}
	}

	/**
	 * Content with nothing but the flag is unconfirmed, even when it also has comments people wrote.
	 *
	 * @test
	 */
	public function it_should_report_stray_flags_as_unconfirmed_before_kept(): void {
		$page_id       = static::factory()->post->create( [ 'post_type' => 'page' ] );
		$post_id       = static::factory()->post->create();
		$attachment_id = static::factory()->attachment->create_object( 'real.png', 0, [ 'post_mime_type' => 'image/png' ] );
		static::factory()->comment->create( [ 'comment_post_ID' => $post_id ] );

		foreach ( [ $page_id, $post_id, $attachment_id ] as $id ) {
			update_post_meta( $id, Post::get_flag(), 1 );
		}

		$counts = $this->erase_all();

		$this->assertEquals( new Erase_Count( 0, 0, 0, 2 ), $counts['posts'] );
		$this->assertEquals( new Erase_Count( 0, 0, 0, 1 ), $counts['attachments'] );

		foreach ( [ $page_id, $post_id, $attachment_id ] as $id ) {
			$this->assertNotNull( get_post( $id ) );
		}
	}

	/**
	 * Flag a post the way the Posts module does.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return int The post ID.
	 */
	private function flag_post( int $post_id ): int {
		update_post_meta( $post_id, Post::get_flag(), 1 );
		update_post_meta( $post_id, Post::META_KEY_MODULE, Post::get_slug() );

		return $post_id;
	}

	/**
	 * Create an attachment flagged the way the Attachments module does.
	 *
	 * @return int The attachment ID.
	 */
	private function flag_attachment(): int {
		$attachment_id = static::factory()->attachment->create_object( 'fake.png', 0, [ 'post_mime_type' => 'image/png' ] );
		update_post_meta( $attachment_id, Attachment::get_flag(), 1 );
		update_post_meta( $attachment_id, Attachment::$meta_key_original_url, 'https://placehold.co/10' );

		return $attachment_id;
	}

	/**
	 * Flag a comment the way the Comments module does.
	 *
	 * @param int $comment_id Comment ID.
	 *
	 * @return int The comment ID.
	 */
	private function flag_comment( int $comment_id ): int {
		update_comment_meta( $comment_id, Comment::get_flag(), 1 );
		update_comment_meta( $comment_id, Comment::META_KEY_MODULE, Comment::get_slug() );

		return $comment_id;
	}

	/**
	 * Create a term through the Term module, which flags it the way generation does.
	 *
	 * @return int The term ID.
	 */
	private function create_flagged_term(): int {
		$module = new Term();

		return (int) $module->filter_save_response(
			null,
			[
				'name'        => 'FP Erase ' . wp_generate_password( 6, false ),
				'taxonomy'    => 'category',
				'description' => '',
				'parent_term' => 0,
			],
			$module
		);
	}
}
