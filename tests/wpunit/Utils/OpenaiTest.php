<?php
/**
 * Tests for the OpenAI Responses API client.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Utils
 */

namespace FakerPress\Tests\Utils;

use FakerPress\Exceptions\Openai_Exception;
use FakerPress\Utils\Openai;

/**
 * Class OpenaiTest
 *
 * @since 0.11.0
 */
class OpenaiTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Requests the client sent during a test.
	 *
	 * @var array[]
	 */
	private array $requests = [];

	/**
	 * @inheritDoc
	 */
	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		$this->requests = [];

		parent::tear_down();
	}

	/**
	 * Serve one canned reply for every request.
	 *
	 * @param array $body   Decoded response body.
	 * @param int   $status HTTP status.
	 *
	 * @return void
	 */
	private function mock_http( array $body, int $status = 200 ): void {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $body, $status ) {
				$this->requests[] = [
					'url'  => $url,
					'args' => $args,
				];

				return [
					'response' => [ 'code' => $status ],
					'body'     => wp_json_encode( $body ),
					'headers'  => [],
				];
			},
			10,
			3
		);
	}

	/**
	 * Build a response with the text inside the output items, the way the API returns it.
	 *
	 * @param string $text Assistant text.
	 *
	 * @return array
	 */
	private function response_with_text( string $text ): array {
		return [
			'output' => [
				[
					'type'    => 'reasoning',
					'summary' => [],
				],
				[
					'type'    => 'message',
					'role'    => 'assistant',
					'content' => [
						[
							'type' => 'output_text',
							'text' => $text,
						],
					],
				],
			],
		];
	}

	/**
	 * A structured reply becomes a title and a body, and the request asks for JSON.
	 *
	 * @test
	 */
	public function it_should_return_a_title_and_body(): void {
		$this->mock_http(
			$this->response_with_text(
				wp_json_encode(
					[
						'title'   => 'Fresh Basil',
						'content' => "First paragraph.\n\nSecond paragraph.",
					]
				)
			)
		);

		$client = new Openai( 'sk-test' );
		$post   = $client->generate_post( 'balcony garden', 'gpt-4o-mini', 3, true );

		$this->assertSame( 'Fresh Basil', $post['title'] );
		$this->assertSame( "First paragraph.\n\nSecond paragraph.", $post['content'] );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'https://api.openai.com/v1/responses', $this->requests[0]['url'] );
		$this->assertSame( 'Bearer sk-test', $this->requests[0]['args']['headers']['Authorization'] );

		$body = json_decode( $this->requests[0]['args']['body'], true );

		$this->assertSame( 'gpt-4o-mini', $body['model'] );
		$this->assertSame( 'json_schema', $body['text']['format']['type'] );
		$this->assertSame( [ 'title', 'content' ], $body['text']['format']['schema']['required'] );
		$this->assertStringContainsString( 'balcony garden', $body['input'] );
	}

	/**
	 * The SDK shortcut field is used when the response has no output items.
	 *
	 * @test
	 */
	public function it_should_read_the_shortcut_output_text(): void {
		$this->mock_http(
			[
				'output_text' => wp_json_encode(
					[
						'title'   => 'Shortcut Title',
						'content' => 'Shortcut body.',
					]
				),
			]
		);

		$post = ( new Openai( 'sk-test' ) )->generate_post( 'anything' );

		$this->assertSame( 'Shortcut Title', $post['title'] );
		$this->assertSame( 'Shortcut body.', $post['content'] );
	}

	/**
	 * The client refuses to run without a key, before it touches the network.
	 *
	 * @test
	 */
	public function it_should_throw_without_a_key(): void {
		add_filter(
			'pre_http_request',
			static function () {
				throw new \RuntimeException( 'The client should not send a request without a key.' );
			}
		);

		$this->expectException( Openai_Exception::class );
		$this->expectExceptionCode( Openai_Exception::NO_KEY );

		( new Openai( '' ) )->generate_post( 'anything' );
	}

	/**
	 * A rejected key is reported as an authentication problem.
	 *
	 * @test
	 */
	public function it_should_report_a_rejected_key(): void {
		$this->mock_http( [ 'error' => [ 'message' => 'Invalid key' ] ], 401 );

		try {
			( new Openai( 'sk-wrong' ) )->generate_post( 'anything' );
			$this->fail( 'A rejected key should throw.' );
		} catch ( Openai_Exception $exception ) {
			$this->assertSame( Openai_Exception::AUTH, $exception->getCode() );
		}
	}

	/**
	 * A schema-valid reply without a body is unusable.
	 *
	 * @test
	 */
	public function it_should_reject_a_reply_without_a_body(): void {
		$this->mock_http(
			$this->response_with_text( wp_json_encode( [ 'title' => 'Only a title' ] ) )
		);

		$this->expectException( Openai_Exception::class );
		$this->expectExceptionCode( Openai_Exception::INVALID_RESPONSE );

		( new Openai( 'sk-test' ) )->generate_post( 'anything' );
	}

	/**
	 * Model names are filtered, and an invalid one falls back to the default.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_the_default_model(): void {
		$this->mock_http(
			$this->response_with_text(
				wp_json_encode(
					[
						'title'   => 'Title',
						'content' => 'Body.',
					]
				)
			)
		);

		( new Openai( 'sk-test' ) )->generate_post( 'anything', 'not a model!' );

		$body = json_decode( $this->requests[0]['args']['body'], true );

		$this->assertSame( Openai::DEFAULT_MODEL, $body['model'] );
	}

	/**
	 * The per-run request cap is filterable and never below one.
	 *
	 * @test
	 */
	public function it_should_expose_a_filterable_request_cap(): void {
		$client = new Openai( 'sk-test' );

		$this->assertSame( 20, $client->get_max_requests_per_run() );

		add_filter(
			'fakerpress/openai/max_requests_per_run',
			static function () {
				return 0;
			}
		);

		$this->assertSame( 1, $client->get_max_requests_per_run() );
	}

	/**
	 * The caller can shorten the timeout, but never extend it past the filterable maximum.
	 *
	 * @test
	 */
	public function it_should_keep_the_request_within_the_given_timeout(): void {
		$this->mock_http(
			$this->response_with_text(
				wp_json_encode(
					[
						'title'   => 'Title',
						'content' => 'Body.',
					]
				)
			)
		);

		$client = new Openai( 'sk-test' );
		$client->generate_post( 'anything', 'gpt-4o-mini', 3, false, 5 );

		$this->assertSame( 5, (int) $this->requests[0]['args']['timeout'] );

		$client->generate_post( 'anything', 'gpt-4o-mini', 3, false, 500 );

		$this->assertSame( 30, (int) $this->requests[1]['args']['timeout'] );
	}
}
