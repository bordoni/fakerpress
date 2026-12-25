<?php
/**
 * Generation module for posts of any public post type.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress;
use FakerPress\Exceptions\Ai_Exception;
use FakerPress\Utils;
use FakerPress\Utils\AI_Content;
use FakerPress\Provider\Lorem_Text;
use WP_Error;

use function FakerPress\make;
use function FakerPress\get;
use function FakerPress\is_truthy;

defined( 'ABSPATH' ) || exit;

/**
 * Generates posts with the WP_Post provider, flags them as FakerPress content and adds their meta.
 */
class Post extends Abstract_Module {
	/**
	 * Fetches post text from the connected AI provider when the request asks for that content source.
	 *
	 * @since 0.11.0
	 *
	 * @var AI_Content
	 */
	protected AI_Content $ai_content;

	/**
	 * @since 0.11.0
	 *
	 * @param AI_Content|null $ai_content AI content source, the shared one when left out.
	 */
	public function __construct( ?AI_Content $ai_content = null ) {
		$this->ai_content = $ai_content ?? make( AI_Content::class );
	}

	/**
	 * Faker providers this module needs besides the WP_Post provider.
	 *
	 * @var string[]
	 */
	protected $dependencies = [
		FakerPress\ThirdParty\Faker\Provider\Lorem::class,
		FakerPress\ThirdParty\Faker\Provider\DateTime::class,
		FakerPress\Provider\HTML::class,
	];

	/**
	 * Faker provider that generates the post fields.
	 *
	 * @var string
	 */
	protected $provider_class = FakerPress\Provider\WP_Post::class;

	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'posts';
	}

	/**
	 * @inheritDoc
	 */
	public function get_meta_type(): string {
		return 'post';
	}

	/**
	 * @inheritDoc
	 */
	public function hook(): void {
	}

	/**
	 * Gets the post types the generator may create: every public one except attachments.
	 *
	 * An attachment is a record of a file in the uploads folder, so only the Attachment module, which
	 * downloads that file, creates them.
	 *
	 * @since 0.12.0
	 *
	 * @return string[] Post type names.
	 */
	public static function get_allowed_post_types(): array {
		return array_values( array_diff( get_post_types( [ 'public' => true ] ), [ 'attachment' ] ) );
	}

	/**
	 * Gets the post types the current user may generate: the allowed ones they can create and publish.
	 *
	 * @since 0.12.0
	 *
	 * @return string[] Post type names.
	 */
	public static function get_creatable_post_types(): array {
		return array_values(
			array_filter(
				static::get_allowed_post_types(),
				static function ( $post_type ) {
					$caps = get_post_type_object( $post_type )->cap ?? null;

					return $caps && current_user_can( $caps->create_posts ) && current_user_can( $caps->publish_posts );
				}
			)
		);
	}

	/**
	 * Fetches the IDs of every post, of any status, flagged as created by FakerPress, trashed ones included.
	 *
	 * Covers the post types `any` covers except attachments, which the Attachment module lists.
	 *
	 * @since 0.11.0 Attachments are no longer listed unless `post_type` asks for them, and trashed posts are.
	 *
	 * @param array $args WP_Query arguments that override the defaults.
	 *
	 * @return int[] Post IDs.
	 */
	public static function fetch( array $args = [] ): array {
		$query_posts = new \WP_Query( static::fetch_args( $args ) );

		return array_map( 'absint', $query_posts->posts );
	}

	/**
	 * Builds the WP_Query arguments `fetch()` and `count()` use.
	 *
	 * @since 0.12.1
	 *
	 * @param array $args WP_Query arguments that override the defaults.
	 *
	 * @return array
	 */
	protected static function fetch_args( array $args = [] ): array {
		$defaults = [
			'post_type'      => array_values( array_diff( get_post_types( [ 'exclude_from_search' => false ] ), [ 'attachment' ] ) ),
			'post_status'    => [ 'any', 'trash' ],
			'nopaging'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.nopaging_nopaging -- Callers need every generated item, not one page (bulk delete, reuse of generated images).
			'posts_per_page' => - 1,
			'fields'         => 'ids',
			'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Lists every item FakerPress generated, found by its flag meta (bulk delete, reuse of generated images).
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
	 * Counts the posts `fetch()` lists, without loading their IDs.
	 *
	 * @since 0.12.1
	 *
	 * @return int
	 */
	public static function count(): int {
		$query = new \WP_Query(
			static::fetch_args(
				[
					'nopaging'       => false,
					'posts_per_page' => 1,
					'no_found_rows'  => false,
				]
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Whether FakerPress generated a post or attachment, which the flag alone does not prove.
	 *
	 * Releases before 0.9.0 flagged generated comments by writing post meta with the comment ID, so any post or
	 * attachment that has, or later got, the same ID as one of those comments carries the flag too.
	 *
	 * @since 0.11.0
	 *
	 * @param \WP_Post $post Post or attachment.
	 *
	 * @return bool
	 */
	public static function is_generated( \WP_Post $post ): bool {
		if ( $post->post_type === 'attachment' ) {
			return Attachment::is_generated( $post );
		}

		if ( ! get_post_meta( $post->ID, static::get_flag(), true ) ) {
			return false;
		}

		if ( get_post_meta( $post->ID, self::META_KEY_MODULE, true ) ) {
			return true;
		}

		// Posts generated before 0.11.0 have no module meta, but all of their text is Faker's Latin words.
		return Lorem_Text::matches_title( $post->post_title ) && Lorem_Text::matches_body( $post->post_content );
	}

	/**
	 * Permanently deletes a post, or a list of posts, created by FakerPress.
	 *
	 * Posts FakerPress did not generate are left alone, see `is_generated()`, and so are generated ones that have
	 * comments FakerPress did not create, because deleting a post deletes all of its comments.
	 *
	 * @since 0.11.0 Keeps flagged posts FakerPress did not generate, and posts that have comments it did not create.
	 * @since 0.12.2 Also takes the post out of the terms of taxonomies its post type does not have.
	 *
	 * @param int|\WP_Post|array $item Post ID, post object, or a list of either.
	 *
	 * @return array|\WP_Post|false|null Results keyed by post ID for a list, otherwise the `wp_delete_post()` result, or false when the post is missing, not generated, or has comments FakerPress did not create.
	 */
	public static function delete( $item ) {
		if ( is_array( $item ) ) {
			$deleted = [];

			foreach ( $item as $id ) {
				$id = $id instanceof \WP_Post ? $id->ID : $id;

				if ( ! is_numeric( $id ) ) {
					continue;
				}

				$deleted[ $id ] = static::delete( $id );
			}

			return $deleted;
		}

		if ( is_numeric( $item ) ) {
			$item = \WP_Post::get_instance( $item );
		}

		if ( ! $item instanceof \WP_Post ) {
			return false;
		}

		if ( ! static::is_generated( $item ) ) {
			return false;
		}

		if ( Comment::has_unflagged( $item->ID ) ) {
			return false;
		}

		$deleted = wp_delete_post( $item->ID, true );

		// The generator can file a post under a taxonomy its post type does not have, and WordPress leaves those terms
		// on the deleted post. A taxonomy links or users can have too numbers their objects the same way, so it is left alone.
		if ( $deleted && ! \WP_Post::get_instance( $item->ID ) ) {
			$taxonomies = array_filter( get_taxonomies( [], 'objects' ), static fn( $taxonomy ) => $taxonomy->object_type && ! array_diff( $taxonomy->object_type, get_post_types() ) );
			wp_delete_object_term_relationships( $item->ID, array_keys( $taxonomies ) );
		}

		return $deleted;
	}

	/**
	 * Inserts the post with `wp_insert_post()` and flags it as created by FakerPress.
	 *
	 * @param mixed           $response Response so far, ignored.
	 * @param array           $data     Generated post fields for `wp_insert_post()`.
	 * @param Abstract_Module $module   Module being saved.
	 *
	 * @since 0.11.0 Returns the insert error instead of false.
	 *
	 * @return int|WP_Error The new post ID, or the error when the insert failed.
	 */
	public function filter_save_response( $response, array $data, Abstract_Module $module ) {
		$post_id = wp_insert_post( $data, true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Flag the Object as FakerPress.
		update_post_meta( $post_id, static::get_flag(), 1 );
		update_post_meta( $post_id, self::META_KEY_MODULE, static::get_slug() );

		$this->assign_default_product_type( $post_id );

		return $post_id;
	}

	/**
	 * Gives a generated WooCommerce product the `simple` type when it was saved without one.
	 *
	 * Runs after the insert because `wp_insert_post()` skips `tax_input` when the current user cannot assign
	 * the terms, or when there is no user, as in WP-CLI and cron.
	 *
	 * @since 0.12.2
	 *
	 * @param int $post_id The generated post.
	 *
	 * @return void
	 */
	private function assign_default_product_type( int $post_id ): void {
		if ( get_post_type( $post_id ) !== 'product' || ! is_object_in_taxonomy( 'product', 'product_type' ) ) {
			return;
		}

		if ( has_term( '', 'product_type', $post_id ) ) {
			return;
		}

		wp_set_object_terms( $post_id, 'simple', 'product_type' );
	}

	/**
	 * Resolves the comment status a generated post may have, honouring the post type supports.
	 *
	 * @since 0.12.2
	 *
	 * @param string $post_type      Generated post type.
	 * @param mixed  $comment_status Comment status the provider picked for this post.
	 *
	 * @return string `open` or `closed`.
	 */
	protected function resolve_comment_status( string $post_type, mixed $comment_status ): string {
		if ( ! post_type_supports( $post_type, 'comments' ) ) {
			return 'closed';
		}

		if ( ! in_array( $comment_status, [ 'open', 'closed' ], true ) ) {
			$comment_status = get_default_comment_status( $post_type );
		}

		return $comment_status === 'open' ? 'open' : 'closed';
	}

	/**
	 * Parse the request data and generate the posts.
	 *
	 * @since 0.6.4
	 *
	 * @throws \Exception Exceptions from the Faker generators are not caught.
	 *
	 * @param int   $qty      The quantity of posts to generate.
	 * @param array $request  The request data.
	 *
	 * @since 0.11.0 Posts that fail to save are left out and their errors kept, see `get_errors()`.
	 *
	 * @return array|WP_Error IDs of the created posts, or a WP_Error when the quantity is below one.
	 */
	public function parse_request( int $qty, array $request = [] ) {
		$this->errors = [];

		if ( 0 === $qty || ! is_numeric( $qty ) || $qty < 1 ) {
			return new WP_Error( 'fakerpress_zero_posts', __( 'Zero is not a good number of posts to fake...', 'fakerpress' ) );
		}

		$this->set_locale( get( $request, 'locale', null ) );

		// Fetch Comment Status.
		$comment_status = get( $request, 'comment_status', '' );
		$comment_status = array_map( 'trim', explode( ',', $comment_status ) );

		// Fetch Post Author.
		$post_author = get( $request, 'author', '' );
		$post_author = array_map( 'trim', explode( ',', $post_author ) );
		$post_author = array_intersect( get_users( [ 'fields' => 'ID' ] ), $post_author );

		// Fetch the dates.
		$date = [
			get( $request, [ 'interval_date', 'min' ] ),
			get( $request, [ 'interval_date', 'max' ] ),
		];

		// Fetch Post Types.
		$post_types = get( $request, 'post_types', '' );
		$post_types = array_map( 'trim', explode( ',', $post_types ) );
		$post_types = array_intersect( static::get_allowed_post_types(), $post_types );

		// Fetch Post Content.
		$post_content_size      = get( $request, 'content_size', [ 5, 15 ] );
		$post_content_use_html  = ( (int) get( $request, 'use_html', 0 ) ) === 1;
		$post_content_html_tags = array_map( 'trim', explode( ',', get( $request, 'html_tags', '' ) ) );

		// Fetch Post Excerpt.
		$post_excerpt_size = get( $request, 'excerpt_size', [ 1, 3 ] );

		// Fetch and clean Post Parents.
		$post_parents = get( $request, 'post_parent', '' );
		$post_parents = array_map( 'trim', explode( ',', $post_parents ) );

		$images_origin = array_map( 'trim', explode( ',', get( $request, 'images_origin', '' ) ) );

		// Fetch the optional AI source.
		$use_ai    = is_truthy( get( $request, 'use_ai', false ) );
		$ai_prompt = trim( (string) get( $request, 'ai_prompt', '' ) );
		$ai_posts  = [];

		if ( $use_ai ) {
			$ai_posts = $this->get_ai_posts( $qty, $ai_prompt, $post_content_size, $post_content_use_html );

			if ( is_wp_error( $ai_posts ) ) {
				return $ai_posts;
			}
		}

		// Fetch Taxonomies.
		$taxonomies_configuration = get( $request, 'taxonomy' );

		// Fetch Metas It will be parsed later!
		$metas = get( $request, 'meta', [] );

		$results = [];

		for ( $i = 0; $i < $qty; $i++ ) {
			$ai_post = $ai_posts[ $i ] ?? [];

			if ( ! empty( $ai_post ) ) {
				$this->set( 'post_title', 5, [ 'ai' => $ai_post ] );
			} else {
				$this->set( 'post_title' );
			}

			$this->set( 'post_status', get( $request, 'post_status', 'publish' ) );
			$this->set( 'post_date', $date );
			$this->set( 'post_parent', $post_parents );
			$this->set(
				'post_content',
				$post_content_use_html,
				[
					'qty'      => $post_content_size,
					'elements' => $post_content_html_tags,
					'sources'  => $images_origin,
					'ai'       => $ai_post,
				]
			);
			$this->set( 'post_excerpt', $post_excerpt_size );
			$this->set( 'post_author', $post_author );
			$this->set( 'post_type', $post_types );
			$this->set( 'comment_status', $comment_status );
			$this->set( 'ping_status' );
			$this->set( 'tax_input', $taxonomies_configuration );

			$generated = $this->generate();

			$generated_post_type = (string) $generated->get_value( 'post_type' );
			$generated_comments  = $this->resolve_comment_status( $generated_post_type, $generated->get_value( 'comment_status' ) );
			$pings_open          = $generated_comments === 'open' && post_type_supports( $generated_post_type, 'trackbacks' );

			$this->data['comment_status']->value = $generated_comments;
			$this->data['ping_status']->value    = $pings_open ? 'open' : 'closed';

			$post_id = $generated->save();

			if ( is_wp_error( $post_id ) ) {
				$this->errors[] = $post_id;
				continue;
			}

			if ( $post_id && is_numeric( $post_id ) ) {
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

					make( Meta::class )->set_locale( $this->get_locale() )->object( $post_id )->with( $type, $name, $meta )->generate()->save();
				}
			}

			$results[] = $post_id;
		}

		$results = array_filter( (array) $results );

		return $results;
	}

	/**
	 * Fetches AI titles and bodies for the posts being generated.
	 *
	 * A request that fails after the first post falls back to lorem for the posts left, so one bad reply
	 * never loses the whole run. An unavailable provider, or a first call that returns nothing usable,
	 * stops the run instead: lorem posts would hide the connector problem that needs attention.
	 *
	 * @since 0.11.0
	 *
	 * @param int       $qty          Number of posts requested.
	 * @param string    $prompt       Topic or instructions typed on the form.
	 * @param array|int $content_size Paragraph count or range.
	 * @param bool      $use_html     Whether the body may contain HTML.
	 *
	 * @return array<int, array<string, string>>|WP_Error Title and body keyed by post index, or the availability problem.
	 */
	private function get_ai_posts( int $qty, string $prompt, $content_size, bool $use_html ) {
		$paragraphs = max( 1, (int) make( Utils::class )->get_qty_from_range( $content_size ) );
		$limit      = min( $qty, $this->ai_content->get_requests_remaining() );
		$deadline   = microtime( true ) + max( 1, (int) apply_filters( 'fakerpress/ai/time_budget', 60 ) );
		$posts      = [];

		for ( $i = 0; $i < $limit; $i++ ) {
			// Keep the last call inside the budget, so the posts left can still save with lorem text.
			$remaining = (int) floor( $deadline - microtime( true ) );

			if ( $remaining < 1 ) {
				break;
			}

			try {
				// Pass the seconds left, so a slow provider cannot run past the rest of the run.
				$post = $this->ai_content->generate_post( $prompt, $paragraphs, $use_html, $remaining );
			} catch ( Ai_Exception $exception ) {
				if ( Ai_Exception::UNAVAILABLE === $exception->getCode() ) {
					return new WP_Error(
						'fakerpress_ai_unavailable',
						$exception->getMessage(),
						[ 'status' => 400 ]
					);
				}

				/**
				 * Fires when a post falls back to lorem text because the AI provider did not answer.
				 *
				 * @since 0.11.0
				 *
				 * @param Ai_Exception $exception The failure that stopped the AI source.
				 */
				do_action( 'fakerpress.ai.fallback', $exception );

				// A run with no AI post at all must not look like a lorem-only request that succeeded.
				if ( 0 === $i ) {
					return new WP_Error(
						'fakerpress_ai_request_failed',
						$exception->getMessage(),
						[ 'status' => 502 ]
					);
				}

				break;
			}

			$posts[ $i ] = [
				'title'   => sanitize_text_field( $post['title'] ),
				'content' => $use_html ? wp_kses_post( $post['content'] ) : sanitize_textarea_field( $post['content'] ),
			];
		}

		return $posts;
	}
}
