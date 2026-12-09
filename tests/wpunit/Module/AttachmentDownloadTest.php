<?php
/**
 * Tests for the limits on the attachment download path.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Limits;
use FakerPress\Module\Attachment;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use WP_Error;
use function FakerPress\make;

/**
 * Class AttachmentDownloadTest
 *
 * One request downloads a bounded number of images, a download becomes an attachment only when it is
 * an image, and the temporary file never stays behind. No test reaches the network.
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
		make( Attachment::class )->reset_downloads();
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Calls the protected handle_download() of a module.
	 *
	 * @since 0.12.0
	 *
	 * @param Attachment $module The module to download with.
	 *
	 * @return int|WP_Error The attachment ID or the error.
	 */
	private function download( Attachment $module ): int|WP_Error {
		$method = new \ReflectionMethod( $module, 'handle_download' );
		$method->setAccessible( true );

		return $method->invoke( $module, 'https://placehold.co/10x10.png' );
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
	 * Downloads past the budget fail before any HTTP request is made.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_stop_downloading_at_the_budget(): void {
		$this->mock_image_requests();
		add_filter(
			'pre_http_request',
			function ( $preempt ) {
				++$this->requests;

				return $preempt;
			},
			5
		);
		add_filter(
			'fakerpress.module.attachment.download_budget',
			static function (): int {
				return 2;
			}
		);

		$module = new Attachment();

		$this->assertIsInt( $this->download( $module ) );
		$this->assertIsInt( $this->download( $module ) );

		$refused = $this->download( $module );

		$this->assertWPError( $refused );
		$this->assertSame( 'fakerpress_download_budget', $refused->get_error_code() );
		$this->assertSame( 2, $this->requests, 'The refused download should not reach the HTTP layer.' );
	}

	/**
	 * Without a filter the budget is Limits::DOWNLOADS, and failed downloads count too.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_count_failed_downloads_against_the_default_budget(): void {
		$this->serve( new WP_Error( 'http_request_failed', 'Forced download failure.' ) );

		$module = new Attachment();

		for ( $i = 0; $i < Limits::DOWNLOADS; $i++ ) {
			$this->assertSame( 'http_request_failed', $this->download( $module )->get_error_code() );
		}

		$this->assertSame( 'fakerpress_download_budget', $this->download( $module )->get_error_code() );
		$this->assertSame( Limits::DOWNLOADS, $this->requests );
	}

	/**
	 * Each batch generated through the REST API starts with a full budget.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_start_each_rest_batch_with_a_full_budget(): void {
		$this->serve( new WP_Error( 'http_request_failed', 'Forced download failure.' ) );
		add_filter(
			'fakerpress.module.attachment.download_budget',
			static function (): int {
				return 1;
			}
		);

		$module = make( Attachment::class );

		$this->assertSame( 'http_request_failed', $this->download( $module )->get_error_code() );
		$this->assertSame( 'fakerpress_download_budget', $this->download( $module )->get_error_code() );

		do_action( 'fakerpress.rest.before_generation', $module, 1, [] );

		$this->assertSame( 'http_request_failed', $this->download( $module )->get_error_code() );
	}

	/**
	 * The module applies the first Limits::META_RULES meta rules to an attachment and no more.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_apply_no_more_meta_rules_than_the_limit(): void {
		$this->mock_image_requests();
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$rules = [];
		for ( $i = 1; $i <= Limits::META_RULES + 10; $i++ ) {
			$rules[] = [
				'type'   => 'letter',
				'name'   => "limit_rule_{$i}",
				'weight' => 100,
			];
		}

		$ids  = ( new Attachment() )->parse_request( 1, [ 'meta' => $rules ] );
		$keys = array_keys( get_post_meta( $ids[0] ) );

		$this->assertContains( 'limit_rule_' . Limits::META_RULES, $keys );
		$this->assertNotContains( 'limit_rule_' . ( Limits::META_RULES + 1 ), $keys );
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
