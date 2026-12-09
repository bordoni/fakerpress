<?php
/**
 * Tests for the Settings page "Erase faked data" request.
 *
 * @since 0.10.1
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin;
use FakerPress\Admin\Erase_Count;
use FakerPress\Admin\View\Settings_View;
use FakerPress\Module\Attachment;
use FakerPress\Module\Comment;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;
use function FakerPress\make;

/**
 * Class SettingsEraseTest
 *
 * Regression coverage for issue #251: in 0.10.0 the React Settings page posted the REST nonce
 * (`wp_rest`) as `_wpnonce`, while `parse_request()` checks `fakerpress.request.settings`, so
 * erasing ended on "The link you followed has expired." and nothing was deleted.
 *
 * @since 0.10.1
 */
class SettingsEraseTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Request globals saved before each test.
	 *
	 * @var array
	 */
	private $saved = [];

	/**
	 * @inheritDoc
	 */
	public function setUp(): void {
		parent::setUp();

		$this->saved = [
			'post'    => $_POST,
			'request' => $_REQUEST,
			'method'  => $_SERVER['REQUEST_METHOD'] ?? null,
		];

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// Queued notices are static; start each test without the earlier ones.
		( new \ReflectionProperty( Admin::class, 'messages' ) )->setValue( null, [] );
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		if ( null === $this->saved['method'] ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->saved['method'];
		}

		parent::tearDown();
	}

	/**
	 * The Settings view's request nonce action is the one `parse_request()` checks.
	 *
	 * @test
	 */
	public function it_should_use_the_settings_request_nonce_action(): void {
		$action = Settings_View::get_request_nonce_action();

		$this->assertSame( 'fakerpress.request.settings', $action );
		$this->assertNotFalse( wp_verify_nonce( wp_create_nonce( $action ), $action ) );
		$this->assertFalse(
			wp_verify_nonce( wp_create_nonce( 'wp_rest' ), $action ),
			'A REST nonce must not pass for the settings request; that was the 0.10.0 bug.'
		);
	}

	/**
	 * A POST carrying the localized request nonce and the phrase erases flagged content.
	 *
	 * @test
	 */
	public function it_should_erase_flagged_posts_with_the_request_nonce(): void {
		$fake_id = static::factory()->post->create();
		update_post_meta( $fake_id, Post::get_flag(), 1 );
		update_post_meta( $fake_id, Post::META_KEY_MODULE, Post::get_slug() );
		$real_id = static::factory()->post->create();

		$this->post_erase( wp_create_nonce( Settings_View::get_request_nonce_action() ) );

		make( Settings_View::class )->parse_request();

		$this->assertNull( get_post( $fake_id ), 'The FakerPress post should be erased.' );
		$this->assertNotNull( get_post( $real_id ), 'Posts FakerPress did not create stay.' );
	}

	/**
	 * Erase removes every flagged type, keeps what the user made, and reports real counts per type.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_erase_attachments_and_report_counts_per_type(): void {
		$fake_post       = static::factory()->post->create();
		$fake_attachment = static::factory()->attachment->create_object( 'fake.png', 0, [ 'post_mime_type' => 'image/png' ] );
		$fake_comment    = static::factory()->comment->create( [ 'comment_post_ID' => $fake_post ] );
		$spam_comment    = static::factory()->comment->create( [ 'comment_approved' => 'spam' ] );
		$fake_user       = static::factory()->user->create();
		$fake_term       = $this->create_flagged_term();
		update_post_meta( $fake_post, Post::get_flag(), 1 );
		update_post_meta( $fake_post, Post::META_KEY_MODULE, Post::get_slug() );
		update_post_meta( $fake_attachment, Attachment::get_flag(), 1 );
		update_post_meta( $fake_attachment, Attachment::$meta_key_original_url, 'https://placehold.co/10' );
		update_comment_meta( $fake_comment, Comment::get_flag(), 1 );
		update_comment_meta( $fake_comment, Comment::META_KEY_MODULE, Comment::get_slug() );
		update_comment_meta( $spam_comment, Comment::get_flag(), 1 );
		update_comment_meta( $spam_comment, Comment::META_KEY_MODULE, Comment::get_slug() );
		update_user_meta( $fake_user, User::get_flag(), 1 );
		$real_post       = static::factory()->post->create();
		$real_attachment = static::factory()->attachment->create_object( 'real.png', 0, [ 'post_mime_type' => 'image/png' ] );
		$real_user       = static::factory()->user->create();
		$real_term       = static::factory()->category->create();

		$counts = make( Settings_View::class )->erase();

		$this->assertEquals(
			[
				'comments'    => new Erase_Count( 2 ),
				'posts'       => new Erase_Count( 1 ),
				'attachments' => new Erase_Count( 1 ),
				'terms'       => new Erase_Count( 1 ),
				'users'       => new Erase_Count( 1 ),
			],
			$counts
		);
		$this->assertNull( get_post( $fake_post ) );
		$this->assertNull( get_comment( $fake_comment ) );
		$this->assertNull( get_comment( $spam_comment ), 'Generated comments marked as spam are erased too.' );
		$this->assertNull( get_post( $fake_attachment ) );
		$this->assertNull( get_term( $fake_term ) );
		$this->assertFalse( get_userdata( $fake_user ) );
		$this->assertNotNull( get_post( $real_post ), 'Posts FakerPress did not create stay.' );
		$this->assertNotNull( get_post( $real_attachment ), 'Attachments FakerPress did not create stay.' );
		$this->assertNotFalse( get_userdata( $real_user ), 'Users FakerPress did not create stay.' );
		$this->assertNotNull( get_term( $real_term ), 'Terms FakerPress did not create stay.' );
	}

	/**
	 * Deletions WordPress refuses, or that return an error, are counted as failed, and the page says so.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_count_and_report_failed_deletions(): void {
		$fake_attachment = static::factory()->attachment->create_object( 'fake.png', 0, [ 'post_mime_type' => 'image/png' ] );
		update_post_meta( $fake_attachment, Attachment::get_flag(), 1 );
		update_post_meta( $fake_attachment, Attachment::$meta_key_original_url, 'https://placehold.co/10' );
		add_filter( 'pre_delete_attachment', '__return_false' );
		// WordPress refuses to delete the default category; a term already deleted by hand is skipped, not failed.
		$default_term = $this->create_flagged_term();
		$gone_term    = $this->create_flagged_term();
		update_option( 'default_category', $default_term );
		wp_delete_term( $gone_term, 'category' );

		// A term in a taxonomy that is no longer registered can't be deleted, and is reported.
		$flagged = get_option( 'fakerpress.module_flag.' . Term::get_slug() );

		$flagged['fp_gone_taxonomy'] = [ 999999 ];
		update_option( 'fakerpress.module_flag.' . Term::get_slug(), $flagged );

		$this->post_erase( wp_create_nonce( Settings_View::get_request_nonce_action() ) );
		$message = make( Settings_View::class )->parse_request();

		$this->assertNotNull( get_post( $fake_attachment ) );
		$this->assertSame( 'success', $message->type );
		$this->assertStringContainsString( '0 attachments', $message->html );

		$errors = array_filter(
			( new \ReflectionProperty( Admin::class, 'messages' ) )->getValue(),
			static function ( $queued ) {
				return $queued->type === 'error';
			}
		);
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'Could not erase 1 attachment and 2 terms.', reset( $errors )->html );
		$this->assertEquals( new Erase_Count( 0, 0, 1 ), make( Settings_View::class )->erase()['attachments'] );
	}

	/**
	 * Generated items kept because people commented on them are reported with that reason, not as failures.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_say_why_items_with_real_comments_were_kept(): void {
		$fake_post       = static::factory()->post->create();
		$fake_attachment = static::factory()->attachment->create_object( 'fake.png', 0, [ 'post_mime_type' => 'image/png' ] );
		update_post_meta( $fake_post, Post::get_flag(), 1 );
		update_post_meta( $fake_post, Post::META_KEY_MODULE, Post::get_slug() );
		update_post_meta( $fake_attachment, Attachment::get_flag(), 1 );
		update_post_meta( $fake_attachment, Attachment::$meta_key_original_url, 'https://placehold.co/10' );
		$comments = [
			static::factory()->comment->create( [ 'comment_post_ID' => $fake_post ] ),
			static::factory()->comment->create( [ 'comment_post_ID' => $fake_attachment ] ),
		];

		// A generated comment next to the real one is still erased.
		$fake_comment = static::factory()->comment->create( [ 'comment_post_ID' => $fake_post ] );
		update_comment_meta( $fake_comment, Comment::get_flag(), 1 );
		update_comment_meta( $fake_comment, Comment::META_KEY_MODULE, Comment::get_slug() );

		$this->post_erase( wp_create_nonce( Settings_View::get_request_nonce_action() ) );
		make( Settings_View::class )->parse_request();

		$messages = ( new \ReflectionProperty( Admin::class, 'messages' ) )->getValue();
		$this->assertEqualsCanonicalizing( [ 'warning', 'success' ], array_column( $messages, 'type' ), 'Nothing failed, so there is no error notice.' );
		$this->assertStringContainsString(
			'Kept 1 post and 1 attachment because of comments not marked as generated by FakerPress. Permanently delete those comments and erase again, or delete the items yourself.',
			implode( '', array_column( $messages, 'html' ) )
		);

		$this->assertNull( get_comment( $fake_comment ) );

		foreach ( $comments as $comment_id ) {
			$this->assertNotNull( get_comment( $comment_id ) );
		}

		$counts = make( Settings_View::class )->erase();
		$this->assertEquals( new Erase_Count( 0, 1, 0 ), $counts['posts'] );
		$this->assertEquals( new Erase_Count( 0, 1, 0 ), $counts['attachments'] );
	}

	/**
	 * Content with nothing but the flag is kept, and reported with that reason, even when it has comments.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_say_why_items_with_a_stray_flag_were_kept(): void {
		$page_id       = static::factory()->post->create( [ 'post_type' => 'page' ] );
		$post_id       = static::factory()->post->create();
		$attachment_id = static::factory()->attachment->create_object( 'real.png', 0, [ 'post_mime_type' => 'image/png' ] );
		static::factory()->comment->create( [ 'comment_post_ID' => $post_id ] );

		foreach ( [ $page_id, $post_id, $attachment_id ] as $id ) {
			update_post_meta( $id, Post::get_flag(), 1 );
		}

		$this->post_erase( wp_create_nonce( Settings_View::get_request_nonce_action() ) );
		make( Settings_View::class )->parse_request();

		$messages = ( new \ReflectionProperty( Admin::class, 'messages' ) )->getValue();
		$this->assertEqualsCanonicalizing( [ 'warning', 'success' ], array_column( $messages, 'type' ) );
		$this->assertStringContainsString( 'Kept 2 posts and 1 attachment that FakerPress may not have generated.', implode( '', array_column( $messages, 'html' ) ) );

		foreach ( [ $page_id, $post_id, $attachment_id ] as $id ) {
			$this->assertNotNull( get_post( $id ) );
		}
	}

	/**
	 * Create a term through the Term module, which flags it the way generation does.
	 *
	 * @since 0.11.0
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

	/**
	 * Fill the request globals the way the Settings page form posts them.
	 *
	 * @param string $nonce Value for `_wpnonce`.
	 *
	 * @return void
	 */
	private function post_erase( string $nonce ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [
			'_wpnonce'   => $nonce,
			'fakerpress' => [
				'erase_phrase' => 'Let it Go!',
				'actions'      => [ 'delete' => '1' ],
			],
		];
		$_REQUEST                  = $_POST;
	}
}
