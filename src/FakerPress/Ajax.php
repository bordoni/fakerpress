<?php
/**
 * AJAX handlers that back the Select2 search fields.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Admin\View\Post_View;

defined( 'ABSPATH' ) || exit;

/**
 * Class Ajax.
 *
 * Handles AJAX requests for Select2 search fields.
 *
 * @since 0.1.0
 *
 * @package FakerPress
 */
class Ajax {

	/**
	 * Most results one page of a post or author search returns.
	 *
	 * @since 0.10.3
	 *
	 * @var int
	 */
	public const MAX_PAGE_LIMIT = 25;

	/**
	 * Register AJAX hooks.
	 *
	 * @since 0.1.0
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . Plugin::$slug . '.select2-WP_Query', [ $this, 'query_posts' ] );
		add_action( 'wp_ajax_' . Plugin::$slug . '.search_authors', [ $this, 'search_authors' ] );
		add_action( 'wp_ajax_' . Plugin::$slug . '.select2-search_terms', [ $this, 'search_terms' ] );
	}

	/**
	 * Handles term search AJAX requests.
	 *
	 * @since 0.1.0
	 * @deprecated 0.11.0 Use the REST API endpoint /fakerpress/v1/terms/search instead.
	 *
	 * @param array|null $request Optional request data override.
	 *
	 * @return object|void Response object or void when sending JSON.
	 */
	public function search_terms( $request = null ) {
		$response = (object) [
			'status'  => false,
			'message' => __( 'Your request has failed', 'fakerpress' ),
			'results' => [],
			'more'    => true,
		];

		if ( ( ! is_ajax() && is_null( $request ) ) || ! is_user_logged_in() ) {
			return ( is_ajax() ? wp_send_json( $response ) : $response );
		}

		$request = (object) wp_parse_args(
			$request,
			[
				'search'     => get_request_var( 'search', '' ),
				'post_type'  => get_request_var( 'post_type' ),
				'taxonomies' => get_request_var( 'taxonomies', [] ),
				'exclude'    => get_request_var( 'exclude', [] ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Request field read into the search object, not a query argument.
				'page'       => absint( get_request_var( 'page', 0 ) ),
				'page_limit' => absint( get_request_var( 'page_limit', 10 ) ),
				'nonce'      => get_request_var( 'nonce' ),
			]
		);

		if ( ! wp_verify_nonce( $request->nonce, Plugin::$slug . '-select2-search_terms' ) ) {
			$response->message = esc_attr__( 'Invalid nonce verification', 'fakerpress' );

			return ( is_ajax() ? wp_send_json( $response ) : $response );
		}

		if ( ! current_user_can( 'publish_posts' ) ) {
			$response->message = esc_attr__( 'Your user needs the "publish_posts" permissions to search for terms.', 'fakerpress' );

			return ( is_ajax() ? wp_send_json( $response ) : $response );
		}

		// After the nonce and capability checks, so rejected requests stay quiet.
		_deprecated_function( __METHOD__, '0.11.0', 'the REST API endpoint /fakerpress/v1/terms/search' );

		if ( empty( $request->post_type ) ) {
			$request->post_type = get_post_types( [ 'public' => true ] );
		}

		$response->status  = true;
		$response->message = __( 'Request successful', 'fakerpress' );

		foreach ( $request->taxonomies as $taxonomy ) {
			$response->taxonomies[] = get_taxonomy( $taxonomy );
		}

		$args = [
			'hide_empty' => false,
			'number'     => $request->page_limit,
			'offset'     => $request->page_limit * ( $request->page - 1 ),
		];

		if ( ! empty( $request->search ) ) {
			$args['search'] = $request->search;
		}

		if ( ! empty( $request->exclude ) ) {
			$args['exclude'] = $request->exclude; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Paginated Select2 term search, the caller passes the term IDs to leave out.
		}

		$response->args = $args;

		$terms = get_terms( array_merge( $args, [ 'taxonomy' => (array) $request->taxonomies ] ) );

		// Setting up Select2.
		foreach ( $terms as $term ) {
			$response->results[] = [
				'id'       => $term->term_id,
				'value'    => $term->term_id,
				'name'     => $term->name,
				'taxonomy' => $term->taxonomy,
			];
		}

		if ( empty( $response->results ) || count( $response->results ) < $request->page_limit ) {
			$response->more = false;
		}

		return ( is_ajax() ? wp_send_json( $response ) : $response );
	}

	/**
	 * Handles the post search behind the Parent Posts and attachment post pickers.
	 *
	 * Reads only the search text, page, page size and post types from the request. Post types the
	 * current user cannot edit are dropped, only published and readable private posts without a
	 * password are searched, and each result carries just `id`, `value` and `name` (the title).
	 *
	 * @since 0.1.0
	 * @since 0.10.3 Builds its own query from a few request fields and returns only `id`, `value` and `name`.
	 *
	 * @param array|null $request Optional request data override.
	 *
	 * @return object|void Response object or void when sending JSON.
	 */
	public function query_posts( $request = null ) {
		$response = (object) [
			'status'  => false,
			'message' => __( 'Your request has failed', 'fakerpress' ),
			'results' => [],
			'more'    => false,
		];

		if ( ( ! is_ajax() && is_null( $request ) ) || ! is_user_logged_in() ) {
			return $this->respond( $response, 403 );
		}

		$request = (object) wp_parse_args(
			$request,
			[
				'search'     => get_request_var( 'search', '' ),
				'post_type'  => get_request_var( 'post_type', [] ),
				'page'       => get_request_var( 'page', 1 ),
				'page_limit' => get_request_var( 'page_limit', 10 ),
				'nonce'      => get_request_var( 'nonce', '' ),
			]
		);

		if ( ! is_string( $request->nonce ) || ! wp_verify_nonce( $request->nonce, Plugin::$slug . '-select2-WP_Query' ) ) {
			$response->message = esc_attr__( 'Invalid nonce verification', 'fakerpress' );

			return $this->respond( $response, 403 );
		}

		$capability = $this->get_capability_required();

		if ( ! current_user_can( $capability ) ) {
			$response->message = sprintf(
				/* translators: %s: Name of the WordPress capability the current user is missing. */
				__( 'Your user needs the "%s" permission to search for posts.', 'fakerpress' ),
				$capability
			);

			return $this->respond( $response, 403 );
		}

		[ $page, $page_limit ] = $this->get_paging( $request->page, $request->page_limit );

		$response->status  = true;
		$response->message = __( 'Request successful', 'fakerpress' );

		$search     = is_string( $request->search ) ? sanitize_text_field( $request->search ) : '';
		$post_types = $this->get_searchable_post_types( $request->post_type );

		if ( empty( $post_types ) ) {
			return $this->respond( $response );
		}

		// With several post types WP_Query checks a `read_private_multiple_post_types` capability nobody has,
		// so `perm` is only needed when the user cannot read private posts of every type searched.
		$can_read_private = true;

		foreach ( $post_types as $post_type ) {
			if ( ! current_user_can( get_post_type_object( $post_type )->cap->read_private_posts ) ) {
				$can_read_private = false;
				break;
			}
		}

		$query = new \WP_Query(
			[
				'post_type'           => $post_types,
				'post_status'         => [ 'publish', 'private' ],
				'perm'                => $can_read_private ? '' : 'readable',
				'has_password'        => false,
				's'                   => wp_slash( $search ),
				'search_columns'      => [ 'post_title' ],
				'orderby'             => [
					'title' => 'ASC',
					'ID'    => 'ASC',
				],
				'posts_per_page'      => $page_limit,
				'paged'               => $page,
				'ignore_sticky_posts' => true,
			]
		);

		foreach ( $query->posts as $post ) {
			// A second check per post. A dropped post leaves the page short, which the picker does not mind.
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}

			$response->results[] = [
				'id'    => (int) $post->ID,
				'value' => (string) $post->ID,
				'name'  => (string) $post->post_title,
			];
		}

		$response->more = $query->max_num_pages > $page;

		return $this->respond( $response );
	}

	/**
	 * Handles the author search behind the Author pickers.
	 *
	 * Each result carries just `id`, `value` and `name` (the display name). Users who cannot
	 * `list_users` only find users who can write posts, and cannot match on email addresses.
	 *
	 * @since 0.1.0
	 * @since 0.10.3 Returns only `id`, `value` and `name`, and starts on the first page when none is sent.
	 *
	 * @param array|null $request Optional request data override.
	 *
	 * @return object|void Response object or void when sending JSON.
	 */
	public function search_authors( $request = null ) {
		$response = (object) [
			'status'  => false,
			'message' => __( 'Your request has failed', 'fakerpress' ),
			'results' => [],
			'more'    => false,
		];

		if ( ( ! is_ajax() && is_null( $request ) ) || ! is_user_logged_in() ) {
			return $this->respond( $response, 403 );
		}

		$request = (object) wp_parse_args(
			$request,
			[
				'search'     => get_request_var( 'search', '' ),
				'page'       => get_request_var( 'page', 1 ),
				'page_limit' => get_request_var( 'page_limit', 10 ),
				'nonce'      => get_request_var( 'nonce', '' ),
			]
		);

		if ( ! is_string( $request->nonce ) || ! wp_verify_nonce( $request->nonce, Plugin::$slug . '-select2-search_authors' ) ) {
			$response->message = esc_attr__( 'Invalid nonce verification', 'fakerpress' );

			return $this->respond( $response, 403 );
		}

		$capability = $this->get_capability_required();

		if ( ! current_user_can( $capability ) ) {
			$response->message = sprintf(
				/* translators: %s: Name of the WordPress capability the current user is missing. */
				__( 'Your user needs the "%s" permission to search for authors.', 'fakerpress' ),
				$capability
			);

			return $this->respond( $response, 403 );
		}

		[ $page, $page_limit ] = $this->get_paging( $request->page, $request->page_limit );

		$response->status  = true;
		$response->message = __( 'Request successful', 'fakerpress' );

		$can_list_users = current_user_can( 'list_users' );
		$search         = is_string( $request->search ) ? sanitize_text_field( $request->search ) : '';

		$query_args = [
			'fields'  => [ 'ID', 'display_name' ],
			'orderby' => [
				'display_name' => 'ASC',
				'ID'           => 'ASC',
			],
			'number'  => $page_limit,
			'paged'   => $page,
		];

		// Same limit core's REST users endpoint applies: without `list_users`, only users who can write posts.
		if ( ! $can_list_users ) {
			$query_args['capability'] = 'edit_posts';
		}

		if ( $search !== '' ) {
			$query_args['search']         = '*' . $search . '*';
			$query_args['search_columns'] = [ 'user_nicename', 'display_name' ];

			if ( $can_list_users ) {
				$query_args['search_columns'][] = 'user_login';
				$query_args['search_columns'][] = 'user_email';
			}
		}

		$users = new \WP_User_Query( $query_args );

		foreach ( $users->get_results() as $user ) {
			$response->results[] = [
				'id'    => (int) $user->ID,
				'value' => (string) $user->ID,
				'name'  => (string) $user->display_name,
			];
		}

		$response->more = $users->get_total() > $page * $page_limit;

		return $this->respond( $response );
	}

	/**
	 * Gets the capability needed to call the post and author searches.
	 *
	 * Matches the capability of the FakerPress pages that use them (Posts and Attachments).
	 *
	 * @since 0.10.3
	 *
	 * @return string
	 */
	public function get_capability_required(): string {
		$view = make( View_Factory::class )->get( Post_View::get_slug() );

		return $view ? $view->get_capability_required() : 'publish_posts';
	}

	/**
	 * Gets the post types a post search may look in.
	 *
	 * Takes the requested post types (a list or a comma-separated string), or every public one
	 * when none are given, and keeps only those that exist and the current user can edit.
	 * Attachments are always left out.
	 *
	 * @since 0.10.3
	 *
	 * @param mixed $requested Requested post types.
	 *
	 * @return string[] Post type names.
	 */
	protected function get_searchable_post_types( $requested ): array {
		if ( is_string( $requested ) ) {
			$requested = explode( ',', $requested );
		}

		$requested = array_filter( (array) $requested, 'is_string' );
		$requested = array_filter( array_map( 'sanitize_key', $requested ) );

		if ( empty( $requested ) ) {
			$requested = get_post_types( [ 'public' => true ] );
		}

		$post_types = [];

		foreach ( $requested as $name ) {
			$object = get_post_type_object( $name );

			if ( ! $object || $name === 'attachment' || ! $object->show_ui || ! current_user_can( $object->cap->edit_posts ) ) {
				continue;
			}

			$post_types[] = $name;
		}

		return array_values( array_unique( $post_types ) );
	}

	/**
	 * Reads the page and page size of a search request.
	 *
	 * The page starts at 1, and the page size defaults to 10 and is kept at or below `MAX_PAGE_LIMIT`.
	 *
	 * @since 0.10.3
	 *
	 * @param mixed $page       Requested page.
	 * @param mixed $page_limit Requested page size.
	 *
	 * @return int[] The page and the page size.
	 */
	protected function get_paging( $page, $page_limit ): array {
		$page       = is_numeric( $page ) ? max( 1, (int) $page ) : 1;
		$page_limit = is_numeric( $page_limit ) ? (int) $page_limit : 0;
		$page_limit = $page_limit > 0 ? min( $page_limit, static::MAX_PAGE_LIMIT ) : 10;

		return [ $page, $page_limit ];
	}

	/**
	 * Sends the response as JSON on Ajax requests, or returns it.
	 *
	 * @since 0.10.3
	 *
	 * @param object   $response    Response object.
	 * @param int|null $status_code HTTP status code for the JSON response.
	 *
	 * @return object|void Response object or void when sending JSON.
	 */
	protected function respond( $response, $status_code = null ) {
		if ( ! is_ajax() ) {
			return $response;
		}

		wp_send_json( $response, $status_code );
	}
}
