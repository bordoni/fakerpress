<?php
/**
 * Tests for linked Lorem Picsum photo credits.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Attachment;
use WP_Error;

/**
 * Class AttachmentCreditTest
 *
 * Covers credit links in descriptions for every attachment save path.
 *
 * @since 0.11.0
 */
class AttachmentCreditTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Photographer name returned by the mocked Picsum API.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	private string $author = 'Alejandro Escamilla';

	/**
	 * Original photo URL returned by the mocked Picsum API.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	private string $source_url = 'https://unsplash.com/photos/LNRyGwIJr5c';

	/**
	 * Whether the mocked Picsum metadata request should fail.
	 *
	 * @since 0.11.0
	 *
	 * @var bool
	 */
	private bool $fail_info = false;

	/**
	 * Whether a ranged image request was made.
	 *
	 * @since 0.11.0
	 *
	 * @var bool
	 */
	private bool $saw_range_request = false;

	/**
	 * Minimal valid JPEG binary.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	private string $fake_jpeg;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.0
	 */
	public function set_up(): void {
		parent::set_up();

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->fake_jpeg = base64_decode(
			'/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRof'
			. 'Hh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwh'
			. 'MjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAAR'
			. 'CAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAA'
			. 'AAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMR'
			. 'AD8AKwA//9k='
		);

		add_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10, 3 );
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.11.0
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', [ $this, 'mock_http_request' ], 10 );

		parent::tear_down();
	}

	/**
	 * Mocks Picsum metadata, ranged image requests, and image downloads.
	 *
	 * @since 0.11.0
	 *
	 * @param false|array $preempt Whether to preempt the request.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Request URL.
	 *
	 * @return array|WP_Error Mocked response.
	 */
	public function mock_http_request( $preempt, $args, $url ) {
		if ( false !== strpos( $url, '/info' ) ) {
			if ( $this->fail_info ) {
				return new WP_Error( 'http_request_failed', 'Metadata unavailable.' );
			}

			return [
				'response' => [ 'code' => 200 ],
				'body'     => wp_json_encode(
					[
						'author' => $this->author,
						'url'    => $this->source_url,
					]
				),
			];
		}

		if ( ! empty( $args['headers']['Range'] ) ) {
			$this->saw_range_request = true;

			return [
				'response' => [ 'code' => 206 ],
				'headers'  => [ 'picsum-id' => '311' ],
				'body'     => '',
			];
		}

		if ( ! empty( $args['filename'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $args['filename'], $this->fake_jpeg );
		}

		return [
			'response' => [ 'code' => 200 ],
			'headers'  => [ 'content-type' => 'image/jpeg' ],
			'body'     => $this->fake_jpeg,
			'filename' => $args['filename'] ?? '',
		];
	}

	/**
	 * Invokes a protected method.
	 *
	 * @since 0.11.0
	 *
	 * @param string $method Method name.
	 * @param array  $args   Method arguments.
	 *
	 * @return mixed
	 */
	private function invoke( string $method, array $args ): mixed {
		$module     = new Attachment();
		$reflection = new \ReflectionMethod( $module, $method );
		$reflection->setAccessible( true );

		return $reflection->invokeArgs( $module, $args );
	}

	/**
	 * Builds a request for attachment data generation.
	 *
	 * @since 0.11.0
	 *
	 * @param array $overrides Request values to override.
	 *
	 * @return array
	 */
	private function request( array $overrides = [] ): array {
		$user_id = static::factory()->user->create( [ 'role' => 'administrator' ] );

		return array_merge(
			[
				'provider'             => 'lorempicsum',
				'width'                => [ 200, 200 ],
				'height'               => 300,
				'aspect_ratio'         => 1.5,
				'author_ids'           => [ $user_id ],
				'date_range'           => [
					'min' => '-1 year',
					'max' => 'now',
				],
				'generate_description' => false,
				'generate_caption'     => false,
				'generate_alt_text'    => false,
			],
			$overrides
		);
	}

	/**
	 * The description gets a linked photographer credit.
	 *
	 * @test
	 */
	public function it_should_add_a_linked_credit_to_the_description(): void {
		$data = $this->invoke( 'generate_attachment_data', [ $this->request() ] );

		$this->assertSame( $this->source_url, $data['image_source_url'] );
		$this->assertStringContainsString(
			'Photo by <a href="' . $this->source_url . '">' . $this->author . '</a> on Unsplash',
			$data['post_content']
		);
		$this->assertStringNotContainsString( '<a href=', $data['post_excerpt'] );
	}

	/**
	 * A generated description is kept before the credit.
	 *
	 * @test
	 */
	public function it_should_keep_the_generated_description(): void {
		$description = 'A generated description.';
		$credit      = 'Photo by photographer on Unsplash.';

		$result = $this->invoke( 'append_credit_to_description', [ $description, $credit ] );

		$this->assertSame( $description . "\n\n" . $credit, $result );
		$this->assertSame( $result, $this->invoke( 'append_credit_to_description', [ $result, $credit ] ) );
	}

	/**
	 * Unsafe API URLs are not turned into links.
	 *
	 * @test
	 */
	public function it_should_not_link_an_unsafe_source_url(): void {
		$this->source_url = 'javascript:alert(1)';

		$data = $this->invoke( 'generate_attachment_data', [ $this->request() ] );

		$this->assertSame( '', $data['image_source_url'] );
		$this->assertStringContainsString( 'Photo by ' . $this->author . ' on Unsplash', $data['post_content'] );
		$this->assertStringNotContainsString( '<a href=', $data['post_content'] );
	}

	/**
	 * Failed metadata requests still return a working attachment.
	 *
	 * @test
	 */
	public function it_should_fall_back_when_the_metadata_request_fails(): void {
		$this->fail_info = true;

		$data = $this->invoke( 'generate_attachment_data', [ $this->request() ] );

		$this->assertSame( '', $data['image_author'] );
		$this->assertStringContainsString( 'Photo from Unsplash via Lorem Picsum', $data['post_content'] );
	}

	/**
	 * Placehold.co images keep their existing behavior.
	 *
	 * @test
	 */
	public function it_should_not_credit_placeholder_images(): void {
		$data = $this->invoke( 'generate_attachment_data', [ $this->request( [ 'provider' => 'placeholder' ] ) ] );

		$this->assertSame( '', $data['image_author'] );
		$this->assertSame( '', $data['image_source_url'] );
		$this->assertArrayNotHasKey( 'post_content', $data );
	}

	/**
	 * Random Picsum URLs get their image ID from the response header.
	 *
	 * @test
	 */
	public function it_should_resolve_a_random_picsum_url(): void {
		$data = $this->invoke( 'get_picsum_image_data', [ 'https://picsum.photos/200/300/?random=174' ] );

		$this->assertTrue( $this->saw_range_request );
		$this->assertSame( $this->author, $data['author'] );
		$this->assertSame( $this->source_url, $data['source_url'] );
	}

	/**
	 * A random URL is made specific before download so the credit matches the image.
	 *
	 * @test
	 */
	public function it_should_make_a_random_picsum_url_specific(): void {
		$url = $this->invoke( 'resolve_picsum_image_url', [ 'https://picsum.photos/200/300/?random=174' ] );

		$this->assertSame( 'https://picsum.photos/id/311/200/300', $url );
	}

	/**
	 * Image ID zero is a valid Picsum ID.
	 *
	 * @test
	 */
	public function it_should_accept_picsum_image_id_zero(): void {
		$data = $this->invoke( 'get_picsum_image_data', [ 'https://picsum.photos/id/0/200/300' ] );

		$this->assertFalse( $this->saw_range_request );
		$this->assertSame( $this->author, $data['author'] );
		$this->assertSame( $this->source_url, $data['source_url'] );
	}

	/**
	 * Direct attachment saves get the linked credit too.
	 *
	 * @test
	 */
	public function it_should_add_the_credit_when_saving_an_attachment_directly(): void {
		$module = new Attachment();
		$result = $module->filter_save_response(
			false,
			[ 'attachment_url' => 'https://picsum.photos/200/300/?random=174' ],
			$module
		);

		$this->assertIsInt( $result );
		$this->assertStringContainsString(
			'Photo by <a href="' . $this->source_url . '">' . $this->author . '</a> on Unsplash',
			get_post_field( 'post_content', $result, 'raw' )
		);
		$this->assertSame(
			'https://picsum.photos/id/311/200/300',
			get_post_meta( $result, '_fakerpress_original_url', true )
		);
	}

	/**
	 * Placehold.co attachments saved directly are not credited to Unsplash.
	 *
	 * @test
	 */
	public function it_should_not_credit_placeholder_images_saved_directly(): void {
		$module = new Attachment();
		$result = $module->filter_save_response(
			false,
			[ 'attachment_url' => 'https://placehold.co/200x300.png' ],
			$module
		);

		$this->assertIsInt( $result );
		$this->assertSame( '', get_post_field( 'post_content', $result, 'raw' ) );
	}
}