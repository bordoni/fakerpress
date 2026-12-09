<?php
/**
 * Tests for the sizes and quantities the Faker providers generate.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\Provider\HTML;
use FakerPress\Provider\Image\LoremPicsum;
use FakerPress\Provider\Image\Placeholder;
use FakerPress\Provider\WP_Attachment;
use FakerPress\Provider\WP_Comment;
use FakerPress\Provider\WP_Meta;
use FakerPress\Provider\WP_Post;
use FakerPress\Provider\WP_Term;
use FakerPress\Provider\WP_User;
use FakerPress\Utils;
use FakerPress\ThirdParty\Faker\Factory;
use FakerPress\ThirdParty\Faker\Generator;

/**
 * Class SizesTest
 *
 * The providers generate the size they are asked for, however large. A size is always read as a
 * whole number: a negative one as its absolute value, and only whole numbers reach an image URL.
 *
 * @since 0.12.0
 */
class SizesTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Build a Faker generator with the given providers attached.
	 *
	 * @since 0.12.0
	 *
	 * @param string ...$providers Provider class names.
	 *
	 * @return Generator
	 */
	private function make_generator( string ...$providers ): Generator {
		$faker = Factory::create();

		foreach ( $providers as $provider ) {
			$faker->addProvider( new $provider( $faker ) );
		}

		return $faker;
	}

	/**
	 * Count the words of a generated sentence. Faker varies a sentence by up to 40% around the size asked for.
	 *
	 * @since 0.12.0
	 *
	 * @param string $sentence The generated sentence.
	 *
	 * @return int
	 */
	private function count_words( string $sentence ): int {
		return count( explode( ' ', $sentence ) );
	}

	/**
	 * Plain text content, descriptions and comments have as many paragraphs as asked for.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_generate_every_paragraph_of_a_large_plain_text(): void {
		$faker = $this->make_generator( WP_Post::class, WP_User::class, WP_Comment::class );
		$args  = [ 'qty' => [ 1000, 1000 ] ];

		$this->assertCount( 1000, explode( "\r\n\r\n", $faker->post_content( false, $args ) ) );
		$this->assertCount( 1000, explode( "\r\n\r\n", $faker->description( false, $args ) ) );
		$this->assertCount( 1000, explode( "\r\n\r\n", $faker->comment_content( false, $args ) ) );
	}

	/**
	 * HTML content has as many elements as asked for.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_generate_every_element_of_a_large_html_content(): void {
		$faker = $this->make_generator( HTML::class );

		$elements = $faker->html_elements(
			[
				'qty'      => 1000,
				'elements' => [ 'p' ],
			]
		);

		$this->assertCount( 1000, $elements );
	}

	/**
	 * Term names and excerpt sentences are built from as many words as asked for.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_generate_the_words_of_large_names_and_excerpts(): void {
		$faker = $this->make_generator( WP_Post::class, WP_Term::class );

		$this->assertGreaterThanOrEqual( 5000 * 0.6, $this->count_words( $faker->name( 5000 ) ) );
		$this->assertGreaterThanOrEqual( 5000 * 0.6, $this->count_words( $faker->post_excerpt( 5000, false, 100 ) ) );
	}

	/**
	 * The words, text, html and elements meta types generate the quantity asked for, with the separator as sent.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_generate_the_quantity_of_large_meta_values(): void {
		$faker     = $this->make_generator( HTML::class, WP_Meta::class );
		$separator = str_repeat( '|', 600 );

		$this->assertGreaterThanOrEqual( 5000 * 0.6, $this->count_words( $faker->meta_type_words( 5000, 100 ) ) );
		$this->assertCount( 1000, explode( $separator, $faker->meta_type_text( 'paragraphs', [ 1000, 1000 ], $separator, 100 ) ) );
		$this->assertCount( 1000, explode( '|', $faker->meta_type_text( 'sentences', '1000', '|', 100 ) ) );
		$this->assertCount( 1000, explode( "\n", $faker->meta_type_html( 'p', 1000, 100 ) ) );
		$this->assertCount( 1000, explode( '|', $faker->meta_type_elements( implode( ',', range( 1, 1200 ) ), 1000, '|', 100 ) ) );
	}

	/**
	 * A regular expression template and a date format are used as sent, whatever their length and repetitions.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_generate_from_a_template_as_sent(): void {
		$faker = $this->make_generator( WP_Meta::class );

		$this->assertSame( str_repeat( 'a', 300 ), $faker->meta_type_regexify( '[a]{300}', 100 ) );
		$this->assertSame( str_repeat( 'ab', 50 ), $faker->meta_type_regexify( '(ab){50}', 100 ) );
		$this->assertSame( str_repeat( 'a', 600 ), $faker->meta_type_regexify( str_repeat( 'a', 600 ), 100 ) );
		$this->assertMatchesRegularExpression( '/^[A-Z]{5}-\d{2,4}$/', $faker->meta_type_regexify( '[A-Z]{5}-\d{2,4}', 100 ) );

		$interval = [
			'min' => '2020-01-01',
			'max' => '2020-12-31',
		];

		$this->assertSame( str_repeat( '2020', 600 ), $faker->meta_type_date( $interval, str_repeat( 'Y', 600 ), 100 ) );
	}

	/**
	 * A negative size is read as its absolute value.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_read_a_negative_size_as_its_absolute_value(): void {
		$faker = $this->make_generator( HTML::class, WP_Post::class );

		$this->assertCount( 30, explode( "\r\n\r\n", $faker->post_content( false, [ 'qty' => [ -30, -30 ] ] ) ) );
		$this->assertCount( 30, explode( "\r\n\r\n", $faker->post_content( false, [ 'qty' => -30 ] ) ) );
		$this->assertCount(
			30,
			$faker->html_elements(
				[
					'qty'      => -30,
					'elements' => [ 'p' ],
				]
			)
		);
		$this->assertSame( 3, ( new Utils() )->get_qty_from_range( -3 ) );
		// The total a caller passes still applies, to the absolute value.
		$this->assertSame( 5, ( new Utils() )->get_qty_from_range( [ -10 ], 5 ) );
		$this->assertSame( 3, ( new Utils() )->get_qty_from_range( -3, 5 ) );
	}

	/**
	 * Quantities as [ value, expected ]: the meta quantity is always a whole number.
	 *
	 * @since 0.12.0
	 *
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public function quantities_provider(): array {
		return [
			'number'                    => [ 7, 7 ],
			'numeric string'            => [ '7', 7 ],
			'large number'              => [ 5000, 5000 ],
			'string that starts as one' => [ '300.png?text=x&y=', 300 ],
			'path'                      => [ '1/../../id/1/info?', 1 ],
			'words'                     => [ 'abc', 0 ],
			'pair of one value'         => [ [ '', '12' ], 12 ],
		];
	}

	/**
	 * The meta quantity parser returns a whole number whatever it is given.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 * @dataProvider quantities_provider
	 *
	 * @param mixed $qty      The quantity as sent.
	 * @param int   $expected The quantity read.
	 */
	public function it_should_read_a_meta_quantity_as_a_whole_number( mixed $qty, int $expected ): void {
		$provider = new WP_Meta( Factory::create() );
		$method   = new \ReflectionMethod( $provider, 'meta_parse_qty' );
		$method->setAccessible( true );

		$this->assertSame( $expected, $method->invoke( $provider, $qty ) );
	}

	/**
	 * A range still picks a number inside it, and the elements to pick from still cap it.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_pick_a_meta_quantity_inside_its_range(): void {
		$provider = new WP_Meta( Factory::create() );
		$method   = new \ReflectionMethod( $provider, 'meta_parse_qty' );
		$method->setAccessible( true );

		$qty = $method->invoke( $provider, [ '3', '9' ] );

		$this->assertGreaterThanOrEqual( 3, $qty );
		$this->assertLessThanOrEqual( 9, $qty );
		$this->assertSame( 2, $method->invoke( $provider, 50, [ 'a', 'b' ] ) );
	}

	/**
	 * Image URLs carry whole numbers only, whatever is passed as the size.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_build_image_urls_from_whole_numbers_only(): void {
		$faker = $this->make_generator( Placeholder::class, LoremPicsum::class, WP_Attachment::class );

		$this->assertSame(
			'https://placehold.co/300x300.png',
			$faker->attachment_url(
				Placeholder::ID,
				[
					'width'  => 300,
					'height' => '300.png?text=x&y=',
				]
			)
		);
		$this->assertSame(
			'https://picsum.photos/300/1/?random',
			$faker->attachment_url(
				LoremPicsum::ID,
				[
					'width'  => '300/../',
					'height' => '1/../../id/1/info?',
				]
			)
		);
		$this->assertSame( 'https://picsum.photos/300/200/?random', $faker->lorempicsum( 300, 1.5 ) );
		$this->assertMatchesRegularExpression( '#^https://placehold\.co/300x\d+\.png$#', $faker->placeholder( 300, [ 100, 200 ] ) );
	}
}
