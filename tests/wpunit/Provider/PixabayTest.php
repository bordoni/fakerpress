<?php
/**
 * Tests for the Pixabay image provider.
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\Exceptions\Pixabay_Exception;
use FakerPress\Module\Attachment;
use FakerPress\Provider\Image\Pixabay;
use FakerPress\Provider\Image\Pixabay_Client;
use FakerPress\Provider\Image\Pixabay_Image;
use FakerPress\ThirdParty\Faker\Factory;
use WP_Error;

/**
 * Covers API-key checks, request caching, response validation, and attachment metadata.
 *
 * @since TBD
 */
class PixabayTest extends \Codeception\TestCase\WPTestCase {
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
	 * A search without a key fails before making a request.
	 *
	 * @test
	 */
	public function it_should_reject_a_missing_api_key(): void {
		add_filter( 'pre_http_request', [ $this, 'count_requests' ], 10, 3 );

		try {
			( new Pixabay_Client( '' ) )->search();
			$this->fail( 'A missing Pixabay API key should throw.' );
		} catch ( Pixabay_Exception $exception ) {
			$this->assertSame( 'fakerpress_pixabay_key_missing', $exception->get_error_code() );
			$this->assertSame( 400, $exception->get_http_status() );
		}

		$this->assertSame( 0, $this->request_count );
	}

	/**
	 * A successful search is normalized and reused for the same query.
	 *
	 * @test
	 */
	public function it_should_cache_successful_searches_for_the_same_query(): void {
		$this->mock_search_response();

		$client = new Pixabay_Client( 'test-key' );
		$query  = 'mountains-' . wp_generate_uuid4();

		$first  = $client->search( $query, 800, 600 );
		$second = $client->search( $query, 800, 600 );

		$this->assertCount( 1, $first );
		$this->assertCount( 1, $second );
		$this->assertSame( 1, $this->request_count );
		$this->assertInstanceOf( Pixabay_Image::class, $first[0] );
		$this->assertSame( 'Jane Doe', $first[0]->author );
		$this->assertSame( 'https://pixabay.com/photos/mountain-123/', $first[0]->page_url );

		parse_str( (string) wp_parse_url( $this->request_url, PHP_URL_QUERY ), $params );
		$this->assertSame( 'photo', $params['image_type'] );
		$this->assertSame( 'horizontal', $params['orientation'] );
		$this->assertSame( 'true', $params['safesearch'] );
		$this->assertSame( '800', $params['min_width'] );
		$this->assertSame( '600', $params['min_height'] );
		$this->assertSame( 'test-key', $params['key'] );
	}

	/**
	 * Search terms are capped at the API's 100-character limit.
	 *
	 * @test
	 */
	public function it_should_limit_the_search_query_length(): void {
		$this->mock_search_response();

		( new Pixabay_Client( 'test-key' ) )->search( str_repeat( 'm', 120 ) );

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
		( new Pixabay_Client( 'test-key' ) )->search( $query );

		parse_str( (string) wp_parse_url( $this->request_url, PHP_URL_QUERY ), $params );

		$this->assertSame( $query, $params['q'] );
		$this->assertSame( 'test-key', $params['key'] );
	}

	/**
	 * Hits from hosts outside Pixabay are discarded.
	 *
	 * @test
	 */
	public function it_should_reject_image_urls_outside_pixabay(): void {
		add_filter(
			'pre_http_request',
			function () {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode(
						[
							'hits' => [
								[
									'id'             => 123,
									'largeImageURL'  => 'https://example.com/image.jpg',
									'pageURL'        => 'https://pixabay.com/photos/mountain-123/',
									'user'           => 'Jane Doe',
									'imageWidth'     => 1600,
									'imageHeight'    => 900,
								],
							],
						]
					),
				];
			}
		);

		$images = ( new Pixabay_Client( 'test-key' ) )->search( 'unsafe-url-' . wp_generate_uuid4() );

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
					'body'     => 'API rate limit exceeded',
				];
			}
		);

		$this->expectException( Pixabay_Exception::class );
		$this->expectExceptionMessage( 'rate limit' );

		( new Pixabay_Client( 'test-key' ) )->search( 'rate-limit-' . wp_generate_uuid4() );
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
					'body'     => '{"hits":',
				];
			}
		);

		$this->expectException( Pixabay_Exception::class );
		$this->expectExceptionMessage( 'invalid response' );

		( new Pixabay_Client( 'test-key' ) )->search( 'invalid-' . wp_generate_uuid4() );
	}

	/**
	 * Transport errors are exposed without leaking the request URL.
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
			( new Pixabay_Client( 'secret-key' ) )->search( 'network-' . wp_generate_uuid4() );
			$this->fail( 'A failed Pixabay request should throw.' );
		} catch ( Pixabay_Exception $exception ) {
			$this->assertSame( 'fakerpress_pixabay_request_failed', $exception->get_error_code() );
			$this->assertStringNotContainsString( 'secret-key', $exception->getMessage() );
		}
	}

	/**
	 * The Faker formatter returns a URL and keeps its contributor metadata.
	 *
	 * @test
	 */
	public function it_should_expose_the_selected_image_metadata(): void {
		$this->mock_search_response();

		$provider = new Pixabay( Factory::create(), new Pixabay_Client( 'test-key' ) );
		$url      = $provider->pixabay( 800, 600, 'mountains-' . wp_generate_uuid4() );
		$image    = $provider->get_last_image();

		$this->assertSame( 'https://pixabay.com/get/mountain_1280.jpg', $url );
		$this->assertInstanceOf( Pixabay_Image::class, $image );
		$this->assertSame( 123, $image->id );
		$this->assertSame( 'Jane Doe', $image->author );
		$this->assertSame( 1280, $image->width );
		$this->assertSame( 720, $image->height );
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
					'body'     => wp_json_encode( [ 'hits' => [] ] ),
				];
			}
		);

		$provider = new Pixabay( Factory::create(), new Pixabay_Client( 'test-key' ) );

		$this->expectException( Pixabay_Exception::class );
		$this->expectExceptionMessage( 'No Pixabay photos' );

		$provider->pixabay( 800, 600, 'empty-' . wp_generate_uuid4() );
	}

	/**
	 * Attachment generation uses the Pixabay URL and stores contributor data.
	 *
	 * @test
	 */
	public function it_should_generate_attachment_data_with_pixabay_attribution(): void {
		$this->mock_search_response();

		$module = new Attachment( new Pixabay_Client( 'test-key' ) );
		$method = new \ReflectionMethod( $module, 'generate_attachment_data' );
		$method->setAccessible( true );

		$user_id = static::factory()->user->create( [ 'role' => 'administrator' ] );
		$data    = $method->invoke(
			$module,
			[
				'provider'             => Pixabay::ID,
				'pixabay_query'        => 'mountains-' . wp_generate_uuid4(),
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

		$this->assertSame( 'https://pixabay.com/get/mountain_1280.jpg', $data['attachment_url'] );
		$this->assertSame( 'Jane Doe', $data['image_author'] );
		$this->assertSame( 'https://pixabay.com/photos/mountain-123/', $data['image_source_url'] );
		$this->assertSame( 'Photo by Jane Doe via Pixabay', $data['image_attribution'] );
		$this->assertSame( 'Photo by Jane Doe via Pixabay', $data['post_excerpt'] );
	}

	/**
	 * A Pixabay response can be downloaded and stored as a WordPress attachment.
	 *
	 * @test
	 */
	public function it_should_create_an_attachment_from_a_pixabay_result(): void {
		$jpeg = $this->fake_jpeg();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $jpeg ) {
				if ( str_starts_with( $url, 'https://pixabay.com/api/' ) ) {
					return [
						'response' => [ 'code' => 200 ],
						'body'     => wp_json_encode(
							[
								'hits' => [
									[
										'id'            => 123,
										'largeImageURL' => 'https://pixabay.com/get/mountain_1280.jpg',
										'pageURL'       => 'https://pixabay.com/photos/mountain-123/',
										'user'          => 'Jane Doe',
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

		$module = new Attachment( new Pixabay_Client( 'test-key' ) );
		$ids    = $module->parse_request(
			1,
			[
				'provider'      => Pixabay::ID,
				'pixabay_query' => 'mountains-' . wp_generate_uuid4(),
			]
		);

		$this->assertCount( 1, $ids );
		$this->assertSame( 'https://pixabay.com/get/mountain_1280.jpg', get_post_meta( $ids[0], Attachment::$meta_key_original_url, true ) );
		$this->assertSame( 'https://pixabay.com/photos/mountain-123/', get_post_meta( $ids[0], Attachment::META_KEY_SOURCE_URL, true ) );
		$this->assertSame( 'Photo by Jane Doe via Pixabay', get_post_field( 'post_excerpt', $ids[0] ) );

		$generic_id = $module
			->set(
				'attachment_url',
				Pixabay::ID,
				[
					'width'         => 800,
					'height'        => 600,
					'pixabay_query' => 'mountains-' . wp_generate_uuid4(),
				]
			)
			->generate()
			->save();

		$this->assertIsInt( $generic_id );
		$this->assertSame( 'https://pixabay.com/photos/mountain-123/', get_post_meta( $generic_id, Attachment::META_KEY_SOURCE_URL, true ) );
		$this->assertSame( 'Photo by Jane Doe via Pixabay', get_post_field( 'post_excerpt', $generic_id ) );
		$this->assertSame( 'Photo by Jane Doe via Pixabay', get_post_meta( $generic_id, '_wp_attachment_image_alt', true ) );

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
			 * @throws Pixabay_Exception On the second call.
			 */
			protected function generate_attachment_data( $request ) {
				if ( $this->calls++ > 0 ) {
					throw Pixabay_Exception::rate_limited();
				}

				return [
					'attachment_url'    => 'https://pixabay.com/get/mountain_1280.jpg',
					'post_title'        => 'Mountain',
					'post_author'       => 1,
					'post_date'         => current_time( 'mysql' ),
					'image_attribution' => '',
				];
			}
		};

		$ids = $module->parse_request( 2, [] );

		$this->assertCount( 1, $ids );
		$this->assertSame( 'fakerpress_pixabay_rate_limit', $module->get_errors()[0]->get_error_code() );

		wp_delete_attachment( $ids[0], true );
	}

	/**
	 * The service container supplies the configured client to the attachment module.
	 *
	 * @test
	 */
	public function it_should_inject_the_client_into_the_attachment_module(): void {
		$module = \FakerPress\make( Attachment::class );
		$client = new \ReflectionProperty( $module, 'pixabay_client' );
		$client->setAccessible( true );

		$this->assertInstanceOf( Pixabay_Client::class, $client->getValue( $module ) );
	}

	/**
	 * The generic attachment provider path can resolve Pixabay.
	 *
	 * @test
	 */
	public function it_should_support_pixabay_through_attachment_url(): void {
		$this->mock_search_response();

		$module = new Attachment( new Pixabay_Client( 'test-key' ) );
		$url    = $module->get_faker()->attachment_url(
			Pixabay::ID,
			[
				'width'         => 800,
				'height'        => 600,
				'pixabay_query' => 'mountains-' . wp_generate_uuid4(),
			]
		);

		$this->assertSame( 'https://pixabay.com/get/mountain_1280.jpg', $url );
		$this->assertContains( Pixabay::ID, array_column( Attachment::get_providers(), 'id' ) );
	}

	/**
	 * Counts HTTP requests without returning a response.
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
			'body'     => wp_json_encode( [ 'hits' => [] ] ),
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
	 * Mocks a successful Pixabay search.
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
							'hits' => [
								[
									'id'             => 123,
									'largeImageURL'  => 'https://pixabay.com/get/mountain_1280.jpg',
									'pageURL'        => 'https://pixabay.com/photos/mountain-123/',
									'user'           => '<b>Jane Doe</b>',
									'tags'           => '<script>mountain</script>, sky',
									'imageWidth'     => 1600,
									'imageHeight'    => 900,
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
