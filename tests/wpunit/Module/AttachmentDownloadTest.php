<?php
/**
 * Tests for the limits on the attachment download path.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Attachment;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use WP_Error;

/**
 * Class AttachmentDownloadTest
 *
 * A download becomes an attachment only when it is an image, the temporary file never stays behind, and
 * one request downloads as many images as it asks for. No test reaches the network.
 *
 * @since 0.12.0
 */
class AttachmentDownloadTest extends \Codeception\TestCase\WPTestCase {
	use Mocks_Image_Requests;

	/**
	 * Temporary files the HTTP stub wrote the downloads to.
	 *
	 * @since 0.12.0
	 *
	 * @var string[]
	 */
	private $temporary_files = [];

	/**
	 * How many HTTP requests the stub answered.
	 *
	 * @since 0.12.0
	 *
	 * @var int
	 */
	private $requests = 0;

	/**
	 * Tear down each test.
	 *
	 * @since 0.12.0
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Calls the protected handle_download() of a module.
	 *
	 * @since 0.12.0
	 *
	 * @param Attachment $module The module to download with.
	 * @param string     $url    The image URL.
	 *
	 * @return int|WP_Error The attachment ID or the error.
	 */
	private function download( Attachment $module, string $url = 'https://placehold.co/10x10.png' ): int|WP_Error {
		$method = new \ReflectionMethod( $module, 'handle_download' );
		$method->setAccessible( true );

		return $method->invoke( $module, $url );
	}

	/**
	 * Answers every HTTP request with the given body, the way download_url() reads it.
	 *
	 * @since 0.12.0
	 *
	 * @param string|WP_Error $body File contents to serve, or the error every request fails with.
	 */
	private function serve( string|WP_Error $body ): void {
		add_filter(
			'pre_http_request',
			function ( $preempt, array $args ) use ( $body ) {
				++$this->requests;

				if ( is_wp_error( $body ) ) {
					return $body;
				}

				$this->temporary_files[] = $args['filename'];
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				file_put_contents( $args['filename'], $body );

				return [
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'headers'  => [],
					'body'     => '',
					'filename' => $args['filename'],
				];
			},
			10,
			2
		);
	}

	/**
	 * One request downloads every image it asks for, sixty here, and gives each attachment its meta.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_download_every_image_of_a_large_request(): void {
		$this->mock_image_requests();
		add_filter(
			'pre_http_request',
			function ( $preempt ) {
				++$this->requests;

				return $preempt;
			},
			5
		);
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$rules = [];
		for ( $i = 1; $i <= 60; $i++ ) {
			$rules[] = [
				'type'   => 'letter',
				'name'   => "many_rule_{$i}",
				'weight' => 100,
			];
		}

		$module = new Attachment();
		$ids    = $module->parse_request( 60, [ 'meta' => $rules ] );

		$this->assertCount( 60, $ids );
		$this->assertSame( [], $module->get_errors() );
		$this->assertSame( 60, $this->requests );
		$this->assertCount( 60, array_filter( array_keys( get_post_meta( end( $ids ) ) ), static fn( $key ) => str_starts_with( (string) $key, 'many_rule_' ) ) );
	}

	/**
	 * Downloads that are not a JPEG, PNG, GIF, WebP or AVIF image, as [ file contents, expected error code ].
	 *
	 * @since 0.12.0
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function refused_downloads_provider(): array {
		return [
			'pdf, a type the media library accepts'  => [ "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n", 'invalid-image-mimetype' ],
			'text, a type the media library accepts' => [ "Just a few words.\nNot an image.\n", 'invalid-image-mimetype' ],
			'empty file'                             => [ '', 'invalid-image-mimetype' ],
			'svg'                                    => [ '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>', 'svg-not-supported' ],
		];
	}

	/**
	 * A download that is not an image is refused, creates no attachment and leaves no temporary file.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 * @dataProvider refused_downloads_provider
	 *
	 * @param string $body File contents the provider answers with.
	 * @param string $code Expected error code.
	 */
	public function it_should_refuse_a_download_that_is_not_an_image( string $body, string $code ): void {
		$this->serve( $body );

		$attachments = wp_count_posts( 'attachment' )->inherit;
		$result      = $this->download( new Attachment() );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $attachments, wp_count_posts( 'attachment' )->inherit );
		$this->assertCount( 1, $this->temporary_files );
		$this->assertFileDoesNotExist( $this->temporary_files[0] );
	}

	/**
	 * An image still becomes an attachment, and its temporary file is gone afterwards.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_sideload_an_image_and_remove_the_temporary_file(): void {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->serve( base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ) );

		$attachment_id = $this->download( new Attachment() );

		$this->assertIsInt( $attachment_id );
		$this->assertSame( 'image/png', get_post_mime_type( $attachment_id ) );
		$this->assertStringEndsWith( '.png', get_attached_file( $attachment_id ) );
		$this->assertFileDoesNotExist( $this->temporary_files[0] );
	}

	/**
	 * The attribution lookup refuses URLs and redirects that point at private addresses.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_ask_wordpress_to_reject_unsafe_urls(): void {
		$sent = [];
		add_filter(
			'pre_http_request',
			static function ( $preempt, array $args ) use ( &$sent ) {
				$sent = $args;

				return [
					'response' => [ 'code' => 200 ],
					'body'     => '{}',
				];
			},
			10,
			2
		);

		$module = new Attachment();
		$method = new \ReflectionMethod( $module, 'safe_remote_get' );
		$method->setAccessible( true );
		$method->invoke( $module, 'https://picsum.photos/id/1/info', [ 'timeout' => 5 ] );

		$this->assertTrue( $sent['reject_unsafe_urls'] );
	}

	/**
	 * The image download goes out as a safe streamed request, like the attribution lookup.
	 *
	 * WordPress applies `reject_unsafe_urls` inside the HTTP API, after the `pre_http_request`
	 * filter, so a stubbed request cannot prove the rejection itself. What can be proved here is
	 * that FakerPress asks for it: download_url() streams to a temp file through
	 * wp_safe_remote_get(), which sets the flag. If a future change swaps the download for a
	 * plain wp_remote_get(), this test fails.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_download_images_with_a_safe_streamed_request(): void {
		$sent = [];
		add_filter(
			'pre_http_request',
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			static function ( $preempt, array $args ) use ( &$sent ) {
				$sent = $args;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				file_put_contents( $args['filename'], base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ) );

				return [
					'response' => [ 'code' => 200 ],
					'headers'  => [],
					'body'     => '',
					'filename' => $args['filename'],
				];
			},
			10,
			2
		);

		$this->assertIsInt( $this->download( new Attachment() ) );
		$this->assertTrue( $sent['reject_unsafe_urls'] );
		$this->assertTrue( $sent['stream'] );
		$this->assertNotEmpty( $sent['filename'] );
	}

	/**
	 * A URL that is not a valid http(s) URL is refused before any request, and creates nothing.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_refuse_an_invalid_image_url_without_making_a_request(): void {
		add_filter(
			'pre_http_request',
			function ( $preempt ) {
				++$this->requests;

				return $preempt;
			},
			5
		);

		$attachments = wp_count_posts( 'attachment' )->inherit;

		foreach ( [ 'ftp://127.0.0.1/image.png', 'file:///etc/passwd', '//placehold.co/10x10.png', '/10x10.png', 'https://' ] as $url ) {
			$result = $this->download( new Attachment(), $url );

			$this->assertWPError( $result, $url );
			$this->assertSame( 'fakerpress_invalid_url', $result->get_error_code(), $url );
		}

		$this->assertSame( 0, $this->requests );
		$this->assertSame( $attachments, wp_count_posts( 'attachment' )->inherit );
	}

	/**
	 * A site can serve the images itself, from a host only it knows, by answering the request.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_accept_an_image_a_site_serves_itself(): void {
		$this->mock_image_requests();

		foreach ( [ 'https://images.internal.test/800x600.png', 'http://10.0.0.5:8099/800x600.png', 'http://localhost:3000/800x600.png' ] as $url ) {
			$this->assertIsInt( $this->download( new Attachment(), $url ), $url );
		}
	}

	/**
	 * A private address nothing allowed is still refused, by the safe request.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_still_refuse_a_private_address_nothing_allowed(): void {
		$result = $this->download( new Attachment(), 'http://127.0.0.1:8099/image.png' );

		$this->assertWPError( $result );
		$this->assertSame( 'http_request_failed', $result->get_error_code() );
	}

	/**
	 * On a network, a site with no upload space left downloads nothing.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_not_download_when_the_site_is_out_of_upload_space(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The upload space limit only exists on a network.' );
		}

		$this->mock_image_requests();
		add_filter(
			'pre_http_request',
			function ( $preempt ) {
				++$this->requests;

				return $preempt;
			},
			5
		);
		update_site_option( 'upload_space_check_disabled', 0 );
		add_filter( 'pre_get_space_used', static fn() => PHP_INT_MAX );

		$result = $this->download( new Attachment() );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_upload_space', $result->get_error_code() );
		$this->assertSame( 0, $this->requests );
	}

	/**
	 * On a network, a download larger than the largest file the network accepts is refused and removed.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_refuse_a_download_over_the_network_file_size_limit(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The upload size limit only exists on a network.' );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->serve( base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ) );
		update_site_option( 'upload_space_check_disabled', 0 );
		update_site_option( 'fileupload_maxk', 0 );

		$result = $this->download( new Attachment() );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_upload_space', $result->get_error_code() );
		$this->assertFileDoesNotExist( $this->temporary_files[0] );
	}

	/**
	 * On a network with the space check on and room left, an image is still sideloaded.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_sideload_on_a_network_with_upload_space_left(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The upload space limit only exists on a network.' );
		}

		$this->mock_image_requests();
		update_site_option( 'upload_space_check_disabled', 0 );

		$this->assertIsInt( $this->download( new Attachment() ) );
	}
}
