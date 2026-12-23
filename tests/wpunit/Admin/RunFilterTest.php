<?php
/**
 * Tests for the WordPress lists filtered to one run.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\Run_Filter;
use FakerPress\Module\Abstract_Module;
use FakerPress\Run_Item_Type;
use FakerPress\UUID;

/**
 * Class RunFilterTest
 *
 * Runs the real WordPress list tables.
 *
 * @since 0.12.2
 */
class RunFilterTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The run the lists are filtered to.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	private string $run_id;

	/**
	 * The page WordPress was on before the test.
	 *
	 * @since 0.12.2
	 *
	 * @var mixed
	 */
	private mixed $pagenow;

	/**
	 * Set up each test.
	 *
	 * @since 0.12.2
	 */
	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		$this->run_id  = UUID::v7( 1767225600000 );
		$this->pagenow = $GLOBALS['pagenow'] ?? null;
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.12.2
	 */
	public function tear_down(): void {
		$_GET               = [];
		$_REQUEST           = [];
		$GLOBALS['pagenow'] = $this->pagenow;
		unset( $GLOBALS['taxnow'] );
		parent::tear_down();
	}

	/**
	 * Opens an admin screen with the run in the address, and adds the hooks.
	 *
	 * @since 0.12.2
	 *
	 * @param string $page   The PHP file of the screen.
	 * @param string $screen The screen ID.
	 * @param string $run    Optional. The value of the parameter.
	 *
	 * @return Run_Filter
	 */
	private function open( string $page, string $screen, ?string $run = null ): Run_Filter {
		$_GET[ Run_Filter::PARAM ]     = $run ?? $this->run_id;
		$_REQUEST[ Run_Filter::PARAM ] = $run ?? $this->run_id;
		$GLOBALS['pagenow']            = $page;
		set_current_screen( $screen );

		$filter = new Run_Filter();
		$filter->hook();

		return $filter;
	}

	/**
	 * Puts an item in the run.
	 *
	 * @since 0.12.2
	 *
	 * @param string $type Meta type.
	 * @param int    $id   Item ID.
	 *
	 * @return int The item ID.
	 */
	private function stamp( string $type, int $id ): int {
		add_metadata( $type, $id, Abstract_Module::RUN_ID_META_KEY, $this->run_id );

		return $id;
	}

	/**
	 * The posts list shows only the run, one page at a time, and other queries are left alone.
	 *
	 * @test
	 */
	public function it_should_filter_the_posts_list(): void {
		$ids = [];
		for ( $i = 0; $i < 3; $i++ ) {
			$ids[] = $this->stamp( 'post', static::factory()->post->create() );
		}
		static::factory()->post->create();
		add_filter( 'edit_post_per_page', static fn() => 2 );

		$this->open( 'edit.php', 'edit-post' );
		wp_edit_posts_query( [ 'post_type' => 'post' ] );

		$this->assertSame( 3, $GLOBALS['wp_query']->found_posts );
		$this->assertCount( 2, $GLOBALS['wp_query']->posts );
		$this->assertCount( 4, get_posts( [ 'numberposts' => -1, 'suppress_filters' => false ] ) );
	}

	/**
	 * A page whose parent is not from the run is still listed, and so are filters other plugins added.
	 *
	 * @test
	 */
	public function it_should_filter_pages_and_keep_other_meta_queries(): void {
		$parent = static::factory()->post->create( [ 'post_type' => 'page' ] );
		$child  = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page', 'post_parent' => $parent ] ) );
		$other  = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		add_post_meta( $child, 'color', 'red' );
		add_post_meta( $parent, 'color', 'red' );

		add_action( 'pre_get_posts', static fn( $query ) => $query->set( 'meta_query', [ [ 'key' => 'color', 'value' => 'red' ] ] ), 5 );
		$this->open( 'edit.php', 'edit-page' );
		wp_edit_posts_query( [ 'post_type' => 'page' ] );

		$this->assertSame( [ $child ], array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) ) );
		$this->assertNotContains( $other, wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/**
	 * What a run made is listed whatever its status, except private posts of others the user may not read.
	 *
	 * @test
	 */
	public function it_should_list_every_status_the_user_may_see(): void {
		$trashed = $this->stamp( 'post', static::factory()->post->create( [ 'post_status' => 'trash' ] ) );
		$private = $this->stamp( 'post', static::factory()->post->create( [ 'post_status' => 'private' ] ) );
		$spam    = $this->stamp( 'comment', static::factory()->comment->create( [ 'comment_approved' => 'spam' ] ) );
		$ids     = static function (): array {
			wp_edit_posts_query( [ 'post_type' => 'post' ] );
			return wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		};

		$this->open( 'edit.php', 'edit-post' );
		$this->assertEqualsCanonicalizing( [ $trashed, $private ], $ids() );

		$comments = _get_list_table( 'WP_Comments_List_Table', [ 'screen' => 'edit-comments' ] );
		$comments->prepare_items();
		$this->assertSame( [ (string) $spam ], wp_list_pluck( $comments->items, 'comment_ID' ) );

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'author' ] ) );
		$this->assertSame( [ $trashed ], $ids() );
	}

	/**
	 * The media list shows only the run.
	 *
	 * @test
	 */
	public function it_should_filter_the_media_list(): void {
		$image = $this->stamp( 'post', static::factory()->attachment->create() );
		static::factory()->attachment->create();

		$this->open( 'upload.php', 'upload' );
		wp_edit_attachments_query( [] );

		$this->assertSame( [ $image ], wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/**
	 * The users and comments lists show only the run, and count only the run.
	 *
	 * @test
	 */
	public function it_should_filter_the_users_and_comments_lists(): void {
		$user    = $this->stamp( 'user', static::factory()->user->create() );
		$comment = $this->stamp( 'comment', static::factory()->comment->create( [ 'comment_post_ID' => static::factory()->post->create() ] ) );
		static::factory()->user->create();
		static::factory()->comment->create( [ 'comment_post_ID' => static::factory()->post->create() ] );

		$this->open( 'users.php', 'users' );
		$users = _get_list_table( 'WP_Users_List_Table', [ 'screen' => 'users' ] );
		$users->prepare_items();

		$this->assertSame( [ $user ], array_keys( $users->items ) );
		$this->assertSame( 1, $users->get_pagination_arg( 'total_items' ) );

		$comments = _get_list_table( 'WP_Comments_List_Table', [ 'screen' => 'edit-comments' ] );
		$comments->prepare_items();

		$this->assertSame( [ (string) $comment ], wp_list_pluck( $comments->items, 'comment_ID' ) );
		$this->assertSame( 1, (int) $comments->get_pagination_arg( 'total_items' ) );
	}

	/**
	 * The terms list shows and counts only the run, a term under a parent from outside it included.
	 *
	 * @test
	 */
	public function it_should_filter_only_the_terms_list(): void {
		$parent = static::factory()->category->create();
		$term   = $this->stamp( 'term', static::factory()->category->create( [ 'parent' => $parent ] ) );
		delete_option( 'category_children' );

		$url = ( new Run_Filter() )->get_url( Run_Item_Type::TERMS, 'category', $this->run_id );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $_REQUEST );

		$this->open( 'edit-tags.php', 'edit-category' );
		$GLOBALS['taxnow'] = 'category';
		do_action( 'load-edit-tags.php' );

		$table = _get_list_table( 'WP_Terms_List_Table', [ 'screen' => 'edit-category' ] );
		$table->prepare_items();

		// WordPress stores the hierarchy from a query of its own, and a filtered one would stay in the options.
		$this->assertSame( [ $parent => [ $term ] ], _get_term_hierarchy( 'category' ) );

		do_action( 'admin_enqueue_scripts', 'edit-tags.php' );

		$this->assertSame( 1, (int) $table->get_pagination_arg( 'total_items' ) );
		$this->assertGreaterThan( 2, (int) wp_count_terms( [ 'taxonomy' => 'category' ] ) );

		ob_start();
		$table->display_rows_or_placeholder();
		$rows = (string) ob_get_clean();

		$this->assertStringContainsString( "tag-{$term}", $rows );
		$this->assertStringNotContainsString( "id=\"tag-{$parent}\"", $rows );
	}

	/**
	 * The notice names the run and links to the whole list, and the forms keep the run.
	 *
	 * @test
	 */
	public function it_should_say_the_list_is_filtered(): void {
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?post_type=page&paged=2&' . Run_Filter::PARAM . '=' . $this->run_id;

		$filter = $this->open( 'edit.php', 'edit-page' );

		ob_start();
		$filter->render_notice();
		$notice = (string) ob_get_clean();

		$this->assertStringContainsString( wp_date( get_option( 'date_format' ), 1767225600 ), $notice );
		$this->assertStringContainsString( 'href="/wp-admin/edit.php?post_type=page"', $notice );

		ob_start();
		do_action( 'restrict_manage_posts', 'page', 'top' );
		$this->assertStringContainsString( 'name="' . Run_Filter::PARAM . '" value="' . $this->run_id . '"', (string) ob_get_clean() );

		set_current_screen( 'dashboard' );
		ob_start();
		$filter->render_notice();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Without a valid run ID no hook is added.
	 *
	 * @test
	 */
	public function it_should_do_nothing_without_a_valid_run(): void {
		foreach ( [ '', 'not-a-uuid', wp_generate_uuid4(), "{$this->run_id}' OR 1=1" ] as $run ) {
			$filter = $this->open( 'edit.php', 'edit-post', $run );

			$this->assertFalse( has_action( 'pre_get_posts', [ $filter, 'filter_posts' ] ), $run );
			$this->assertFalse( has_filter( 'users_list_table_query_args', [ $filter, 'filter_query_args' ] ), $run );
			$this->assertFalse( has_action( 'admin_notices', [ $filter, 'render_notice' ] ), $run );
		}

		$filter = $this->open( 'edit.php', 'edit-post' );

		foreach (
			[
				[ 'pre_get_posts', 'filter_posts', 10 ],
				[ 'users_list_table_query_args', 'filter_query_args', 10 ],
				[ 'comments_list_table_query_args', 'filter_comments', 10 ],
				[ 'load-edit-tags.php', 'start_filtering_terms', 10 ],
				[ 'admin_enqueue_scripts', 'stop_filtering_terms', 0 ],
				[ 'restrict_manage_posts', 'render_field', 10 ],
				[ 'restrict_manage_users', 'render_field_once', 10 ],
				[ 'restrict_manage_comments', 'render_field', 10 ],
				[ 'admin_notices', 'render_notice', 10 ],
			] as [ $hook, $method, $priority ]
		) {
			$this->assertSame( $priority, has_filter( $hook, [ $filter, $method ] ), $hook );
		}

		$filter->start_filtering_terms();
		$this->assertSame( 10, has_filter( 'get_terms_args', [ $filter, 'filter_terms' ] ) );
		$filter->stop_filtering_terms();
		$this->assertFalse( has_filter( 'get_terms_args', [ $filter, 'filter_terms' ] ) );
	}

	/**
	 * There is a link only for the lists the user can open.
	 *
	 * @test
	 */
	public function it_should_only_link_to_lists_the_user_can_open(): void {
		$filter = new Run_Filter();
		$urls   = fn(): array => array_map(
			fn( array $list ): bool => $filter->get_url( $list[0], $list[1], $this->run_id ) !== null,
			[ [ Run_Item_Type::POSTS, 'post' ], [ Run_Item_Type::POSTS, 'page' ], [ Run_Item_Type::ATTACHMENTS, 'attachment' ], [ Run_Item_Type::COMMENTS, '' ], [ Run_Item_Type::TERMS, 'category' ], [ Run_Item_Type::USERS, '' ] ]
		);

		$this->assertSame( [ true, true, true, true, true, true ], $urls() );
		$this->assertNull( $filter->get_url( Run_Item_Type::POSTS, 'fp_unknown', $this->run_id ) );
		$this->assertNull( $filter->get_url( Run_Item_Type::TERMS, 'fp_unknown', $this->run_id ) );

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'author' ] ) );

		$this->assertSame( [ true, false, true, true, false, false ], $urls() );
	}
}
