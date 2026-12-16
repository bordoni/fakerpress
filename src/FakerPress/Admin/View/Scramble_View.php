<?php
/**
 * Scramble admin view.
 *
 * @since 0.11.0
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin;
use FakerPress\Module\User;
use FakerPress\ThirdParty\Faker\Factory as Faker_Factory;
use FakerPress\ThirdParty\Faker\Generator;
use WP_User_Query;
use function FakerPress\get_request_var;

defined( 'ABSPATH' ) || exit;

/**
 * Class Scramble_View.
 *
 * Replaces the names and emails of existing (real) users with realistic fake
 * data, so a cloned site can be demoed without exposing real customer info.
 *
 * @since 0.11.0
 * @since 0.12.0 Also clears the website, bio, sessions and pending email change, and scrambles the user's comments.
 *
 * @package FakerPress\Admin\View
 */
class Scramble_View extends Abstract_View {

	/**
	 * Maximum users scrambled in a single run. Protects against timing out on
	 * very large user tables; remaining users are eligible on the next run.
	 *
	 * @since 0.11.0
	 */
	const BATCH_LIMIT = 500;

	/**
	 * Maximum users examined in a single run. The batch limit only bounds
	 * successful updates; this bounds request time when many candidates cannot
	 * be processed.
	 *
	 * @since 0.11.0
	 */
	const SCAN_LIMIT = self::BATCH_LIMIT * 2;

	/**
	 * How many times to retry a colliding generated email before giving up on a user.
	 *
	 * @since 0.11.0
	 */
	const EMAIL_RETRIES = 5;

	/**
	 * Meta key used to mark a user as already scrambled so re-runs skip it.
	 *
	 * @since 0.11.0
	 */
	const SCRAMBLED_FLAG = '_fakerpress_scrambled';

	/**
	 * Value saved under the scrambled flag.
	 *
	 * Users scrambled by 0.11.0 have 1: that release left the website, biography, sessions and comments
	 * as they were, so those users are scrambled once more.
	 *
	 * @since 0.12.0
	 */
	const SCRAMBLED_VERSION = 2;

	/**
	 * Per-site user option on the acting admin holding the user ID the last run stopped at.
	 *
	 * @since 0.11.0
	 */
	const CURSOR_META = '_fakerpress_scramble_cursor';

	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'scramble';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'Scramble', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Scramble Users', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function has_menu(): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	public function get_capability_required(): string {
		return 'manage_options';
	}

	/**
	 * @inheritDoc
	 */
	public function get_menu_priority(): int {
		return 15;
	}

	/**
	 * @inheritDoc
	 */
	protected function get_page_data(): array {
		return [
			'scramble_phrase' => 'Scramble!',
			'batch_limit'     => static::BATCH_LIMIT,
		];
	}

	/**
	 * Handle the scramble form submission.
	 *
	 * A typed confirmation phrase gates an irreversible operation on real data, as
	 * it does for erasing faked data on the Settings page.
	 *
	 * @since 0.11.0
	 *
	 * @return bool|object False when there is nothing to handle, the queued message when the request is refused, true after a run.
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return false;
		}

		if ( ! is_string( get_request_var( [ 'fakerpress', 'actions', 'scramble' ] ) ) ) {
			return false;
		}

		if ( ! current_user_can( $this->get_capability_required() ) ) {
			return Admin::add_message( __( 'You do not have the permissions to scramble users!', 'fakerpress' ), 'error' );
		}

		$phrase = get_request_var( [ 'fakerpress', 'scramble_phrase' ] );

		if ( ! is_string( $phrase ) || ! in_array( strtolower( trim( $phrase ) ), [ 'scramble', 'scramble!' ], true ) ) {
			return Admin::add_message( __( 'The verification to scramble the users has failed, you have to type it...', 'fakerpress' ), 'error' );
		}

		// On multisite only network admins can edit other users; say so instead of checking each one.
		if ( ! current_user_can( 'edit_users' ) ) {
			return Admin::add_message( __( 'Your account cannot edit other users, so it cannot scramble them.', 'fakerpress' ), 'error' );
		}

		$counts = [
			'scrambled' => 0,
			'failed'    => 0,
			'skipped'   => 0,
		];

		// Never scramble the admin running the action. On multisite the query only
		// returns members of this site; also exclude network super admins, whom a
		// site admin cannot edit.
		$exclude = [ get_current_user_id() ];
		if ( is_multisite() ) {
			foreach ( get_super_admins() as $super_admin_login ) {
				$super_admin = get_user_by( 'login', $super_admin_login );
				if ( $super_admin ) {
					$exclude[] = $super_admin->ID;
				}
			}
		}

		$faker = Faker_Factory::create();

		// wp_update_user() emails the user's old address when user_email changes, and
		// these are real customer addresses. Suppress that notification for the run.
		// Use a run-owned callback so a suppression registered elsewhere stays in place.
		$suppress_email_change = static function () {
			return false;
		};
		add_filter( 'send_email_change_email', $suppress_email_change );

		// Walk candidates in ID order from the user ID the last run stopped at. A run
		// that reaches the end clears the cursor, so the next one starts from the top
		// and rechecks users skipped before. Scrambled users drop out of the query.
		$after       = max( 0, (int) get_user_option( static::CURSOR_META ) );
		$scanned     = 0;
		$reached_end = false;

		try {
			while ( $counts['scrambled'] < static::BATCH_LIMIT && $scanned < static::SCAN_LIMIT ) {
				$page_size = min( static::BATCH_LIMIT - $counts['scrambled'], static::SCAN_LIMIT - $scanned );

				// One extra ID tells whether any user is left after this page.
				$user_ids = $this->get_candidate_ids( $exclude, $after, $page_size + 1 );
				$has_more = count( $user_ids ) > $page_size;
				$user_ids = array_slice( $user_ids, 0, $page_size );

				// Nobody is left after the saved cursor any more: start from the top.
				if ( empty( $user_ids ) && $scanned === 0 && $after > 0 ) {
					$after = 0;
					continue;
				}

				if ( empty( $user_ids ) ) {
					$reached_end = true;
					break;
				}

				cache_users( $user_ids );

				$scanned += count( $user_ids );
				$after    = (int) end( $user_ids );

				foreach ( $user_ids as $user_id ) {
					++$counts[ $this->scramble_user( $user_id, $faker ) ];
				}

				if ( ! $has_more ) {
					$reached_end = true;
					break;
				}
			}
		} finally {
			remove_filter( 'send_email_change_email', $suppress_email_change );
		}

		if ( $reached_end ) {
			delete_user_option( get_current_user_id(), static::CURSOR_META );
		}

		if ( ! $reached_end ) {
			update_user_option( get_current_user_id(), static::CURSOR_META, $after );
		}

		$scrambled = $counts['scrambled'];
		$failed    = $counts['failed'];
		$skipped   = $counts['skipped'];

		if ( $scrambled ) {
			Admin::add_message(
				sprintf(
					/* translators: %d: number of users scrambled. */
					_n( 'Successfully scrambled %d user.', 'Successfully scrambled %d users.', $scrambled, 'fakerpress' ),
					$scrambled
				),
				'success'
			);
		}

		if ( $failed ) {
			Admin::add_message(
				sprintf(
					/* translators: %d: number of users that could not be scrambled. */
					_n( '%d user could not be scrambled (skipped, remains eligible).', '%d users could not be scrambled (skipped, remain eligible).', $failed, 'fakerpress' ),
					$failed
				),
				'error'
			);
		}

		if ( $skipped ) {
			Admin::add_message(
				sprintf(
					/* translators: %d: number of users the current account cannot edit. */
					_n( '%d user cannot be edited by your account and was skipped.', '%d users cannot be edited by your account and were skipped.', $skipped, 'fakerpress' ),
					$skipped
				),
				'info'
			);
		}

		if ( $scrambled === 0 && $failed === 0 && $reached_end && $skipped ) {
			Admin::add_message( __( 'No users could be scrambled: the remaining users cannot be edited by your account.', 'fakerpress' ), 'error' );
		}

		if ( $scrambled === 0 && $failed === 0 && $reached_end && ! $skipped ) {
			Admin::add_message( __( 'No users were available to scramble. Users already scrambled or generated by FakerPress are skipped.', 'fakerpress' ), 'info' );
		}

		// Let the admin know if the batch limit was reached and more may remain.
		if ( ! $reached_end && $scrambled >= static::BATCH_LIMIT ) {
			Admin::add_message(
				sprintf(
					/* translators: %d: batch limit reached, more users remain. */
					__( 'Reached the batch limit of %d users; run again to scramble any remaining users.', 'fakerpress' ),
					static::BATCH_LIMIT
				),
				'info'
			);
		}

		if ( ! $reached_end && $scrambled < static::BATCH_LIMIT ) {
			Admin::add_message(
				sprintf(
					/* translators: %d: number of users checked in this run. */
					__( 'Stopped after checking %d users; run again to continue.', 'fakerpress' ),
					$scanned
				),
				'info'
			);
		}

		return true;
	}

	/**
	 * Get the next page of users that can be scrambled, in ID order.
	 *
	 * Skips the excluded users, users generated by FakerPress and users already scrambled.
	 *
	 * @since 0.11.0
	 * @since 0.12.0 Users scrambled by 0.11.0 are returned once more, see `SCRAMBLED_VERSION`.
	 *
	 * @param int[] $exclude User IDs never to return.
	 * @param int   $after   Only return users with an ID above this one.
	 * @param int   $limit   Maximum number of IDs to return.
	 *
	 * @return int[] The user IDs.
	 */
	protected function get_candidate_ids( array $exclude, int $after, int $limit ): array {
		// WP_User_Query has no ID range argument, so add it to this one query only.
		// Only the users table has an ID column, so it needs no table prefix.
		$id_range = static function ( WP_User_Query $query ) use ( $after ) {
			global $wpdb;

			$query->query_where .= $wpdb->prepare( ' AND ID > %d', $after );
		};

		add_action( 'pre_user_query', $id_range );

		try {
			$query = new WP_User_Query(
				[
					'fields'      => 'ID',
					'number'      => $limit,
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'count_total' => false,
					// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- WP_User_Query, not a post query.
					'exclude'     => $exclude,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only way to skip flagged users without direct SQL.
					'meta_query'  => [
						'relation' => 'AND',
						[
							'key'     => User::get_flag(),
							'compare' => 'NOT EXISTS',
						],
						[
							'relation' => 'OR',
							[
								'key'     => static::SCRAMBLED_FLAG,
								'compare' => 'NOT EXISTS',
							],
							[
								'key'     => static::SCRAMBLED_FLAG,
								'value'   => static::SCRAMBLED_VERSION,
								'compare' => '!=',
							],
						],
					],
				]
			);
		} finally {
			remove_action( 'pre_user_query', $id_range );
		}

		return array_map( 'absint', $query->get_results() );
	}

	/**
	 * Replace one user's names, email and author slug with fake ones, and clear the other personal fields WordPress keeps.
	 *
	 * @since 0.11.0
	 * @since 0.12.0 Clears the website, bio, sessions and pending email change, and scrambles the user's comments.
	 *
	 * @param int       $user_id The user to scramble.
	 * @param Generator $faker   The Faker generator to draw names and emails from.
	 *
	 * @return string `scrambled`, `failed` (stays eligible) or `skipped` (the current account cannot edit the user).
	 */
	protected function scramble_user( int $user_id, Generator $faker ): string {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return 'skipped';
		}

		$first = $faker->firstName();
		$last  = $faker->lastName();

		$login = strtolower( "{$first}.{$last}" );

		// The public author slug is derived from the real login unless it is
		// replaced too, which would keep the real name in author URLs.
		$nicename = sanitize_title( $login );
		$nicename = $nicename !== '' ? $nicename : 'user-' . $user_id;

		$update = [
			'ID'            => $user_id,
			'first_name'    => $first,
			'last_name'     => $last,
			'display_name'  => "$first $last",
			'nickname'      => $login,
			'user_nicename' => $nicename,
			'user_url'      => '',
			'description'   => '',
			// user_login is left intact on purpose: changing it breaks logins
			// and display_name is what shows publicly anyway.
		];

		// WordPress appends a suffix when the nicename must stay unique.
		$previous      = get_userdata( $user_id );
		$previous_slug = $previous ? $previous->user_nicename : '';

		// Emails must be unique in wp_users, so retry on a collision.
		$result = null;
		for ( $attempt = 0; $attempt < static::EMAIL_RETRIES; $attempt++ ) {
			$update['user_email'] = $faker->safeEmail();

			$result = wp_update_user( $update );

			if ( ! is_wp_error( $result ) ) {
				break;
			}
		}

		if ( is_wp_error( $result ) ) {
			return 'failed';
		}

		// wp_update_user() can return the user ID even when a write failed,
		// so confirm the new values are stored before marking the user done.
		$stored = get_userdata( $user_id );
		if (
			! $stored
			|| $stored->user_email !== $update['user_email']
			|| $stored->display_name !== "{$first} {$last}"
			|| $stored->first_name !== $first
			|| $stored->last_name !== $last
			|| $stored->nickname !== $login
			|| $stored->user_url !== ''
			|| $stored->description !== ''
			|| $stored->user_nicename === ''
			|| $stored->user_nicename === $previous_slug
			|| ! str_starts_with( $stored->user_nicename, $nicename )
		) {
			return 'failed';
		}

		// Sessions keep the IP address and browser of each login, and a pending email change keeps the address asked for.
		\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		delete_user_meta( $user_id, '_new_email' );

		// Another plugin can stop either removal: a user who still has them stays eligible.
		if ( get_user_meta( $user_id, 'session_tokens', true ) || get_user_meta( $user_id, '_new_email', true ) ) {
			return 'failed';
		}

		// A user whose comments could not be changed stays eligible, so the next run tries again.
		if ( ! $this->scramble_comments( $user_id, $stored ) ) {
			return 'failed';
		}

		if ( ! update_user_meta( $user_id, static::SCRAMBLED_FLAG, static::SCRAMBLED_VERSION ) ) {
			return 'failed';
		}

		return 'scrambled';
	}

	/**
	 * Replace the name and email saved on a user's comments with the scrambled ones, and clear their website, IP address and browser.
	 *
	 * Comments keep a copy of those details from the day they were written. Only comments linked to the account
	 * are changed: ones the same person wrote while logged out are not. On a network the account is shared, and
	 * every site the user belongs to keeps its own comments.
	 *
	 * @since 0.12.0
	 *
	 * @param int      $user_id The scrambled user.
	 * @param \WP_User $user    The user as stored after scrambling.
	 *
	 * @return bool False when the comments of a site could not be read or changed.
	 */
	protected function scramble_comments( int $user_id, \WP_User $user ): bool {
		global $wpdb;

		// shortcut: on a network only the sites the user is a member of are covered, not comments left on other sites; walk every site if that is needed.
		$site_ids = is_multisite() ? array_keys( get_blogs_of_user( $user_id ) ) : [ 0 ];
		$changed  = true;

		foreach ( $site_ids as $site_id ) {
			if ( $site_id ) {
				switch_to_blog( $site_id );
			}

			try {
				// Straight from the table: comment queries can be filtered, and would miss statuses and types.
				$comment_ids = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Every comment of the user, whatever its status or type.

				// A failed read looks like a user without comments, so tell them apart.
				if ( $wpdb->last_error ) {
					$changed = false;
					continue;
				}

				if ( ! $comment_ids ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One write for all of the user's comments; wp_update_comment() refuses comments on deleted posts.
				$updated = $wpdb->update(
					$wpdb->comments,
					[
						'comment_author'       => $user->display_name,
						'comment_author_email' => $user->user_email,
						'comment_author_url'   => '',
						'comment_author_IP'    => '',
						'comment_agent'        => '',
					],
					[ 'user_id' => $user_id ]
				);

				clean_comment_cache( $comment_ids );

				$changed = $changed && $updated !== false;
			} finally {
				if ( $site_id ) {
					restore_current_blog();
				}
			}
		}

		return $changed;
	}
}
