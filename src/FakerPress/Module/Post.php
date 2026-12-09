<?php
/**
 * Generation module for posts of any public post type.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress;
use FakerPress\Exceptions\Openai_Exception;
use FakerPress\Utils;
use FakerPress\Utils\Openai;
use FakerPress\Provider\Lorem_Text;
use WP_Error;

use function FakerPress\make;
use function FakerPress\get;
use function FakerPress\is_truthy;

/**
 * Generates posts with the WP_Post provider, flags them as FakerPress content and adds their meta.
 */
class Post extends Abstract_Module {
	/**
	 * Meta key that stores the slug of the module that generated a post.
	 *
	 * The flag alone is not proof: see `is_generated()`.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	public const META_KEY_MODULE = '_fakerpress_module';

	/**
	 * Fetches post text from OpenAI when the request asks for that content source.
	 *
	 * @since 0.11.0
	 *
	 * @var Openai
	 */
	protected Openai $openai;

	/**
	 * @since 0.11.0
	 *
	 * @param Openai $openai OpenAI client.
	 */
	public function __construct( Openai $openai ) {
		$this->openai = $openai;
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
	public function hook(): void {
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

		$args        = wp_parse_args( $args, $defaults );
		$query_posts = new \WP_Query( $args );

		return array_map( 'absint', $query_posts->posts );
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

		return wp_delete_post( $item->ID, true );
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

		return $post_id;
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
		$post_types = array_intersect( get_post_types( [ 'public' => true ] ), $post_types );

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

		// Fetch the optional OpenAI source.
		$use_ai    = is_truthy( get( $request, 'use_ai', false ) );
		$ai_prompt = trim( (string) get( $request, 'ai_prompt', '' ) );
		$ai_model  = trim( (string) get( $request, 'ai_model', Openai::DEFAULT_MODEL ) );
		$ai_posts  = [];

		if ( $use_ai ) {
			$ai_posts = $this->get_ai_posts( $qty, $ai_prompt, $ai_model, $post_content_size, $post_content_use_html );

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
			$post_id   = $generated->save();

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
	 * never loses the whole run. A missing or rejected key, or a first call that returns nothing usable,
	 * stops the run instead: lorem posts would hide the setting or the API problem that needs attention.
	 *
	 * @since 0.11.0
	 *
	 * @param int       $qty          Number of posts requested.
	 * @param string    $prompt       Topic or instructions typed on the form.
	 * @param string    $model        Model name.
	 * @param array|int $content_size Paragraph count or range.
	 * @param bool      $use_html     Whether the body may contain HTML.
	 *
	 * @return array<int, array<string, string>>|WP_Error Title and body keyed by post index, or the key problem.
	 */
	private function get_ai_posts( int $qty, string $prompt, string $model, $content_size, bool $use_html ) {
		$paragraphs = max( 1, (int) make( Utils::class )->get_qty_from_range( $content_size ) );
		$limit      = min( $qty, $this->openai->get_max_requests_per_run() );
		$deadline   = microtime( true ) + max( 1, (int) apply_filters( 'fakerpress/openai/time_budget', 60 ) );
		$posts      = [];

		for ( $i = 0; $i < $limit; $i++ ) {
			// Keep the last call inside the budget, so the posts left can still save with lorem text.
			$remaining = (int) floor( $deadline - microtime( true ) );

			if ( $remaining < 1 ) {
				break;
			}

			try {
				$post = $this->openai->generate_post( $prompt, $model, $paragraphs, $use_html, $remaining );
			} catch ( Openai_Exception $exception ) {
				if ( in_array( $exception->getCode(), [ Openai_Exception::NO_KEY, Openai_Exception::AUTH ], true ) ) {
					return new WP_Error(
						'fakerpress_openai_key',
						$exception->getMessage(),
						[ 'status' => 400 ]
					);
				}

				/**
				 * Fires when a post falls back to lorem text because OpenAI did not answer.
				 *
				 * @since 0.11.0
				 *
				 * @param Openai_Exception $exception The failure that stopped the AI source.
				 */
				do_action( 'fakerpress.openai.fallback', $exception );

				// A run with no AI post at all must not look like a lorem-only request that succeeded.
				if ( 0 === $i ) {
					return new WP_Error(
						'fakerpress_openai_unavailable',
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
