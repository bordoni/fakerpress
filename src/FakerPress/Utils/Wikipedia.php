<?php
/**
 * Wikipedia REST API client used as an optional content source.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Utils;

use FakerPress\Exceptions\Wikipedia_Exception;
use FakerPress\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches article summaries from the Wikipedia REST API.
 *
 * Requests are made one at a time with a descriptive User-Agent, as the Wikimedia
 * API etiquette requires, and successful summaries are cached for twelve hours.
 *
 * @since 0.11.0
 */
class Wikipedia {
	/**
	 * Prefix for the transients that cache article summaries.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	private const CACHE_PREFIX = 'fakerpress_wikipedia_';

	/**
	 * How many random articles are tried before giving up on a usable summary.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	private const MAX_RANDOM_ATTEMPTS = 3;

	/**
	 * Returns the summary of a Wikipedia article.
	 *
	 * @since 0.11.0
	 *
	 * @param string $title    Article title, with or without underscores.
	 * @param string $language Wikipedia language code, for example `en`.
	 *
	 * @throws Wikipedia_Exception When the article is missing, has no usable extract, or the request fails.
	 *
	 * @return array<string, mixed> Normalized summary with title, extract, description, url, thumbnail and language.
	 */
	public function get_summary( string $title, string $language = 'en' ): array {
		$title = trim( sanitize_text_field( $title ) );

		if ( '' === $title ) {
			throw new Wikipedia_Exception( 'The Wikipedia article title is empty.', Wikipedia_Exception::NO_SUMMARY );
		}

		$language  = $this->normalize_language( $language );
		$cache_key = $this->get_cache_key( 'summary', $language, $title );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$path = sprintf(
			'/page/summary/%s',
			rawurlencode( str_replace( ' ', '_', $title ) )
		);

		$summary = $this->normalize_summary( $this->request( $path, $language ), $language );

		$this->cache_summary( $cache_key, $summary );

		return $summary;
	}

	/**
	 * Returns the summary of a random Wikipedia article.
	 *
	 * The random endpoint replies with a redirect to a concrete article, which the HTTP API
	 * follows. Articles without a usable summary, such as disambiguation pages, are skipped.
	 *
	 * @since 0.11.0
	 *
	 * @param string $language Wikipedia language code, for example `en`.
	 *
	 * @throws Wikipedia_Exception When no usable summary is found after a few attempts.
	 *
	 * @return array<string, mixed> Normalized summary with title, extract, description, url, thumbnail and language.
	 */
	public function get_random_summary( string $language = 'en' ): array {
		$language        = $this->normalize_language( $language );
		$network_failure = false;

		for ( $attempt = 0; $attempt < self::MAX_RANDOM_ATTEMPTS; $attempt++ ) {
			try {
				$summary = $this->normalize_summary(
					$this->request( '/page/random/summary', $language ),
					$language
				);
			} catch ( Wikipedia_Exception $exception ) {
				if ( Wikipedia_Exception::NETWORK === $exception->getCode() ) {
					$network_failure = true;
					break;
				}

				continue;
			}

			$this->cache_summary(
				$this->get_cache_key( 'summary', $language, $summary['title'] ),
				$summary
			);

			return $summary;
		}

		throw new Wikipedia_Exception(
			'No usable Wikipedia summary was found.',
			$network_failure ? Wikipedia_Exception::NETWORK : Wikipedia_Exception::NO_SUMMARY
		);
	}

	/**
	 * Builds a pool of summaries for the requested topics, or random articles when no topics are given.
	 *
	 * Each topic is fetched once and reused when the pool is smaller than the amount of posts.
	 * Without topics, up to `$limit` different random articles are fetched.
	 *
	 * @since 0.11.0
	 *
	 * @param string[] $topics   Article titles to fetch; empty fetches random articles.
	 * @param string   $language Wikipedia language code, for example `en`.
	 * @param int      $limit    Maximum number of summaries to fetch.
	 *
	 * @return array<int, array<string, mixed>> Normalized summaries; may be partial when some topics fail.
	 */
	public function get_pool( array $topics, string $language = 'en', int $limit = 100 ): array {
		$language = $this->normalize_language( $language );
		$limit    = $this->normalize_limit( $limit );
		$topics   = $this->normalize_topics( $topics );

		if ( empty( $topics ) ) {
			return $this->get_random_pool( $language, $limit );
		}

		$pool     = [];
		$deadline = microtime( true ) + $this->get_time_budget();

		foreach ( array_slice( $topics, 0, $limit ) as $topic ) {
			if ( microtime( true ) >= $deadline ) {
				break;
			}

			try {
				$pool[] = $this->get_summary( $topic, $language );
			} catch ( Wikipedia_Exception $exception ) {
				if ( Wikipedia_Exception::NETWORK === $exception->getCode() ) {
					break;
				}
			}
		}

		return $pool;
	}

	/**
	 * Returns the maximum amount of summaries a single generation request may fetch.
	 *
	 * @since 0.11.0
	 *
	 * @return int The filterable cap, never below one.
	 */
	public function get_max_pool_size(): int {
		$maximum = (int) apply_filters( 'fakerpress/wikipedia/max_pool_size', 100 );

		return max( 1, $maximum );
	}

	/**
	 * Fetches random summaries until the limit is reached, the time budget runs out or the API stops
	 * giving new articles.
	 *
	 * @since 0.11.0
	 *
	 * @param string $language Normalized language code.
	 * @param int    $limit    Maximum number of summaries.
	 *
	 * @return array<int, array<string, mixed>> Normalized summaries.
	 */
	private function get_random_pool( string $language, int $limit ): array {
		$pool         = [];
		$pool_count   = 0;
		$seen         = [];
		$deadline     = microtime( true ) + $this->get_time_budget();
		$max_attempts = max( $limit * self::MAX_RANDOM_ATTEMPTS, self::MAX_RANDOM_ATTEMPTS );

		for ( $attempt = 0; $pool_count < $limit && $attempt < $max_attempts; $attempt++ ) {
			if ( microtime( true ) >= $deadline ) {
				break;
			}

			try {
				$candidate = $this->get_random_summary( $language );
			} catch ( Wikipedia_Exception $exception ) {
				break;
			}

			$key = strtolower( $candidate['title'] );

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$pool[]       = $candidate;
			++$pool_count;
		}

		return $pool;
	}

	/**
	 * Performs a GET request against the Wikipedia REST API and decodes the JSON body.
	 *
	 * @since 0.11.0
	 *
	 * @param string $path     API path, starting with a slash.
	 * @param string $language Normalized language code.
	 *
	 * @throws Wikipedia_Exception When the request fails, returns a non-200 status or an invalid body.
	 *
	 * @return array<string, mixed> Decoded response body.
	 */
	private function request( string $path, string $language ): array {
		$url = sprintf( 'https://%s.wikipedia.org/api/rest_v1%s', $language, $path );

		$response = wp_safe_remote_get(
			$url,
			[
				'timeout'     => (int) apply_filters( 'fakerpress/wikipedia/timeout', 8 ),
				'redirection' => 5,
				'headers'     => [
					'Accept'     => 'application/json',
					'User-Agent' => $this->get_user_agent(),
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			throw new Wikipedia_Exception(
				sprintf( 'The Wikipedia request failed: %s', $response->get_error_message() ),
				Wikipedia_Exception::NETWORK
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status ) {
			// Server errors and rate limiting are outages; a 404 just means the title is wrong.
			$code = $status >= 500 || 429 === $status
				? Wikipedia_Exception::NETWORK
				: Wikipedia_Exception::NO_SUMMARY;

			throw new Wikipedia_Exception(
				sprintf( 'Wikipedia returned HTTP %d.', $status ),
				$code
			);
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) ) {
			throw new Wikipedia_Exception(
				'Wikipedia returned an invalid response.',
				Wikipedia_Exception::NETWORK
			);
		}

		return $data;
	}

	/**
	 * Keeps the fields the generator needs and rejects pages without a usable extract.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $data     Decoded API response.
	 * @param string               $language Normalized language code.
	 *
	 * @throws Wikipedia_Exception When the page is a disambiguation page or has no extract.
	 *
	 * @return array<string, mixed> Normalized summary.
	 */
	private function normalize_summary( array $data, string $language ): array {
		$type = isset( $data['type'] ) ? (string) $data['type'] : '';

		if ( in_array( $type, [ 'disambiguation', 'no-extract' ], true ) ) {
			throw new Wikipedia_Exception(
				'The Wikipedia article has no usable summary.',
				Wikipedia_Exception::NO_SUMMARY
			);
		}

		$title   = isset( $data['title'] ) ? trim( (string) $data['title'] ) : '';
		$extract = isset( $data['extract'] ) ? trim( (string) $data['extract'] ) : '';

		if ( '' === $title || '' === $extract ) {
			throw new Wikipedia_Exception(
				'The Wikipedia article has no usable summary.',
				Wikipedia_Exception::NO_SUMMARY
			);
		}

		$url = '';

		if ( isset( $data['content_urls'] ) && is_array( $data['content_urls'] ) ) {
			$url = isset( $data['content_urls']['desktop']['page'] )
				? (string) $data['content_urls']['desktop']['page']
				: '';

			if ( '' === $url && isset( $data['content_urls']['mobile']['page'] ) ) {
				$url = (string) $data['content_urls']['mobile']['page'];
			}
		}

		return [
			'title'       => $title,
			'extract'     => $extract,
			'description' => isset( $data['description'] ) ? (string) $data['description'] : '',
			'url'         => esc_url_raw( $url ),
			'thumbnail'   => $this->normalize_thumbnail( $data['thumbnail'] ?? null ),
			'language'    => $language,
		];
	}

	/**
	 * Normalizes the optional thumbnail data.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $thumbnail Thumbnail data from the API.
	 *
	 * @return array<string, mixed>|null Thumbnail with source, width and height, or null.
	 */
	private function normalize_thumbnail( $thumbnail ): ?array {
		if ( ! is_array( $thumbnail ) || empty( $thumbnail['source'] ) ) {
			return null;
		}

		return [
			'source' => (string) $thumbnail['source'],
			'width'  => isset( $thumbnail['width'] ) ? (int) $thumbnail['width'] : 0,
			'height' => isset( $thumbnail['height'] ) ? (int) $thumbnail['height'] : 0,
		];
	}

	/**
	 * Sanitizes the language code used in the API hostname.
	 *
	 * @since 0.11.0
	 *
	 * @param string $language Requested language code.
	 *
	 * @return string A valid language code, or `en` when the requested one is not valid.
	 */
	private function normalize_language( string $language ): string {
		$language = strtolower( trim( $language ) );

		if ( 1 === preg_match( '/^[a-z]{2,12}(?:-[a-z0-9]{2,12}){0,2}$/', $language ) ) {
			return $language;
		}

		return 'en';
	}

	/**
	 * Normalizes and filters the list of article titles.
	 *
	 * @since 0.11.0
	 *
	 * @param string[] $topics Requested article titles.
	 *
	 * @return string[] Trimmed, non-empty, unique titles.
	 */
	private function normalize_topics( array $topics ): array {
		$normalized = [];

		foreach ( $topics as $topic ) {
			$topic = trim( sanitize_text_field( (string) $topic ) );

			if ( '' === $topic ) {
				continue;
			}

			$key = strtolower( $topic );

			if ( isset( $normalized[ $key ] ) ) {
				continue;
			}

			$normalized[ $key ] = $topic;
		}

		return array_values( $normalized );
	}

	/**
	 * Clamps a pool size to the allowed range.
	 *
	 * @since 0.11.0
	 *
	 * @param int $limit Requested size.
	 *
	 * @return int A size between one and the filterable maximum.
	 */
	private function normalize_limit( int $limit ): int {
		return min( max( 1, $limit ), $this->get_max_pool_size() );
	}

	/**
	 * Builds the transient key for a cached summary.
	 *
	 * @since 0.11.0
	 *
	 * @param string $kind     Cache kind.
	 * @param string $language Normalized language code.
	 * @param string $title    Article title.
	 *
	 * @return string The transient name.
	 */
	private function get_cache_key( string $kind, string $language, string $title ): string {
		return self::CACHE_PREFIX . md5( $kind . '|' . $language . '|' . strtolower( $title ) );
	}

	/**
	 * Caches a summary when the configured lifetime allows it.
	 *
	 * A lifetime of zero or less means "do not cache", not "cache forever" as `set_transient()` does.
	 *
	 * @since 0.11.0
	 *
	 * @param string               $cache_key Transient name.
	 * @param array<string, mixed> $summary   Normalized summary.
	 */
	private function cache_summary( string $cache_key, array $summary ): void {
		$ttl = $this->get_cache_ttl();

		if ( $ttl <= 0 ) {
			return;
		}

		set_transient( $cache_key, $summary, $ttl );
	}

	/**
	 * Returns how long a cached summary is kept.
	 *
	 * @since 0.11.0
	 *
	 * @return int Cache lifetime in seconds.
	 */
	private function get_cache_ttl(): int {
		return max( 0, (int) apply_filters( 'fakerpress/wikipedia/cache_ttl', 12 * HOUR_IN_SECONDS ) );
	}

	/**
	 * Returns how long a generation request may spend fetching summaries.
	 *
	 * @since 0.11.0
	 *
	 * @return int Time budget in seconds.
	 */
	private function get_time_budget(): int {
		return max( 1, (int) apply_filters( 'fakerpress/wikipedia/time_budget', 20 ) );
	}

	/**
	 * Returns the User-Agent header sent with every request.
	 *
	 * The Wikimedia API etiquette asks for a descriptive agent with a way to contact the operator.
	 *
	 * @since 0.11.0
	 *
	 * @return string The User-Agent header.
	 */
	private function get_user_agent(): string {
		$user_agent = sprintf(
			'FakerPress/%s (%s)',
			Plugin::VERSION,
			home_url( '/' )
		);

		return (string) apply_filters( 'fakerpress/wikipedia/user_agent', $user_agent );
	}
}
