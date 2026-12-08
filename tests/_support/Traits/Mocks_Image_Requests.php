<?php
/**
 * Shared image download mock for tests that generate attachments.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Traits;

/**
 * Trait Mocks_Image_Requests
 *
 * Answers every HTTP request with a 1x1 GIF, so attachments are generated without the network.
 * Call mock_image_requests() in set_up(); WPTestCase removes the filter after each test.
 *
 * @since 0.11.1
 */
trait Mocks_Image_Requests {

	/**
	 * Starts answering HTTP requests with the image.
	 *
	 * @since 0.11.1
	 */
	protected function mock_image_requests(): void {
		add_filter( 'pre_http_request', [ $this, 'mock_image_request' ], 10, 2 );
	}

	/**
	 * Builds the fake HTTP response, writing the image to the download file when one is asked for.
	 *
	 * @since 0.11.1
	 *
	 * @param mixed $preempt Whether to preempt the request.
	 * @param array $args    HTTP request arguments.
	 *
	 * @return array Fake HTTP response.
	 */
	public function mock_image_request( mixed $preempt, array $args ): array {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$image = base64_decode( 'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==' );

		if ( ! empty( $args['filename'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $args['filename'], $image );
		}

		return [
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'headers'  => [ 'content-type' => 'image/gif' ],
			'body'     => $image,
			'filename' => $args['filename'] ?? '',
		];
	}
}
