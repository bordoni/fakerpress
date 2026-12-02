<?php
/**
 * Tests for the Wikipedia REST API client.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Utils
 */

namespace FakerPress\Tests\Utils;

use FakerPress\Exceptions\Wikipedia_Exception;
use FakerPress\Utils\Wikipedia;

/**
 * Class WikipediaTest
 *
 * @since 0.11.0
 */
class WikipediaTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Removes HTTP mocks and filters between tests.
	 *
	 * @since 0.11.0
	 */
	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'fakerpress/wikipedia/max_pool_size' );
		remove_all_filters( 'fakerpress/wikipedia/timeout' );
		remove_all_filters( 'fakerpress/wikipedia/time_budget' );
		remove_all_filters( 'fakerpress/wikipedia/cache_ttl' );

		parent::tear_down();
	}

	/**
	 * Mocks a successful API response with the given summary data.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $data     Response body fields.
	 * @param array<int, array>    $requests Collects the requests made, by reference.
	 */
	private function mock_response( array $data, array &$requests = [] ): void {
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( $data, &$requests ) {
				$requests[] = [
					'args' => $args,
					'url'  => $url,
				];

				return [
					'headers'  => [],
					'body'     => wp_json_encode( $data ),
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'cookies'  => [],
				];
			},
			10,
			3
		);
	}

	/**
	 * Standard summary response for the Helium article.
	 *
	 * @since 0.11.0
	 *
	 * @return array<string, mixed>
	 */
	private function helium_response(): array {
		return [
			'type'         => 'standard',
			'title'        => 'Helium',
			'description'  => 'chemical element with symbol He and atomic number 2',
			'extract'      => 'Helium is a chemical element with the symbol He and atomic number 2.',
			'content_urls' => [
				'desktop' => [
					'page' => 'https://en.wikipedia.org/wiki/Helium',
				],
			],
			'thumbnail'    => [
				'source' => 'https://upload.wikimedia.org/helium.jpg',
				'width'  => 320,
				'height' => 240,
			],
		];
	}

	/**
	 * Verify that a summary is normalized and cached.
	 *
	 * @test
	 */
	public function it_should_normalize_and_cache_a_summary(): void {
		$requests = [];
		$this->mock_response( $this->helium_response(), $requests );

		$client = new Wikipedia();
		$first  = $client->get_summary( 'Helium' );
		$second = $client->get_summary( 'Helium' );

		$this->assertSame( 'Helium', $first['title'] );
		$this->assertSame( 'Helium is a chemical element with the symbol He and atomic number 2.', $first['extract'] );
		$this->assertSame( 'https://en.wikipedia.org/wiki/Helium', $first['url'] );
		$this->assertSame( 320, $first['thumbnail']['width'] );
		$this->assertSame( 'en', $first['language'] );
		$this->assertSame( $first, $second );
		$this->assertCount( 1, $requests, 'The second read should come from the cache.' );
		$this->assertStringContainsString( 'Helium', $requests[0]['url'] );
		$this->assertStringContainsString( 'FakerPress/', $requests[0]['args']['headers']['User-Agent'] );
	}

	/**
	 * Verify that an HTTP error becomes a typed exception.
	 *
	 * @test
	 */
	public function it_should_throw_when_the_request_fails(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return new \WP_Error( 'http_request_failed', 'Connection refused.' );
			}
		);

		$this->expectException( Wikipedia_Exception::class );

		( new Wikipedia() )->get_summary( 'Unreachable_Article' );
	}

	/**
	 * Verify that a non-200 response becomes a typed exception.
	 *
	 * @test
	 */
	public function it_should_throw_on_an_error_status(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return [
					'headers'  => [],
					'body'     => wp_json_encode( [ 'title' => 'Missing' ] ),
					'response' => [
						'code'    => 404,
						'message' => 'Not Found',
					],
					'cookies'  => [],
				];
			}
		);

		$this->expectException( Wikipedia_Exception::class );

		( new Wikipedia() )->get_summary( 'Missing_Article' );
	}

	/**
	 * Verify that pages without a usable extract are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_pages_without_an_extract(): void {
		$this->mock_response(
			[
				'type'  => 'disambiguation',
				'title' => 'Mercury',
			]
		);

		$this->expectException( Wikipedia_Exception::class );

		( new Wikipedia() )->get_summary( 'Mercury' );
	}

	/**
	 * Verify that a pool with topics fetches one summary per topic.
	 *
	 * @test
	 */
	public function it_should_fetch_one_summary_per_topic(): void {
		$requests = [];

		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( &$requests ) {
				$requests[] = $url;
				$title      = rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
				$title      = str_replace( '_', ' ', $title );

				return [
					'headers'  => [],
					'body'     => wp_json_encode(
						[
							'type'         => 'standard',
							'title'        => $title,
							'extract'      => sprintf( 'A summary about %s.', $title ),
							'content_urls' => [
								'desktop' => [
									'page' => sprintf( 'https://en.wikipedia.org/wiki/%s', rawurlencode( $title ) ),
								],
							],
						]
					),
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'cookies'  => [],
				];
			},
			10,
			3
		);

		$pool = ( new Wikipedia() )->get_pool( [ 'Helium', 'Photosynthesis' ], 'en', 10 );

		$this->assertCount( 2, $pool );
		$this->assertSame( 'Helium', $pool[0]['title'] );
		$this->assertSame( 'Photosynthesis', $pool[1]['title'] );
		$this->assertCount( 2, $requests );
	}

	/**
	 * Verify that a failing topic does not discard the summaries that did load.
	 *
	 * @test
	 */
	public function it_should_keep_the_topics_that_loaded(): void {
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) {
				$title = rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );

				if ( 'Broken' === $title ) {
					return new \WP_Error( 'http_request_failed', 'Connection refused.' );
				}

				return [
					'headers'  => [],
					'body'     => wp_json_encode(
						[
							'type'    => 'standard',
							'title'   => str_replace( '_', ' ', $title ),
							'extract' => 'A usable summary.',
						]
					),
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'cookies'  => [],
				];
			},
			10,
			3
		);

		$pool = ( new Wikipedia() )->get_pool( [ 'Helium', 'Broken' ], 'en', 10 );

		$this->assertCount( 1, $pool );
		$this->assertSame( 'Helium', $pool[0]['title'] );
	}

	/**
	 * Verify that the max pool size filter caps the amount of fetches.
	 *
	 * @test
	 */
	public function it_should_respect_the_max_pool_size_filter(): void {
		add_filter(
			'fakerpress/wikipedia/max_pool_size',
			static function () {
				return 2;
			}
		);

		$requests = [];

		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( &$requests ) {
				$requests[] = $url;
				$index      = count( $requests );

				return [
					'headers'  => [],
					'body'     => wp_json_encode(
						[
							'type'         => 'standard',
							'title'        => sprintf( 'Article %d', $index ),
							'extract'      => sprintf( 'Summary number %d.', $index ),
							'content_urls' => [
								'desktop' => [
									'page' => sprintf( 'https://en.wikipedia.org/wiki/Article_%d', $index ),
								],
							],
						]
					),
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'cookies'  => [],
				];
			},
			10,
			3
		);

		$pool = ( new Wikipedia() )->get_pool( [], 'en', 10 );

		$this->assertCount( 2, $pool );
		$this->assertCount( 2, $requests );
	}

	/**
	 * Verify that disambiguation pages are skipped when picking a random article.
	 *
	 * @test
	 */
	public function it_should_retry_a_random_article_without_a_summary(): void {
		$requests = 0;

		add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				$requests++;

				if ( 1 === $requests ) {
					$data = [
						'type'  => 'disambiguation',
						'title' => 'Mercury',
					];
				} else {
					$data = [
						'type'         => 'standard',
						'title'        => 'USS Horace A. Bass',
						'extract'      => 'USS Horace A. Bass was a ship.',
						'content_urls' => [
							'desktop' => [
								'page' => 'https://en.wikipedia.org/wiki/USS_Horace_A._Bass',
							],
						],
					];
				}

				return [
					'headers'  => [],
					'body'     => wp_json_encode( $data ),
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'cookies'  => [],
				];
			}
		);

		$summary = ( new Wikipedia() )->get_random_summary();

		$this->assertSame( 'USS Horace A. Bass', $summary['title'] );
		$this->assertSame( 2, $requests );
	}

	/**
	 * Verify that an invalid language code falls back to English.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_english_for_invalid_languages(): void {
		$requests = [];
		$this->mock_response( $this->helium_response(), $requests );

		( new Wikipedia() )->get_summary( 'Helium', 'not a language' );

		$this->assertStringContainsString( 'https://en.wikipedia.org/', $requests[0]['url'] );
	}

	/**
	 * Verify that the requested language is used in the API host.
	 *
	 * @test
	 */
	public function it_should_use_the_requested_language_host(): void {
		$requests = [];
		$this->mock_response(
			[
				'type'    => 'standard',
				'title'   => 'Hélio',
				'extract' => 'O hélio é um elemento químico.',
			],
			$requests
		);

		$summary = ( new Wikipedia() )->get_summary( 'Helium', 'pt' );

		$this->assertSame( 'pt', $summary['language'] );
		$this->assertStringContainsString( 'https://pt.wikipedia.org/', $requests[0]['url'] );
	}
}
