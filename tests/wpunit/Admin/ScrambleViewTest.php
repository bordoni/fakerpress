<?php
/**
 * Tests for the Scramble users request.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin;
use FakerPress\Admin\View\Scramble_View;
use FakerPress\Module\User;
use function FakerPress\make;

/**
 * Class ScrambleViewTest
 *
 * Covers the destructive action in Scramble_View: the typed phrase gate, the
 * current-admin and FakerPress-user exclusions, idempotent re-runs, and that
 * real (non-admin) users are scrambled without touching login or password.
 *
 * @since 0.11.0
 */
class ScrambleViewTest extends \Codeception\TestCase\WPTestCase {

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
			'get'     => $_GET,
			'post'    => $_POST,
			'request' => $_REQUEST,
			'method'  => $_SERVER['REQUEST_METHOD'] ?? null,
		];

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_GET     = $this->saved['get'];
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		unset( $_SERVER['REQUEST_METHOD'] );

		if ( $this->saved['method'] !== null ) {
			$_SERVER['REQUEST_METHOD'] = $this->saved['method'];
		}

		parent::tearDown();
	}

	/**
	 * A wrong phrase leaves every user untouched.
	 *
	 * @test
	 */
	public function it_should_not_scramble_with_a_wrong_phrase(): void {
		$user_id = $this->create_real_user();

		$before_first = get_user_meta( $user_id, 'first_name', true );
		$before_email = get_userdata( $user_id )->user_email;

		$this->run_scramble( 'hello' );

		$this->assertSame( $before_first, get_user_meta( $user_id, 'first_name', true ) );
		$this->assertSame( $before_email, get_userdata( $user_id )->user_email );
		$this->assertFalse( (bool) get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );
	}

	/**
	 * Names and email change, login and password do not.
	 *
	 * @test
	 */
	public function it_should_scramble_names_and_email_but_keep_login_and_password(): void {
		$user_id = $this->create_real_user();

		$before_first = get_user_meta( $user_id, 'first_name', true );
		$before_last  = get_user_meta( $user_id, 'last_name', true );
		$before_user  = get_userdata( $user_id );

		$this->run_scramble();

		$after_first = get_user_meta( $user_id, 'first_name', true );
		$after_last  = get_user_meta( $user_id, 'last_name', true );
		$after_user  = get_userdata( $user_id );

		$this->assertNotSame( $before_first, $after_first );
		$this->assertNotSame( $before_last, $after_last );
		$this->assertNotSame( $before_user->user_email, $after_user->user_email );
		$this->assertSame( $after_first . ' ' . $after_last, $after_user->display_name );
		$this->assertNotSame( $before_user->user_nicename, $after_user->user_nicename, 'The public author slug must be anonymized too.' );

		$this->assertSame( $before_user->user_login, $after_user->user_login, 'Changing user_login would break logins.' );
		$this->assertSame( $before_user->user_pass, $after_user->user_pass, 'The password must stay untouched.' );

		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );
	}

	/**
	 * The other personal fields WordPress keeps about a user are cleared, and the user's comments are scrambled.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_clear_the_other_personal_fields_and_scramble_the_users_comments(): void {
		$user_id = $this->create_real_user();
		wp_update_user(
			[
				'ID'          => $user_id,
				'user_url'    => 'https://real-person.test',
				'description' => 'Born in Lisbon, works at Company.',
			]
		);
		\WP_Session_Tokens::get_instance( $user_id )->create( time() + DAY_IN_SECONDS );
		update_user_meta( $user_id, '_new_email', [ 'newemail' => 'new.real@company.test' ] );

		$comment = [
			'comment_author'       => 'Realfirst Reallast',
			'comment_author_email' => 'real.person@example.org',
			'comment_author_url'   => 'https://real-person.test',
			'comment_author_IP'    => '203.0.113.7',
			'comment_agent'        => 'RealBrowser/1.0',
		];
		$own     = static::factory()->comment->create( $comment + [ 'user_id' => $user_id ] );
		$spam    = static::factory()->comment->create(
			$comment + [
				'user_id'          => $user_id,
				'comment_approved' => 'spam',
			]
		);
		$visitor = static::factory()->comment->create( $comment );

		$this->assertNotEmpty( get_user_meta( $user_id, 'session_tokens', true ) );

		$this->run_scramble();

		$user = get_userdata( $user_id );

		$this->assertSame( '', $user->user_url );
		$this->assertSame( '', $user->description );
		$this->assertSame( '', get_user_meta( $user_id, 'session_tokens', true ) );
		$this->assertSame( '', get_user_meta( $user_id, '_new_email', true ) );

		foreach ( [ $own, $spam ] as $comment_id ) {
			$stored = get_comment( $comment_id );

			$this->assertSame( $user->display_name, $stored->comment_author );
			$this->assertSame( $user->user_email, $stored->comment_author_email );
			$this->assertSame( '', $stored->comment_author_url );
			$this->assertSame( '', $stored->comment_author_IP );
			$this->assertSame( '', $stored->comment_agent );
		}

		$this->assertSame( '203.0.113.7', get_comment( $visitor )->comment_author_IP, 'Comments not linked to the account are left alone.' );
	}

	/**
	 * A user scrambled by 0.11.0, which left the website, biography and comments, is scrambled once more.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_scramble_again_a_user_scrambled_by_the_first_release(): void {
		$user_id = $this->create_real_user();
		wp_update_user(
			[
				'ID'          => $user_id,
				'description' => 'Born in Lisbon, works at Company.',
			]
		);
		update_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, 1 );

		$this->run_scramble();

		$this->assertSame( '', get_userdata( $user_id )->description );
		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );

		$email = get_userdata( $user_id )->user_email;
		$this->run_scramble();

		$this->assertSame( $email, get_userdata( $user_id )->user_email, 'A user scrambled by this release is left alone.' );
	}

	/**
	 * A user whose sessions or pending email change could not be removed is not marked as scrambled.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_leave_a_user_eligible_when_sessions_or_the_pending_email_stay(): void {
		$user_id = $this->create_real_user();

		foreach ( [ 'session_tokens', '_new_email' ] as $kept ) {
			// The run before removed the one it was not stopped from removing.
			\WP_Session_Tokens::get_instance( $user_id )->create( time() + DAY_IN_SECONDS );
			update_user_meta( $user_id, '_new_email', [ 'newemail' => 'new.real@company.test' ] );

			$block = static function ( $check, $object_id, $meta_key ) use ( $kept ) {
				return $meta_key === $kept ? false : $check;
			};
			add_filter( 'delete_user_metadata', $block, 10, 3 );

			try {
				$this->run_scramble();
			} finally {
				remove_filter( 'delete_user_metadata', $block, 10 );
			}

			$this->assertSame( '', get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ), $kept );
		}

		$this->run_scramble();

		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );
		$this->assertSame( '', get_user_meta( $user_id, 'session_tokens', true ) );
		$this->assertSame( '', get_user_meta( $user_id, '_new_email', true ) );
	}

	/**
	 * A user whose comments could not be changed is not marked as scrambled, so the next run tries again.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_leave_a_user_eligible_when_the_comments_could_not_be_changed(): void {
		global $wpdb;

		$user_id    = $this->create_real_user();
		$comment_id = static::factory()->comment->create(
			[
				'user_id'           => $user_id,
				'comment_author_IP' => '203.0.113.7',
			]
		);

		// A failed write, then a failed read: neither may count as done.
		$breaks = [
			"UPDATE `{$wpdb->comments}`"                  => '',
			"SELECT comment_ID FROM {$wpdb->comments} WHERE" => 'SELECT comment_ID FROM',
		];

		foreach ( $breaks as $start => $broken ) {
			$block = static function ( $query ) use ( $start, $broken ) {
				return str_starts_with( $query, $start ) ? $broken : $query;
			};
			add_filter( 'query', $block );
			$suppressed = $wpdb->suppress_errors( true );

			try {
				$this->run_scramble();
			} finally {
				$wpdb->suppress_errors( $suppressed );
				remove_filter( 'query', $block );
			}

			$this->assertSame( '', get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ), $start );
			$this->assertSame( '203.0.113.7', get_comment( $comment_id )->comment_author_IP, $start );
		}

		$this->run_scramble();

		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );
		$this->assertSame( '', get_comment( $comment_id )->comment_author_IP );
	}

	/**
	 * The admin running the action is never scrambled.
	 *
	 * @test
	 */
	public function it_should_not_scramble_the_current_admin(): void {
		$admin_id = get_current_user_id();

		$before_first = get_user_meta( $admin_id, 'first_name', true );
		$before_email = get_userdata( $admin_id )->user_email;

		$this->run_scramble();

		$this->assertSame( $before_first, get_user_meta( $admin_id, 'first_name', true ) );
		$this->assertSame( $before_email, get_userdata( $admin_id )->user_email );
		$this->assertFalse( (bool) get_user_meta( $admin_id, Scramble_View::SCRAMBLED_FLAG, true ) );
	}

	/**
	 * Users generated by FakerPress already carry fake data and are skipped.
	 *
	 * @test
	 */
	public function it_should_skip_fakerpress_generated_users(): void {
		$user_id = $this->create_real_user();
		update_user_meta( $user_id, User::get_flag(), 1 );

		$before_first = get_user_meta( $user_id, 'first_name', true );
		$before_email = get_userdata( $user_id )->user_email;

		$this->run_scramble();

		$this->assertSame( $before_first, get_user_meta( $user_id, 'first_name', true ) );
		$this->assertSame( $before_email, get_userdata( $user_id )->user_email );
		$this->assertFalse( (bool) get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );
	}

	/**
	 * A second run does not touch users scrambled by the first one.
	 *
	 * @test
	 */
	public function it_should_skip_already_scrambled_users_on_a_second_run(): void {
		$user_id = $this->create_real_user();

		$this->run_scramble();

		$first_first = get_user_meta( $user_id, 'first_name', true );
		$first_email = get_userdata( $user_id )->user_email;

		$this->assertNotSame( 'Realfirst', $first_first, 'The first run must scramble the user.' );
		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );

		$this->run_scramble();

		$this->assertSame( $first_first, get_user_meta( $user_id, 'first_name', true ) );
		$this->assertSame( $first_email, get_userdata( $user_id )->user_email );
	}

	/**
	 * Changing the email must not notify the user's old, real address.
	 *
	 * @test
	 */
	public function it_should_not_email_real_addresses_when_changing_emails(): void {
		$user_id = $this->create_real_user();

		$mails   = [];
		$capture = static function ( $return, $atts ) use ( &$mails ) {
			$mails[] = $atts;

			return true;
		};

		add_filter( 'pre_wp_mail', $capture, 10, 2 );

		$this->run_scramble();

		remove_filter( 'pre_wp_mail', $capture, 10 );

		$this->assertSame( [], $mails, 'Scrambling must not email real addresses.' );
		$this->assertNotSame( 'real.person@example.org', get_userdata( $user_id )->user_email, 'The email must still be scrambled.' );
		$this->assertFalse( has_filter( 'send_email_change_email' ), 'The email-change suppression filter must be removed after the run.' );
	}

	/**
	 * Users the current user cannot edit are skipped (multisite safety).
	 *
	 * @test
	 */
	public function it_should_skip_users_the_current_user_cannot_edit(): void {
		$user_id = $this->create_real_user();

		$before_email = get_userdata( $user_id )->user_email;

		$deny = static function ( $caps, $cap, $user, $args ) use ( $user_id ) {
			if ( $cap === 'edit_user' && isset( $args[0] ) && (int) $args[0] === $user_id ) {
				return [ 'do_not_allow' ];
			}

			return $caps;
		};

		add_filter( 'map_meta_cap', $deny, 10, 4 );

		$this->run_scramble();

		remove_filter( 'map_meta_cap', $deny, 10 );

		$this->assertSame( $before_email, get_userdata( $user_id )->user_email );
		$this->assertFalse( (bool) get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );
	}

	/**
	 * A suppression registered elsewhere is not removed by the run.
	 *
	 * @test
	 */
	public function it_should_preserve_pre_existing_email_suppression(): void {
		$this->create_real_user();

		add_filter( 'send_email_change_email', '__return_false' );

		$this->run_scramble();

		$this->assertNotFalse( has_filter( 'send_email_change_email', '__return_false' ) );

		remove_filter( 'send_email_change_email', '__return_false' );
	}

	/**
	 * A full page of uneditable users does not block the users behind it.
	 *
	 * @test
	 */
	public function it_should_advance_past_a_full_page_of_denied_users(): void {
		global $wpdb;

		$now  = current_time( 'mysql', true );
		$rows = [];

		for ( $i = 1; $i <= Scramble_View::BATCH_LIMIT; $i++ ) {
			$login  = sprintf( 'aaa-denied-%04d', $i );
			$rows[] = $wpdb->prepare(
				'(%s, %s, %s, %s, %s, %s, %s)',
				$login,
				'hashed-password',
				$login,
				$login . '@example.org',
				'',
				$now,
				$login
			);
		}

		$wpdb->query(
			"INSERT INTO {$wpdb->users} (user_login, user_pass, user_nicename, user_email, user_url, user_registered, display_name) VALUES " . implode( ',', $rows )
		);

		$denied_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login = %s", 'aaa-denied-0001' ) );
		$target_id = $this->create_real_user( 'zzz-real-person', 'zzz-real-person@example.org' );

		$denied_email = get_userdata( $denied_id )->user_email;

		$this->assertSame( Scramble_View::BATCH_LIMIT, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'aaa-denied-%'" ), 'The denied fixtures must fill one full page.' );
		$this->assertSame( 'aaa-denied-0001@example.org', $denied_email );

		$deny_all_but_target = static function ( $caps, $cap, $user, $args ) use ( $target_id ) {
			if ( $cap === 'edit_user' && isset( $args[0] ) && (int) $args[0] !== $target_id ) {
				return [ 'do_not_allow' ];
			}

			return $caps;
		};

		add_filter( 'map_meta_cap', $deny_all_but_target, 10, 4 );

		$this->run_scramble();

		remove_filter( 'map_meta_cap', $deny_all_but_target, 10 );

		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $target_id, Scramble_View::SCRAMBLED_FLAG, true ), 'The editable user behind a full page of denied users must be scrambled.' );
		$this->assertNotSame( 'Realfirst', get_user_meta( $target_id, 'first_name', true ) );
		$this->assertSame( $denied_email, get_userdata( $denied_id )->user_email, 'Users the current account cannot edit must not change.' );
	}

	/**
	 * The scan budget stops a run, and the next run resumes past it.
	 *
	 * @test
	 */
	public function it_should_resume_after_the_scan_limit(): void {
		global $wpdb;

		$now  = current_time( 'mysql', true );
		$rows = [];

		for ( $i = 1; $i <= Scramble_View::SCAN_LIMIT; $i++ ) {
			$login  = sprintf( 'aaa-denied-%04d', $i );
			$rows[] = $wpdb->prepare(
				'(%s, %s, %s, %s, %s, %s, %s)',
				$login,
				'hashed-password',
				$login,
				$login . '@example.org',
				'',
				$now,
				$login
			);
		}

		$wpdb->query(
			"INSERT INTO {$wpdb->users} (user_login, user_pass, user_nicename, user_email, user_url, user_registered, display_name) VALUES " . implode( ',', $rows )
		);

		$target_id = $this->create_real_user( 'zzz-real-person', 'zzz-real-person@example.org' );

		$this->assertSame( Scramble_View::SCAN_LIMIT, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'aaa-denied-%'" ) );

		$deny_all_but_target = static function ( $caps, $cap, $user, $args ) use ( $target_id ) {
			if ( $cap === 'edit_user' && isset( $args[0] ) && (int) $args[0] !== $target_id ) {
				return [ 'do_not_allow' ];
			}

			return $caps;
		};

		add_filter( 'map_meta_cap', $deny_all_but_target, 10, 4 );

		$this->run_scramble();

		$this->assertSame( '', get_user_meta( $target_id, Scramble_View::SCRAMBLED_FLAG, true ), 'The scan limit must stop the first run before the target.' );

		$this->run_scramble();

		remove_filter( 'map_meta_cap', $deny_all_but_target, 10 );

		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $target_id, Scramble_View::SCRAMBLED_FLAG, true ), 'The next run must resume past the scanned prefix.' );
	}

	/**
	 * Exactly one scan of uneditable users ends the run, and a stale cursor starts over from the top.
	 *
	 * @test
	 */
	public function it_should_finish_a_full_scan_of_denied_users_and_restart_a_stale_cursor(): void {
		global $wpdb;

		$now  = current_time( 'mysql', true );
		$rows = [];

		// The default admin plus these users make exactly SCAN_LIMIT candidates.
		for ( $i = 1; $i <= Scramble_View::SCAN_LIMIT - 1; $i++ ) {
			$login  = sprintf( 'aaa-denied-%04d', $i );
			$rows[] = $wpdb->prepare(
				'(%s, %s, %s, %s, %s, %s, %s)',
				$login,
				'hashed-password',
				$login,
				$login . '@example.org',
				'',
				$now,
				$login
			);
		}

		$wpdb->query(
			"INSERT INTO {$wpdb->users} (user_login, user_pass, user_nicename, user_email, user_url, user_registered, display_name) VALUES " . implode( ',', $rows )
		);

		$first_id     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login = %s", 'aaa-denied-0001' ) );
		$before_email = get_userdata( $first_id )->user_email;

		$deny_everyone = static function ( $caps, $cap ) {
			if ( $cap === 'edit_user' ) {
				return [ 'do_not_allow' ];
			}

			return $caps;
		};

		add_filter( 'map_meta_cap', $deny_everyone, 10, 2 );

		for ( $run = 1; $run <= 2; $run++ ) {
			$this->run_scramble();

			$this->assertSame( $before_email, get_userdata( $first_id )->user_email );
			$this->assertStringContainsString( 'No users could be scrambled', implode( ' ', $this->messages() ), "Run {$run} must report that it checked every user." );
			$this->assertFalse( get_user_option( Scramble_View::CURSOR_META ), "Run {$run} must clear the cursor." );
		}

		remove_filter( 'map_meta_cap', $deny_everyone, 10 );

		// A cursor past every remaining candidate, as if those users changed since the last run.
		$last_id = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->users}" );
		update_user_option( get_current_user_id(), Scramble_View::CURSOR_META, $last_id );

		$this->run_scramble();

		$this->assertNotSame( $before_email, get_userdata( $first_id )->user_email, 'A stale cursor must start over from the top.' );
	}

	/**
	 * Only accounts with the page capability can run the action.
	 *
	 * @test
	 */
	public function it_should_not_scramble_without_the_page_capability(): void {
		$user_id      = $this->create_real_user();
		$before_email = get_userdata( $user_id )->user_email;

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->run_scramble();

		$this->assertSame( $before_email, get_userdata( $user_id )->user_email );
		$this->assertSame( '', get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ) );
		$this->assertStringContainsString( 'You do not have the permissions', implode( ' ', $this->messages() ) );
	}

	/**
	 * A user whose update keeps failing is retried, then left unflagged and eligible.
	 *
	 * @test
	 */
	public function it_should_retry_and_leave_failed_users_eligible(): void {
		$user_id      = $this->create_real_user();
		$before_email = get_userdata( $user_id )->user_email;
		$taken_email  = get_userdata( get_current_user_id() )->user_email;

		// Leave the target as the only candidate, so attempts count one user.
		update_user_meta( 1, Scramble_View::SCRAMBLED_FLAG, Scramble_View::SCRAMBLED_VERSION );

		$attempts = 0;
		$collide  = static function () use ( &$attempts, $taken_email ) {
			++$attempts;

			return $taken_email;
		};

		add_filter( 'pre_user_email', $collide );

		$this->run_scramble();

		remove_filter( 'pre_user_email', $collide );

		$this->assertSame( Scramble_View::EMAIL_RETRIES, $attempts, 'Each colliding email must be retried up to the limit.' );
		$this->assertSame( $before_email, get_userdata( $user_id )->user_email );
		$this->assertSame( '', get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ), 'A failed user must stay eligible.' );
		$this->assertStringContainsString( 'could not be scrambled', implode( ' ', $this->messages() ) );

		$this->run_scramble();

		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ), 'The next run must scramble the user once the update works.' );
	}

	/**
	 * With exactly one batch of candidates, a denied user is counted once and the run finishes.
	 *
	 * @test
	 */
	public function it_should_finish_a_table_of_exactly_one_batch(): void {
		global $wpdb;

		$now  = current_time( 'mysql', true );
		$rows = [];

		// The default admin plus these users make exactly BATCH_LIMIT candidates.
		for ( $i = 1; $i <= Scramble_View::BATCH_LIMIT - 1; $i++ ) {
			$login  = sprintf( 'aaa-batch-%04d', $i );
			$rows[] = $wpdb->prepare(
				'(%s, %s, %s, %s, %s, %s, %s)',
				$login,
				'hashed-password',
				$login,
				$login . '@example.org',
				'',
				$now,
				$login
			);
		}

		$wpdb->query(
			"INSERT INTO {$wpdb->users} (user_login, user_pass, user_nicename, user_email, user_url, user_registered, display_name) VALUES " . implode( ',', $rows )
		);

		$denied_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login = %s", 'aaa-batch-0001' ) );

		$deny_one = static function ( $caps, $cap, $user, $args ) use ( $denied_id ) {
			if ( $cap === 'edit_user' && isset( $args[0] ) && (int) $args[0] === $denied_id ) {
				return [ 'do_not_allow' ];
			}

			return $caps;
		};

		add_filter( 'map_meta_cap', $deny_one, 10, 4 );

		$this->run_scramble();

		$messages = implode( ' ', $this->messages() );
		$this->assertStringContainsString( 'Successfully scrambled 499 users.', $messages );
		$this->assertStringContainsString( '1 user cannot be edited by your account', $messages, 'The denied user must be counted once.' );
		$this->assertStringNotContainsString( 'run again', $messages );
		$this->assertFalse( get_user_option( Scramble_View::CURSOR_META ), 'A finished run must clear the cursor.' );

		$this->run_scramble();

		remove_filter( 'map_meta_cap', $deny_one, 10 );

		$this->assertStringContainsString( 'No users could be scrambled', implode( ' ', $this->messages() ), 'The next run must report that it is done.' );
		$this->assertFalse( get_user_option( Scramble_View::CURSOR_META ) );
	}

	/**
	 * An account that cannot edit users is told so before anything is checked.
	 *
	 * @test
	 */
	public function it_should_refuse_accounts_that_cannot_edit_users(): void {
		$user_id      = $this->create_real_user();
		$before_email = get_userdata( $user_id )->user_email;

		$deny = static function ( $caps, $cap ) {
			return $cap === 'edit_users' ? [ 'do_not_allow' ] : $caps;
		};

		add_filter( 'map_meta_cap', $deny, 10, 2 );

		$this->run_scramble();

		remove_filter( 'map_meta_cap', $deny, 10 );

		$this->assertSame( $before_email, get_userdata( $user_id )->user_email );
		$this->assertStringContainsString( 'cannot edit other users', implode( ' ', $this->messages() ) );
		$this->assertFalse( get_user_option( Scramble_View::CURSOR_META ) );
	}

	/**
	 * More uneditable users than one run checks still ends, and clears the cursor.
	 *
	 * @test
	 */
	public function it_should_finish_when_more_users_than_the_scan_limit_cannot_be_edited(): void {
		global $wpdb;

		$now  = current_time( 'mysql', true );
		$rows = [];

		// The default admin plus these users make SCAN_LIMIT + 1 candidates.
		for ( $i = 1; $i <= Scramble_View::SCAN_LIMIT; $i++ ) {
			$login  = sprintf( 'aaa-denied-%04d', $i );
			$rows[] = $wpdb->prepare(
				'(%s, %s, %s, %s, %s, %s, %s)',
				$login,
				'hashed-password',
				$login,
				$login . '@example.org',
				'',
				$now,
				$login
			);
		}

		$wpdb->query(
			"INSERT INTO {$wpdb->users} (user_login, user_pass, user_nicename, user_email, user_url, user_registered, display_name) VALUES " . implode( ',', $rows )
		);

		$deny_everyone = static function ( $caps, $cap ) {
			return $cap === 'edit_user' ? [ 'do_not_allow' ] : $caps;
		};

		add_filter( 'map_meta_cap', $deny_everyone, 10, 2 );

		$this->run_scramble();

		$this->assertStringContainsString( 'run again', implode( ' ', $this->messages() ) );

		$this->run_scramble();

		remove_filter( 'map_meta_cap', $deny_everyone, 10 );

		$messages = implode( ' ', $this->messages() );
		$this->assertStringContainsString( '1 user cannot be edited by your account', $messages, 'The second run must check only the user left.' );
		$this->assertStringContainsString( 'No users could be scrambled', $messages );
		$this->assertFalse( get_user_option( Scramble_View::CURSOR_META ), 'The run that reaches the end must clear the cursor.' );
	}

	/**
	 * A write that does not store the fake values, or a flag that does not save, leaves the user eligible.
	 *
	 * @test
	 */
	public function it_should_not_flag_users_whose_values_or_flag_did_not_save(): void {
		$user_id = $this->create_real_user();

		// Leave the target as the only candidate.
		update_user_meta( 1, Scramble_View::SCRAMBLED_FLAG, Scramble_View::SCRAMBLED_VERSION );

		$rename = static function () {
			return 'Someone Else';
		};

		add_filter( 'pre_user_display_name', $rename );

		$this->run_scramble();

		remove_filter( 'pre_user_display_name', $rename );

		$this->assertSame( '', get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ), 'A display name that did not store must not flag the user.' );
		$this->assertStringContainsString( '1 user could not be scrambled', implode( ' ', $this->messages() ) );

		$block_flag = static function ( $check, $object_id, $meta_key ) {
			return $meta_key === Scramble_View::SCRAMBLED_FLAG ? false : $check;
		};

		add_filter( 'update_user_metadata', $block_flag, 10, 3 );

		$this->run_scramble();

		remove_filter( 'update_user_metadata', $block_flag, 10 );

		$this->assertSame( '', get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ), 'A flag that did not save must leave the user eligible.' );
		$this->assertStringContainsString( '1 user could not be scrambled', implode( ' ', $this->messages() ) );

		$this->run_scramble();

		$this->assertSame( (string) Scramble_View::SCRAMBLED_VERSION, get_user_meta( $user_id, Scramble_View::SCRAMBLED_FLAG, true ), 'The next working run must scramble the user.' );
	}

	/**
	 * The messages queued by the last run, as text.
	 *
	 * @return string[]
	 */
	private function messages(): array {
		$property = new \ReflectionProperty( Admin::class, 'messages' );
		$property->setAccessible( true );

		return array_map(
			static function ( $message ) {
				return wp_strip_all_tags( $message->html );
			},
			$property->getValue()
		);
	}

	/**
	 * Create a real user with recognizable values to detect changes.
	 *
	 * @param string $login Login for the user.
	 * @param string $email Email for the user.
	 *
	 * @return int User ID.
	 */
	private function create_real_user( string $login = 'real-person', string $email = 'real.person@example.org' ): int {
		return static::factory()->user->create(
			[
				'role'         => 'subscriber',
				'user_login'   => $login,
				'user_pass'    => 'original-password-123',
				'user_email'   => $email,
				'first_name'   => 'Realfirst',
				'last_name'    => 'Reallast',
				'display_name' => 'Realfirst Reallast',
				'nickname'     => 'Realfirst',
			]
		);
	}

	/**
	 * Submit the Scramble form and run the view request handler.
	 *
	 * @param string $phrase Value for the confirmation field.
	 *
	 * @return void
	 */
	private function run_scramble( string $phrase = 'Scramble' ): void {
		$_GET                      = [];
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [
			'_wpnonce'   => wp_create_nonce( Scramble_View::get_request_nonce_action() ),
			'fakerpress' => [
				'scramble_phrase' => $phrase,
				'actions'         => [ 'scramble' => '1' ],
			],
		];
		$_REQUEST                  = $_POST;

		$property = new \ReflectionProperty( Admin::class, 'messages' );
		$property->setAccessible( true );
		$property->setValue( null, [] );

		make( Scramble_View::class )->parse_request();
	}
}
