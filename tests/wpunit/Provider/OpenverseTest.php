<?php
/**
 * Tests for the Openverse image provider.
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\Exceptions\Openverse_Exception;
use FakerPress\Module\Attachment;
use FakerPress\Module\Meta;
use FakerPress\Module\Post;
use FakerPress\Provider\Image\Openverse;
use FakerPress\Provider\Image\Openverse_Client;
use FakerPress\Provider\Image\Openverse_Image;
use FakerPress\ThirdParty\Faker\Factory;
use WP_Error;

/**
 * Covers request caching, response validation, attribution, and attachment metadata.
 *
 * @since TBD
 */
class OpenverseTest extends \Codeception\TestCase\WPTestCase {
	/**
	 * Number of HTTP requests made by the current test.
	 *
	 * @var int
	 */
	private int $request_count = 0;

	/**
	 * Last URL passed to the HTTP API.
	 *
	 * @var string
	 */
	private string $request_url = '';

	/**
	 * Removes the HTTP filter after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	/**
	 * A successful search is normalized and reused for the same query.
	 *
	 * @test
	 */
	public function it_should_cache_successful_searches_for_the_same_query(): void {
		$this->mock_search_response();

		$client = new Openverse_Client();
		$query  = 'mountains-' . wp_generate_uuid4();

		$first  = $client->search( $query, 800, 600 );
		$second = $client->search( $query, 800, 600 );

		$this->assertCount( 1, $first );
		$this->assertCount( 1, $second );
		$this->assertSame( 1, $this->request_count );
		$this->assertInstanceOf( Openverse_Image::class, $first[0] );
		$this->assertSame( 'a1b2c3d4-0000-4000-8000-000000000001', $first[0]->id );
		$this->assertSame( 'Jane Doe', $first[0]->author );
		$this->assertSame( 'https://example.com/photos/mountain-123/', $first[0]->page_url );

		parse_str( (string) wp_parse_url( $this->request_url, PHP_URL_QUERY ), $params );
		$this->assertSame( '20', $params['page_size'] );
		$this->assertSame( 'false', $params['mature'] );
		$this->assertSame( 'jpg,png', $params['extension'] );
		$this->assertSame( 'medium', $params['size'] );
		$this->assertSame( $query, $params['q'] );

		$this->assertSame( 'Photo by Jane Doe, licensed under CC BY-SA 4.0, via Openverse', $first[0]->attribution );
	}

	/**
	 * Search terms are capped at 100 characters.
	 *
	 * @test
	 */
	public function it_should_limit_the_search_query_length(): void {
		$this->mock_search_response();

		( new Openverse_Client() )->search( str_repeat( 'm', 120 ) );

		parse_str( (string) wp_parse_url( $this->request_url, PHP_URL_QUERY ), $params );

		$this->assertSame( 100, strlen( $params['q'] ) );
	}

	/**
	 * Reserved URL characters in a search term stay in the query value.
	 *
	 * @test
	 */
	public function it_should_encode_reserved_characters_in_the_search_query(): void {
		$this->mock_search_response();

		$query = '#flowers & sky+blue';
		( new Openverse_Client() )->search( $query );

		parse_str( (string) wp_parse_url( $this->request_url, PHP_URL_QUERY ), $params );

		$this->assertSame( $query, $params['q'] );
	}

	/**
	 * Results without a public HTTPS image URL are discarded.
	 *
	 * @test
	 */
	public function it_should_reject_unsafe_image_urls(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode(
						[
							'results' => [
								[
									'id'  => 'plain-http',
									'url' => 'http://images.example.com/plain.jpg',
								],
								[
									'id'  => 'local-host',
									'url' => 'https://127.0.0.1/private.jpg',
								],
								[
									'id'  => 'no-url',
								],
							],
						]
					),
				];
			}
		);

		$images = ( new Openverse_Client() )->search( 'unsafe-url-' . wp_generate_uuid4() );

		$this->assertSame( [], $images );
	}

	/**
	 * Rate limits are exposed as a specific exception.
	 *
	 * @test
	 */
	public function it_should_report_rate_limits(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'response' => [ 'code' => 429 ],
					'body'     => 'Too many requests',
				];
			}
		);

		$this->expectException( Openverse_Exception::class );
		$this->expectExceptionMessage( 'rate limit' );

		( new Openverse_Client() )->search( 'rate-limit-' . wp_generate_uuid4() );
	}

	/**
	 * Invalid JSON is exposed as a response error.
	 *
	 * @test
	 */
	public function it_should_reject_an_invalid_response(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => '{"results":',
				];
			}
		);

		$this->expectException( Openverse_Exception::class );
		$this->expectExceptionMessage( 'invalid response' );

		( new Openverse_Client() )->search( 'invalid-' . wp_generate_uuid4() );
	}

	/**
	 * Transport errors are exposed without leaking internals.
	 *
	 * @test
	 */
	public function it_should_report_http_failures(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'http_request_failed', 'Connection failed.' );
			}
		);

		try {
			( new Openverse_Client() )->search( 'network-' . wp_generate_uuid4() );
			$this->fail( 'A failed Openverse request should throw.' );
		} catch ( Openverse_Exception $exception ) {
			$this->assertSame( 'fakerpress_openverse_request_failed', $exception->get_error_code() );
		}
	}

	/**
	 * The Faker formatter returns a URL and keeps its metadata.
	 *
	 * @test
	 */
	public function it_should_expose_the_selected_image_metadata(): void {
		$this->mock_search_response();

		$provider = new Openverse( Factory::create(), new Openverse_Client() );
		$url      = $provider->openverse( 800, 600, 'mountains-' . wp_generate_uuid4() );
		$image    = $provider->get_last_image();

		$this->assertSame( 'https://93.184.216.34/mountain-1600.jpg', $url );
		$this->assertInstanceOf( Openverse_Image::class, $image );
		$this->assertSame( 'a1b2c3d4-0000-4000-8000-000000000001', $image->id );
		$this->assertSame( 'Jane Doe', $image->author );
	}

	/**
	 * The attribution supplied by Openverse is kept instead of a generic credit line.
	 *
	 * @test
	 */
	public function it_should_prefer_the_api_attribution(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode(
						[
							'results' => [
								[
									'id'          => 'attr-1',
									'url'         => 'https://93.184.216.34/attributed.jpg',
									'creator'     => 'John Smith',
									'attribution' => 'Mountain by John Smith is licensed CC BY 4.0',
								],
							],
						]
					),
				];
			}
		);

		$images = ( new Openverse_Client() )->search( 'attribution-' . wp_generate_uuid4() );

		$this->assertCount( 1, $images );
		$this->assertSame( 'Mountain by John Smith is licensed CC BY 4.0', $images[0]->attribution );
	}

	/**
	 * Empty search results become a specific exception.
	 *
	 * @test
	 */
	public function it_should_reject_empty_search_results(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode( [ 'results' => [] ] ),
				];
			}
		);

		$provider = new Openverse( Factory::create(), new Openverse_Client() );

		$this->expectException( Openverse_Exception::class );
		$this->expectExceptionMessage( 'No Openverse images' );

		$provider->openverse( 800, 600, 'empty-' . wp_generate_uuid4() );
	}

	/**
	 * Attachment generation uses the Openverse URL and stores attribution data.
	 *
	 * @test
	 */
	public function it_should_generate_attachment_data_with_openverse_attribution(): void {
		$this->mock_search_response();

		$module = new Attachment( new Openverse_Client() );
		$method = new \ReflectionMethod( $module, 'generate_attachment_data' );
		$method->setAccessible( true );

		$user_id = static::factory()->user->create( [ 'role' => 'administrator' ] );
		$data    = $method->invoke(
			$module,
			[
				'provider'             => Openverse::ID,
				'openverse_query'      => 'mountains-' . wp_generate_uuid4(),
				'width'                => [ 800, 800 ],
				'height'               => 600,
				'aspect_ratio'         => 1.5,
				'author_ids'           => [ $user_id ],
				'date_range'           => [
					'min' => '-1 year',
					'max' => 'now',
				],
				'generate_description' => false,
				'generate_caption'     => false,
				'generate_alt_text'    => false,
			]
		);

		$this->assertSame( 'https://93.184.216.34/mountain-1600.jpg', $data['attachment_url'] );
		$this->assertSame( 'Jane Doe', $data['image_author'] );
		$this->assertSame( 'https://example.com/photos/mountain-123/', $data['image_source_url'] );
		$this->assertSame( 'Photo by Jane Doe, licensed under CC BY-SA 4.0, via Openverse', $data['image_attribution'] );
		$this->assertSame( 'Photo by Jane Doe, licensed under CC BY-SA 4.0, via Openverse', $data['post_excerpt'] );
	}

	/**
	 * An Openverse result can be downloaded and stored as a WordPress attachment.
	 *
	 * @test
	 */
	public function it_should_create_an_attachment_from_an_openverse_result(): void {
		$jpeg = $this->fake_jpeg();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $jpeg ) {
				if ( str_starts_with( $url, 'https://api.openverse.org/v1/images/' ) ) {
					return [
						'response' => [ 'code' => 200 ],
						'body'     => wp_json_encode(
							[
								'results' => [
									[
										'id'               => 'a1b2c3d4-0000-4000-8000-000000000001',
										'url'              => 'https://93.184.216.34/mountain-1600.jpg',
										'foreign_landing_url' => 'https://example.com/photos/mountain-123/',
										'creator'          => 'Jane Doe',
										'license'          => 'by-sa',
										'license_version'  => '4.0',
									],
								],
							]
						),
					];
				}

				if ( ! empty( $args['filename'] ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					file_put_contents( $args['filename'], $jpeg );
				}

				return [
					'response' => [ 'code' => 200 ],
					'body'     => $jpeg,
					'filename' => $args['filename'] ?? '',
				];
			},
			10,
			3
		);

		$module = new Attachment( new Openverse_Client() );
		$ids    = $module->parse_request(
			1,
			[
				'provider'          => Openverse::ID,
				'openverse_query'   => 'mountains-' . wp_generate_uuid4(),
				'generate_alt_text' => true,
			]
		);

		$this->assertCount( 1, $ids );
		$this->assertSame( 'https://93.184.216.34/mountain-1600.jpg', get_post_meta( $ids[0], Attachment::$meta_key_original_url, true ) );
		$this->assertSame( 'https://example.com/photos/mountain-123/', get_post_meta( $ids[0], Attachment::META_KEY_SOURCE_URL, true ) );
		$this->assertStringContainsString( 'Photo by Jane Doe', get_post_field( 'post_excerpt', $ids[0] ) );
		$this->assertStringContainsString( 'Photo by Jane Doe', (string) get_post_meta( $ids[0], '_wp_attachment_image_alt', true ) );

		$generic_id = $module
			->set(
				'attachment_url',
				Openverse::ID,
				[
					'width'           => 800,
					'height'          => 600,
					'openverse_query' => 'mountains-' . wp_generate_uuid4(),
				]
			)
			->generate()
			->save();

		$this->assertIsInt( $generic_id );
		$this->assertSame( 'https://example.com/photos/mountain-123/', get_post_meta( $generic_id, Attachment::META_KEY_SOURCE_URL, true ) );
		$this->assertStringContainsString( 'Photo by Jane Doe', get_post_field( 'post_excerpt', $generic_id ) );
		$this->assertStringContainsString( 'Photo by Jane Doe', (string) get_post_meta( $generic_id, '_wp_attachment_image_alt', true ) );

		wp_delete_attachment( $ids[0], true );
		wp_delete_attachment( $generic_id, true );
	}

	/**
	 * A failure after completed attachments keeps their IDs in the result.
	 *
	 * @test
	 */
	public function it_should_keep_completed_attachments_when_a_later_lookup_fails(): void {
		$jpeg = $this->fake_jpeg();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) use ( $jpeg ) {
				if ( ! empty( $args['filename'] ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					file_put_contents( $args['filename'], $jpeg );
				}

				return [
					'response' => [ 'code' => 200 ],
					'body'     => $jpeg,
					'filename' => $args['filename'] ?? '',
				];
			},
			10,
			2
		);

		$module = new class() extends Attachment {
			/**
			 * Number of generated image records.
			 *
			 * @var int
			 */
			public int $calls = 0;

			/**
			 * Returns one saved item, then fails the next lookup.
			 *
			 * @param array $request Request parameters.
			 *
			 * @return array Generated fields.
			 * @throws Openverse_Exception On the second call.
			 */
			protected function generate_attachment_data( $request ) {
				if ( $this->calls++ > 0 ) {
					throw Openverse_Exception::rate_limited();
				}

				return [
					'attachment_url'    => 'https://93.184.216.34/mountain-1600.jpg',
					'post_title'        => 'Mountain',
					'post_author'       => 1,
					'post_date'         => current_time( 'mysql' ),
					'image_attribution' => '',
				];
			}
		};

		$ids = $module->parse_request( 2, [] );

		$this->assertCount( 1, $ids );
		$this->assertSame( 'fakerpress_openverse_rate_limit', $module->get_errors()[0]->get_error_code() );

		wp_delete_attachment( $ids[0], true );
	}

	/**
	 * The service container supplies the client to the attachment module.
	 *
	 * @test
	 */
	public function it_should_inject_the_client_into_the_attachment_module(): void {
		$module = \FakerPress\make( Attachment::class );
		$client = new \ReflectionProperty( $module, 'openverse_client' );
		$client->setAccessible( true );

		$this->assertInstanceOf( Openverse_Client::class, $client->getValue( $module ) );
	}

	/**
	 * The generic attachment provider path can resolve Openverse.
	 *
	 * @test
	 */
	public function it_should_support_openverse_through_attachment_url(): void {
		$this->mock_search_response();

		$module = new Attachment( new Openverse_Client() );
		$url    = $module->get_faker()->attachment_url(
			Openverse::ID,
			[
				'width'           => 800,
				'height'          => 600,
				'openverse_query' => 'mountains-' . wp_generate_uuid4(),
			]
		);
		$this->assertSame( 'https://93.184.216.34/mountain-1600.jpg', $url );
		$this->assertContains( Openverse::ID, array_column( Attachment::get_providers(), 'id' ) );
	}

	/**
	 * The generic path also resolves Openverse from its default arguments.
	 *
	 * The defaults are a width range and a ratio, so a formatter that expects
	 * integer pixels there would break every generic Openverse attachment.
	 *
	 * @test
	 */
	public function it_should_build_an_openverse_url_with_default_dimensions(): void {
		$this->mock_search_response();

		$module = new Attachment( new Openverse_Client() );
		$url    = $module->get_faker()->attachment_url( Openverse::ID );

		$this->assertSame( 'https://93.184.216.34/mountain-1600.jpg', $url );

		$provider = $module->get_faker()->getProviders();
		$last_image = null;
		foreach ( $provider as $candidate ) {
			if ( $candidate instanceof Openverse ) {
				$last_image = $candidate->get_last_image();
				break;
			}
		}

		$this->assertInstanceOf( Openverse_Image::class, $last_image );
		$this->assertSame( $url, $last_image->url );
	}

	/**
	 * Post meta attachments can select Openverse.
	 *
	 * @test
	 */
	public function it_should_support_openverse_for_attachment_meta(): void {
		$this->mock_search_and_jpeg();

		$post_id = static::factory()->post->create();
		$module  = \FakerPress\make( Meta::class );

		$module->object( $post_id )->with(
			'attachment',
			'fp_openverse_meta',
			[
				'store'     => 'id',
				'providers' => Openverse::ID,
				'weight'    => 100,
				'width'     => [ 800, 800 ],
				'height'    => 600,
			]
		)->generate()->save();

		$attachment_id = absint( get_post_meta( $post_id, 'fp_openverse_meta', true ) );

		$this->assertGreaterThan( 0, $attachment_id );
		$this->assertSame( 'https://example.com/photos/mountain-123/', get_post_meta( $attachment_id, Attachment::META_KEY_SOURCE_URL, true ) );
		$this->assertStringContainsString( 'Photo by Jane Doe', get_post_field( 'post_excerpt', $attachment_id ) );
	}

	/**
	 * Inline post images can select Openverse.
	 *
	 * @test
	 */
	public function it_should_support_openverse_for_inline_post_images(): void {
		$this->mock_search_and_jpeg();

		$generator = \FakerPress\make( Post::class )->get_faker();
		$url       = $generator->get_img_src( [ Openverse::ID ] );

		$this->assertIsString( $url );
		$this->assertStringContainsString( '/wp-content/uploads/', $url );

		$attachments = Attachment::fetch();

		$this->assertNotEmpty( $attachments );
		$this->assertSame( 'https://example.com/photos/mountain-123/', get_post_meta( $attachments[0], Attachment::META_KEY_SOURCE_URL, true ) );
		$this->assertStringContainsString( 'Photo by Jane Doe', get_post_field( 'post_excerpt', $attachments[0] ) );
	}

	/**
	 * Mocks an Openverse search and serves a JPEG for the image download.
	 *
	 * @return void
	 */
	private function mock_search_and_jpeg(): void {
		$jpeg = $this->fake_jpeg();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $jpeg ) {
				if ( str_starts_with( $url, 'https://api.openverse.org/v1/images/' ) ) {
					return [
						'response' => [ 'code' => 200 ],
						'body'     => wp_json_encode(
							[
								'results' => [
									[
										'id'                 => 'a1b2c3d4-0000-4000-8000-000000000001',
										'url'                => 'https://93.184.216.34/mountain-1600.jpg',
										'foreign_landing_url' => 'https://example.com/photos/mountain-123/',
										'creator'            => 'Jane Doe',
										'license'            => 'by-sa',
										'license_version'    => '4.0',
									],
								],
							]
						),
					];
				}

				if ( ! empty( $args['filename'] ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					file_put_contents( $args['filename'], $jpeg );
				}

				return [
					'response' => [ 'code' => 200 ],
					'body'     => $jpeg,
					'filename' => $args['filename'] ?? '',
				];
			},
			10,
			3
		);
	}

	/**
	 * Counts HTTP requests without returning a response body.
	 *
	 * @param false|array $preempt Whether to preempt the request.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Request URL.
	 *
	 * @return array Empty response.
	 */
	public function count_requests( $preempt, $args, $url ): array {
		++$this->request_count;
		$this->request_url = $url;

		return [
			'response' => [ 'code' => 200 ],
			'body'     => wp_json_encode( [ 'results' => [] ] ),
		];
	}

	/**
	 * Returns a minimal valid JPEG.
	 *
	 * @return string JPEG bytes.
	 */
	private function fake_jpeg(): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return base64_decode(
			'/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRof'
			. 'Hh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwh'
			. 'MjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAAR'
			. 'CAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAA'
			. 'AAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMR'
			. 'AD8AKwA//9k='
		);
	}

	/**
	 * Mocks a successful Openverse search.
	 *
	 * @return void
	 */
	private function mock_search_response(): void {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				++$this->request_count;
				$this->request_url = $url;

				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode(
						[
							'results' => [
								[
									'id'                 => 'a1b2c3d4-0000-4000-8000-000000000001',
									'url'                => 'https://93.184.216.34/mountain-1600.jpg',
									'foreign_landing_url' => 'https://example.com/photos/mountain-123/',
									'creator'            => '<b>Jane Doe</b>',
									'license'            => 'by-sa',
									'license_version'    => '4.0',
									'width'              => 1600,
									'height'             => 900,
								],
							],
						]
					),
				];
			},
			10,
			3
		);
	}
}
