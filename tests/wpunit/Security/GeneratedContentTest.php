<?php
/**
 * Tests for where terms and comments may be generated, and the markup generated content keeps.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests\Security
 */

namespace FakerPress\Tests\Security;

use FakerPress\Admin\View\Comment_View;
use FakerPress\Admin\View\Term_View;
use FakerPress\Module\Comment;
use FakerPress\Module\Term;
use FakerPress\Provider\HTML;
use FakerPress\Provider\WP_Meta;
use FakerPress\Tests\Traits\REST_Test_Case;
use FakerPress\ThirdParty\Faker\Factory as Faker_Factory;

use function FakerPress\make;

/**
 * Class GeneratedContentTest
 *
 * Terms only go in public taxonomies the user manages, comments only on public post types that take
 * comments, and generated HTML only uses the tags the HTML provider knows.
 *
 * @since 0.11.1
 */
class GeneratedContentTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.1
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		register_taxonomy( 'fp_internal', 'post', [ 'public' => false ] );
		register_taxonomy(
			'fp_restricted',
			'post',
			[
				'public'       => true,
				'capabilities' => [ 'manage_terms' => 'manage_fp_restricted' ],
			]
		);
		register_post_type( 'fp_internal_type', [ 'public' => false ] );
		register_post_type(
			'fp_no_comments',
			[
				'public'   => true,
				'supports' => [ 'title', 'editor' ],
			]
		);

		$this->set_admin_user();
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.11.1
	 */
	public function tear_down(): void {
		unregister_taxonomy( 'fp_internal' );
		unregister_taxonomy( 'fp_restricted' );
		unregister_post_type( 'fp_internal_type' );
		unregister_post_type( 'fp_no_comments' );
		remove_filter( 'map_meta_cap', [ $this, 'deny_unfiltered_html' ] );

		parent::tear_down();
	}

	/**
	 * Dispatches a generate request.
	 *
	 * @since 0.11.1
	 *
	 * @param string $module The endpoint module.
	 * @param array  $body   Request body.
	 *
	 * @return \WP_REST_Response
	 */
	private function request( string $module, array $body ): \WP_REST_Response {
		return $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$module}/generate", $body );
	}

	/**
	 * Generates and returns the IDs.
	 *
	 * @since 0.11.1
	 *
	 * @param string $module The endpoint module.
	 * @param array  $body   Request body.
	 *
	 * @return int[]
	 */
	private function generate( string $module, array $body ): array {
		$response = $this->request( $module, $body );

		$this->assert_success_response( $response );

		return array_map( 'intval', $response->get_data()['data']['ids'] );
	}

	/**
	 * Counts every term of every registered taxonomy.
	 *
	 * @since 0.11.1
	 *
	 * @return int
	 */
	private function count_terms(): int {
		return (int) wp_count_terms( [ 'taxonomy' => get_taxonomies(), 'hide_empty' => false ] );
	}

	/**
	 * Takes `unfiltered_html` away, as on a network site or with DISALLOW_UNFILTERED_HTML.
	 *
	 * @since 0.11.1
	 *
	 * @param string[] $caps Primitive capabilities the user needs.
	 * @param string   $cap  Capability being checked.
	 *
	 * @return string[]
	 */
	public function deny_unfiltered_html( $caps, $cap ) {
		return $cap === 'unfiltered_html' ? [ 'do_not_allow' ] : $caps;
	}

	/**
	 * Makes the current user an administrator without `unfiltered_html`.
	 *
	 * @since 0.11.1
	 */
	private function set_admin_without_unfiltered_html(): void {
		add_filter( 'map_meta_cap', [ $this, 'deny_unfiltered_html' ], 10, 2 );

		// Setting the user again makes WordPress pick the content filters for the new capabilities.
		$this->set_admin_user();
	}

	/**
	 * A taxonomy name that matches nothing is refused: it never widens the choice to every taxonomy.
	 *
	 * @test
	 */
	public function it_should_refuse_terms_when_no_taxonomy_is_left(): void {
		$before = $this->count_terms();

		foreach ( [ 'does_not_exist', 'nav_menu', 'fp_internal', 'fp_restricted' ] as $taxonomy ) {
			$response = $this->request(
				'terms',
				[
					'quantity'   => 5,
					'taxonomies' => $taxonomy,
				]
			);

			$this->assertSame( 400, $response->get_status(), $taxonomy );
			$this->assertSame( 'fakerpress_no_taxonomy', $response->get_data()['code'], $taxonomy );
		}

		$this->assertSame( $before, $this->count_terms() );
	}

	/**
	 * Terms only go in public taxonomies whose terms the user can manage, named or not.
	 *
	 * @test
	 */
	public function it_should_only_generate_terms_in_taxonomies_the_user_manages(): void {
		$this->assertNotContains( 'fp_restricted', Term::get_allowed_taxonomies() );
		$this->assertNotContains( 'fp_internal', Term::get_allowed_taxonomies() );
		$this->assertNotContains( 'nav_menu', Term::get_allowed_taxonomies() );

		$named = $this->generate(
			'terms',
			[
				'quantity'   => 10,
				'taxonomies' => 'post_tag,fp_restricted,nav_menu',
			]
		);
		foreach ( $named as $id ) {
			$this->assertSame( 'post_tag', get_term( $id )->taxonomy );
		}

		foreach ( $this->generate( 'terms', [ 'quantity' => 15 ] ) as $id ) {
			$this->assertContains( get_term( $id )->taxonomy, Term::get_allowed_taxonomies() );
		}

		// Once the user can manage it, the taxonomy is offered and used.
		wp_get_current_user()->add_cap( 'manage_fp_restricted' );
		$this->assertSame(
			'fp_restricted',
			get_term(
				$this->generate(
					'terms',
					[
						'quantity'   => 1,
						'taxonomies' => 'fp_restricted',
					]
				)[0]
			)->taxonomy
		);
	}

	/**
	 * The terms page offers the same taxonomies the generator accepts.
	 *
	 * @test
	 */
	public function it_should_offer_only_the_taxonomies_the_user_manages(): void {
		$page_data = new \ReflectionMethod( Term_View::class, 'get_page_data' );
		$page_data->setAccessible( true );

		$names = array_values( wp_list_pluck( $page_data->invoke( make( Term_View::class ) )['taxonomies'], 'name' ) );

		$this->assertSame( Term::get_allowed_taxonomies(), $names );
		$this->assertContains( 'category', $names );
	}

	/**
	 * Comments only go on posts of public post types that take comments.
	 *
	 * @test
	 */
	public function it_should_only_comment_on_public_post_types_with_comments(): void {
		$post     = static::factory()->post->create();
		$internal = static::factory()->post->create( [ 'post_type' => 'fp_internal_type' ] );
		static::factory()->post->create( [ 'post_type' => 'fp_no_comments' ] );

		$this->assertSame( [ 'post', 'page' ], Comment::get_allowed_post_types() );

		foreach ( [ 'fp_internal_type', 'fp_no_comments', 'does_not_exist' ] as $post_type ) {
			$response = $this->request(
				'comments',
				[
					'quantity'   => 2,
					'post_types' => $post_type,
				]
			);

			$this->assertSame( 400, $response->get_status(), $post_type );
			$this->assertSame( 'fakerpress_no_post_type', $response->get_data()['code'], $post_type );
		}

		$this->assertSame( 0, (int) get_comments_number( $internal ) );

		// A type that is not allowed is left out; with none named, the allowed ones are used.
		foreach ( [ [ 'post_types' => 'post,fp_internal_type' ], [] ] as $body ) {
			foreach ( $this->generate( 'comments', $body + [ 'quantity' => 3 ] ) as $id ) {
				$this->assertSame( $post, (int) get_comment( $id )->comment_post_ID );
			}
		}
	}

	/**
	 * The comments page offers the same post types the generator accepts.
	 *
	 * @test
	 */
	public function it_should_offer_only_post_types_that_take_comments(): void {
		$page_data = new \ReflectionMethod( Comment_View::class, 'get_page_data' );
		$page_data->setAccessible( true );

		$names = array_values( wp_list_pluck( $page_data->invoke( make( Comment_View::class ) )['post_types'], 'name' ) );

		$this->assertSame( Comment::get_allowed_post_types(), $names );
	}

	/**
	 * The response names the commented post only when the user can read it.
	 *
	 * @test
	 */
	public function it_should_only_name_the_commented_post_the_user_can_read(): void {
		$post = static::factory()->post->create( [ 'post_title' => 'Commented post' ] );
		$body = [
			'quantity'   => 1,
			'post_types' => 'post',
		];

		$response = $this->request( 'comments', $body );
		$this->assertContains( 'Commented post', wp_list_pluck( $response->get_data()['data']['items'][0]['summary'], 'value' ) );

		$deny = static function ( $caps, $cap, $user_id, $args ) use ( $post ) {
			return $cap === 'read_post' && (int) ( $args[0] ?? 0 ) === $post ? [ 'do_not_allow' ] : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		$response = $this->request( 'comments', $body );
		remove_filter( 'map_meta_cap', $deny, 10 );

		$this->assert_success_response( $response );
		$this->assertNotContains( 'Commented post', wp_list_pluck( $response->get_data()['data']['items'][0]['summary'], 'value' ) );
	}

	/**
	 * Generated HTML is built from the tags the provider knows, whatever names it is given.
	 *
	 * @test
	 */
	public function it_should_only_build_html_from_known_tags(): void {
		$faker = Faker_Factory::create();
		$faker->addProvider( new HTML( $faker ) );
		$faker->addProvider( new WP_Meta( $faker ) );

		$html = implode(
			'',
			$faker->html_elements(
				[
					'elements' => [ 'img src=x onerror=alert(1)', 'script', ' P ', 'svg/onload=alert(1)' ],
					'qty'      => 6,
				]
			)
		);

		$this->assertStringStartsWith( '<p>', $html );
		$this->assertSame( 6, substr_count( $html, '<p>' ) );
		$this->assertStringNotContainsString( 'onerror', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<svg', $html );

		$this->assertSame(
			[],
			$faker->html_elements(
				[
					'elements' => [ 'script', 'iframe src=//example.org' ],
					'qty'      => 3,
				]
			)
		);

		// The `html` meta type builds its value the same way.
		$meta = $faker->meta_type_html( 'script,p,img src=x onerror=alert(1)', 4, 100 );
		$this->assertSame( 4, substr_count( $meta, '<p>' ) );
		$this->assertStringNotContainsString( 'onerror', $meta );
		$this->assertStringNotContainsString( '<script', $meta );
	}

	/**
	 * A tag list with markup in it adds nothing to comments, posts or user descriptions.
	 *
	 * @test
	 */
	public function it_should_not_keep_markup_from_the_tag_list(): void {
		static::factory()->post->create();

		$body = [
			'quantity'     => 1,
			'use_html'     => true,
			'html_tags'    => [ 'img src=x onerror=alert(1)', 'p' ],
			'content_size' => 3,
		];

		$comment = get_comment( $this->generate( 'comments', $body + [ 'post_types' => 'post' ] )[0] );
		$this->assertStringContainsString( '<p>', $comment->comment_content );
		$this->assertStringNotContainsString( 'onerror', $comment->comment_content );

		$post = get_post( $this->generate( 'posts', $body + [ 'post_types' => 'post' ] )[0] );
		$this->assertStringContainsString( '<p>', $post->post_content );
		$this->assertStringNotContainsString( 'onerror', $post->post_content );

		$user = get_userdata( $this->generate( 'users', $body + [ 'description_size' => 3 ] )[0] );
		$this->assertNotSame( '', $user->description );
		$this->assertStringNotContainsString( 'onerror', $user->description );
	}

	/**
	 * A comment is saved with the markup the user could post by hand.
	 *
	 * @test
	 */
	public function it_should_filter_comment_content_like_a_comment_the_user_writes(): void {
		$post   = static::factory()->post->create();
		$module = make( Comment::class );
		$data   = [
			'comment_post_ID' => $post,
			'comment_content' => '<p>Hello <strong>there</strong><img src=x onerror=alert(1)></p>',
		];

		// With `unfiltered_html` the content is kept as generated.
		$kept = get_comment( $module->filter_save_response( null, $data, $module ) );
		$this->assertSame( $data['comment_content'], $kept->comment_content );

		$this->set_admin_without_unfiltered_html();

		$filtered = get_comment( $module->filter_save_response( null, $data, $module ) );
		$this->assertSame( 'Hello <strong>there</strong>', $filtered->comment_content );

		$generated = get_comment(
			$this->generate(
				'comments',
				[
					'quantity'     => 1,
					'use_html'     => true,
					'html_tags'    => 'h2,p,blockquote',
					'content_size' => 4,
					'post_types'   => 'post',
				]
			)[0]
		);
		$this->assertNotSame( '', $generated->comment_content );
		$this->assertStringNotContainsString( '<h2', $generated->comment_content );
		$this->assertStringNotContainsString( '<p>', $generated->comment_content );

		// Links are marked the way WordPress marks the links of any comment.
		$this->assertSame(
			wp_kses( $generated->comment_content, 'pre_comment_content' ),
			str_replace( ' rel="nofollow ugc"', '', $generated->comment_content )
		);
	}
}
