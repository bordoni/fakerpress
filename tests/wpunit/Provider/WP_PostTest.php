<?php
/**
 * Tests for the WP_Post Faker provider.
 *
 * Locks in the fix for the wp.org bug report:
 * "Fatal error when using date option in meta field rules" where a preceding
 * "Undefined property: stdClass::$terms" warning was emitted by WP_Post::tax_input
 * when the supplied config did not include a `terms` key.
 *
 * @since 0.9.1
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\Provider\WP_Post;
use FakerPress\ThirdParty\Faker\Factory;
use FakerPress\ThirdParty\Faker\Generator;

/**
 * Class WP_PostTest
 *
 * @since 0.9.1
 */
class WP_PostTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Build a Faker generator with the WP_Post provider attached.
	 *
	 * @since 0.9.1
	 *
	 * @return Generator
	 */
	private function make_generator(): Generator {
		$faker = Factory::create();
		$faker->addProvider( new WP_Post( $faker ) );

		return $faker;
	}

	/**
	 * Verify that tax_input does not emit an "Undefined property" warning when the
	 * config rows do not include `terms` or `taxonomies` keys.
	 *
	 * The original bug surfaced as:
	 *   PHP Warning: Undefined property: stdClass::$terms in WP_Post.php on line 224
	 *
	 * @test
	 */
	public function it_should_handle_tax_input_config_without_terms_key(): void {
		$faker = $this->make_generator();

		$previous_handler = set_error_handler(
			static function ( int $errno, string $errstr, string $errfile, int $errline ) {
				throw new \ErrorException( $errstr, 0, $errno, $errfile, $errline );
			},
			E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE
		);

		try {
			$result = $faker->tax_input(
				[
					[ 'taxonomies' => 'category' ],
				]
			);

			$this->assertIsArray( $result );
		} finally {
			if ( null !== $previous_handler ) {
				set_error_handler( $previous_handler );
			} else {
				restore_error_handler();
			}
		}
	}

	/**
	 * Sanity: a fully empty config row should also not warn.
	 *
	 * @test
	 */
	public function it_should_handle_empty_tax_input_config_row(): void {
		$faker = $this->make_generator();

		$previous_handler = set_error_handler(
			static function ( int $errno, string $errstr, string $errfile, int $errline ) {
				throw new \ErrorException( $errstr, 0, $errno, $errfile, $errline );
			},
			E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE
		);

		try {
			$result = $faker->tax_input( [ [] ] );
			$this->assertIsArray( $result );
		} finally {
			if ( null !== $previous_handler ) {
				set_error_handler( $previous_handler );
			} else {
				restore_error_handler();
			}
		}
	}

	/**
	 * Verify that a Wikipedia summary replaces the generated title.
	 *
	 * @test
	 */
	public function it_should_use_the_wikipedia_title_when_a_summary_is_given(): void {
		$faker = $this->make_generator();

		$this->assertSame( 'Helium', $faker->post_title( 5, [ 'title' => 'Helium' ] ) );
		$this->assertSame( 'Helium', $faker->post_title( 5, [ 'title' => '<b>Helium</b>' ] ) );
	}

	/**
	 * Verify that a Wikipedia summary becomes escaped HTML paragraphs with the required attribution.
	 *
	 * @test
	 */
	public function it_should_build_html_content_from_a_wikipedia_summary(): void {
		$summary = [
			'title'   => 'Helium',
			'extract' => "Helium is a chemical element.\n\nIt is a colorless gas.",
			'url'     => 'https://en.wikipedia.org/wiki/Helium',
		];

		$content = $this->make_generator()->post_content( true, [ 'wikipedia' => $summary ] );

		$this->assertStringContainsString( '<p>Helium is a chemical element.</p>', $content );
		$this->assertStringContainsString( '<p>It is a colorless gas.</p>', $content );
		$this->assertStringContainsString( 'fakerpress-wikipedia-source', $content );
		$this->assertStringContainsString( 'https://en.wikipedia.org/wiki/Helium', $content );
		$this->assertStringContainsString( 'creativecommons.org/licenses/by-sa/4.0/', $content );
	}

	/**
	 * Verify that markup inside the summary is stripped before it reaches the content.
	 *
	 * @test
	 */
	public function it_should_strip_markup_from_the_wikipedia_extract(): void {
		$summary = [
			'title'   => 'Helium',
			'extract' => 'A <script>alert(1)</script> summary.',
			'url'     => 'https://en.wikipedia.org/wiki/Helium',
		];

		$content = $this->make_generator()->post_content( true, [ 'wikipedia' => $summary ] );

		$this->assertStringNotContainsString( '<script>', $content );
		$this->assertStringNotContainsString( 'alert(1)', $content );
		$this->assertStringContainsString( 'A  summary.', $content );
	}

	/**
	 * Verify that plain text content from a summary keeps a text attribution line.
	 *
	 * @test
	 */
	public function it_should_build_plain_content_from_a_wikipedia_summary(): void {
		$summary = [
			'title'   => 'Helium',
			'extract' => 'Helium is a chemical element.',
			'url'     => 'https://en.wikipedia.org/wiki/Helium',
		];

		$content = $this->make_generator()->post_content( false, [ 'wikipedia' => $summary ] );

		$this->assertStringContainsString( 'Helium is a chemical element.', $content );
		$this->assertStringContainsString( 'Source: Wikipedia, "Helium"', $content );
		$this->assertStringContainsString( 'CC BY-SA 4.0', $content );
		$this->assertStringNotContainsString( '<p>', $content );
	}

	/**
	 * Verify that an empty or missing summary falls back to generated lorem ipsum.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_lorem_when_the_summary_is_empty(): void {
		$faker = $this->make_generator();

		$empty_summary = $faker->post_content( false, [ 'wikipedia' => [ 'title' => 'Helium' ] ] );
		$no_summary    = $faker->post_content( false, [ 'qty' => [ 1, 1 ] ] );

		$this->assertNotEmpty( $empty_summary );
		$this->assertStringNotContainsString( 'fakerpress-wikipedia-source', $empty_summary );
		$this->assertNotEmpty( $no_summary );
		$this->assertStringNotContainsString( 'fakerpress-wikipedia-source', $no_summary );
	}

	/**
	 * Verify that a disallowed protocol in the summary URL never reaches the content.
	 *
	 * @test
	 */
	public function it_should_sanitize_the_article_url_in_plain_content(): void {
		$summary = [
			'title'   => 'Helium',
			'extract' => 'Helium is a chemical element.',
			'url'     => 'javascript:alert(1)',
		];

		$content = $this->make_generator()->post_content( false, [ 'wikipedia' => $summary ] );

		$this->assertStringNotContainsString( 'javascript:', $content );
	}

	/**
	 * Verify that the attribution can be replaced through its filter.
	 *
	 * @test
	 */
	public function it_should_allow_the_attribution_to_be_filtered(): void {
		$summary = [
			'title'   => 'Helium',
			'extract' => 'Helium is a chemical element.',
			'url'     => 'https://en.wikipedia.org/wiki/Helium',
		];

		add_filter(
			'fakerpress/wikipedia/attribution',
			static function () {
				return 'Custom attribution.';
			}
		);

		try {
			$content = $this->make_generator()->post_content( true, [ 'wikipedia' => $summary ] );
		} finally {
			remove_all_filters( 'fakerpress/wikipedia/attribution' );
		}

		$this->assertStringContainsString( 'Custom attribution.', $content );
		$this->assertStringNotContainsString( 'fakerpress-wikipedia-source', $content );
	}
}
