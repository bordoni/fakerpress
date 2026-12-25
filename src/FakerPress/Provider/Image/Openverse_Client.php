<?php
/**
 * HTTP client for Openverse image searches.
 *
 * @package FakerPress
 */

namespace FakerPress\Provider\Image;

use FakerPress\Exceptions\Openverse_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Searches Openverse anonymously and caches each normalized query for 24 hours.
 *
 * @since TBD
 *
 * @package FakerPress\Provider\Image
 */
class Openverse_Client {
	/**
	 * Openverse image search endpoint.
	 *
	 * @var string
	 */
	private const API_URL = 'https://api.openverse.org/v1/images/';

	/**
	 * Transient prefix for cached searches.
	 *
	 * @var string
	 */
	private const CACHE_PREFIX = 'fakerpress_openverse_';

	/**
	 * Results per request. Anonymous requests are capped at 20 by the API.
	 *
	 * @var int
	 */
	private const PAGE_SIZE = 20;

	/**
	 * Fetches matching images from Openverse or this site's 24-hour cache.
	 *
	 * @since TBD
	 *
	 * @param string $query  Optional free-text search.
	 * @param int    $width  Requested width, used to bias the result size.
	 * @param int    $height Requested height, used to bias the result size.
	 *
	 * @return Openverse_Image[] Valid image results, possibly empty.
	 * @throws Openverse_Exception When the request or the response cannot be used.
	 */
	public function search( string $query = '', int $width = 0, int $height = 0 ): array {
		$params = [
			'page_size' => self::PAGE_SIZE,
			'mature'    => 'false',
			// SVG is rejected by the attachment download step, so ask for formats it accepts.
			'extension' => 'jpg,png',
		];

		$query = wp_html_excerpt( sanitize_text_field( $query ), 100, '' );
		if ( $query !== '' ) {
			$params['q'] = $query;
		}

		$size = $this->get_size_filter( $width, $height );
		if ( $size !== '' ) {
			$params['size'] = $size;
		}

		$cache_key = self::CACHE_PREFIX . md5( (string) wp_json_encode( $params ) );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $this->map_images( $cached );
		}

		$request_url = add_query_arg( urlencode_deep( $params ), self::API_URL );

		/**
		 * Filters the timeout used for an Openverse search request.
		 *
		 * @since TBD
		 *
		 * @param int   $timeout Timeout in seconds.
		 * @param array $params  Search parameters.
		 */
		$timeout = (int) apply_filters( 'fakerpress.openverse.request_timeout', 10, $params );

		$response = $this->without_iri_deprecations(
			static function () use ( $request_url, $timeout ) {
				return wp_safe_remote_get(
					$request_url,
					[
						'headers' => [
							'Accept' => 'application/json',
						],
						'timeout' => max( 1, $timeout ),
					]
				);
			}
		);

		if ( is_wp_error( $response ) ) {
			throw Openverse_Exception::request_failed();
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status === 429 ) {
			throw Openverse_Exception::rate_limited();
		}

		if ( $status === 400 ) {
			throw Openverse_Exception::request_rejected();
		}

		if ( $status !== 200 ) {
			// Includes 401/403, which the anonymous API returns for its own policy reasons.
			throw Openverse_Exception::request_failed();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['results'] ) || ! is_array( $data['results'] ) ) {
			throw Openverse_Exception::invalid_response();
		}

		set_transient( $cache_key, $data['results'], DAY_IN_SECONDS );

		return $this->map_images( $data['results'] );
	}

	/**
	 * Converts API results to validated image objects.
	 *
	 * @param array<int, mixed> $results Raw response results.
	 *
	 * @return Openverse_Image[] Valid results only.
	 */
	private function map_images( array $results ): array {
		$images = [];

		foreach ( $results as $result ) {
			if ( ! is_array( $result ) ) {
				continue;
			}

			$url = $this->get_valid_image_url( $result['url'] ?? '' );
			if ( $url === '' ) {
				continue;
			}

			$id = sanitize_text_field( (string) ( $result['id'] ?? '' ) );
			if ( $id === '' ) {
				continue;
			}

			$author   = sanitize_text_field( (string) ( $result['creator'] ?? '' ) );
			$page_url = $this->get_valid_page_url( $result['foreign_landing_url'] ?? '' );

			$images[] = new Openverse_Image(
				$id,
				$url,
				$author,
				$page_url,
				$this->get_attribution( $result, $author )
			);
		}

		return $images;
	}

	/**
	 * Builds the plain-text attribution shown under the generated image.
	 *
	 * Uses the attribution Openverse supplies so the license terms travel with the image,
	 * and falls back to a credit line when the API leaves it empty.
	 *
	 * @param array  $result Raw API result.
	 * @param string $author Sanitized creator name.
	 *
	 * @return string Sanitized attribution.
	 */
	private function get_attribution( array $result, string $author ): string {
		$attribution = trim( sanitize_text_field( (string) ( $result['attribution'] ?? '' ) ) );
		if ( $attribution !== '' ) {
			return $attribution;
		}

		$credit = $author !== ''
			/* translators: %s: Name of the image creator. */
			? sprintf( __( 'Photo by %s', 'fakerpress' ), $author )
			: __( 'Photo', 'fakerpress' );

		$license = $this->get_license_name( $result );
		if ( $license !== '' ) {
			/* translators: 1: Image credit, 2: License name. */
			return sprintf( __( '%1$s, licensed under %2$s, via Openverse', 'fakerpress' ), $credit, $license );
		}

		/* translators: %s: Image credit line. */
		return sprintf( __( '%s via Openverse', 'fakerpress' ), $credit );
	}

	/**
	 * Builds a readable license name from the API license code and version.
	 *
	 * @param array $result Raw API result.
	 *
	 * @return string License name, e.g. `CC BY-SA 4.0`, or an empty string.
	 */
	private function get_license_name( array $result ): string {
		$code    = strtolower( sanitize_text_field( (string) ( $result['license'] ?? '' ) ) );
		$version = sanitize_text_field( (string) ( $result['license_version'] ?? '' ) );

		if ( $code === '' ) {
			return '';
		}

		$license = trim( strtoupper( $code . ' ' . $version ) );

		// Creative Commons codes read better with the CC prefix; CC0 and public domain marks do not use it.
		if ( str_starts_with( $code, 'by' ) ) {
			$license = 'CC ' . $license;
		}

		return $license;
	}

	/**
	 * Runs a callback with the PHP 8.1+ `E_DEPRECATED` level temporarily disabled.
	 *
	 * Same guard as the attachment module: WordPress core's `Requests/src/Iri.php`
	 * parses URLs with a null scheme as an array offset, which logs a deprecation
	 * while fetching remote images. See https://github.com/bordoni/fakerpress/issues/188.
	 *
	 * @since TBD
	 *
	 * @param callable $callback The work to run with deprecation notices suppressed.
	 *
	 * @return mixed The callback's return value.
	 */
	private function without_iri_deprecations( callable $callback ) {
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- Deliberate, bounded suppression of the WP core IRI E_DEPRECATED notice, always restored in finally. See #188.
		$level = error_reporting();
		error_reporting( $level & ~E_DEPRECATED );

		try {
			return $callback();
		} finally {
			error_reporting( $level );
		}
		// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
	}

	/**
	 * Restricts download URLs to public HTTPS images.
	 *
	 * Openverse serves files from many hosts, so the URL is validated rather than
	 * trusting the API response. `wp_http_validate_url()` also rejects internal hosts.
	 *
	 * @param mixed $url URL from a search result.
	 *
	 * @return string Sanitized URL, or an empty string when it cannot be downloaded.
	 */
	private function get_valid_image_url( $url ): string {
		if ( ! is_string( $url ) || $url === '' ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' ) {
			return '';
		}

		if ( wp_http_validate_url( $url ) === false ) {
			return '';
		}

		return esc_url_raw( $url, [ 'https' ] );
	}

	/**
	 * Sanitizes the public source page of an image.
	 *
	 * This is display-only metadata; the plugin never fetches it. Only HTTPS pages
	 * are kept so the stored link cannot point at a plaintext or non-web scheme.
	 *
	 * @param mixed $url URL from a search result.
	 *
	 * @return string Sanitized URL, or an empty string when it is not a web page.
	 */
	private function get_valid_page_url( $url ): string {
		if ( ! is_string( $url ) || $url === '' ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' ) {
			return '';
		}

		return esc_url_raw( $url, [ 'https' ] );
	}

	/**
	 * Picks the Openverse size bucket closest to the requested dimensions.
	 *
	 * @param int $width  Requested width.
	 * @param int $height Requested height.
	 *
	 * @return string `small`, `medium`, `large`, or an empty string when no size was requested.
	 */
	private function get_size_filter( int $width, int $height ): string {
		$longest = max( $width, $height );

		if ( $longest < 1 ) {
			return '';
		}

		if ( $longest > 1000 ) {
			return 'large';
		}

		if ( $longest >= 400 ) {
			return 'medium';
		}

		return 'small';
	}
}
