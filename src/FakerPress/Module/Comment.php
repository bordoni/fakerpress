<?php
/**
 * Generation module for comments.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress;
use WP_Error;

use function FakerPress\make;
use function FakerPress\get;
use function FakerPress\is_truthy;

defined( 'ABSPATH' ) || exit;

/**
 * Generates comments with the WP_Comment provider, flags them as FakerPress content and adds their meta.
 */
class Comment extends Abstract_Module {
	/**
	 * Faker providers this module needs besides the WP_Comment provider.
	 *
	 * @var string[]
	 */
	protected $dependencies = [
		FakerPress\ThirdParty\Faker\Provider\Lorem::class,
		FakerPress\ThirdParty\Faker\Provider\DateTime::class,
		FakerPress\Provider\HTML::class,
	];

	/**
	 * Faker provider that generates the comment fields.
	 *
	 * @var string
	 */
	protected $provider_class = FakerPress\Provider\WP_Comment::class;

	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'comments';
	}

	/**
	 * @inheritDoc
	 */
	public function get_meta_type(): string {
		return 'comment';
	}

	/**
	 * @inheritDoc
	 */
	public function hook(): void {
	}

	/**
	 * Fetches the IDs of every comment flagged as created by FakerPress, in any status and type (spam, trash, and notes included).
	 *
	 * @since 0.11.0 Lists spam, trashed comments, and notes too.
	 *
	 * @param array $args WP_Comment_Query arguments that override the defaults.
	 *
	 * @return int[] Comment IDs.
	 */
	public static function fetch( array $args = [] ): array {
		$comments       = [];
		$query_comments = ( new \WP_Comment_Query() )->query( static::fetch_args( $args ) );

		foreach ( $query_comments as $comment ) {
			$comments[] = absint( $comment->comment_ID );
		}

		return $comments;
	}

	/**
	 * Builds the WP_Comment_Query arguments `fetch()` and `count()` use.
	 *
	 * @since 0.12.1
	 *
	 * @param array $args WP_Comment_Query arguments that override the defaults.
	 *
	 * @return array
	 */
	protected static function fetch_args( array $args = [] ): array {
		$defaults = [
			'status'     => 'any',
			'type'       => 'all', // WP 6.9+ excludes notes from default comment queries, so erasing would otherwise miss them.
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
	 * Counts the comments `fetch()` lists, without loading their IDs.
	 *
	 * @since 0.12.1
	 *
	 * @return int
	 */
	public static function count(): int {
		return (int) ( new \WP_Comment_Query() )->query( static::fetch_args( [ 'count' => true ] ) );
	}

	/**
	 * Whether FakerPress generated a comment, which the flag alone does not prove.
	 *
	 * @since 0.12.0
	 *
	 * @param \WP_Comment $comment Comment to check.
	 *
	 * @return bool
	 */
	public static function is_generated( \WP_Comment $comment ): bool {
		$comment_id = (int) $comment->comment_ID;

		if ( get_comment_meta( $comment_id, self::META_KEY_MODULE, true ) === static::get_slug() ) {
			return true;
		}

		// Comments generated before 0.12.0 have the flag only, belong to no user and have an address on a reserved example domain.
		// Releases before 0.11.0 cut the last character of that address, so it can end in `example.co`, `.ne` or `.or`.
		return get_comment_meta( $comment_id, static::get_flag(), true ) && ! (int) $comment->user_id && preg_match( '/@example\.(com?|net?|org?)$/Di', $comment->comment_author_email );
	}

	/**
	 * Whether a post has comments FakerPress did not generate, in any status and of any type.
	 *
	 * Deleting a post deletes all of its comments, so posts and attachments with such comments are not erased.
	 * Comments generated before 0.9.0 have no comment flag, so they count as comments people wrote.
	 *
	 * @since 0.11.0
	 * @since 0.12.0 Counts flagged comments FakerPress did not generate, see `is_generated()`.
	 *
	 * @param int $post_id Post or attachment ID.
	 *
	 * @return bool
	 */
	public static function has_unflagged( int $post_id ): bool {
		global $wpdb;

		// The query wp_delete_post() uses: get_comments() can be filtered, and would miss comments that get deleted anyway.
		$comments = $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID, user_id, comment_author_email FROM {$wpdb->comments} WHERE comment_post_ID = %d", $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Has to match what is in the table right before deleting.

		update_meta_cache( 'comment', wp_list_pluck( $comments, 'comment_ID' ) );

		// Same check as delete(), so a comment it would keep is never lost with its post.
		foreach ( $comments as $comment ) {
			if ( ! static::is_generated( new \WP_Comment( $comment ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Permanently deletes a comment, or a list of comments, created by FakerPress.
	 *
	 * Comments FakerPress did not generate are left alone, see `is_generated()`.
	 *
	 * @since 0.12.0 Keeps flagged comments FakerPress did not generate.
	 *
	 * @param int|\WP_Comment|array $comment Comment ID, comment object, or a list of either.
	 *
	 * @return array|bool Results keyed by comment ID for a list, otherwise whether the comment was deleted.
	 */
	public static function delete( $comment ) {
		if ( is_array( $comment ) ) {
			$deleted = [];

			foreach ( $comment as $id ) {
				$id = $id instanceof \WP_Comment ? $id->comment_ID : $id;

				if ( ! is_numeric( $id ) ) {
					continue;
				}

				$deleted[ $id ] = static::delete( $id );
			}

			return $deleted;
		}

		if ( is_numeric( $comment ) ) {
			$comment = \WP_Comment::get_instance( $comment );
		}

		if ( ! $comment instanceof \WP_Comment ) {
			return false;
		}

		if ( ! static::is_generated( $comment ) ) {
			return false;
		}

		return wp_delete_comment( $comment->comment_ID, true );
	}

	/**
	 * Inserts the comment with `wp_insert_comment()` and flags it as created by FakerPress.
	 *
	 * @param mixed           $response Response so far, ignored.
	 * @param array           $data     Generated comment fields for `wp_insert_comment()`.
	 * @param Abstract_Module $module   Module being saved.
	 *
	 * @since 0.11.0 Returns a WP_Error instead of false when the insert failed.
	 * @since 0.12.0 The error no longer carries the database's own message, which is logged when `WP_DEBUG` is on.
	 * @since 0.12.0 Filters the comment the way WordPress filters one the user writes.
	 *
	 * @return int|WP_Error The new comment ID, or the error when the insert failed.
	 */
	public function filter_save_response( $response, array $data, Abstract_Module $module ) {
		global $wpdb;

		// wp_insert_comment() saves what it is given: these are the filters wp_new_comment() runs first. Both work on slashed data.
		$data += [
			'comment_author'       => '',
			'comment_content'      => '',
			'comment_author_IP'    => '',
			'comment_author_url'   => '',
			'comment_author_email' => '',
		];
		$data  = wp_filter_comment( wp_slash( $data ) );

		// wpdb can fail an insert without flushing, so an older query's error would otherwise be reported.
		$wpdb->flush();
		$comment_id = wp_insert_comment( $data );

		// wp_insert_comment() has no WP_Error mode, it only returns false when the database insert fails.
		if ( ! is_numeric( $comment_id ) ) {
			// The database error can name tables and columns, so it goes to the log and not to the response.
			if ( $wpdb->last_error && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'FakerPress Comment Error: ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logs the failed insert, only when WP_DEBUG is on.
			}

			return new WP_Error( 'fakerpress_comment_insert_failed', __( 'The comment could not be saved to the database.', 'fakerpress' ) );
		}

		// Flag the Object as FakerPress.
		update_comment_meta( $comment_id, static::get_flag(), 1 );
		update_comment_meta( $comment_id, self::META_KEY_MODULE, static::get_slug() );

		return $comment_id;
	}

	/**
	 * Gets the post types whose posts may get generated comments: the public ones that support comments.
	 *
	 * Attachments are left out: the generator comments on published posts, and an attachment is never published.
	 *
	 * @since 0.12.0
	 *
	 * @return string[] Post type names.
	 */
	public static function get_allowed_post_types(): array {
		return array_values(
			array_filter(
				Post::get_allowed_post_types(),
				static fn( $post_type ) => post_type_supports( $post_type, 'comments' )
			)
		);
	}

	/**
	 * Parse the request data and generate the comments.
	 *
	 * @since 0.6.4
	 * @since 0.11.0 Comments can be authored by a random existing user of the site.
	 *
	 * @throws \Exception Exceptions from the Faker generators are not caught.
	 *
	 * @param int   $qty     The quantity of comments to generate.
	 * @param array $request The request data; `use_existing_users` authors each comment with a random site user.
	 *
	 * @since 0.11.0 Comments that fail to save are left out and their errors kept, see `get_errors()`.
	 * @since 0.12.0 Only comments on the post types from get_allowed_post_types().
	 *
	 * @return array|WP_Error IDs of the created comments, or a WP_Error when the quantity is below one or no post type is allowed.
	 */
	public function parse_request( int $qty, array $request = [] ) {
		$this->errors = [];

		if ( 0 === $qty || ! is_numeric( $qty ) || $qty < 1 ) {
			return new WP_Error( 'fakerpress_zero_comments', __( 'Zero is not a good number of comments to fake...', 'fakerpress' ) );
		}

		$this->set_locale( get( $request, 'locale', null ) );

		$comment_content_size      = get( $request, 'content_size', [ 1, 5 ] );
		$comment_content_use_html  = is_truthy( get( $request, 'use_html', 'off' ) );
		$comment_content_html_tags = array_map( 'trim', explode( ',', get( $request, 'html_tags', '' ) ) );
		$comment_type              = array_map( 'trim', explode( ',', get( $request, 'type', '' ) ) );

		// With no post type asked for, any allowed one; a name that is not allowed never widens the choice.
		$requested_post_types = array_filter( array_map( 'trim', explode( ',', (string) get( $request, 'post_types', '' ) ) ), static fn( $post_type ) => $post_type !== '' );
		$post_types           = $requested_post_types ? array_intersect( static::get_allowed_post_types(), $requested_post_types ) : static::get_allowed_post_types();

		if ( ! $post_types ) {
			return new WP_Error( 'fakerpress_no_post_type', __( 'None of these post types is public and takes comments.', 'fakerpress' ) );
		}

		$min_date = get( $request, [ 'interval_date', 'min' ] );
		$max_date = get( $request, [ 'interval_date', 'max' ] );
		$metas    = get( $request, 'meta', [] );

		$user_ids = [];

		if ( is_truthy( get( $request, 'use_existing_users', false ) ) ) {
			$user_ids = get_users(
				[
					'blog_id'     => get_current_blog_id(),
					'fields'      => 'ID',
					'count_total' => false,
				]
			);
		}

		$results = [];

		for ( $i = 0; $i < $qty; $i++ ) {
			$comment_user = false;

			if ( ! empty( $user_ids ) ) {
				$comment_user = get_userdata( $user_ids[ wp_rand( 0, count( $user_ids ) - 1 ) ] );
			}

			// An empty site or a user that no longer resolves keeps the comment anonymous.
			$comment_user_id    = 0;
			$comment_user_name  = null;
			$comment_user_email = null;
			$comment_user_url   = null;

			if ( $comment_user instanceof \WP_User ) {
				$comment_user_id    = $comment_user->ID;
				$comment_user_name  = $comment_user->display_name;
				$comment_user_email = $comment_user->user_email;
				$comment_user_url   = $comment_user->user_url;
			}

			$this->set( 'comment_date', $min_date, $max_date );
			$this->set(
				'comment_content',
				$comment_content_use_html,
				[
					'qty'      => $comment_content_size,
					'elements' => $comment_content_html_tags,
				]
			);
			$this->set( 'user_id', $comment_user_id );
			$this->set( 'comment_type', $comment_type );

			$this->set( 'comment_author', $comment_user_name );
			$this->set( 'comment_parent' );
			$this->set( 'comment_author_IP' );
			$this->set( 'comment_agent' );
			$comment_approved = get( $request, 'comment_approved' );
			if ( null !== $comment_approved ) {
				$this->set( 'comment_approved', $comment_approved );
			} else {
				$this->set( 'comment_approved' );
			}
			$this->set( 'comment_post_ID', null, [ 'post_type' => $post_types ] );
			$this->set( 'comment_author_email', $comment_user_email );
			$this->set( 'comment_author_url', $comment_user_url );

			$comment_id = $this->generate()->save();

			if ( is_wp_error( $comment_id ) ) {
				$this->errors[] = $comment_id;
				continue;
			}

			if ( $comment_id && is_numeric( $comment_id ) ) {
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

					make( Meta::class )->set_locale( $this->get_locale() )->object( $comment_id, 'comment' )->with( $type, $name, $meta )->generate()->save();
				}
			}
			$results[] = $comment_id;
		}
		$results = array_filter( $results );

		return $results;
	}
}
