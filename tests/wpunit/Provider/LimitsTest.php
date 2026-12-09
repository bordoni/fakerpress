<?php
/**
 * Tests for the size limits the Faker providers apply.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\Limits;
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
 * Class LimitsTest
 *
 * Whatever size a caller asks for, the providers generate at most Limits::SIZE paragraphs, words or
 * elements, only whole numbers reach an image URL, and a regular expression template cannot ask for
 * an unbounded string.
 *
 * @since 0.11.1
 */
class LimitsTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * A size far above the limit.
	 *
	 * @since 0.11.1
	 *
	 * @var int
	 */
	private const HUGE = 2000000;

	/**
	 * Build a Faker generator with the given providers attached.
	 *
	 * @since 0.11.1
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
	 * @since 0.11.1
	 *
	 * @param string $sentence The generated sentence.
	 *
	 * @return int
	 */
	private function count_words( string $sentence ): int {
		return count( explode( ' ', $sentence ) );
	}

	/**
	 * Plain text content, descriptions and comments have at most Limits::SIZE paragraphs.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_cap_the_paragraphs_of_plain_text(): void {
		$faker = $this->make_generator( WP_Post::class, WP_User::class, WP_Comment::class );
		$args  = [ 'qty' => [ self::HUGE, self::HUGE ] ];

		$this->assertCount( Limits::SIZE, explode( "\r\n\r\n", $faker->post_content( false, $args ) ) );
		$this->assertCount( Limits::SIZE, explode( "\r\n\r\n", $faker->description( false, $args ) ) );
		$this->assertCount( Limits::SIZE, explode( "\r\n\r\n", $faker->comment_content( false, $args ) ) );
	}

	/**
	 * A negative size is read as its absolute value, and capped like any other.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_cap_a_negative_size(): void {
		$faker = $this->make_generator( HTML::class, WP_Post::class, WP_Term::class );

		$this->assertCount( Limits::SIZE, explode( "\r\n\r\n", $faker->post_content( false, [ 'qty' => [ -self::HUGE, -self::HUGE ] ] ) ) );
		$this->assertCount( Limits::SIZE, explode( "\r\n\r\n", $faker->post_content( false, [ 'qty' => -self::HUGE ] ) ) );
		$this->assertCount(
			Limits::SIZE,
			$faker->html_elements(
				[
					'qty'      => -self::HUGE,
					'elements' => [ 'p' ],
				]
			)
		);
		$this->assertLessThanOrEqual( Limits::SIZE * 1.5, $this->count_words( $faker->name( -self::HUGE ) ) );
		$this->assertSame( 3, ( new Utils() )->get_qty_from_range( -3, Limits::SIZE ) );
		$this->assertSame( 5, ( new Utils() )->get_qty_from_range( [ -10 ], 5 ) );
	}

	/**
	 * HTML content has at most Limits::SIZE elements.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_cap_the_elements_of_html_content(): void {
		$faker = $this->make_generator( HTML::class );

		$elements = $faker->html_elements(
			[
				'qty'      => self::HUGE,
				'elements' => [ 'p' ],
			]
		);

		$this->assertCount( Limits::SIZE, $elements );
	}

	/**
	 * Term names and excerpt sentences are built from at most Limits::SIZE words.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_cap_the_words_of_names_and_excerpts(): void {
		$faker = $this->make_generator( WP_Post::class, WP_Term::class );

		$this->assertLessThanOrEqual( Limits::SIZE * 1.5, $this->count_words( $faker->name( self::HUGE ) ) );
		// An excerpt has up to four sentences.
		$this->assertLessThanOrEqual( Limits::SIZE * 1.5 * 4, $this->count_words( $faker->post_excerpt( self::HUGE, false, 100 ) ) );
	}

	/**
	 * The words, text and HTML meta types generate at most Limits::SIZE of their unit.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_cap_the_quantity_of_meta_values(): void {
		$faker = $this->make_generator( HTML::class, WP_Meta::class );

		$this->assertLessThanOrEqual( Limits::SIZE * 1.5, $this->count_words( $faker->meta_type_words( self::HUGE, 100 ) ) );
		$this->assertCount( Limits::SIZE, explode( '|', $faker->meta_type_text( 'paragraphs', [ self::HUGE, self::HUGE ], '|', 100 ) ) );
		$this->assertCount( Limits::SIZE, explode( '|', $faker->meta_type_text( 'sentences', (string) self::HUGE, '|', 100 ) ) );
		$this->assertCount( Limits::SIZE, explode( "\n", $faker->meta_type_html( 'p', self::HUGE, 100 ) ) );
	}

	/**
	 * A separator and a date format are read up to Limits::TEMPLATE_LENGTH characters, and the elements type picks at most Limits::SIZE.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_cap_what_a_meta_value_repeats(): void {
		$faker = $this->make_generator( WP_Meta::class );

		$text = $faker->meta_type_text( 'sentences', 3, str_repeat( '|', self::HUGE ), 100 );
		$this->assertSame( 2 * Limits::TEMPLATE_LENGTH, substr_count( $text, '|' ) );

		$picked = $faker->meta_type_elements( implode( ',', range( 1, 1000 ) ), self::HUGE, '|', 100 );
		$this->assertCount( Limits::SIZE, explode( '|', $picked ) );

		$interval = [
			'min' => '2020-01-01',
			'max' => '2020-12-31',
		];
		$this->assertSame( 4 * Limits::TEMPLATE_LENGTH, strlen( $faker->meta_type_date( $interval, str_repeat( 'Y', self::HUGE ), 100 ) ) );
		$this->assertSame( '2020', $faker->meta_type_date( $interval, 'Y', 100 ) );
	}

	/**
	 * Quantities as [ value, expected ]: the meta quantity is always a whole number.
	 *
	 * @since 0.11.1
	 *
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public function quantities_provider(): array {
		return [
			'number'                   => [ 7, 7 ],
			'numeric string'           => [ '7', 7 ],
			'string that starts as one' => [ '300.png?text=x&y=', 300 ],
			'path'                     => [ '1/../../id/1/info?', 1 ],
			'words'                    => [ 'abc', 0 ],
			'pair of one value'        => [ [ '', '12' ], 12 ],
		];
	}

	/**
	 * The meta quantity parser returns a whole number whatever it is given.
	 *
	 * @since 0.11.1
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
	 * A range still picks a number inside it.
	 *
	 * @since 0.11.1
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
	}

	/**
	 * Image URLs carry whole numbers only, whatever is passed as the size.
	 *
	 * @since 0.11.1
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

	/**
	 * A regular expression template repeats at most Limits::QUANTIFIER times per quantifier.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_cap_the_quantifiers_of_a_regular_expression_template(): void {
		$faker = $this->make_generator( WP_Meta::class );

		$this->assertSame( str_repeat( 'a', Limits::QUANTIFIER ), $faker->meta_type_regexify( '[a]{999999999}', 100 ) );
		$this->assertMatchesRegularExpression( '/^a{1,' . Limits::QUANTIFIER . '}$/', $faker->meta_type_regexify( '[a]{1,999999999}', 100 ) );
		$this->assertMatchesRegularExpression( '/^b{' . Limits::QUANTIFIER . '}$/', $faker->meta_type_regexify( 'b{99999999999999999999999999}', 100 ) );
		$this->assertSame( str_repeat( 'ab', Limits::GROUP_QUANTIFIER ), $faker->meta_type_regexify( '(ab){999}', 100 ) );
		$this->assertSame( str_repeat( 'c', 3 * Limits::GROUP_QUANTIFIER ), $faker->meta_type_regexify( '(c{3}){999}', 100 ) );
	}

	/**
	 * Templates whose braces would only become a quantifier, or move to another part, while the template is expanded.
	 *
	 * @since 0.11.1
	 *
	 * @return array<string, array{0: string}>
	 */
	public function stray_brace_templates_provider(): array {
		return [
			'emptied character class' => [ 'a{1,[9]{0}999999999}' ],
			'emptied group'           => [ 'a{1,(x){0}999999999}' ],
			'emptied lower bound'     => [ 'a{1[9]{0},999999999}' ],
			'optional character'      => [ 'a{1,9x?99999999}' ],
			'escaped braces'          => [ 'a\{1,999999999\}' ],
			'open ended'              => [ 'a{5,}' ],
			'unclosed'                => [ 'a{5' ],
			'after an emptied class'  => [ '(ab)[x]{0}{999}' ],
			'after an optional class' => [ '(ab)[x]?{999}' ],
			'after a starred class'   => [ '(ab)[x]*{999}' ],
			'after a repeated class'  => [ '(ab)[x]+{999}' ],
		];
	}

	/**
	 * A template with an opening brace that is not a whole quantifier, or with a quantifier on a quantifier, gives no value.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 * @dataProvider stray_brace_templates_provider
	 *
	 * @param string $template The template.
	 */
	public function it_should_give_no_value_for_a_template_with_a_stray_brace( string $template ): void {
		$faker = $this->make_generator( WP_Meta::class );

		$this->assertNull( $faker->meta_type_regexify( $template, 100 ) );
	}

	/**
	 * Templates within the limits generate as before.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_generate_from_an_ordinary_regular_expression_template(): void {
		$faker = $this->make_generator( WP_Meta::class );

		$this->assertMatchesRegularExpression( '/^[A-Z]{5}-\d{2,4}$/', $faker->meta_type_regexify( '[A-Z]{5}-\d{2,4}', 100 ) );
	}

	/**
	 * A template longer than Limits::TEMPLATE_LENGTH gives no value.
	 *
	 * @since 0.11.1
	 *
	 * @test
	 */
	public function it_should_give_no_value_for_an_overlong_regular_expression_template(): void {
		$faker = $this->make_generator( WP_Meta::class );

		$this->assertNull( $faker->meta_type_regexify( str_repeat( 'a', Limits::TEMPLATE_LENGTH + 1 ), 100 ) );
		$this->assertSame( str_repeat( 'a', Limits::TEMPLATE_LENGTH ), $faker->meta_type_regexify( str_repeat( 'a', Limits::TEMPLATE_LENGTH ), 100 ) );
	}
}
