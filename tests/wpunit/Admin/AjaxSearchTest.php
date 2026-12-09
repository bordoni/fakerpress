<?php
/**
 * Tests for the admin Ajax author and post search handlers.
 *
 * @since 0.10.3
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Ajax;
use FakerPress\Plugin;
use function FakerPress\make;

/**
 * Class AjaxSearchTest
 *
 * The Posts and Attachments pickers read `{ id, value, name }` from these handlers. They are
 * called here with an explicit request array, which takes the same path as an Ajax call.
 *
 * @since 0.10.3
 */
class AjaxSearchTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Fields a picker result is allowed to carry.
	 *
	 * @var string[]
	 */
	private const RESULT_FIELDS = [ 'id', 'name', 'value' ];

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
		];

		// A site that lets authors generate: by default the FakerPress pages are for administrators.
		update_option( 'fakerpress_generate_capability', 'publish_posts' );
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_GET     = $this->saved['get'];
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		foreach ( [ 'fp_locked', 'fp_hidden' ] as $post_type ) {
			if ( post_type_exists( $post_type ) ) {
				unregister_post_type( $post_type );
			}
		}

		parent::tearDown();
	}

	/**
	 * Run the author search as the current user.
	 *
	 * @param array $args Request fields; a valid nonce is added unless one is given.
	 *
	 * @return object
	 */
	private function search_authors( array $args = [] ) {
		$args = array_merge( [ 'nonce' => wp_create_nonce( Plugin::$slug . '-select2-search_authors' ) ], $args );

		return make( Ajax::class )->search_authors( $args );
	}

	/**
	 * Run the post search as the current user.
	 *
	 * @param array $args Request fields; a valid nonce is added unless one is given.
	 *
	 * @return object
	 */
	private function query_posts( array $args = [] ) {
		$args = array_merge( [ 'nonce' => wp_create_nonce( Plugin::$slug . '-select2-WP_Query' ) ], $args );

		return make( Ajax::class )->query_posts( $args );
	}

	/**
	 * IDs in a response, as integers.
	 *
	 * @param object $response Handler response.
	 *
	 * @return int[]
	 */
	private function result_ids( $response ): array {
		return array_map(
			static function ( $result ) {
				return (int) $result['id'];
			},
			$response->results
		);
	}

	/**
	 * Every result carries exactly `id`, `value` and `name`.
	 *
	 * @param object $response Handler response.
	 *
	 * @return void
	 */
	private function assert_picker_fields_only( $response ): void {
		$this->assertNotEmpty( $response->results, 'Expected at least one result.' );

		foreach ( $response->results as $result ) {
			$this->assertIsArray( $result );
			$keys = array_keys( $result );
			sort( $keys );
			$this->assertSame( self::RESULT_FIELDS, $keys );
			$this->assertIsInt( $result['id'] );
			$this->assertSame( (string) $result['id'], $result['value'] );
			$this->assertIsString( $result['name'] );
		}
	}

	/**
	 * Create a user with a role and make them the current user.
	 *
	 * @param string $role Role slug.
	 *
	 * @return int User ID.
	 */
	private function become( string $role ): int {
		$user_id = static::factory()->user->create( [ 'role' => $role ] );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Author search results carry only the fields the picker reads, named by display name.
	 *
	 * @test
	 */
	public function it_should_return_only_picker_fields_for_authors(): void {
		$this->become( 'administrator' );
		$user_id = static::factory()->user->create(
			[
				'role'         => 'editor',
				'user_login'   => 'quillwright',
				'display_name' => 'Quill Wright',
			]
		);

		$response = $this->search_authors( [ 'search' => 'quill' ] );

		$this->assertTrue( $response->status );
		$this->assert_picker_fields_only( $response );
		$this->assertSame(
			[
				[
					'id'    => $user_id,
					'value' => (string) $user_id,
					'name'  => 'Quill Wright',
				],
			],
			$response->results
		);
	}

	/**
	 * The encoded author response carries no account fields at all.
	 *
	 * @test
	 */
	public function it_should_keep_account_fields_out_of_the_author_response(): void {
		$this->become( 'administrator' );
		$user_id = static::factory()->user->create(
			[
				'role'         => 'author',
				'user_login'   => 'marrowfield',
				'user_email'   => 'marrowfield@example.org',
				'user_url'     => 'https://marrowfield.example.org',
				'display_name' => 'Marrow Field',
			]
		);
		$user    = get_userdata( $user_id );

		// Unescaped slashes, so stored values that contain `/` are matched as they are.
		$json = wp_json_encode( $this->search_authors( [ 'search' => 'marrow' ] ), JSON_UNESCAPED_SLASHES );

		$this->assertStringContainsString( 'Marrow Field', $json );

		foreach ( [ 'user_pass', 'user_activation_key', 'user_email', 'user_login', 'user_url', 'caps', 'allcaps', 'roles', 'marrowfield@example.org', $user->user_pass ] as $needle ) {
			$this->assertStringNotContainsString( $needle, $json );
		}
	}

	/**
	 * The first page is returned when no page is sent, which is how the picker calls it.
	 *
	 * @test
	 */
	public function it_should_return_the_first_page_of_authors_when_no_page_is_sent(): void {
		$this->become( 'administrator' );
		$user_id = static::factory()->user->create(
			[
				'role'         => 'author',
				'display_name' => 'Fennimore Pike',
			]
		);

		$response = $this->search_authors( [ 'search' => 'Fennimore' ] );

		$this->assertSame( [ $user_id ], $this->result_ids( $response ) );
	}

	/**
	 * Author search caps the page size.
	 *
	 * @test
	 */
	public function it_should_cap_the_author_page_size(): void {
		$this->become( 'administrator' );
		static::factory()->user->create_many( 30, [ 'role' => 'author' ] );

		$response = $this->search_authors( [ 'page_limit' => 500 ] );

		$this->assertCount( 25, $response->results );
		$this->assertTrue( $response->more );
	}

	/**
	 * Users below the FakerPress admin capability get nothing back.
	 *
	 * @test
	 */
	public function it_should_refuse_author_search_without_the_admin_capability(): void {
		static::factory()->user->create( [ 'display_name' => 'Hollis Grey' ] );

		foreach ( [ 'subscriber', 'contributor' ] as $role ) {
			$this->become( $role );

			$response = $this->search_authors( [ 'search' => 'Hollis' ] );

			$this->assertFalse( $response->status, $role );
			$this->assertSame( [], $response->results, $role );
		}
	}

	/**
	 * A request without a valid nonce gets nothing back.
	 *
	 * @test
	 */
	public function it_should_refuse_author_search_with_a_bad_nonce(): void {
		$this->become( 'administrator' );
		static::factory()->user->create( [ 'display_name' => 'Hollis Grey' ] );

		$response = $this->search_authors(
			[
				'search' => 'Hollis',
				'nonce'  => wp_create_nonce( 'something-else' ),
			]
		);

		$this->assertFalse( $response->status );
		$this->assertSame( [], $response->results );
	}

	/**
	 * Without `list_users`, the search only lists users who can write posts and does not match emails.
	 *
	 * @test
	 */
	public function it_should_limit_author_search_for_users_who_cannot_list_users(): void {
		$writer   = static::factory()->user->create(
			[
				'role'         => 'author',
				'display_name' => 'Tamsin Writer',
			]
		);
		$reader   = static::factory()->user->create(
			[
				'role'         => 'subscriber',
				'display_name' => 'Tamsin Reader',
			]
		);
		$by_email = static::factory()->user->create(
			[
				'role'         => 'author',
				'user_email'   => 'cobblestone@example.org',
				'display_name' => 'Somebody Else',
			]
		);
		$by_login = static::factory()->user->create(
			[
				'role'          => 'author',
				'user_login'    => 'brackenhollow',
				'user_nicename' => 'someone-else',
				'display_name'  => 'Someone Else',
			]
		);
		$this->become( 'author' );

		$this->assertFalse( current_user_can( 'list_users' ) );

		$ids = $this->result_ids( $this->search_authors( [ 'search' => 'Tamsin' ] ) );
		$this->assertContains( $writer, $ids );
		$this->assertNotContains( $reader, $ids );

		$this->assertNotContains( $by_email, $this->result_ids( $this->search_authors( [ 'search' => 'cobblestone' ] ) ) );
		$this->assertNotContains( $by_login, $this->result_ids( $this->search_authors( [ 'search' => 'brackenhollow' ] ) ) );

		// Someone who can list users still finds them all.
		wp_set_current_user( 1 );
		$ids = $this->result_ids( $this->search_authors( [ 'search' => 'Tamsin' ] ) );
		$this->assertContains( $writer, $ids );
		$this->assertContains( $reader, $ids );
		$this->assertContains( $by_email, $this->result_ids( $this->search_authors( [ 'search' => 'cobblestone' ] ) ) );
		$this->assertContains( $by_login, $this->result_ids( $this->search_authors( [ 'search' => 'brackenhollow' ] ) ) );
	}

	/**
	 * Post search results carry only the fields the picker reads, named by title.
	 *
	 * @test
	 */
	public function it_should_return_only_picker_fields_for_posts(): void {
		$this->become( 'administrator' );
		$post_id = static::factory()->post->create(
			[
				'post_title'   => 'Lanternfish Almanac',
				'post_content' => 'Body text that stays on the server.',
			]
		);

		$response = $this->query_posts( [ 'search' => 'Lanternfish' ] );

		$this->assertTrue( $response->status );
		$this->assert_picker_fields_only( $response );
		$this->assertSame(
			[
				[
					'id'    => $post_id,
					'value' => (string) $post_id,
					'name'  => 'Lanternfish Almanac',
				],
			],
			$response->results
		);
		$this->assertStringNotContainsString( 'Body text', wp_json_encode( $response ) );

		// Only titles are searched.
		$this->assertSame( [], $this->query_posts( [ 'search' => 'stays on the server' ] )->results );
	}

	/**
	 * A search with a backslash finds the title that has it.
	 *
	 * @test
	 */
	public function it_should_keep_backslashes_in_the_post_search(): void {
		$this->become( 'administrator' );
		$post_id = static::factory()->post->create( [ 'post_title' => wp_slash( 'Mapped drive C:\\gannet' ) ] );

		$this->assertSame( 'Mapped drive C:\\gannet', get_post( $post_id )->post_title );
		$this->assertSame( [ $post_id ], $this->result_ids( $this->query_posts( [ 'search' => 'C:\\gannet' ] ) ) );
	}

	/**
	 * The client's raw query is ignored, so it cannot reach other people's drafts.
	 *
	 * @test
	 */
	public function it_should_ignore_a_raw_query_from_the_client(): void {
		$other = static::factory()->user->create( [ 'role' => 'editor' ] );
		$draft = static::factory()->post->create(
			[
				'post_title'  => 'Driftwood Draft',
				'post_status' => 'draft',
				'post_author' => $other,
			]
		);
		$this->become( 'author' );

		$response = $this->query_posts(
			[
				'search' => 'Driftwood',
				'query'  => [
					'post_status' => 'any',
					'p'           => $draft,
				],
			]
		);

		$this->assertNotContains( $draft, $this->result_ids( $response ) );
	}

	/**
	 * Other users' drafts and private posts, and any password-protected post, stay out of the results.
	 *
	 * @test
	 */
	public function it_should_return_only_posts_the_user_can_read(): void {
		$other     = static::factory()->user->create( [ 'role' => 'editor' ] );
		$published = static::factory()->post->create(
			[
				'post_title'  => 'Kestrel Published',
				'post_author' => $other,
			]
		);
		$draft     = static::factory()->post->create(
			[
				'post_title'  => 'Kestrel Draft',
				'post_status' => 'draft',
				'post_author' => $other,
			]
		);
		$private   = static::factory()->post->create(
			[
				'post_title'  => 'Kestrel Private',
				'post_status' => 'private',
				'post_author' => $other,
			]
		);
		$protected = static::factory()->post->create(
			[
				'post_title'    => 'Kestrel Protected',
				'post_password' => 'open-sesame',
				'post_author'   => $other,
			]
		);
		$this->become( 'author' );

		$response = $this->query_posts( [ 'search' => 'Kestrel' ] );
		$ids      = $this->result_ids( $response );
		$json     = wp_json_encode( $response );

		$this->assertContains( $published, $ids );
		$this->assertNotContains( $draft, $ids );
		$this->assertNotContains( $private, $ids );
		$this->assertNotContains( $protected, $ids );
		$this->assertStringNotContainsString( 'post_password', $json );
		$this->assertStringNotContainsString( 'open-sesame', $json );
	}

	/**
	 * Someone who can read private posts finds them.
	 *
	 * @test
	 */
	public function it_should_include_private_posts_for_users_who_can_read_them(): void {
		$other   = static::factory()->user->create( [ 'role' => 'author' ] );
		$private = static::factory()->post->create(
			[
				'post_title'  => 'Heron Private',
				'post_status' => 'private',
				'post_author' => $other,
			]
		);
		$this->become( 'editor' );

		$this->assertContains( $private, $this->result_ids( $this->query_posts( [ 'search' => 'Heron' ] ) ) );
	}

	/**
	 * Post search caps the page size.
	 *
	 * @test
	 */
	public function it_should_cap_the_post_page_size(): void {
		$this->become( 'administrator' );
		static::factory()->post->create_many( 30, [ 'post_title' => 'Tidepool entry' ] );

		$response = $this->query_posts(
			[
				'search'     => 'Tidepool',
				'page_limit' => 500,
			]
		);

		$this->assertCount( 25, $response->results );
		$this->assertTrue( $response->more );

		$second = $this->query_posts(
			[
				'search'     => 'Tidepool',
				'page_limit' => 500,
				'page'       => 2,
			]
		);

		$this->assertCount( 5, $second->results );
		$this->assertFalse( $second->more );
		$this->assertEmpty( array_intersect( $this->result_ids( $response ), $this->result_ids( $second ) ) );
	}

	/**
	 * Post types the user cannot edit, and unknown ones, are dropped from the request.
	 *
	 * @test
	 */
	public function it_should_drop_post_types_the_user_cannot_edit(): void {
		register_post_type(
			'fp_locked',
			[
				'public'          => true,
				'capability_type' => 'fp_locked',
				'map_meta_cap'    => true,
			]
		);
		$post   = static::factory()->post->create( [ 'post_title' => 'Osprey Post' ] );
		$locked = static::factory()->post->create(
			[
				'post_title' => 'Osprey Locked',
				'post_type'  => 'fp_locked',
			]
		);
		$this->become( 'author' );

		$this->assertFalse( current_user_can( get_post_type_object( 'fp_locked' )->cap->edit_posts ) );

		$mixed = $this->query_posts(
			[
				'search'    => 'Osprey',
				'post_type' => [ 'post', 'fp_locked', 'fp_missing' ],
			]
		);
		$this->assertSame( [ $post ], $this->result_ids( $mixed ) );

		$only_locked = $this->query_posts(
			[
				'search'    => 'Osprey',
				'post_type' => 'fp_locked',
			]
		);
		$this->assertSame( [], $only_locked->results );
		$this->assertNotContains( $locked, $this->result_ids( $only_locked ) );

		// Without a post type, the default list leaves it out too.
		$this->assertSame( [ $post ], $this->result_ids( $this->query_posts( [ 'search' => 'Osprey' ] ) ) );
	}

	/**
	 * Post types without an admin screen, and attachments, are dropped even when the user could edit them.
	 *
	 * @test
	 */
	public function it_should_drop_hidden_post_types_and_attachments(): void {
		register_post_type(
			'fp_hidden',
			[
				'public'  => false,
				'show_ui' => false,
			]
		);
		static::factory()->post->create(
			[
				'post_title' => 'Grebe Hidden',
				'post_type'  => 'fp_hidden',
			]
		);
		static::factory()->attachment->create(
			[
				'post_title'  => 'Grebe Attachment',
				'post_status' => 'publish',
			]
		);
		$this->become( 'administrator' );

		$this->assertTrue( current_user_can( get_post_type_object( 'fp_hidden' )->cap->edit_posts ) );

		foreach ( [ 'fp_hidden', 'attachment', 'fp_hidden,attachment' ] as $post_type ) {
			$response = $this->query_posts(
				[
					'search'    => 'Grebe',
					'post_type' => $post_type,
				]
			);

			$this->assertSame( [], $response->results, $post_type );
		}
	}

	/**
	 * Users below the FakerPress admin capability, or without a valid nonce, get nothing back.
	 *
	 * @test
	 */
	public function it_should_refuse_post_search_without_capability_or_nonce(): void {
		static::factory()->post->create( [ 'post_title' => 'Plover Post' ] );

		foreach ( [ 'subscriber', 'contributor' ] as $role ) {
			$this->become( $role );
			$response = $this->query_posts( [ 'search' => 'Plover' ] );

			$this->assertFalse( $response->status, $role );
			$this->assertSame( [], $response->results, $role );
		}

		$this->become( 'administrator' );
		$response = $this->query_posts(
			[
				'search' => 'Plover',
				'nonce'  => wp_create_nonce( 'something-else' ),
			]
		);

		$this->assertFalse( $response->status );
		$this->assertSame( [], $response->results );
	}
}
