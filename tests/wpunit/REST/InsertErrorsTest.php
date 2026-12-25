<?php
/**
 * Tests for the per-item insert errors, provider exceptions and deferred counting of the generate endpoints.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Tests\Traits\REST_Test_Case;
use WP_Error;

/**
 * Class InsertErrorsTest
 *
 * @since 0.11.0
 */
class InsertErrorsTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->set_admin_user();
	}

	/**
	 * Every other post insert fails: the response keeps the saved posts and lists each failure.
	 *
	 * @test
	 */
	public function it_should_report_each_failed_post_next_to_the_generated_ones(): void {
		$calls = 0;
		add_filter(
			'wp_insert_post_empty_content',
			static function () use ( &$calls ) {
				return $calls++ % 2 === 0;
			}
		);

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 4 ] );

		$this->assert_success_response( $response );
		$body = $response->get_data();
		$data = $body['data'];

		$this->assertSame( 2, $data['generated'] );
		$this->assertCount( 2, $data['ids'] );
		$this->assertCount( 2, $data['items'] );
		$this->assertSame( 2, $data['failed'] );
		$this->assertCount( 2, $data['errors'] );
		$this->assertSame( 'empty_content', $data['errors'][0]['code'] );
		$this->assertNotEmpty( $data['errors'][0]['message'] );
		$this->assertStringContainsString( '2 failed', $body['message'] );
		$this->assertStringContainsString( $data['errors'][0]['message'], $body['message'] );
	}

	/**
	 * A batch with no failures reports zero failed items, even after a batch that had some.
	 *
	 * @test
	 */
	public function it_should_not_carry_errors_over_to_the_next_batch(): void {
		$fail = static function () {
			return true;
		};
		add_filter( 'wp_insert_post_empty_content', $fail );
		$failed = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 2 ] )->get_data()['data'];
		remove_filter( 'wp_insert_post_empty_content', $fail );

		$this->assertSame( 0, $failed['generated'] );
		$this->assertSame( 2, $failed['failed'] );

		$data = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 2 ] )->get_data()['data'];

		$this->assertSame( 2, $data['generated'] );
		$this->assertSame( 0, $data['failed'] );
		$this->assertSame( [], $data['errors'] );
	}

	/**
	 * A failed user insert is reported with the WP_Error from `wp_insert_user()`.
	 *
	 * @test
	 */
	public function it_should_report_failed_users(): void {
		add_filter( 'pre_user_login', '__return_empty_string' );

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/users/generate', [ 'quantity' => 2 ] );

		$this->assert_success_response( $response );
		$data = $response->get_data()['data'];

		$this->assertSame( 0, $data['generated'] );
		$this->assertSame( 2, $data['failed'] );
		$this->assertSame( [ 'empty_user_login', 'empty_user_login' ], wp_list_pluck( $data['errors'], 'code' ) );
	}

	/**
	 * A failed term insert is reported instead of the generic "no results" error.
	 *
	 * @test
	 */
	public function it_should_report_failed_terms(): void {
		add_filter(
			'pre_insert_term',
			static function () {
				return new WP_Error( 'fakerpress_test_term', 'Forced term failure.' );
			}
		);

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/terms/generate', [ 'quantity' => 2 ] );

		$this->assert_success_response( $response );
		$data = $response->get_data()['data'];

		$this->assertSame( 0, $data['generated'] );
		$this->assertSame( 2, $data['failed'] );
		$this->assertSame( 'fakerpress_test_term', $data['errors'][0]['code'] );
		$this->assertSame( 'Forced term failure.', $data['errors'][0]['message'] );
	}

	/**
	 * A comment the database refuses becomes a WP_Error, since `wp_insert_comment()` only returns false.
	 *
	 * @test
	 */
	public function it_should_report_failed_comments(): void {
		global $wpdb;

		$post_id = static::factory()->post->create();
		add_filter(
			'query',
			static function ( $query ) use ( $wpdb ) {
				return str_starts_with( $query, "INSERT INTO `{$wpdb->comments}`" ) ? '' : $query;
			}
		);

		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/comments/generate',
			[
				'quantity' => 1,
				'post_ids' => [ $post_id ],
			]
		);

		$this->assert_success_response( $response );
		$data = $response->get_data()['data'];

		$this->assertSame( 0, $data['generated'] );
		$this->assertSame( 1, $data['failed'] );
		$this->assertSame( 'fakerpress_comment_insert_failed', $data['errors'][0]['code'] );
		$this->assertNotEmpty( $data['errors'][0]['message'] );
	}

	/**
	 * A failed comment does not report the error left over from an earlier query.
	 *
	 * @test
	 */
	public function it_should_not_report_a_stale_database_error_for_a_failed_comment(): void {
		global $wpdb;

		add_filter(
			'query',
			static function ( $query ) use ( $wpdb ) {
				return str_starts_with( $query, "INSERT INTO `{$wpdb->comments}`" ) ? '' : $query;
			}
		);

		$module  = \FakerPress\make( \FakerPress\Module\Comment::class );
		$post_id = static::factory()->post->create();

		$wpdb->last_error = 'Stale error from an earlier query.';
		$result           = $module->filter_save_response(
			false,
			[
				'comment_post_ID' => $post_id,
				'comment_content' => 'Hello',
			],
			$module
		);
		$wpdb->last_error = '';

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_comment_insert_failed', $result->get_error_code() );
		$this->assertNotSame( 'Stale error from an earlier query.', $result->get_error_message() );
	}

	/**
	 * A download that fails is reported instead of skipped silently.
	 *
	 * @test
	 */
	public function it_should_report_failed_attachment_downloads(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'http_request_failed', 'Forced download failure.' );
			}
		);

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/attachments/generate', [ 'quantity' => 2 ] );

		$this->assert_success_response( $response );
		$data = $response->get_data()['data'];

		$this->assertSame( 0, $data['generated'] );
		$this->assertSame( 2, $data['failed'] );
		$this->assertSame( 'http_request_failed', $data['errors'][0]['code'] );
	}

	/**
	 * Saving an attachment whose download fails returns the download error.
	 *
	 * @test
	 */
	public function it_should_return_the_download_error_when_saving_an_attachment(): void {
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'http_request_failed', 'Forced download failure.' );
			}
		);

		$module = \FakerPress\make( \FakerPress\Module\Attachment::class );
		$result = $module->filter_save_response( false, [ 'attachment_url' => 'https://example.test/image.jpg' ], $module );

		$this->assertWPError( $result );
		$this->assertSame( 'http_request_failed', $result->get_error_code() );
	}

	/**
	 * An attachment without an image URL is reported instead of skipped silently.
	 *
	 * @test
	 */
	public function it_should_report_an_attachment_without_an_image_url(): void {
		$module = new class() extends \FakerPress\Module\Attachment {
			/**
			 * Returns attachment data without an image URL.
			 *
			 * @param array $request Request parameters.
			 *
			 * @return array
			 */
			protected function generate_attachment_data( $request ) {
				return [ 'attachment_url' => '' ];
			}
		};

		$this->assertSame( [], $module->parse_request( 2, [] ) );
		$this->assertSame( [ 'fakerpress_attachment_no_url', 'fakerpress_attachment_no_url' ], array_map( static fn( $error ) => $error->get_error_code(), $module->get_errors() ) );
	}

	/**
	 * An exception thrown while generating becomes an error response instead of a fatal, and counting is restored.
	 *
	 * @test
	 */
	public function it_should_turn_a_generation_exception_into_an_error_response(): void {
		add_action(
			'fakerpress.module.before_save',
			static function () {
				throw new \RuntimeException( 'Provider exploded.' );
			}
		);

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 1 ] );

		$this->assert_error_response( $response, 'fakerpress_generation_failed', 500 );
		$this->assertStringContainsString( 'Provider exploded.', $response->get_data()['message'] );
		$this->assertFalse( wp_defer_term_counting() );
		$this->assertFalse( wp_defer_comment_counting() );
	}

	/**
	 * A module without parse_request() gets an error response instead of a fatal.
	 *
	 * @test
	 */
	public function it_should_refuse_a_module_that_cannot_generate(): void {
		$module = new class() extends \FakerPress\Module\Abstract_Module {
			/**
			 * @inheritDoc
			 */
			public static function get_slug(): string {
				return 'no-generate';
			}

			/**
			 * @inheritDoc
			 */
			public function hook(): void {}

			/**
			 * @inheritDoc
			 */
			public static function delete( $item ) {
				return false;
			}

			/**
			 * @inheritDoc
			 */
			public static function fetch( array $args = [] ): array {
				return [];
			}

			/**
			 * @inheritDoc
			 */
			protected function filter_save_response( $response, array $data, \FakerPress\Module\Abstract_Module $module ) {
				return false;
			}
		};
		$runner = new class() {
			use \FakerPress\REST\Traits\Handles_Batching;

			/**
			 * Runs one batch for the given module.
			 *
			 * @param \FakerPress\Module\Abstract_Module $module The module.
			 *
			 * @return array|WP_Error
			 */
			public function run( \FakerPress\Module\Abstract_Module $module ): array|WP_Error {
				return $this->run_batched_generation( $module, 1, [] );
			}
		};

		$result = $runner->run( $module );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_module_cannot_generate', $result->get_error_code() );
	}

	/**
	 * Pixabay failures keep their public error code and HTTP status.
	 *
	 * @test
	 */
	public function it_should_map_a_pixabay_exception_to_an_error_response(): void {
		$module = new class() extends \FakerPress\Module\Attachment {
			/**
			 * Simulates an API-key failure.
			 *
			 * @param int   $qty Number of items.
			 * @param array $request Request parameters.
			 *
			 * @return array Never returns.
			 * @throws \FakerPress\Exceptions\Pixabay_Exception Always.
			 */
			public function parse_request( $qty, $request = [] ) {
				throw \FakerPress\Exceptions\Pixabay_Exception::missing_api_key();
			}
		};
		$runner = new class() {
			use \FakerPress\REST\Traits\Handles_Batching;

			/**
			 * Runs one batch for the given module.
			 *
			 * @param \FakerPress\Module\Abstract_Module $module The module.
			 *
			 * @return array|WP_Error
			 */
			public function run( \FakerPress\Module\Abstract_Module $module ): array|WP_Error {
				return $this->run_batched_generation( $module, 1, [] );
			}
		};

		$result = $runner->run( $module );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_pixabay_key_missing', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * The module keeps throwing when it is called directly, outside the REST layer.
	 *
	 * @test
	 */
	public function it_should_let_the_module_throw_outside_the_rest_layer(): void {
		add_action(
			'fakerpress.module.before_save',
			static function () {
				throw new \RuntimeException( 'Provider exploded.' );
			}
		);

		$this->expectException( \RuntimeException::class );

		\FakerPress\make( \FakerPress\Module\Post::class )->parse_request( 1, [] );
	}

	/**
	 * Term and comment counts are deferred while the batch runs, then updated once it ends.
	 *
	 * @test
	 */
	public function it_should_defer_counting_during_the_batch_and_flush_it_after(): void {
		$post_id  = static::factory()->post->create();
		$deferred = [];
		add_action(
			'fakerpress.module.before_save',
			static function () use ( &$deferred ) {
				$deferred[] = [ wp_defer_term_counting(), wp_defer_comment_counting() ];
			}
		);

		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/comments/generate',
			[
				'quantity'       => 3,
				'post_ids'       => [ $post_id ],
				'comment_status' => 'approve',
			]
		);

		$this->assert_success_response( $response );
		$this->assertSame( array_fill( 0, 3, [ true, true ] ), $deferred );
		$this->assertFalse( wp_defer_term_counting() );
		$this->assertFalse( wp_defer_comment_counting() );

		// Whichever posts the comments landed on, their stored count already matches a fresh recount.
		$ids      = $response->get_data()['data']['ids'];
		$post_ids = array_unique(
			array_map(
				static function ( $id ) {
					return (int) get_comment( $id )->comment_post_ID;
				},
				$ids
			)
		);
		$this->assertCount( 3, $ids );
		foreach ( $post_ids as $commented_post_id ) {
			$this->assertGreaterThan( 0, $commented_post_id );
			$stored = get_post( $commented_post_id )->comment_count;
			wp_update_comment_count_now( $commented_post_id );
			$this->assertSame( get_post( $commented_post_id )->comment_count, $stored );
		}
	}

	/**
	 * Counting that was already deferred by someone else stays deferred after the batch.
	 *
	 * @test
	 */
	public function it_should_leave_counting_deferred_when_it_already_was(): void {
		wp_defer_term_counting( true );
		wp_defer_comment_counting( true );

		$this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 1 ] );

		$this->assertTrue( wp_defer_term_counting() );
		$this->assertTrue( wp_defer_comment_counting() );

		wp_defer_term_counting( false );
		wp_defer_comment_counting( false );
	}

	/**
	 * A failed comment reports a general message, not what the database said.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_not_report_the_database_message_for_a_failed_comment(): void {
		global $wpdb;

		add_filter(
			'query',
			static function ( $query ) use ( $wpdb ) {
				return str_starts_with( $query, "INSERT INTO `{$wpdb->comments}`" ) ? "INSERT INTO `{$wpdb->prefix}fakerpress_no_such_table` ( `a` ) VALUES ( 1 )" : $query;
			}
		);

		$module     = \FakerPress\make( \FakerPress\Module\Comment::class );
		$post_id    = static::factory()->post->create();
		$suppressed = $wpdb->suppress_errors( true );
		$result     = $module->filter_save_response(
			false,
			[
				'comment_post_ID' => $post_id,
				'comment_content' => 'Hello',
			],
			$module
		);
		$last_error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		$wpdb->last_error = '';

		$this->assertStringContainsString( 'fakerpress_no_such_table', $last_error, 'The insert should have failed in the database.' );
		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress_comment_insert_failed', $result->get_error_code() );
		$this->assertSame( 'The comment could not be saved to the database.', $result->get_error_message() );
	}
}
