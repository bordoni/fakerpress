<?php
/**
 * Tests for the WordPress AI Client content adapter.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Utils
 */

namespace FakerPress\Tests\Utils;

use FakerPress\Exceptions\Ai_Exception;
use FakerPress\Utils\AI_Content;
use WP_Error;

/**
 * Class AI_ContentTest
 *
 * @since 0.11.0
 */
class AI_ContentTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * A structured reply becomes a title and a body, and the adapter asks core for that schema.
	 *
	 * @test
	 */
	public function it_should_return_a_title_and_body(): void {
		$builder = new Fake_Prompt_Builder(
			wp_json_encode(
				[
					'title'   => 'Fresh Basil',
					'content' => "First paragraph.\n\nSecond paragraph.",
				]
			)
		);

		$prompts    = [];
		$ai_content = new AI_Content(
			function ( string $prompt ) use ( $builder, &$prompts ) {
				$prompts[] = $prompt;

				return $builder;
			}
		);

		$post = $ai_content->generate_post( 'balcony garden', 3, true );

		$this->assertSame( 'Fresh Basil', $post['title'] );
		$this->assertSame( "First paragraph.\n\nSecond paragraph.", $post['content'] );
		$this->assertCount( 1, $prompts );
		$this->assertStringContainsString( 'balcony garden', $prompts[0] );
		$this->assertStringContainsString( 'HTML', $prompts[0] );
		$this->assertNotEmpty( $builder->system_instruction );
		$this->assertSame( [ 'title', 'content' ], $builder->schema['required'] );
	}

	/**
	 * A core error becomes a typed request failure.
	 *
	 * @test
	 */
	public function it_should_report_a_failed_request(): void {
		$ai_content = new AI_Content(
			static function () {
				return new Fake_Prompt_Builder( new WP_Error( 'provider_down', 'The provider is down.' ) );
			}
		);

		try {
			$ai_content->generate_post( 'anything' );
			$this->fail( 'A failed request should throw.' );
		} catch ( Ai_Exception $exception ) {
			$this->assertSame( Ai_Exception::REQUEST_FAILED, $exception->getCode() );
			$this->assertStringContainsString( 'The provider is down.', $exception->getMessage() );
		}
	}

	/**
	 * A schema-valid reply without a body is unusable.
	 *
	 * @test
	 */
	public function it_should_reject_a_reply_without_a_body(): void {
		$ai_content = new AI_Content(
			static function () {
				return new Fake_Prompt_Builder( wp_json_encode( [ 'title' => 'Only a title' ] ) );
			}
		);

		$this->expectException( Ai_Exception::class );
		$this->expectExceptionCode( Ai_Exception::INVALID_RESPONSE );

		$ai_content->generate_post( 'anything' );
	}

	/**
	 * Without a builder factory or the core AI Client, the adapter reports that no provider is available.
	 *
	 * @test
	 */
	public function it_should_report_an_unavailable_provider(): void {
		// On a core with the AI Client the default factory never runs here, so force the unavailable path.
		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			$this->markTestSkipped( 'The core AI Client is present on this WordPress, so the unavailable path cannot be forced without a provider.' );
		}

		$this->expectException( Ai_Exception::class );
		$this->expectExceptionCode( Ai_Exception::UNAVAILABLE );

		( new AI_Content() )->generate_post( 'anything' );
	}

	/**
	 * The per-run request cap is filterable and never below one.
	 *
	 * @test
	 */
	public function it_should_expose_a_filterable_request_cap(): void {
		$ai_content = new AI_Content();

		$this->assertSame( 20, $ai_content->get_max_requests_per_run() );

		add_filter(
			'fakerpress/ai/max_requests_per_run',
			static function () {
				return 0;
			}
		);

		$this->assertSame( 1, $ai_content->get_max_requests_per_run() );
	}

	/**
	 * A given timeout reaches the transport options, and the run cap stops further asks.
	 *
	 * @test
	 */
	public function it_should_apply_a_timeout_and_count_requests(): void {
		$builder = new Fake_Prompt_Builder(
			wp_json_encode( [ 'title' => 'T', 'content' => 'C.' ] )
		);

		$made_options = [];
		$ai_content   = new AI_Content(
			static function () use ( $builder ) {
				return $builder;
			},
			static function ( int $timeout ) use ( &$made_options ) {
				$made_options[] = $timeout;

				return new class {
					public $timeout;

					public function setTimeout( float $timeout ): void {
						$this->timeout = $timeout;
					}
				};
			}
		);

		$ai_content->generate_post( 'one', 1, false, 4 );

		$this->assertSame( [ 4 ], $made_options );
		$this->assertSame( 4.0, $builder->request_options->timeout );
		$this->assertSame( 19, $ai_content->get_requests_remaining() );

		add_filter(
			'fakerpress/ai/max_requests_per_run',
			static function () {
				return 2;
			}
		);

		$ai_content->generate_post( 'two', 1, false );

		try {
			$ai_content->generate_post( 'three', 1, false );
			$this->fail( 'The third request is past the cap and should throw.' );
		} catch ( Ai_Exception $exception ) {
			$this->assertSame( Ai_Exception::REQUEST_FAILED, $exception->getCode() );
		}
	}
}
