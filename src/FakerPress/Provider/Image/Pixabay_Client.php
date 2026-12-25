<?php
/**
 * HTTP client for Pixabay image searches.
 *
 * @package FakerPress
 */

namespace FakerPress\Provider\Image;

use FakerPress\Exceptions\Pixabay_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Searches Pixabay and caches each normalized query for 24 hours.
 *
 * @since TBD
 *
 * @package FakerPress\Provider\Image
 */
class Pixabay_Client {
	/**
	 * Plugin option path holding the API key.
	 *
	 * @var string[]
	 */
	public const OPTION_KEY = [ 'pixabay', 'api_key' ];

	/**
	 * Pixabay search endpoint.
	 *
	 * @var string
	 */
	private const API_URL = 'https://pixabay.com/api/';

	/**
	 * Transient prefix for cached searches.
	 *
	 * @var string
	 */
	private const CACHE_PREFIX = 'fakerpress_pixabay_';

	/**
	 * Site-specific API key.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Sets up the client with credentials supplied by the service provider.
	 *
	 * @since TBD
	 *
	 * @param string $api_key API key without its surrounding URL encoding.
	 */
	public function __construct( string $api_key ) {
		$this->api_key = trim( $api_key );
	}

	/**
	 * Checks whether this client has a configured key.
	 *
	 * @since TBD
	 *
	 * @return bool True when an API key is available.
	 */
	public function has_api_key(): bool {
		return $this->api_key !== '';
	}

	/**
	 * Fetches matching photos from Pixabay or this site's 24-hour cache.
	 *
	 * @since TBD
	 *
	 * @param string $query  Optional free-text search.
	 * @param int    $width  Minimum source width.
	 * @param int    $height Minimum source height.
	 *
	 * @return Pixabay_Image[] Valid image results, possibly empty.
	 * @throws Pixabay_Exception When credentials, the request, or the response cannot be used.
	 */
	public function search( string $query = '', int $width = 0, int $height = 0 ): array {
		if ( ! $this->has_api_key() ) {
			throw Pixabay_Exception::missing_api_key();
		}

		$params = [
			'image_type'  => 'photo',
			'order'       => 'popular',
			'orientation' => $this->get_orientation( $width, $height ),
			'per_page'    => 200,
			'safesearch'  => 'true',
		];

		$query = wp_html_excerpt( sanitize_text_field( $query ), 100, '' );
		if ( $query !== '' ) {
			$params['q'] = $query;
		}

		if ( $width > 0 ) {
			$params['min_width'] = $width;
		}

		if ( $height > 0 ) {
			$params['min_height'] = $height;
		}

		$cache_key = self::CACHE_PREFIX . md5( (string) wp_json_encode( $params ) );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $this->map_images( $cached );
		}

		$request_url = add_query_arg(
			urlencode_deep(
				array_merge(
					$params,
					[
						'key' => $this->api_key,
					]
				)
			),
			self::API_URL
		);

		/**
		 * Filters the timeout used for a Pixabay search request.
		 *
		 * @since TBD
		 *
		 * @param int   $timeout Timeout in seconds.
		 * @param array $params  Search parameters without the API key.
		 */
		$timeout = (int) apply_filters( 'fakerpress.pixabay.request_timeout', 10, $params );

		$response = wp_safe_remote_get(
			$request_url,
			[
				'headers' => [
					'Accept' => 'application/json',
				],
				'timeout' => max( 1, $timeout ),
			]
		);

		if ( is_wp_error( $response ) ) {
			throw Pixabay_Exception::request_failed();
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status === 429 ) {
			throw Pixabay_Exception::rate_limited();
		}

		if ( in_array( $status, [ 400, 401, 403 ], true ) ) {
			throw Pixabay_Exception::request_rejected();
		}

		if ( $status !== 200 ) {
			throw Pixabay_Exception::request_failed();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['hits'] ) || ! is_array( $data['hits'] ) ) {
			throw Pixabay_Exception::invalid_response();
		}

		set_transient( $cache_key, $data['hits'], DAY_IN_SECONDS );

		return $this->map_images( $data['hits'] );
	}

	/**
	 * Converts API hits to validated image objects.
	 *
	 * @param array<int, mixed> $hits Raw response hits.
	 *
	 * @return Pixabay_Image[] Valid results only.
	 */
	private function map_images( array $hits ): array {
		$images = [];

		foreach ( $hits as $hit ) {
			if ( ! is_array( $hit ) ) {
				continue;
			}

			$id = absint( $hit['id'] ?? 0 );
			if ( $id < 1 ) {
				continue;
			}

			$url            = '';
			$selected_field = '';
			foreach ( [ 'largeImageURL', 'webformatURL' ] as $field ) {
				if ( ! empty( $hit[ $field ] ) && is_string( $hit[ $field ] ) && $this->is_pixabay_url( $hit[ $field ] ) ) {
					$url            = esc_url_raw( $hit[ $field ] );
					$selected_field = $field;
					break;
				}
			}

			if ( $url === '' ) {
				continue;
			}

			$page_url = '';
			if ( ! empty( $hit['pageURL'] ) && is_string( $hit['pageURL'] ) && $this->is_pixabay_url( $hit['pageURL'] ) ) {
				$page_url = esc_url_raw( $hit['pageURL'] );
			}

			$source_width  = absint( $hit['imageWidth'] ?? 0 );
			$source_height = absint( $hit['imageHeight'] ?? 0 );
			$width         = absint( $hit[ $selected_field === 'largeImageURL' ? 'largeImageWidth' : 'webformatWidth' ] ?? 0 );
			$height        = absint( $hit[ $selected_field === 'largeImageURL' ? 'largeImageHeight' : 'webformatHeight' ] ?? 0 );
			$max_dimension = $selected_field === 'largeImageURL' ? 1280 : 640;

			if ( $source_width > 0 && $source_height > 0 ) {
				$scale  = min( 1, $max_dimension / max( $source_width, $source_height ) );
				$width  = max( 1, (int) round( $source_width * $scale ) );
				$height = max( 1, (int) round( $source_height * $scale ) );
			}

			$images[] = new Pixabay_Image(
				$id,
				$url,
				sanitize_text_field( $hit['user'] ?? '' ),
				$page_url,
				sanitize_text_field( $hit['tags'] ?? '' ),
				$width,
				$height
			);
		}

		return $images;
	}

	/**
	 * Restricts URLs from the API to Pixabay's HTTPS hosts.
	 *
	 * @param string $url URL from a search result.
	 *
	 * @return bool True for an HTTPS Pixabay URL.
	 */
	private function is_pixabay_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );

		return ( $parts['scheme'] ?? '' ) === 'https'
			&& ( $host === 'pixabay.com' || str_ends_with( $host, '.pixabay.com' ) )
			&& wp_http_validate_url( $url ) !== false;
	}

	/**
	 * Uses the requested shape to narrow Pixabay results.
	 *
	 * @param int $width  Requested width.
	 * @param int $height Requested height.
	 *
	 * @return string Pixabay orientation filter.
	 */
	private function get_orientation( int $width, int $height ): string {
		if ( $width < 1 || $height < 1 || $width === $height ) {
			return 'all';
		}

		if ( $width > $height ) {
			return 'horizontal';
		}

		return 'vertical';
	}
}
