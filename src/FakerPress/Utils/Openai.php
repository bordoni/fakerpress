<?php
/**
 * OpenAI Responses API client used as an optional content source.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Utils;

use FakerPress\Exceptions\Openai_Exception;
use FakerPress\Plugin;

/**
 * Requests a title and a body for a post from the OpenAI Responses API.
 *
 * One request produces one post. The reply is structured JSON, so the title and the body come from
 * the same call, and every failure is a typed exception the caller can act on.
 *
 * @since 0.11.0
 */
class Openai {
	/**
	 * Endpoint of the Responses API.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	private const ENDPOINT = 'https://api.openai.com/v1/responses';

	/**
	 * Model used when the request does not name one.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	public const DEFAULT_MODEL = 'gpt-4o-mini';

	/**
	 * Upper bound of the model name, shared with the REST argument.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	public const MAX_MODEL_LENGTH = 64;

	/**
	 * API key, empty when the site has none.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Builds the client for one API key.
	 *
	 * @since 0.11.0
	 *
	 * @param string $api_key OpenAI API key, as saved on the Settings page.
	 */
	public function __construct( string $api_key ) {
		$this->api_key = trim( $api_key );
	}

	/**
	 * Whether the site has an API key to work with.
	 *
	 * @since 0.11.0
	 *
	 * @return bool
	 */
	public function has_api_key(): bool {
		return '' !== $this->api_key;
	}

	/**
	 * Asks OpenAI for the title and body of one post.
	 *
	 * @since 0.11.0
	 *
	 * @param string   $prompt     Topic or instructions typed on the form; empty lets the model pick one.
	 * @param string   $model      Model name, falling back to the default when it is not a valid name.
	 * @param int      $paragraphs Approximate length in paragraphs.
	 * @param bool     $use_html   Whether the body may contain HTML.
	 * @param int|null $timeout    Seconds to wait, capped by the filterable maximum; null uses the maximum.
	 *
	 * @throws Openai_Exception When the key is missing, the request fails or the reply is unusable.
	 *
	 * @return array{title: string, content: string} Title and body, unsanitized.
	 */
	public function generate_post( string $prompt, string $model = self::DEFAULT_MODEL, int $paragraphs = 5, bool $use_html = false, ?int $timeout = null ): array {
		if ( ! $this->has_api_key() ) {
			throw new Openai_Exception( 'No OpenAI API key is saved.', Openai_Exception::NO_KEY );
		}

		$body = wp_json_encode( $this->build_body( $prompt, $this->normalize_model( $model ), $paragraphs, $use_html ) );

		if ( false === $body ) {
			throw new Openai_Exception( 'The OpenAI request could not be encoded.', Openai_Exception::INVALID_RESPONSE );
		}

		$max_timeout = (int) apply_filters( 'fakerpress/openai/timeout', 30 );

		$response = wp_remote_post(
			self::ENDPOINT,
			[
				'timeout' => max( 1, null === $timeout ? $max_timeout : min( $timeout, $max_timeout ) ),
				'headers' => [
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
					'User-Agent'    => sprintf( 'FakerPress/%s (%s)', Plugin::VERSION, home_url( '/' ) ),
				],
				'body'    => $body,
			]
		);

		if ( is_wp_error( $response ) ) {
			throw new Openai_Exception(
				sprintf( 'The OpenAI request failed: %s', $response->get_error_message() ),
				Openai_Exception::NETWORK
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( 401 === $status || 403 === $status ) {
			throw new Openai_Exception( 'The OpenAI API key was rejected.', Openai_Exception::AUTH );
		}

		if ( 429 === $status ) {
			throw new Openai_Exception( 'The OpenAI rate limit was reached.', Openai_Exception::RATE_LIMIT );
		}

		if ( 200 !== $status ) {
			throw new Openai_Exception(
				sprintf( 'OpenAI returned HTTP %d.', $status ),
				Openai_Exception::NETWORK
			);
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) ) {
			throw new Openai_Exception( 'OpenAI returned an invalid response.', Openai_Exception::INVALID_RESPONSE );
		}

		$text = $this->extract_text( $data );
		$post = '' === $text ? null : json_decode( $text, true );

		$title   = is_array( $post ) && isset( $post['title'] ) ? trim( (string) $post['title'] ) : '';
		$content = is_array( $post ) && isset( $post['content'] ) ? trim( (string) $post['content'] ) : '';

		if ( '' === $title || '' === $content ) {
			throw new Openai_Exception( 'OpenAI returned no usable title or body.', Openai_Exception::INVALID_RESPONSE );
		}

		return [
			'title'   => $title,
			'content' => $content,
		];
	}

	/**
	 * How many posts one generation run may ask OpenAI for.
	 *
	 * @since 0.11.0
	 *
	 * @return int The filterable cap, never below one.
	 */
	public function get_max_requests_per_run(): int {
		return max( 1, (int) apply_filters( 'fakerpress/openai/max_requests_per_run', 20 ) );
	}

	/**
	 * Builds the request body.
	 *
	 * @since 0.11.0
	 *
	 * @param string $prompt     Topic or instructions.
	 * @param string $model      Normalized model name.
	 * @param int    $paragraphs Approximate length in paragraphs.
	 * @param bool   $use_html   Whether the body may contain HTML.
	 *
	 * @return array<string, mixed> Request body for the Responses API.
	 */
	private function build_body( string $prompt, string $model, int $paragraphs, bool $use_html ): array {
		$prompt = trim( $prompt );
		$words  = max( 40, min( 1200, max( 1, $paragraphs ) * 80 ) );
		$format = $use_html
			? 'valid HTML that WordPress allows in post content, without an html or body wrapper'
			: 'plain text, with paragraphs separated by blank lines';

		$input = sprintf(
			"Write a filler blog post for a test site.\nTopic: %s\nLength: about %d words.\nBody format: %s.\nReply with a short title and the body.",
			'' === $prompt ? 'anything suitable for a general blog' : $prompt,
			$words,
			$format
		);

		return [
			'model'        => $model,
			'instructions' => 'You write placeholder content for a WordPress test site. Never mention that the text is generated, and never repeat the title inside the body.',
			'input'        => $input,
			'text'         => [
				'format' => [
					'type'   => 'json_schema',
					'name'   => 'fakerpress_post',
					'strict' => true,
					'schema' => [
						'type'                 => 'object',
						'properties'           => [
							'title'   => [
								'type'        => 'string',
								'description' => 'A short post title, without quotation marks or a trailing full stop.',
							],
							'content' => [
								'type'        => 'string',
								'description' => 'The post body, written in the requested format.',
							],
						],
						'required'             => [ 'title', 'content' ],
						'additionalProperties' => false,
					],
				],
			],
		];
	}

	/**
	 * Collects the assistant text from a response, whichever shape it uses.
	 *
	 * The text lives in `output[].content[]` entries of type `output_text`, and the SDKs also expose it
	 * as a top-level `output_text`. Looking in both keeps this working when the API adds item types.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $data Decoded response body.
	 *
	 * @return string The text, or an empty string when the reply has none.
	 */
	private function extract_text( array $data ): string {
		if ( isset( $data['output_text'] ) && is_string( $data['output_text'] ) ) {
			return trim( $data['output_text'] );
		}

		$text = '';

		foreach ( (array) ( $data['output'] ?? [] ) as $item ) {
			if ( ! is_array( $item ) || ( $item['type'] ?? '' ) !== 'message' ) {
				continue;
			}

			foreach ( (array) ( $item['content'] ?? [] ) as $part ) {
				if ( is_array( $part ) && ( $part['type'] ?? '' ) === 'output_text' && isset( $part['text'] ) ) {
					$text .= (string) $part['text'];
				}
			}
		}

		return trim( $text );
	}

	/**
	 * Keeps model names to the characters the API accepts, and falls back to the default otherwise.
	 *
	 * @since 0.11.0
	 *
	 * @param string $model Requested model name.
	 *
	 * @return string A valid model name.
	 */
	private function normalize_model( string $model ): string {
		$model   = trim( $model );
		$pattern = sprintf( '/^[A-Za-z0-9._:-]{1,%d}$/', self::MAX_MODEL_LENGTH );

		if ( 1 === preg_match( $pattern, $model ) ) {
			return $model;
		}

		return self::DEFAULT_MODEL;
	}
}
