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
	 * The default title stays the Lorem Ipsum sentence it has always been.
	 *
	 * @test
	 */
	public function it_should_keep_the_legacy_lorem_title(): void {
		$faker = $this->make_generator();

		$reference = $this->make_generator();
		$reference->seed( 131 );
		$expected  = substr( $reference->sentence( 5 ), 0, -1 );

		// Both generators share PHP's RNG, so reseed before generating the title itself.
		$faker->seed( 131 );

		$this->assertSame( $expected, $faker->post_title() );
	}

	/**
	 * Readable titles have exactly the number of words requested.
	 *
	 * @test
	 */
	public function it_should_generate_readable_titles_with_the_requested_word_count(): void {
		$faker = $this->make_generator();

		foreach ( [ 1, 4, 8 ] as $qty_words ) {
			$title = $faker->post_title( $qty_words, true );
			$words = preg_split( '/\s+/u', $title, -1, PREG_SPLIT_NO_EMPTY );

			$this->assertIsArray( $words );
			$this->assertCount( $qty_words, $words, sprintf( 'Readable title should have %d words: %s', $qty_words, $title ) );
			$this->assertDoesNotMatchRegularExpression( '/[.,;:!?]$/', $title, 'A title should not end with punctuation.' );
			$this->assertMatchesRegularExpression( '/^\p{Lu}/u', $title, 'A title should start with an uppercase letter.' );
		}
	}

	/**
	 * Readable titles are built from English prose, not from the Lorem Ipsum word list.
	 *
	 * @test
	 */
	public function it_should_generate_readable_titles_without_lorem_words(): void {
		$faker = $this->make_generator();

		for ( $i = 0; $i < 10; $i++ ) {
			$title = $faker->post_title( 6, true );

			$this->assertDoesNotMatchRegularExpression( '/\b(lorem|ipsum|dolor|amet|consectetur)\b/i', $title );
		}
	}

	/**
	 * A locale whose prose has no spaces must not turn a readable title into one long token.
	 *
	 * Japanese Faker text joins strings without a separator, so readable titles deliberately use
	 * the English corpus and keep the exact word count for every site locale.
	 *
	 * @test
	 */
	public function it_should_space_readable_titles_under_a_non_english_locale(): void {
		$faker = Factory::create( 'ja_JP' );
		$faker->addProvider( new WP_Post( $faker ) );

		$title = $faker->post_title( 4, true );
		$words = preg_split( '/\s+/u', $title, -1, PREG_SPLIT_NO_EMPTY );

		$this->assertIsArray( $words );
		$this->assertCount( 4, $words, sprintf( 'Readable title should have 4 words: %s', $title ) );
		$this->assertDoesNotMatchRegularExpression( '/[。、]$/u', $title );
	}
}
