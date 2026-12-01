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
use WP_User_Query;
use function FakerPress\get_request_var;

/**
 * Class Scramble_View.
 *
 * Replaces the names and emails of existing (real) users with realistic fake
 * data, so a cloned site can be demoed without exposing real customer info.
 *
 * @since 0.11.0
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
	 * User meta key on the acting admin holding the resume offset.
	 *
	 * @since 0.11.0
	 */
	const OFFSET_META = '_fakerpress_scramble_offset';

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
	 * Mirrors the destructive-action flow in Settings_View: a typed confirmation
	 * phrase gates an irreversible operation on real data.
	 *
	 * @since 0.11.0
	 *
	 * @return false|string
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return false;
		}

		$scramble_intention = is_string( get_request_var( [ 'fakerpress', 'actions', 'scramble' ] ) );
		$scramble_check     = in_array(
			strtolower( (string) get_request_var( [ 'fakerpress', 'scramble_phrase' ] ) ),
			[
				'scramble',
				'scramble!',
			],
			true
		);

		if ( ! $scramble_intention ) {
			return false;
		}

		if ( ! $scramble_check ) {
			return Admin::add_message( __( 'The verification to scramble the users has failed, you have to type it...', 'fakerpress' ), 'error' );
		}

		if ( ! current_user_can( $this->get_capability_required() ) ) {
			return Admin::add_message( __( 'You do not have the permissions to scramble users!', 'fakerpress' ), 'error' );
		}

		$scrambled = 0;
		$failed    = 0;
		$skipped   = 0;

		// Never scramble the admin running the action, users FakerPress already
		// generated, or users scrambled on a previous run. On multisite the query
		// only returns members of this site; also exclude network super admins,
		// whom a site admin cannot edit.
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

		// Page through candidates in ID order, resuming where the last run stopped.
		// Users this run cannot edit or update stay eligible: the cursor wraps back
		// to the start once the end of the table is reached. This keeps each request
		// bounded while a prefix of unprocessable users cannot block the rest.
		$offset      = max( 0, (int) get_user_meta( get_current_user_id(), static::OFFSET_META, true ) );
		$scanned     = 0;
		$reached_end = false;
		$wrapped     = false;

		while ( $scrambled < static::BATCH_LIMIT && $scanned < static::SCAN_LIMIT ) {
			$page_size = min( static::BATCH_LIMIT - $scrambled, static::SCAN_LIMIT - $scanned );

			$query = new WP_User_Query(
				[
					'fields'     => 'ID',
					'number'     => $page_size,
					'offset'     => $offset,
					'orderby'    => 'ID',
					'order'      => 'ASC',
					// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- WP_User_Query, not a post query.
					'exclude'    => $exclude,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only way to skip FakerPress users without direct SQL.
					'meta_query' => [
						[
							'key'     => User::get_flag(),
							'compare' => 'NOT EXISTS',
						],
					],
				]
			);

			$user_ids = array_map( 'absint', $query->get_results() );

			if ( empty( $user_ids ) ) {
				// A saved cursor at the end can hide users whose permissions were
				// fixed since the last run. Wrap once and check from the start.
				if ( $offset > 0 && ! $wrapped ) {
					$offset  = 0;
					$wrapped = true;
					continue;
				}

				$reached_end = true;
				break;
			}

			$scanned += count( $user_ids );
			$offset  += count( $user_ids );

			foreach ( $user_ids as $user_id ) {
				if ( get_user_meta( $user_id, static::SCRAMBLED_FLAG, true ) ) {
					continue;
				}

				if ( ! current_user_can( 'edit_user', $user_id ) ) {
					++$skipped;
					continue;
				}

				$first = $faker->firstName();
				$last  = $faker->lastName();

				$login = strtolower( "{$first}.{$last}" );

				// The public author slug is derived from the real login unless it is
				// replaced too, which would keep the real name in author URLs.
				$nicename = sanitize_title( $login );
				$nicename = '' !== $nicename ? $nicename : 'user-' . $user_id;

				$update = [
					'ID'            => $user_id,
					'first_name'    => $first,
					'last_name'     => $last,
					'display_name'  => "$first $last",
					'nickname'      => $login,
					'user_nicename' => $nicename,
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
					++$failed;
					continue;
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
					|| '' === $stored->user_nicename
					|| $stored->user_nicename === $previous_slug
					|| ! str_starts_with( $stored->user_nicename, $nicename )
				) {
					++$failed;
					continue;
				}

				if ( ! update_user_meta( $user_id, static::SCRAMBLED_FLAG, 1 ) ) {
					++$failed;
					continue;
				}

				++$scrambled;
			}

			if ( count( $user_ids ) < $page_size ) {
				$reached_end = true;
				break;
			}
		}

		if ( $reached_end ) {
			delete_user_meta( get_current_user_id(), static::OFFSET_META );
		} elseif ( $offset > 0 ) {
			update_user_meta( get_current_user_id(), static::OFFSET_META, $offset );
		}

		remove_filter( 'send_email_change_email', $suppress_email_change );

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

		if ( 0 === $scrambled && 0 === $failed && $reached_end ) {
			if ( $skipped ) {
				Admin::add_message( __( 'No users could be scrambled: the remaining users cannot be edited by your account.', 'fakerpress' ), 'error' );
			} else {
				Admin::add_message( __( 'No users were available to scramble. Users already scrambled or generated by FakerPress are skipped.', 'fakerpress' ), 'info' );
			}
		}

		// Let the admin know if the batch limit was reached and more remain.
		if ( $scrambled >= static::BATCH_LIMIT ) {
			Admin::add_message(
				sprintf(
					/* translators: %d: batch limit reached, more users remain. */
					__( 'Reached the batch limit of %d users; run again to scramble any remaining users.', 'fakerpress' ),
					static::BATCH_LIMIT
				),
				'info'
			);
		}

		if ( $scanned >= static::SCAN_LIMIT && $scrambled < static::BATCH_LIMIT ) {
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
}
