<?php
/**
 * Filters the WordPress lists down to what one generation run made.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin;

use FakerPress\Module\Abstract_Module;
use FakerPress\Run_Item_Type;
use FakerPress\UUID;

defined( 'ABSPATH' ) || exit;

/**
 * Links to the WordPress lists filtered to one run, and filters them.
 *
 * @since 0.12.2
 */
class Run_Filter {

	/**
	 * The query parameter with the run ID.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	public const PARAM = 'fakerpress_run';

	/**
	 * Adds the hooks, only when the request asks for a run.
	 *
	 * @since 0.12.2
	 *
	 * @return void
	 */
	public function hook(): void {
		if ( $this->get_run_id() === null ) {
			return;
		}

		add_action( 'pre_get_posts', [ $this, 'filter_posts' ] );
		add_filter( 'users_list_table_query_args', [ $this, 'filter_query_args' ] );
		add_filter( 'comments_list_table_query_args', [ $this, 'filter_comments' ] );

		// The terms list has no filter of its own. It runs its queries between these two actions.
		add_action( 'load-edit-tags.php', [ $this, 'start_filtering_terms' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'stop_filtering_terms' ], 0 );

		add_action( 'restrict_manage_posts', [ $this, 'render_field' ], 10, 0 );
		add_action( 'restrict_manage_users', [ $this, 'render_field_once' ] );
		add_action( 'restrict_manage_comments', [ $this, 'render_field' ], 10, 0 );
		add_action( 'admin_notices', [ $this, 'render_notice' ] );
	}

	/**
	 * Gets the run the request asks for.
	 *
	 * @since 0.12.2
	 *
	 * @return ?string The run ID, or null when the request has none or it is not a version 7 UUID.
	 */
	public function get_run_id(): ?string {
		$run_id = isset( $_REQUEST[ self::PARAM ] ) && is_string( $_REQUEST[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ self::PARAM ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only filters what a list shows.

		return UUID::is_v7( $run_id ) ? strtolower( $run_id ) : null;
	}

	/**
	 * Gets the address of the list of one kind of item, filtered to a run.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Item_Type $type    The type of the items.
	 * @param string        $subtype The post type or taxonomy.
	 * @param string        $run_id  The run ID.
	 *
	 * @return ?string The address, or null when there is no such list or the current user cannot open it.
	 */
	public function get_url( Run_Item_Type $type, string $subtype, string $run_id ): ?string {
		$post_type = $type === Run_Item_Type::POSTS ? get_post_type_object( $subtype ) : null;
		$taxonomy  = $type === Run_Item_Type::TERMS ? get_taxonomy( $subtype ) : null;

		[ $capability, $page, $args ] = match ( $type ) {
			// Without all_posts, people who cannot edit others' posts only see their own.
			Run_Item_Type::POSTS       => [
				$post_type && $post_type->show_ui ? $post_type->cap->edit_posts : 'do_not_allow',
				'edit.php',
				[
					'post_type' => $subtype,
					'all_posts' => 1,
				],
			],
			Run_Item_Type::ATTACHMENTS => [ 'upload_files', 'upload.php', [ 'mode' => 'list' ] ],
			Run_Item_Type::COMMENTS    => [ 'edit_posts', 'edit-comments.php', [] ],
			Run_Item_Type::USERS       => [ 'list_users', 'users.php', [] ],
			// Sorted by name, or a hierarchical list leaves out terms whose parent is not from the run.
			Run_Item_Type::TERMS       => [
				$taxonomy && $taxonomy->show_ui ? $taxonomy->cap->manage_terms : 'do_not_allow',
				'edit-tags.php',
				[
					'taxonomy' => $subtype,
					'orderby'  => 'name',
					'order'    => 'asc',
				],
			],
		};

		return current_user_can( $capability ) ? add_query_arg( $args + [ self::PARAM => $run_id ], admin_url( $page ) ) : null;
	}

	/**
	 * Filters the posts list and the media list.
	 *
	 * @since 0.12.2
	 *
	 * @param \WP_Query $query The query about to run.
	 *
	 * @return void
	 */
	public function filter_posts( \WP_Query $query ): void {
		if ( ! $query->is_main_query() || ! in_array( $GLOBALS['pagenow'] ?? '', [ 'edit.php', 'upload.php' ], true ) ) {
			return;
		}

		$query->set( 'meta_query', $this->filter_query_args( [ 'meta_query' => $query->get( 'meta_query' ) ] )['meta_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Finds the items of one run by their run ID, one page at a time.

		// A run can make posts of any status, trash included. `perm` keeps other people's private posts out.
		if ( ! $query->get( 'post_status' ) ) {
			$query->set( 'post_status', [ ...array_values( get_post_stati( [ 'internal' => false ] ) ), 'trash' ] );
			$query->set( 'perm', 'readable' );
		}
	}

	/**
	 * Filters the comments list. With no status asked for it also shows spam and trash, which a run can make.
	 *
	 * @since 0.12.2
	 *
	 * @param array $args Comment query arguments.
	 *
	 * @return array
	 */
	public function filter_comments( array $args ): array {
		if ( empty( $args['status'] ) ) {
			$args['status'] = 'any';
		}

		return $this->filter_query_args( $args );
	}

	/**
	 * Adds the run to the arguments of a WordPress query.
	 *
	 * @since 0.12.2
	 *
	 * @param array $args Query arguments.
	 *
	 * @return array
	 */
	public function filter_query_args( array $args ): array {
		$run = [
			'key'   => Abstract_Module::RUN_ID_META_KEY,
			'value' => $this->get_run_id(),
		];

		$args['meta_query'] = empty( $args['meta_query'] ) ? [ $run ] : [ $args['meta_query'], $run ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Finds the items of one run by their run ID, one page at a time.

		return $args;
	}

	/**
	 * Starts filtering the term queries of the terms list.
	 *
	 * @since 0.12.2
	 *
	 * @return void
	 */
	public function start_filtering_terms(): void {
		add_filter( 'get_terms_args', [ $this, 'filter_terms' ], 10, 2 );
	}

	/**
	 * Stops filtering term queries, before the rest of the screen makes its own.
	 *
	 * @since 0.12.2
	 *
	 * @return void
	 */
	public function stop_filtering_terms(): void {
		remove_filter( 'get_terms_args', [ $this, 'filter_terms' ] );
	}

	/**
	 * Filters the two queries of the terms list: the one for the page, which has a page number, and the count.
	 *
	 * Any other query is left alone, such as the one WordPress caches the hierarchy of a taxonomy from.
	 *
	 * @since 0.12.2
	 *
	 * @param array     $args       Term query arguments.
	 * @param ?string[] $taxonomies The taxonomies the query is for.
	 *
	 * @return array
	 */
	public function filter_terms( array $args, ?array $taxonomies ): array {
		$is_list = isset( $args['page'] ) || ( $args['fields'] ?? '' ) === 'count';

		if ( ! $is_list || (array) $taxonomies !== [ $GLOBALS['taxnow'] ?? '' ] ) {
			return $args;
		}

		return $this->filter_query_args( $args );
	}

	/**
	 * Keeps the run when the form around a list is sent, such as to search it or jump to a page.
	 *
	 * @since 0.12.2
	 *
	 * @return void
	 */
	public function render_field(): void {
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::PARAM ), esc_attr( (string) $this->get_run_id() ) );
	}

	/**
	 * Keeps the run in the users form, whose action runs above and below the list.
	 *
	 * @since 0.12.2
	 *
	 * @param string $which Where the action runs, `top` or `bottom`.
	 *
	 * @return void
	 */
	public function render_field_once( string $which ): void {
		if ( $which === 'top' ) {
			$this->render_field();
		}
	}

	/**
	 * Says on the list that it is filtered, with a link to clear the filter.
	 *
	 * @since 0.12.2
	 *
	 * @return void
	 */
	public function render_notice(): void {
		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->base, [ 'edit', 'upload', 'users', 'edit-comments', 'edit-tags' ], true ) ) {
			return;
		}

		$started = (int) floor( (int) UUID::timestamp_ms( (string) $this->get_run_id() ) / 1000 );

		wp_admin_notice(
			sprintf(
				/* translators: 1: Date and time, 2: Opening link tag, 3: Closing link tag. */
				esc_html__( 'Showing only what FakerPress generated in the run of %1$s. %2$sShow everything%3$s', 'fakerpress' ),
				'<strong>' . esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $started ) ) . '</strong>',
				'<a href="' . esc_url( remove_query_arg( [ self::PARAM, 'paged', 'orderby', 'order' ] ) ) . '">',
				'</a>'
			),
			[ 'type' => 'info' ]
		);
	}
}
