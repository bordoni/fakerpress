<?php
/**
 * Tests that a seeded run generates the same content again.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Module\Factory;
use FakerPress\Module\Meta;
use FakerPress\Run_Index;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\make;

/**
 * Class SeedGenerationTest
 *
 * Tests that two seeded runs produce the same items across batches, that unseeded runs keep varying
 * and that meta values and attachments repeat with the run seed.
 *
 * @since 0.12.2
 */
class SeedGenerationTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The posts generation route.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	private string $posts_route = '/fakerpress/v1/posts/generate';

	/**
	 * The attachments generation route.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	private string $attachments_route = '/fakerpress/v1/attachments/generate';

	/**
	 * The author the generated posts belong to.
	 *
	 * @since 0.12.2
	 *
	 * @var int
	 */
	private int $author_id = 0;

	/**
	 * The category term the generated posts get.
	 *
	 * @since 0.12.2
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * Minimal valid JPEG binary (1x1 pixel), used by the attachment test.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	private string $fake_jpeg;

	/**
	 * Set up each test.
	 *
	 * @since 0.12.2
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		delete_option( Run_Index::OPTION );

		$this->author_id = $this->set_admin_user();

		$term          = static::factory()->term->create_and_get(
			[
				'taxonomy' => 'category',
				'name'     => 'Seed Category',
			]
		);
		$this->term_id = (int) $term->term_id;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->fake_jpeg = base64_decode(
			'/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRof'
			. 'Hh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwh'
			. 'MjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAAR'
			. 'CAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAA'
			. 'AAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMR'
			. 'AD8AKwA//9k='
		);

		add_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10, 3 );
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.12.2
	 */
	public function tear_down(): void {
		// A failed assertion must not leave a seed, locale or run ID on the singleton modules for the next test.
		foreach ( [ 'posts', 'users', 'terms', 'comments', 'attachments' ] as $slug ) {
			make( Factory::class )->get( $slug )->set_seed( null )->set_locale( null )->set_run_id( '' );
		}
		make( Meta::class )->set_seed( null )->set_locale( null )->set_run_id( '' );

		remove_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10 );
		delete_option( Run_Index::OPTION );

		parent::tear_down();
	}

	/**
	 * Mock HTTP requests to return a fake JPEG response.
	 *
	 * @since 0.12.2
	 *
	 * @param mixed  $preempt Whether to preempt the request.
	 * @param array  $args    HTTP request arguments.
	 * @param string $url     The request URL.
	 *
	 * @return array Fake HTTP response.
	 */
	public function mock_http_request( mixed $preempt, array $args, string $url ): array {
		if ( ! empty( $args['filename'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $args['filename'], $this->fake_jpeg );
		}

		return [
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'headers'  => [
				'content-type'   => 'image/jpeg',
				'content-length' => strlen( $this->fake_jpeg ),
			],
			'body'     => $this->fake_jpeg,
			'filename' => $args['filename'] ?? '',
		];
	}

	/**
	 * Verify that two seeded runs produce the same 25 posts across both batches.
	 *
	 * @test
	 */
	public function it_should_generate_the_same_posts_twice_with_the_same_seed(): void {
		$first  = $this->run_post_batches( 1234 );
		$second = $this->run_post_batches( 1234 );

		$this->assertSame( 15, $first[0]['generated'] );
		$this->assertSame( 10, $first[1]['generated'] );
		$this->assertSame( 15, $second[0]['generated'] );
		$this->assertSame( 10, $second[1]['generated'] );

		$a1 = $this->post_values( $first[0]['ids'] );
		$a2 = $this->post_values( $first[1]['ids'] );
		$b1 = $this->post_values( $second[0]['ids'] );
		$b2 = $this->post_values( $second[1]['ids'] );

		// Terms were assigned, so the comparison covers them too.
		$this->assertNotEmpty( $a1[0]['terms'] );

		$this->assertSame( $a1, $b1 );
		$this->assertSame( $a2, $b2 );
		$this->assertSame( array_merge( $a1, $a2 ), array_merge( $b1, $b2 ) );

		// Each batch derives its own seed, so the second batch does not repeat the start of the first.
		$this->assertNotSame( array_slice( $a1, 0, count( $a2 ) ), $a2 );
	}

	/**
	 * Verify that a different seed generates different content.
	 *
	 * @test
	 */
	public function it_should_generate_different_posts_for_a_different_seed(): void {
		$one = $this->post_values( $this->generate( $this->post_params( [ 'quantity' => 5, 'seed' => 1 ] ) )['ids'] );
		$two = $this->post_values( $this->generate( $this->post_params( [ 'quantity' => 5, 'seed' => 2 ] ) )['ids'] );

		$this->assertNotSame( array_column( $one, 'title' ), array_column( $two, 'title' ) );
	}

	/**
	 * Verify that a seeded quantity range picks the same quantity and content every time.
	 *
	 * @test
	 */
	public function it_should_pick_the_same_quantity_from_a_range_when_seeded(): void {
		$params = $this->post_params(
			[
				'qty'  => [
					'min' => 1,
					'max' => 10,
				],
				'seed' => 77,
			]
		);

		$one = $this->generate( $params );
		$two = $this->generate( $params );

		$this->assertSame( $one['generated'], $two['generated'] );
		$this->assertSame( $this->post_values( $one['ids'] ), $this->post_values( $two['ids'] ) );
	}

	/**
	 * Verify that runs without a seed keep generating different content.
	 *
	 * @test
	 */
	public function it_should_keep_unseeded_runs_random(): void {
		$params = $this->post_params( [ 'quantity' => 5 ] );

		$one = $this->post_values( $this->generate( $params )['ids'] );
		$two = $this->post_values( $this->generate( $params )['ids'] );

		$this->assertNotSame( array_column( $one, 'title' ), array_column( $two, 'title' ) );
	}

	/**
	 * Verify that meta values repeat with the run seed.
	 *
	 * @test
	 */
	public function it_should_repeat_meta_values_when_seeded(): void {
		$params = $this->post_params(
			[
				'quantity' => 3,
				'seed'     => 55,
				'meta'     => [
					[
						'type'     => 'person',
						'name'     => 'fp_seed_person',
						'template' => '{% first_name %}|{% last_name %}',
						'gender'   => 'female',
						'weight'   => 100,
					],
				],
			]
		);

		$values = function ( array $data ): array {
			return array_map(
				static fn( int $id ) => get_post_meta( $id, 'fp_seed_person', true ),
				$data['ids']
			);
		};

		$one = $values( $this->generate( $params ) );
		$two = $values( $this->generate( $params ) );

		$this->assertCount( 3, $one );
		$this->assertNotEmpty( array_filter( $one ) );
		$this->assertSame( $one, $two );
		$this->assertNotSame( $one, $values( $this->generate( array_merge( $params, [ 'seed' => 56 ] ) ) ) );
	}

	/**
	 * Verify that seeded users repeat with the run seed.
	 *
	 * The login is left out because WordPress keeps it unique, so a repeat run in the same site gets a
	 * numeric suffix.
	 *
	 * @test
	 */
	public function it_should_repeat_users_when_seeded(): void {
		$params = [
			'quantity'         => 3,
			'seed'             => 321,
			'locale'           => 'en_US',
			'roles'            => 'subscriber',
			'description_size' => [ 1, 1 ],
			'use_html'         => 0,
		];

		$values = static function ( array $data ): array {
			return array_map(
				static function ( int $id ): array {
					$user = get_userdata( $id );

					return [
						'first_name'   => get_user_meta( $id, 'first_name', true ),
						'last_name'    => get_user_meta( $id, 'last_name', true ),
						'display_name' => $user->display_name,
						'description'  => $user->description,
						'roles'        => $user->roles,
					];
				},
				$data['ids']
			);
		};

		$one = $values( $this->generate( $params, '/fakerpress/v1/users/generate' ) );
		$two = $values( $this->generate( $params, '/fakerpress/v1/users/generate' ) );

		$this->assertCount( 3, $one );
		$this->assertNotEmpty( $one[0]['first_name'] );
		$this->assertSame( $one, $two );
	}

	/**
	 * Verify that seeded terms repeat with the run seed.
	 *
	 * WordPress refuses a term whose name already exists in the taxonomy, so the first run's terms are
	 * removed before the second run.
	 *
	 * @test
	 */
	public function it_should_repeat_terms_when_seeded(): void {
		$params = [
			'quantity'   => 3,
			'seed'       => 321,
			'locale'     => 'en_US',
			'taxonomies' => 'category',
		];

		$values = static fn( array $data ): array => array_map(
			static function ( int $id ): array {
				$term = get_term( $id );

				return [
					'name'        => $term->name,
					'description' => $term->description,
				];
			},
			$data['ids']
		);

		$first = $this->generate( $params, '/fakerpress/v1/terms/generate' );
		$one   = $values( $first );

		$this->assertCount( 3, $one );
		$this->assertNotEmpty( $one[0]['name'] );

		foreach ( $first['ids'] as $id ) {
			wp_delete_term( $id, 'category' );
		}

		$two = $values( $this->generate( $params, '/fakerpress/v1/terms/generate' ) );

		$this->assertSame( $one, $two );

		$other = $values( $this->generate( array_merge( $params, [ 'seed' => 322 ] ), '/fakerpress/v1/terms/generate' ) );

		$this->assertNotSame( array_column( $one, 'name' ), array_column( $other, 'name' ) );
	}

	/**
	 * Verify that seeded comments repeat with the run seed.
	 *
	 * @test
	 */
	public function it_should_repeat_comments_when_seeded(): void {
		$post_id = static::factory()->post->create( [ 'post_status' => 'publish' ] );

		$params = [
			'quantity'     => 3,
			'seed'         => 321,
			'locale'       => 'en_US',
			'post_types'   => 'post',
			'post_ids'     => [ $post_id ],
			'content_size' => [ 2, 2 ],
			'use_html'     => 0,
		];

		$values = static function ( array $data ): array {
			return array_map(
				static function ( int $id ): array {
					$comment = get_comment( $id );

					return [
						'content'  => $comment->comment_content,
						'author'   => $comment->comment_author,
						'email'    => $comment->comment_author_email,
						'url'      => $comment->comment_author_url,
						'post'     => (int) $comment->comment_post_ID,
						'approved' => $comment->comment_approved,
						'type'     => $comment->comment_type,
					];
				},
				$data['ids']
			);
		};

		$one = $values( $this->generate( $params, '/fakerpress/v1/comments/generate' ) );
		$two = $values( $this->generate( $params, '/fakerpress/v1/comments/generate' ) );

		$this->assertCount( 3, $one );
		$this->assertNotEmpty( $one[0]['content'] );
		$this->assertSame( $one, $two );

		$other = $values( $this->generate( array_merge( $params, [ 'seed' => 322 ] ), '/fakerpress/v1/comments/generate' ) );

		$this->assertNotSame( array_column( $one, 'content' ), array_column( $other, 'content' ) );
	}

	/**
	 * Verify that attachments with generated text repeat with the run seed.
	 *
	 * @test
	 */
	public function it_should_repeat_attachments_when_seeded(): void {
		$params = [
			'quantity'             => 2,
			'seed'                 => 91,
			'provider'             => 'placeholder',
			'locale'               => 'en_US',
			'width'                => 100,
			'height'               => 100,
			'interval_date'        => [
				'min' => '2026-01-01',
				'max' => '2026-01-31',
			],
			'generate_alt_text'    => true,
			'generate_caption'     => true,
			'generate_description' => true,
		];

		$values = function ( array $data ): array {
			return array_map(
				static fn( int $id ) => [
					'title'   => get_post_field( 'post_title', $id, 'raw' ),
					'content' => get_post_field( 'post_content', $id, 'raw' ),
					'excerpt' => get_post_field( 'post_excerpt', $id, 'raw' ),
					'date'    => get_post_field( 'post_date', $id, 'raw' ),
					'alt'     => get_post_meta( $id, '_wp_attachment_image_alt', true ),
				],
				$data['ids']
			);
		};

		$one = $values( $this->generate( $params, $this->attachments_route ) );
		$two = $values( $this->generate( $params, $this->attachments_route ) );

		$this->assertCount( 2, $one );
		$this->assertNotEmpty( $one[0]['title'] );
		$this->assertNotEmpty( $one[0]['alt'] );
		$this->assertSame( $one, $two );

		$other = $values( $this->generate( array_merge( $params, [ 'seed' => 92 ] ), $this->attachments_route ) );

		$this->assertNotSame( array_column( $one, 'title' ), array_column( $other, 'title' ) );
	}

	/**
	 * Posts the two batches of a seeded 25-post run and returns both batch data sets.
	 *
	 * @since 0.12.2
	 *
	 * @param int $seed The run seed.
	 *
	 * @return array
	 */
	private function run_post_batches( int $seed ): array {
		$first  = $this->generate(
			$this->post_params(
				[
					'quantity' => 25,
					'seed'     => $seed,
				]
			)
		);
		$second = $this->generate(
			$this->post_params(
				[
					'offset' => 15,
					'total'  => 25,
					'run_id' => $first['run_id'],
					'seed'   => $seed,
				]
			)
		);

		return [ $first, $second ];
	}

	/**
	 * The post arguments the seeded runs share, with a fixed author, date range and term.
	 *
	 * @since 0.12.2
	 *
	 * @param array $overrides Values to override.
	 *
	 * @return array
	 */
	private function post_params( array $overrides = [] ): array {
		return array_merge(
			[
				'post_types'    => 'post',
				'author'        => [ $this->author_id ],
				'locale'        => 'en_US',
				'interval_date' => [
					'min' => '2026-01-01',
					'max' => '2026-01-31',
				],
				'content_size'  => [ 2, 2 ],
				'excerpt_size'  => [ 1, 1 ],
				'use_html'      => 0,
				'taxonomy'      => [
					[
						'taxonomies' => [ 'category' ],
						'terms'      => [ $this->term_id ],
						'rate'       => 100,
						'qty'        => [ 1, 1 ],
					],
				],
			],
			$overrides
		);
	}

	/**
	 * The post values that a seeded run keeps: title, content, excerpt, date, author and terms.
	 *
	 * @since 0.12.2
	 *
	 * @param array $ids Post IDs in generated order.
	 *
	 * @return array
	 */
	private function post_values( array $ids ): array {
		return array_map(
			static fn( int $id ) => [
				'title'   => get_post_field( 'post_title', $id, 'raw' ),
				'content' => get_post_field( 'post_content', $id, 'raw' ),
				'excerpt' => get_post_field( 'post_excerpt', $id, 'raw' ),
				'date'    => get_post_field( 'post_date', $id, 'raw' ),
				'author'  => (int) get_post_field( 'post_author', $id, 'raw' ),
				'terms'   => wp_get_post_terms( $id, 'category', [ 'fields' => 'ids' ] ),
			],
			$ids
		);
	}

	/**
	 * Posts one generation request and returns its batch data.
	 *
	 * @since 0.12.2
	 *
	 * @param array  $params Request parameters.
	 * @param string $route  Optional. The route to use. Defaults to the posts route.
	 *
	 * @return array
	 */
	private function generate( array $params, string $route = '' ): array {
		$response = $this->dispatch_rest_request( 'POST', $route !== '' ? $route : $this->posts_route, $params );

		$this->assert_success_response( $response );

		return $response->get_data()['data'];
	}
}
