<?php
/**
 * Tests for the Blocks Faker provider.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\Provider\Blocks;
use FakerPress\ThirdParty\Faker\Factory;
use FakerPress\ThirdParty\Faker\Generator;

/**
 * Class BlocksTest
 *
 * @since 0.11.0
 */
class BlocksTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Build a Faker generator with the Blocks provider attached.
	 *
	 * @since 0.11.0
	 *
	 * @return Generator
	 */
	private function make_generator(): Generator {
		$faker = Factory::create();
		$faker->addProvider( new Blocks( $faker ) );

		return $faker;
	}

	/**
	 * Parse generated content, skipping whitespace-only blocks between delimiters.
	 *
	 * Whitespace separating top-level blocks is a free-form block with a null name; these
	 * assertions care about the actual generated blocks.
	 *
	 * @since 0.11.0
	 *
	 * @param string $content Serialized block content.
	 *
	 * @return array
	 */
	private function parse_named_blocks( string $content ): array {
		return array_values(
			array_filter(
				parse_blocks( $content ),
				static function ( $block ) {
					return null !== $block['blockName'] || '' !== trim( $block['innerHTML'] );
				}
			)
		);
	}

	/**
	 * Generated content must be valid serialized blocks: every block has a core name
	 * and attribute, innerHTML and innerContent keys the parser round-trips.
	 *
	 * @test
	 */
	public function it_should_generate_valid_native_block_content(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content( [ 'qty' => 12 ] );

		$this->assertStringContainsString( '<!-- wp:', $content );

		$blocks = $this->parse_named_blocks( $content );

		$this->assertNotEmpty( $blocks, 'Content should parse into blocks.' );

		foreach ( $blocks as $block ) {
			$this->assertNotNull( $block['blockName'], 'Each block has a block name.' );
			$this->assertArrayHasKey( 'attrs', $block );
			$this->assertArrayHasKey( 'innerBlocks', $block );
			$this->assertArrayHasKey( 'innerHTML', $block );
			$this->assertArrayHasKey( 'innerContent', $block );
		}
	}

	/**
	 * Only the requested paragraph blocks should appear.
	 *
	 * @test
	 */
	public function it_should_generate_only_paragraph_blocks_when_requested(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 4,
				'elements' => [ 'p' ],
			]
		);

		$blocks = $this->parse_named_blocks( $content );

		$this->assertCount( 4, $blocks );

		foreach ( $blocks as $block ) {
			$this->assertSame( 'core/paragraph', $block['blockName'] );
			$this->assertStringStartsWith( '<p', $block['innerHTML'] );
		}
	}

	/**
	 * Headings map to core/heading with the right level attribute.
	 *
	 * @test
	 */
	public function it_should_generate_heading_blocks_with_levels(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 2,
				'elements' => [ 'h3' ],
			]
		);

		$blocks = $this->parse_named_blocks( $content );

		$this->assertCount( 2, $blocks );

		$block = $blocks[0];

		$this->assertSame( 'core/heading', $block['blockName'] );
		$this->assertSame( 3, $block['attrs']['level'] );
		$this->assertStringContainsString( '<h3', $block['innerHTML'] );
		$this->assertStringContainsString( '</h3>', $block['innerHTML'] );
	}

	/**
	 * A list block must carry core/list-item inner blocks, not raw <li> text only.
	 *
	 * @test
	 */
	public function it_should_generate_list_blocks_with_list_item_children(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 1,
				'elements' => [ 'ul' ],
			]
		);

		$blocks = $this->parse_named_blocks( $content );

		$this->assertCount( 1, $blocks );

		$block = $blocks[0];

		$this->assertSame( 'core/list', $block['blockName'] );
		$this->assertNotEmpty( $block['innerBlocks'], 'List must have inner blocks.' );

		foreach ( $block['innerBlocks'] as $item ) {
			$this->assertSame( 'core/list-item', $item['blockName'] );
			$this->assertStringContainsString( '<li>', $item['innerHTML'] );
		}
	}

	/**
	 * WordPress stores list items in innerBlocks; innerHTML keeps only the wrapper.
	 *
	 * @test
	 */
	public function it_should_round_trip_list_markup(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 1,
				'elements' => [ 'ul', 'ol' ],
			]
		);

		foreach ( $this->parse_named_blocks( $content ) as $block ) {
			$this->assertMatchesRegularExpression( '/^<(?:ul|ol)[^>]*><\/(?:ul|ol)>$/', $block['innerHTML'] );
		}
	}

	/**
	 * Ordered lists set the ordered attribute and use ol markup.
	 *
	 * @test
	 */
	public function it_should_generate_ordered_list_blocks(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 1,
				'elements' => [ 'ol' ],
			]
		);

		$blocks = $this->parse_named_blocks( $content );
		$block  = $blocks[0];

		$this->assertSame( 'core/list', $block['blockName'] );
		$this->assertTrue( $block['attrs']['ordered'] );
		$this->assertStringContainsString( '<ol', $block['innerHTML'] );
	}

	/**
	 * A quote block wraps a core/paragraph inner block.
	 *
	 * @test
	 */
	public function it_should_generate_quote_blocks_with_inner_paragraphs(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 1,
				'elements' => [ 'blockquote' ],
			]
		);

		$blocks = $this->parse_named_blocks( $content );
		$block  = $blocks[0];

		$this->assertSame( 'core/quote', $block['blockName'] );
		$this->assertStringContainsString( '<blockquote', $content );

		$this->assertNotEmpty( $block['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $block['innerBlocks'][0]['blockName'] );
		$this->assertSame( '<blockquote></blockquote>', $block['innerHTML'], 'Quote innerHTML keeps only the wrapper.' );
	}

	/**
	 * Separator and More blocks produce valid self-contained blocks.
	 *
	 * @test
	 */
	public function it_should_generate_separator_and_more_blocks(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 1,
				'elements' => [ 'hr' ],
			]
		);
		$blocks = $this->parse_named_blocks( $content );

		$this->assertSame( 'core/separator', $blocks[0]['blockName'] );
		$this->assertStringContainsString( '<hr', $blocks[0]['innerHTML'] );

		$more_content = $faker->block_content(
			[
				'qty'      => 1,
				'elements' => [ '!--more--' ],
			]
		);
		$more_blocks  = $this->parse_named_blocks( $more_content );

		$this->assertSame( 'core/more', $more_blocks[0]['blockName'] );
		$this->assertStringContainsString( '<!--more-->', $more_content );
	}

	/**
	 * Legacy tags that have no native equivalent must not break generation.
	 *
	 * @test
	 */
	public function it_should_fallback_to_paragraphs_for_legacy_tags(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 4,
				'elements' => [ 'span', 'b', 'a', 'article', 'section' ],
			]
		);

		$blocks = $this->parse_named_blocks( $content );

		$this->assertNotEmpty( $blocks );
		$this->assertSame( 'core/paragraph', $blocks[0]['blockName'] );
	}

	/**
	 * An empty tag selection (the form submits '') falls back to the default block set.
	 *
	 * @test
	 */
	public function it_should_use_default_blocks_for_an_empty_selection(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 3,
				'elements' => [ '' ],
			]
		);

		$this->assertStringContainsString( '<!-- wp:', $content );
		$this->assertNotEmpty( $this->parse_named_blocks( $content ) );
	}

	/**
	 * Block options: alignment, text color and drop cap.
	 *
	 * @test
	 */
	public function it_should_respect_block_options(): void {
		$faker   = $this->make_generator();
		$content = $faker->block_content(
			[
				'qty'      => 1,
				'elements' => [ 'p' ],
				'attr'     => [
					'dropCap' => true,
					'align'   => 'center',
				],
			]
		);

		$block = $this->parse_named_blocks( $content )[0];

		$this->assertSame( 'core/paragraph', $block['blockName'] );
		$this->assertTrue( $block['attrs']['dropCap'] );
		$this->assertSame( 'center', $block['attrs']['align'] );
		$this->assertStringContainsString( 'has-text-align-center', $block['innerHTML'] );
		$this->assertStringContainsString( 'has-drop-cap', $block['innerHTML'] );
	}

	/**
	 * A quantity of zero produces no blocks rather than an error.
	 *
	 * @test
	 */
	public function it_should_return_empty_string_for_zero_quantity(): void {
		$faker = $this->make_generator();

		$this->assertSame( '', $faker->block_content( [ 'qty' => 0 ] ) );
	}
}
