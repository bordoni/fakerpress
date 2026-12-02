<?php
/**
 * Tests for the Attachments generation REST endpoint.
 *
 * @since 0.9.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Tests\Traits\REST_Test_Case;

/**
 * Class AttachmentsEndpointTest
 *
 * Tests POST /fakerpress/v1/attachments/generate (requires upload_files).
 *
 * HTTP requests for image downloads are mocked via the pre_http_request filter
 * to avoid external network dependencies.
 *
 * @since 0.9.0
 */
class AttachmentsEndpointTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The route being tested.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	private string $route = '/fakerpress/v1/attachments/generate';

	/**
	 * Minimal valid JPEG binary (1x1 pixel).
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	private string $fake_jpeg;

	/**
	 * Set up each test.
	 *
	 * @since 0.9.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		// Minimal 1x1 JPEG binary.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->fake_jpeg = base64_decode(
			'/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRof'
			. 'Hh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwh'
			. 'MjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAAR'
			. 'CAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAA'
			. 'AAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMR'
			. 'AD8AKwA//9k='
		);

		// Mock all HTTP requests to return a fake JPEG image.
		add_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10, 3 );
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.9.0
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10 );
		parent::tear_down();
	}

	/**
	 * Mock HTTP requests to return a fake JPEG response.
	 *
	 * @since 0.9.0
	 *
	 * @param false|array|\WP_Error $preempt Whether to preempt the request.
	 * @param array                 $args    HTTP request arguments.
	 * @param string                $url     The request URL.
	 *
	 * @return array|\WP_Error Fake HTTP response, or the response an earlier mock returned.
	 */
	public function mock_http_request( $preempt, $args, $url ): array|\WP_Error {
		// A higher-priority mock already answered this request.
		if ( false !== $preempt ) {
			return $preempt;
		}

		// When download_url() uses stream mode, write the body to the temp file
		// since the HTTP transport is bypassed by pre_http_request.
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
	 * Verify that the generate route is registered.
	 *
	 * @test
	 */
	public function it_should_register_the_generate_route(): void {
		$routes = $this->server->get_routes();

		$this->assertArrayHasKey( $this->route, $routes );
	}

	/**
	 * Verify that unauthenticated requests are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_unauthenticated_requests(): void {
		wp_set_current_user( 0 );

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1 ] );

		$this->assert_error_response( $response, 'rest_not_logged_in', 401 );
	}

	/**
	 * Verify that users without upload_files are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_users_without_upload_files(): void {
		$this->set_user_with_role( 'subscriber' );

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1 ] );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Verify that attachments can be generated with mocked HTTP.
	 *
	 * @test
	 */
	public function it_should_generate_attachments_with_defaults(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1 ] );

		$this->assert_success_response( $response );

		$data = $response->get_data();
		$this->assertSame( 1, $data['data']['generated'] );
		$this->assertCount( 1, $data['data']['ids'] );
	}

	/**
	 * Verify the correct response structure.
	 *
	 * @test
	 */
	public function it_should_return_correct_response_structure(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1 ] );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'success', $data );
		$this->assertArrayHasKey( 'data', $data );
		$this->assertArrayHasKey( 'message', $data );

		$this->assert_generation_response_structure( $data['data'] );
	}

	/**
	 * Verify attachment meta follows the selected locale.
	 *
	 * @test
	 */
	public function it_should_localize_attachment_meta(): void {
		if ( ! class_exists( \Transliterator::class ) ) {
			$this->markTestSkipped( 'Needs the intl extension for non-Latin locales.' );
		}

		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity' => 1,
				'locale'   => 'ja_JP',
				'meta'     => [
					[
						'type'     => 'person',
						'name'     => 'fp_locale_person',
						'template' => '{% first_name %}|{% last_name %}',
						'gender'   => 'female',
						'weight'   => 100,
					],
				],
			]
		);

		$this->assert_success_response( $response );

		$id = $response->get_data()['data']['ids'][0];
		$this->assertMatchesRegularExpression( '/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u', get_post_meta( $id, 'fp_locale_person', true ) );
	}

	/**
	 * Verify that an attachment can be generated from an Openverse search.
	 *
	 * @test
	 */
	public function it_should_generate_an_openverse_attachment(): void {
		$this->set_admin_user();

		add_filter( 'pre_http_request', [ $this, 'mock_openverse_search' ], 5, 3 );

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity'        => 1,
				'provider'        => 'openverse',
				'openverse_query' => 'mountain landscape',
			]
		);

		remove_filter( 'pre_http_request', [ $this, 'mock_openverse_search' ], 5 );

		$this->assert_success_response( $response );

		$data = $response->get_data();
		$id   = $data['data']['ids'][0];

		$this->assertStringContainsString( 'Mountain by Jane Doe is licensed CC BY 4.0', get_post_field( 'post_excerpt', $id ) );
		$this->assertSame( 'https://example.com/photos/mountain-123/', get_post_meta( $id, '_fakerpress_source_url', true ) );
		$this->assertStringContainsString( 'Mountain by Jane Doe is licensed CC BY 4.0', (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * Verify that an over-long Openverse query is rejected before any request.
	 *
	 * @test
	 */
	public function it_should_reject_an_openverse_query_longer_than_100_characters(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity'        => 1,
				'provider'        => 'openverse',
				'openverse_query' => str_repeat( 'a', 101 ),
			]
		);

		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * Mock an Openverse search response; downloads keep using the JPEG mock.
	 *
	 * @param false|array $preempt Whether to preempt the request.
	 * @param array       $args    HTTP request arguments.
	 * @param string      $url     The request URL.
	 *
	 * @return false|array Preempted response for the API, otherwise the incoming value.
	 */
	public function mock_openverse_search( $preempt, $args, $url ) {
		if ( ! str_starts_with( $url, 'https://api.openverse.org/v1/images/' ) ) {
			return $preempt;
		}

		return [
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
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
							'attribution'        => 'Mountain by Jane Doe is licensed CC BY 4.0',
						],
					],
				]
			),
		];
	}

	/**
	 * Verify that generated IDs correspond to real WordPress attachments.
	 *
	 * @test
	 */
	public function it_should_generate_actual_wordpress_attachments(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1 ] );
		$data     = $response->get_data();

		foreach ( $data['data']['ids'] as $attachment_id ) {
			$post = get_post( $attachment_id );
			$this->assertNotNull( $post, "Attachment ID {$attachment_id} should exist in the database." );
			$this->assertSame( 'attachment', $post->post_type );
		}
	}
}
