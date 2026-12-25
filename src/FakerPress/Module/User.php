<?php
/**
 * Generation module for users.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress;
use FakerPress\Admin\View\Scramble_View;
use WP_Error;
use WP_User;

use function FakerPress\get;
use function FakerPress\is_example_email;
use function FakerPress\make;
use function FakerPress\is_truthy;

defined( 'ABSPATH' ) || exit;

/**
 * Generates users with the WP_User provider, sets their role, flags them as FakerPress content and adds their meta.
 */
class User extends Abstract_Module {

	/**
	 * Faker providers this module needs besides the WP_User provider.
	 *
	 * @var string[]
	 */
	protected $dependencies = [
		FakerPress\ThirdParty\Faker\Provider\Lorem::class,
		FakerPress\ThirdParty\Faker\Provider\DateTime::class,
		FakerPress\Provider\HTML::class,
	];

	/**
	 * Faker provider that generates the user fields.
	 *
	 * @var string
	 */
	protected $provider_class = FakerPress\Provider\WP_User::class;

	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'users';
	}

	/**
	 * @inheritDoc
	 */
	public function get_meta_type(): string {
		return 'user';
	}

	/**
	 * @inheritDoc
	 */
	public function hook(): void {
	}

	/**
	 * Fetches the IDs of every user flagged as created by FakerPress.
	 *
	 * @param array $args WP_User_Query arguments that override the defaults.
	 *
	 * @return int[] User IDs.
	 */
	public static function fetch( array $args = [] ): array {
		$query_users = new \WP_User_Query( static::fetch_args( $args ) );

		return array_map( 'absint', $query_users->results );
	}

	/**
	 * Builds the WP_User_Query arguments `fetch()` and `count()` use.
	 *
	 * @since 0.12.1
	 *
	 * @param array $args WP_User_Query arguments that override the defaults.
	 *
	 * @return array
	 */
	protected static function fetch_args( array $args = [] ): array {
		$defaults = [
			'fields'     => 'ID',
			'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Lists every item FakerPress generated, found by its flag meta (bulk delete, reuse of generated images).
				[
					'key'   => static::get_flag(),
					'value' => true,
					'type'  => 'BINARY',
				],
			],
		];

		return wp_parse_args( $args, $defaults );
	}

	/**
	 * Counts the users `fetch()` lists, without loading their IDs.
	 *
	 * @since 0.12.1
	 *
	 * @return int
	 */
	public static function count(): int {
		$query = new \WP_User_Query(
			static::fetch_args(
				[
					'number'      => 1,
					'count_total' => true,
				]
			)
		);

		return (int) $query->get_total();
	}

	/**
	 * Whether FakerPress generated a user, which the flag alone does not prove.
	 *
	 * Every release gave generated users an address on a reserved example domain, so an account whose address was
	 * changed is in use and is not a generated one any more. Scrambled users get such an address too, and are
	 * real accounts.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_User $user User to check.
	 *
	 * @return bool
	 */
	public static function is_generated( WP_User $user ): bool {
		if ( ! is_example_email( $user->user_email ) || get_user_meta( $user->ID, Scramble_View::SCRAMBLED_FLAG, true ) ) {
			return false;
		}

		// Users generated before 0.12.0 have the flag only.
		return get_user_meta( $user->ID, self::META_KEY_MODULE, true ) === static::get_slug() || get_user_meta( $user->ID, static::get_flag(), true );
	}

	/**
	 * Deletes a user, or a list of users, created by FakerPress, reassigning their content to the current user.
	 *
	 * Users FakerPress did not generate are left alone, see `is_generated()`, and so is the current user.
	 *
	 * @since 0.12.0 Keeps the current user and flagged users FakerPress did not generate.
	 *
	 * @param int|\WP_User|array $user User ID, user object, or a list of either.
	 *
	 * @return array|bool Results keyed by user ID for a list, otherwise whether the user was deleted.
	 */
	public static function delete( $user ) {
		if ( is_array( $user ) ) {
			$deleted = [];

			foreach ( $user as $id ) {
				$id = $id instanceof WP_User ? $id->ID : $id;

				if ( ! is_numeric( $id ) ) {
					continue;
				}

				$deleted[ $id ] = self::delete( $id );
			}

			return $deleted;
		}

		if ( is_numeric( $user ) ) {
			$user = new WP_User( $user );
		}

		if ( ! $user instanceof \WP_User || ! $user->exists() ) {
			return false;
		}

		if ( $user->ID === get_current_user_id() || ! static::is_generated( $user ) ) {
			return false;
		}

		// wp_delete_user() does not check capabilities itself. On Multisite it only removes the
		// user from this site, which site admins may do (`remove_user`); deleting the account is
		// for super admins. No current user means WP-CLI or cron, trusted with the site itself.
		if ( is_user_logged_in() && ! current_user_can( is_multisite() ? 'remove_user' : 'delete_user', $user->ID ) ) {
			return false;
		}

		// Outside wp-admin (REST, cron, WP-CLI) wp_delete_user() is not loaded yet.
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$deleted = wp_delete_user( $user->ID, get_current_user_id() );

		if ( $deleted ) {
			static::fire_item_deleted( $user->ID, $deleted );
		}

		return $deleted;
	}

	/**
	 * Inserts the user with `wp_insert_user()`, applies the generated role and flags the user as created by FakerPress.
	 *
	 * @param mixed           $response Response so far, ignored.
	 * @param array           $data     Generated user fields for `wp_insert_user()`, plus `role`.
	 * @param Abstract_Module $module   Module being saved.
	 *
	 * @since 0.11.0 Returns the insert error instead of false.
	 *
	 * @return int|WP_Error The new user ID, or the error when the insert failed.
	 */
	public function filter_save_response( $response, array $data, Abstract_Module $module ) {
		$user_id = wp_insert_user( $data );

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		// Only set role if needed.
		if ( ! is_null( $data['role'] ) ) {
			$user = new \WP_User( $user_id );

			// Here we could add in the future the possibility to set multiple roles at once.
			$user->set_role( $data['role'] );
		}

		// Flag the Object as FakerPress.
		update_user_meta( $user_id, static::get_flag(), 1 );
		update_user_meta( $user_id, self::META_KEY_MODULE, static::get_slug() );

		return $user_id;
	}

	/**
	 * Build a unique ASCII user login from a generated name.
	 *
	 * Locales with non-ASCII names (ja_JP, zh_CN, ru_RU) leave nothing usable after
	 * WordPress strict sanitization, and repeated names produce the same login and email.
	 * Fall back to a random `user.` login, and append a counter until the login is unique.
	 *
	 * @since 0.11.0
	 * @since 0.12.2 Cuts a long name to 40 characters.
	 *
	 * @param string $name Generated first and last name.
	 *
	 * @return string Unique login that survives `sanitize_user()` in strict mode.
	 */
	protected function build_unique_user_login( string $name ): string {
		// Strict sanitizing keeps spaces and transliterates accents to uppercase ASCII, so lowercase after it and turn spaces into dots.
		$login = strtolower( sanitize_user( $name, true ) );
		$login = preg_replace( [ '/\s+/', '/\.{2,}/' ], '.', $login );

		// WordPress refuses a nicename over 50 characters, so leave room for the counters.
		$login = trim( substr( $login, 0, 40 ), '.-_ ' );

		// A random base keeps the uniqueness loop short; a shared fixed base costs one query per earlier user.
		if ( preg_replace( '/[^a-z0-9]/', '', $login ) === '' ) {
			$login = 'user.' . strtolower( wp_generate_password( 8, false ) );
		}

		$base  = $login;
		$index = 1;

		while ( username_exists( $login ) ) {
			$login = $base . '-' . $index;
			++$index;
		}

		return $login;
	}

	/**
	 * Make sure both a login and the email built from it are unused.
	 *
	 * WordPress skips its own email check while WP_IMPORTING is defined.
	 *
	 * @since 0.12.2
	 *
	 * @param string $base_login   Unique login to use as the base.
	 * @param string $email_domain Domain used to check the generated email.
	 *
	 * @return string Unique login for both the user and the email local part.
	 */
	private function build_unique_user_login_for_email( string $base_login, string $email_domain ): string {
		$login = $base_login;
		$index = 1;

		while ( username_exists( $login ) || email_exists( $login . '@' . $email_domain ) ) {
			$login = $base_login . '-' . $index;
			++$index;
		}

		return $login;
	}

	/**
	 * Parse the request data and generate the users.
	 *
	 * @since 0.6.4
	 *
	 * @throws \Exception Exceptions from the Faker generators are not caught.
	 *
	 * @param int   $qty     The quantity of users to generate.
	 * @param array $request The request data.
	 *
	 * @since 0.11.0 Users that fail to save are left out and their errors kept, see `get_errors()`.
	 *
	 * @return array|WP_Error IDs of the created users, or a WP_Error when the quantity is below one.
	 */
	public function parse_request( int $qty, array $request = [] ) {
		$this->errors = [];

		if ( 0 === $qty || ! is_numeric( $qty ) || $qty < 1 ) {
			return new WP_Error( 'fakerpress_zero_users', __( 'Zero is not a good number of users to fake...', 'fakerpress' ) );
		}

		$this->set_locale( get( $request, 'locale', null ) );

		// use_html: the legacy form posts 'on'; the REST API and the React admin send a boolean.
		$description_size      = get( $request, 'description_size', [ 1, 5 ] );
		$description_use_html  = is_truthy( get( $request, 'use_html', 'off' ) );
		$description_html_tags = array_map( 'trim', explode( ',', get( $request, 'html_tags', '' ) ) );

		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$requested_roles = array_filter( array_map( 'trim', explode( ',', (string) get( $request, 'roles', '' ) ) ) );
		$roles           = array_intersect( array_keys( get_editable_roles() ), $requested_roles );

		// Fall back to the site's configured default role when nothing valid was requested,
		// matching WordPress's own new-user behaviour instead of leaving users role-less.
		if ( empty( $roles ) ) {
			$roles = [ get_option( 'default_role', 'subscriber' ) ];
		}
		$metas = get( $request, 'meta', [] );

		$results = [];

		for ( $i = 0; $i < $qty; $i++ ) {
			$this->set( 'role', $roles );
			$this->set(
				'description',
				$description_use_html,
				[
					'qty'      => $description_size,
					'elements' => $description_html_tags,
				]
			);
			$this->set( 'user_registered', 'yesterday', 'now' );

			$this->set(
				[
					'first_name',
					'last_name',
					'user_pass',
					'user_url',
				] 
			);

			$this->generate();

			$username_from_generated_first_last = strtolower( implode( '.', [ $this->get_value( 'first_name' ), $this->get_value( 'last_name' ) ] ) );
			$user_email_domain                  = FakerPress\ThirdParty\Faker\Provider\Internet::safeEmailDomain();
			$user_login                         = $this->build_unique_user_login( $username_from_generated_first_last );
			$user_login                         = $this->build_unique_user_login_for_email( $user_login, $user_email_domain );

			$this->set( 'user_login', $user_login );
			$this->set( 'user_nicename', $user_login );
			$this->set( 'user_email', $user_login . '@' . $user_email_domain );
			$this->set( 'display_name', $this->get_value( 'first_name' ) );
			$this->set( 'nickname', $user_login );

			$user_id = $this->generate()->save();

			if ( is_wp_error( $user_id ) ) {
				$this->errors[] = $user_id;
				continue;
			}

			if ( $user_id && is_numeric( $user_id ) ) {
				foreach ( $metas as $meta_index => $meta ) {
					if ( ! isset( $meta['type'], $meta['name'] ) ) {
						continue;
					}

					$type = get( $meta, 'type' );
					$name = get( $meta, 'name' );
					unset( $meta['type'], $meta['name'] );

					if ( isset( $meta['weight'] ) ) {
						$meta['weight'] = absint( $meta['weight'] );
						$meta['weight'] = $meta['weight'] > 0 ? $meta['weight'] : 100;
					} else {
						$meta['weight'] = 100;
					}

					make( Meta::class )->set_locale( $this->get_locale() )->object( $user_id, 'user' )->with( $type, $name, $meta )->generate()->save();
				}
			}
			$results[] = $user_id;
		}
		$results = array_filter( $results );

		return $results;
	}
}
