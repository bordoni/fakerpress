<?php
/**
 * Optional content source backed by the WordPress AI Client.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Utils;

use FakerPress\Exceptions\Ai_Exception;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Requests a title and a body for a post through the WordPress AI Client.
 *
 * The site owner connects a provider in WordPress itself (Settings > Connectors on 7.0+), so FakerPress stores
 * no credentials and picks no model. One request produces one post, and the reply is structured JSON, so the
 * title and the body come from the same call. Every failure is a typed exception the caller can act on.
 *
 * @since 0.11.0
 */
class AI_Content {
	/**
	 * Output schema for the title and body of one post.
	 *
	 * @since 0.11.0
	 *
	 * @var array<string, mixed>
	 */
	private const SCHEMA = [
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
	];

	/**
	 * Builds the adapter around the core prompt entry point.
	 *
	 * The default callable is the `wp_ai_client_prompt()` function shipped with WordPress 7.0. Tests can pass a
	 * fake builder instead, which keeps the class usable on WordPress versions without the AI Client.
	 *
	 * @since 0.11.0
	 *
	 * @param callable|null $prompt_builder_factory  Turns a prompt string into a prompt builder.
	 * @param callable|null $request_options_factory Turns a timeout in seconds into request options, for tests.
	 */
	public function __construct( $prompt_builder_factory = null, ?callable $request_options_factory = null ) {
		$this->prompt_builder_factory  = $prompt_builder_factory;
		$this->request_options_factory = $request_options_factory;
	}

	/**
	 * The callable that builds prompts, or null when core has no AI Client.
	 *
	 * @since 0.11.0
	 *
	 * @var callable|null
	 */
	private $prompt_builder_factory;

	/**
	 * The callable that builds request options, or null to skip the timeout on this builder.
	 *
	 * @since 0.11.0
	 *
	 * @var callable|null
	 */
	private $request_options_factory;

	/**
	 * How many provider requests this adapter instance has made in the current run.
	 *
	 * The module asks through one shared instance per request, and the counter is reset when the instance is
	 * rebuilt, so the per-run cap covers every batch chunk of one generation call.
	 *
	 * @since 0.11.0
	 *
	 * @var int
	 */
	private int $requests_made = 0;

	/**
	 * Whether this source can generate text.
	 *
	 * With an injected builder in place, the builder is the source to check. The default path asks core: true
	 * only when WordPress ships the AI Client, AI support is not disabled for the request, and a provider a
	 * text prompt can use is configured. This is the cheap check the admin screens use to show or hide the AI
	 * switch, and the generation path re-checks it before any provider request is made.
	 *
	 * @since 0.11.0
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		if ( null !== $this->prompt_builder_factory ) {
			// Supports probing without spending a generation: the factory builds, but nothing is asked.
			$builder = call_user_func( $this->prompt_builder_factory, '' );

			if ( null === $builder ) {
				return false;
			}

			return ! method_exists( $builder, 'is_supported_for_text_generation' )
				|| (bool) $builder->is_supported_for_text_generation();
		}

		if ( ! function_exists( 'wp_supports_ai' ) || ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}

		if ( ! wp_supports_ai() ) {
			return false;
		}

		// A prompt without a user message would fail later, so ask the builder whether text generation is supported.
		return (bool) wp_ai_client_prompt()->is_supported_for_text_generation();
	}

	/**
	 * Asks the connected AI provider for the title and body of one post.
	 *
	 * The provider and model come from the site's connector settings; FakerPress only sends the prompt, a system
	 * instruction and the schema it wants back.
	 *
	 * @since 0.11.0
	 *
	 * @param string   $prompt     Topic or instructions typed on the form; empty lets the model pick one.
	 * @param int      $paragraphs Approximate length in paragraphs.
	 * @param bool     $use_html   Whether the body may contain HTML.
	 * @param int|null $timeout    Seconds to wait for this request; null leaves the provider default.
	 *
	 * @throws Ai_Exception When no provider is available, the request fails or the reply is unusable.
	 *
	 * @return array{title: string, content: string} Title and body, unsanitized.
	 */
	public function generate_post( string $prompt, int $paragraphs = 5, bool $use_html = false, ?int $timeout = null ): array {
		if ( $this->requests_made >= $this->get_max_requests_per_run() ) {
			throw new Ai_Exception(
				__( 'The per-run AI request cap was reached.', 'fakerpress' ),
				Ai_Exception::REQUEST_FAILED
			);
		}

		$builder = $this->make_builder( $this->build_prompt( $prompt, $paragraphs, $use_html ) );

		if ( null === $builder ) {
			throw new Ai_Exception(
				__( 'AI generation needs WordPress 7.0 or newer with a provider connected in Settings > Connectors.', 'fakerpress' ),
				Ai_Exception::UNAVAILABLE
			);
		}

		$builder = $builder
			->using_system_instruction( 'You write placeholder content for a WordPress test site. Never mention that the text is generated, and never repeat the title inside the body.' )
			->as_json_response( self::SCHEMA );

		if ( null !== $timeout ) {
			$builder = $this->apply_timeout( $builder, $timeout );
		}

		++$this->requests_made;
		$text = $builder->generate_text();

		if ( $text instanceof WP_Error ) {
			throw new Ai_Exception(
				sprintf(
					/* translators: %s: the provider error message. */
					__( 'The AI request failed: %s', 'fakerpress' ),
					$text->get_error_message()
				),
				Ai_Exception::REQUEST_FAILED
			);
		}

		$post = json_decode( $text, true );

		$title   = is_array( $post ) && isset( $post['title'] ) ? trim( (string) $post['title'] ) : '';
		$content = is_array( $post ) && isset( $post['content'] ) ? trim( (string) $post['content'] ) : '';

		if ( '' === $title || '' === $content ) {
			throw new Ai_Exception(
				__( 'The AI provider returned no usable title or body.', 'fakerpress' ),
				Ai_Exception::INVALID_RESPONSE
			);
		}

		return [
			'title'   => $title,
			'content' => $content,
		];
	}

	/**
	 * How many posts one generation run may ask the provider for.
	 *
	 * The cap keeps a bulk run from spending the site's provider quota in one request.
	 *
	 * @since 0.11.0
	 *
	 * @return int The filterable cap, never below one.
	 */
	public function get_max_requests_per_run(): int {
		return max( 1, (int) apply_filters( 'fakerpress/ai/max_requests_per_run', 20 ) );
	}

	/**
	 * How many requests remain under the per-run cap.
	 *
	 * The container builds this adapter once per HTTP request, and REST batching calls the module several times
	 * within one request, so counting here covers every chunk of one generation call. A later call of the same
	 * instance reuses the same budget, which only spends less of the provider quota.
	 *
	 * @since 0.11.0
	 *
	 * @return int Requests left in the run, never below zero.
	 */
	public function get_requests_remaining(): int {
		return max( 0, $this->get_max_requests_per_run() - $this->requests_made );
	}

	/**
	 * Asks the builder to time out this request within the given budget.
	 *
	 * The core call needs the SDK request options object, so WordPress versions without it are guarded. Real core
	 * builds always have it; a test builder without `using_request_options()` just skips the timeout.
	 *
	 * @since 0.11.0
	 *
	 * @param object $builder The prompt builder.
	 * @param int    $timeout Seconds to wait for the request, at least one.
	 *
	 * @return object The same builder, with a timeout applied when the site supports it.
	 */
	private function apply_timeout( object $builder, int $timeout ): object {
		if ( ! method_exists( $builder, 'using_request_options' ) ) {
			return $builder;
		}

		$factory = $this->request_options_factory;

		if ( null === $factory && class_exists( \WordPress\AiClient\Providers\Http\DTO\RequestOptions::class ) ) {
			$factory = static function () {
				return new \WordPress\AiClient\Providers\Http\DTO\RequestOptions();
			};
		}

		if ( null === $factory ) {
			return $builder;
		}

		$options = call_user_func( $factory, $timeout );
		$options->setTimeout( (float) max( 1, $timeout ) );

		return $builder->using_request_options( $options );
	}

	/**
	 * Builds the prompt text.
	 *
	 * @since 0.11.0
	 *
	 * @param string $prompt     Topic or instructions.
	 * @param int    $paragraphs Approximate length in paragraphs.
	 * @param bool   $use_html   Whether the body may contain HTML.
	 *
	 * @return string The prompt.
	 */
	private function build_prompt( string $prompt, int $paragraphs, bool $use_html ): string {
		$prompt = trim( $prompt );
		$words  = max( 40, min( 1200, max( 1, $paragraphs ) * 80 ) );
		$format = $use_html
			? 'valid HTML that WordPress allows in post content, without an html or body wrapper'
			: 'plain text, with paragraphs separated by blank lines';

		return sprintf(
			"Write a filler blog post for a test site.\nTopic: %s\nLength: about %d words.\nBody format: %s.\nReply with a short title and the body.",
			'' === $prompt ? 'anything suitable for a general blog' : $prompt,
			$words,
			$format
		);
	}

	/**
	 * Turns the prompt into a prompt builder, or null when no builder can be made.
	 *
	 * The injected factory wins (tests), then the core function. The core call is guarded, so WordPress versions
	 * without the AI Client never fatal here.
	 *
	 * @since 0.11.0
	 *
	 * @param string $prompt The prompt text.
	 *
	 * @return object|null The prompt builder, or null when the site has no AI Client.
	 */
	private function make_builder( string $prompt ) {
		if ( null !== $this->prompt_builder_factory ) {
			return call_user_func( $this->prompt_builder_factory, $prompt );
		}

		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return null;
		}

		return wp_ai_client_prompt( $prompt );
	}
}
