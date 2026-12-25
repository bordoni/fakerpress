<?php
/**
 * Faker provider for Gutenberg block content.
 *
 * @package FakerPress
 */

namespace FakerPress\Provider;

use FakerPress\ThirdParty\Faker\Provider\Base;
use FakerPress\Utils;
use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Generates post content as native block editor blocks instead of raw HTML.
 *
 * Each supported HTML tag maps to a WordPress core block built as a full block array
 * (attributes, inner blocks, inner HTML and inner content) and stored through
 * serialize_blocks(), so the editor opens it as stock blocks instead of a Classic block.
 *
 * @since 0.11.0
 */
class Blocks extends Base {
	/**
	 * Block types to pick from when none are requested.
	 *
	 * Images are opt-in: each one downloads an attachment through the image providers,
	 * which would slow down every request that did not ask for them.
	 *
	 * @since 0.11.0
	 *
	 * @var string[]
	 */
	private const DEFAULT_ELEMENTS = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'p', 'blockquote' ];

	/**
	 * Maps a supported HTML tag name to the Gutenberg block it generates.
	 *
	 * @since 0.11.0
	 *
	 * @var array<string, string>
	 */
	private const BLOCK_NAMES = [
		'h1'         => 'core/heading',
		'h2'         => 'core/heading',
		'h3'         => 'core/heading',
		'h4'         => 'core/heading',
		'h5'         => 'core/heading',
		'h6'         => 'core/heading',
		'p'          => 'core/paragraph',
		'ul'         => 'core/list',
		'ol'         => 'core/list',
		'blockquote' => 'core/quote',
		'img'        => 'core/image',
		'hr'         => 'core/separator',
		'!--more--'  => 'core/more',
	];

	/**
	 * Heading levels the block list can sample for a `core/heading` request.
	 *
	 * @since 0.11.0
	 *
	 * @var string[]
	 */
	private const HEADING_ELEMENTS = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ];

	/**
	 * Text alignments the editor supports on headings and paragraphs.
	 *
	 * @since 0.11.0
	 *
	 * @var string[]
	 */
	private const TEXT_ALIGNMENTS = [ 'left', 'center', 'right' ];

	/**
	 * Fallback palette when the active theme or WordPress version exposes no colors.
	 *
	 * @since 0.11.0
	 *
	 * @var string[]
	 */
	private const FALLBACK_COLORS = [ 'black', 'white' ];

	/**
	 * HTML provider used for inline formatting and image attachments.
	 *
	 * @since 0.11.0
	 *
	 * @var HTML
	 */
	private HTML $html;

	/**
	 * Sets up the provider and registers the Internet, HTML and image providers it relies on.
	 *
	 * @since 0.11.0
	 *
	 * @param \FakerPress\ThirdParty\Faker\Generator $generator Faker generator this provider is added to.
	 */
	public function __construct( \FakerPress\ThirdParty\Faker\Generator $generator ) {
		parent::__construct( $generator );

		$this->html = new HTML( $generator );
		$this->generator->addProvider( $this->html );
	}

	/**
	 * The HTML tag names accepted by the `elements` argument.
	 *
	 * @since 0.11.0
	 *
	 * @return string[]
	 */
	public static function get_supported_elements(): array {
		return array_keys( self::BLOCK_NAMES );
	}

	/**
	 * Generates post content as serialized Gutenberg blocks.
	 *
	 * @since 0.11.0
	 *
	 * @param array $args {
	 *     Optional. Generation arguments.
	 *
	 *     @type int[]|int $qty      Number of blocks, or a [ min, max ] range. Default [ 5, 15 ].
	 *     @type string[]  $elements HTML tag names (`p`, `h2`, `ul`, `blockquote`, `img`, `hr`,
	 *                              `!--more--`). Default all but images. Legacy-only tags fall
	 *                              back to paragraphs.
	 *     @type string[]  $sources  Image provider IDs to pick from when an image is generated.
	 *     @type array     $attr     Optional block options: `align` (center, wide or full),
	 *                              `textColor` (a theme palette slug), `dropCap` (bool), `level`
	 *                              (heading level).
	 * }
	 *
	 * @return string Serialized block markup for `post_content`.
	 */
	public function block_content( array $args = [] ): string {
		return implode( "\n\n", array_filter( $this->block_elements( $args ) ) );
	}

	/**
	 * Generates a list of random blocks, each one as serialized Gutenberg markup.
	 *
	 * Headings never follow each other or close the content, lists are not repeated within two
	 * blocks, and a More block is added once around the middle when `elements` allows it.
	 *
	 * @since 0.11.0
	 *
	 * @param array $args Same arguments as block_content().
	 *
	 * @return array<int, string> The serialized markup of each block.
	 */
	public function block_elements( array $args = [] ): array {
		return array_map( 'serialize_block', $this->build_blocks( $args ) );
	}

	/**
	 * Builds the random list of block arrays that block_elements() serializes.
	 *
	 * @since 0.11.0
	 *
	 * @param array $args Same arguments as block_content().
	 *
	 * @return array<int, array<string, mixed>> Parsed blocks, ready for serialize_blocks().
	 */
	private function build_blocks( array $args ): array {
		$defaults = [
			'qty'      => [ 5, 15 ],
			'elements' => self::DEFAULT_ELEMENTS,
			'attr'     => [],
		];
		$args     = wp_parse_args( $args, $defaults );

		$requested = array_filter( array_map( 'trim', (array) $args['elements'] ) );
		$requested = $this->normalize_elements( $requested );

		$qty = max( 0, (int) make( Utils::class )->get_qty_from_range( $args['qty'] ) );

		$min_to_more = ( $qty / 2 ) - $this->generator->numberBetween( 0, max( (int) floor( $qty / 2 ), 1 ) );
		$max_to_more = ( $qty / 2 ) + $this->generator->numberBetween( 0, max( (int) floor( $qty / 2 ), 1 ) );

		$blocks         = [];
		$previous       = null;
		$recent         = [];
		$did_more_block = false;

		for ( $i = 0; $i < $qty; $i++ ) {
			$candidates = $requested;

			// No two headings in a row, and never close the content with one.
			if ( null !== $previous && in_array( $previous, self::HEADING_ELEMENTS, true ) ) {
				$candidates = array_diff( $candidates, self::HEADING_ELEMENTS );
			}
			if ( $qty - 1 === $i ) {
				$candidates = array_diff( $candidates, self::HEADING_ELEMENTS );
			}

			// Lists are not repeated within two blocks.
			if ( $i > 1 && ( in_array( $recent[ $i - 1 ], [ 'ul', 'ol' ], true ) || in_array( $recent[ $i - 2 ], [ 'ul', 'ol' ], true ) ) ) {
				$candidates = array_diff( $candidates, [ 'ul', 'ol' ] );
			}

			$candidates = array_values( $candidates );

			// An exhausted restriction (only headings, or only lists, at the last slot) becomes a paragraph.
			$element = [] === $candidates ? 'p' : (string) $this->generator->randomElement( $candidates );

			$recent[] = $element;
			$previous = $element;

			if ( '!--more--' === $element ) {
				$blocks[]       = $this->build_block( '!--more--', [], $args );
				$did_more_block = true;
				continue;
			}

			$blocks[] = $this->build_block( $element, (array) $args['attr'], $args );

			if (
				! $did_more_block
				&& $qty > 2
				&& in_array( '!--more--', $requested, true )
				&& $i >= $min_to_more
				&& $i <= $max_to_more
			) {
				$blocks[]       = $this->build_block( '!--more--', [], $args );
				$did_more_block = true;
				$recent[]       = '!--more--';
			}
		}

		return $blocks;
	}

	/**
	 * Normalizes the requested element names to the supported ones.
	 *
	 * Accepts plain tag names, `core/...` block names, and the `heading` and `list` umbrellas;
	 * anything unsupported is dropped, with the default set as the fallback.
	 *
	 * @since 0.11.0
	 *
	 * @param string[] $elements Requested element names.
	 *
	 * @return string[]
	 */
	private function normalize_elements( array $elements ): array {
		if ( [] === $elements ) {
			return self::DEFAULT_ELEMENTS;
		}

		$normalized = [];

		foreach ( $elements as $element ) {
			$element = strtolower( $element );

			if ( 'heading' === $element ) {
				$normalized = array_merge( $normalized, self::HEADING_ELEMENTS );
				continue;
			}

			if ( 'list' === $element ) {
				$normalized[] = 'ul';
				$normalized[] = 'ol';
				continue;
			}

			if ( str_starts_with( $element, 'core/' ) ) {
				$tag = array_search( $element, self::BLOCK_NAMES, true );
				if ( false === $tag ) {
					continue;
				}
				$element = (string) $tag;
			}

			if ( ! isset( self::BLOCK_NAMES[ $element ] ) ) {
				continue;
			}

			$normalized[] = $element;
		}

		$normalized = array_values( array_unique( $normalized ) );

		// A request full of legacy-only tags (span, b, article...) has no block equivalents; use paragraphs.
		return [] === $normalized ? [ 'p' ] : $normalized;
	}

	/**
	 * Builds one block array with its attributes, inner content and inner blocks.
	 *
	 * @since 0.11.0
	 *
	 * @param string $element Supported element name, see BLOCK_NAMES.
	 * @param array  $attr    Optional block options: align, textColor, dropCap, level.
	 * @param array  $args    Generation arguments, `sources` picks the image providers.
	 *
	 * @return array<string, mixed>
	 */
	private function build_block( string $element, array $attr = [], array $args = [] ): array {
		$block_name = self::BLOCK_NAMES[ $element ] ?? 'core/paragraph';

		switch ( $block_name ) {
			case 'core/heading':
				return $this->build_heading( $element, $attr );

			case 'core/list':
				return $this->build_list( $element, $attr );

			case 'core/quote':
				return $this->build_quote( $attr );

			case 'core/image':
				return $this->build_image( $attr, (array) ( $args['sources'] ?? [] ) );

			case 'core/separator':
				return [
					'blockName'    => 'core/separator',
					'attrs'        => [],
					'innerBlocks'  => [],
					'innerHTML'    => '<hr class="wp-block-separator has-alpha-channel-opacity"/>',
					'innerContent' => [ '<hr class="wp-block-separator has-alpha-channel-opacity"/>' ],
				];

			case 'core/more':
				return [
					'blockName'    => 'core/more',
					'attrs'        => [],
					'innerBlocks'  => [],
					'innerHTML'    => '<!--more-->',
					'innerContent' => [ '<!--more-->' ],
				];

			default:
				return $this->build_paragraph( $attr );
		}
	}

	/**
	 * Builds a paragraph block with random inline formatting.
	 *
	 * @since 0.11.0
	 *
	 * @param array $attr Optional block options: align, textColor, dropCap.
	 *
	 * @return array<string, mixed>
	 */
	private function build_paragraph( array $attr = [] ): array {
		$text = $this->html->random_apply_element(
			'a',
			$this->generator->numberBetween( 0, 10 ),
			$this->generator->paragraph( $this->generator->numberBetween( 2, 40 ) )
		);
		$text = $this->escape_generated( $this->maybe_apply_inline( (string) $text ) );

		$attrs = $this->text_attributes( $attr );

		if ( ! empty( $attr['dropCap'] ) ) {
			$attrs['dropCap'] = true;
		}

		$inner_html = '<p' . $this->text_class_attr( $attrs ) . '>' . $text . '</p>';

		return $this->make_block( 'core/paragraph', $attrs, [], [ $inner_html ], $inner_html );
	}

	/**
	 * Builds a heading block, keeping the requested level (h1 to h6) as the `level` attribute.
	 *
	 * @since 0.11.0
	 *
	 * @param string $element Heading tag name (h1 to h6).
	 * @param array  $attr    Optional block options: align, textColor, level.
	 *
	 * @return array<string, mixed>
	 */
	private function build_heading( string $element, array $attr = [] ): array {
		$level = ! empty( $attr['level'] ) ? absint( $attr['level'] ) : (int) substr( $element, 1 );
		$level = in_array( $level, [ 1, 2, 3, 4, 5, 6 ], true ) ? $level : 2;

		$text = rtrim( $this->generator->text( $this->generator->numberBetween( 30, 90 ) ), '.' );

		$attrs = array_merge( [ 'level' => $level ], $this->text_attributes( $attr ) );

		$tag        = 'h' . $level;
		$inner_html = sprintf( '<%s%s>%s</%s>', $tag, $this->text_class_attr( $attrs ), esc_html( $text ), $tag );

		return $this->make_block( 'core/heading', $attrs, [], [ $inner_html ], $inner_html );
	}

	/**
	 * Builds an ordered or unordered list block with core/list-item inner blocks.
	 *
	 * @since 0.11.0
	 *
	 * @param string $element `ul` or `ol`.
	 * @param array  $attr    Optional block options: textColor.
	 *
	 * @return array<string, mixed>
	 */
	private function build_list( string $element, array $attr = [] ): array {
		$ordered  = 'ol' === $element;
		$tag      = $ordered ? 'ol' : 'ul';
		$item_qty = $this->generator->numberBetween( 1, 8 );

		$attrs = $this->text_attributes( $attr );

		if ( $ordered ) {
			$attrs['ordered'] = true;
		}

		$items_html    = '';
		$items         = [];
		$inner_content = [];

		for ( $i = 0; $i < $item_qty; $i++ ) {
			$text = esc_html( rtrim( $this->generator->text( $this->generator->numberBetween( 10, 60 ) ), '.' ) );

			$items_html     .= '<li>' . $text . '</li>';
			$items[]         = $this->make_block( 'core/list-item', [], [], [ '<li>' . $text . '</li>' ], '<li>' . $text . '</li>' );
			$inner_content[] = $i === 0 ? '<' . $tag . $this->text_class_attr( $attrs ) . '>' : '';
			$inner_content[] = null;
		}
		$inner_content[] = '</' . $tag . '>';

		// WordPress's parser keeps only the wrapper in innerHTML; the items live in innerBlocks.
		$inner_html = '<' . $tag . $this->text_class_attr( $attrs ) . '></' . $tag . '>';

		return $this->make_block( 'core/list', $attrs, $items, $inner_content, $inner_html );
	}

	/**
	 * Builds a quote block with a core/paragraph inner block.
	 *
	 * The block delimiters go around the wrapper's inner text: the opening tag of the wrapper
	 * lives in innerHTML, the inner block's own serialized markup is interleaved where innerContent
	 * lists null. serialize_block() puts that back together.
	 *
	 * @since 0.11.0
	 *
	 * @param array $attr Optional block options: align, textColor.
	 *
	 * @return array<string, mixed>
	 */
	private function build_quote( array $attr = [] ): array {
		$text = esc_html( $this->generator->paragraph( $this->generator->numberBetween( 1, 3 ) ) );

		$attrs = $this->text_attributes( $attr );

		$paragraph = $this->make_block( 'core/paragraph', [], [], [ '<p>' . $text . '</p>' ], '<p>' . $text . '</p>' );

		$inner_open    = '<blockquote' . $this->text_class_attr( $attrs ) . '>';
		$inner_html    = $inner_open . '</blockquote>';
		$inner_content = [ $inner_open, null, '</blockquote>' ];

		return $this->make_block( 'core/quote', $attrs, [ $paragraph ], $inner_content, $inner_html );
	}

	/**
	 * Builds an image block from an attachment URL.
	 *
	 * Falls back to a paragraph when the image could not be created, so a failed provider
	 * never leaves the post with a broken image block.
	 *
	 * @since 0.11.0
	 *
	 * @param array    $attr    Optional block options: align (center, wide or full).
	 * @param string[] $sources Image provider IDs to pick from.
	 *
	 * @return array<string, mixed>
	 */
	private function build_image( array $attr = [], array $sources = [] ): array {
		if ( [] === $sources ) {
			$sources = [ Image\Placeholder::ID, Image\LoremPicsum::ID ];
		}

		$url = $this->html->get_img_src( $sources );

		if ( is_wp_error( $url ) || ! is_string( $url ) || '' === $url ) {
			return $this->build_paragraph( $attr );
		}

		$alt = rtrim( $this->generator->sentence( $this->generator->numberBetween( 6, 12 ) ), '.' );

		$attrs = [];
		if ( ! empty( $attr['align'] ) && in_array( $attr['align'], [ 'center', 'wide', 'full' ], true ) ) {
			$attrs['align'] = $attr['align'];
		}
		if ( '' !== $alt ) {
			$attrs['alt'] = $alt;
		}

		$classes = [ 'wp-block-image' ];
		if ( isset( $attrs['align'] ) ) {
			$classes[] = 'align' . $attrs['align'];
		}

		$inner_html = sprintf(
			'<figure class="%s"><img src="%s" alt="%s"/></figure>',
			esc_attr( implode( ' ', $classes ) ),
			esc_url( $url ),
			esc_attr( $alt )
		);

		return $this->make_block( 'core/image', $attrs, [], [ $inner_html ], $inner_html );
	}

	/**
	 * Assembles a block array in the shape parse_blocks() returns and serialize_blocks() expects.
	 *
	 * @since 0.11.0
	 *
	 * @param string                  $name          Block name, e.g. `core/paragraph`.
	 * @param array                   $attrs         Block attributes.
	 * @param array                   $inner_blocks  Inner block arrays.
	 * @param array<int, string|null> $inner_content Strings and null, interleaved with the inner blocks.
	 * @param string                  $inner_html    The block's raw inner HTML.
	 *
	 * @return array<string, mixed>
	 */
	private function make_block( string $name, array $attrs, array $inner_blocks, array $inner_content, string $inner_html ): array {
		return [
			'blockName'    => $name,
			'attrs'        => $attrs,
			'innerBlocks'  => $inner_blocks,
			'innerHTML'    => $inner_html,
			'innerContent' => $inner_content,
		];
	}

	/**
	 * Picks up the align and textColor attributes shared by heading, paragraph and quote blocks.
	 *
	 * Colors are restricted to the slugs the active theme or WordPress palette exposes. Unknown
	 * names are dropped rather than turned into a class the editor would not recognize.
	 *
	 * @since 0.11.0
	 *
	 * @param array $attr Optional block options: align, textColor.
	 *
	 * @return array<string, string>
	 */
	private function text_attributes( array $attr ): array {
		$attrs = [];

		if ( ! empty( $attr['align'] ) && in_array( $attr['align'], self::TEXT_ALIGNMENTS, true ) ) {
			$attrs['align'] = $attr['align'];
		}

		if ( ! empty( $attr['textColor'] ) && in_array( $attr['textColor'], $this->get_color_slugs(), true ) ) {
			$attrs['textColor'] = $attr['textColor'];
		}

		return $attrs;
	}

	/**
	 * Reads the color slugs from the theme and WordPress default palette, with a fallback.
	 *
	 * @since 0.11.0
	 *
	 * @return string[]
	 */
	private function get_color_slugs(): array {
		$settings = [];

		if ( function_exists( 'wp_get_global_settings' ) ) {
			$settings = wp_get_global_settings( [ 'color', 'palette' ] );
		}

		$slugs = [];

		foreach ( [ 'theme', 'default', 'custom' ] as $origin ) {
			foreach ( (array) ( $settings[ $origin ] ?? [] ) as $color ) {
				if ( is_array( $color ) && ! empty( $color['slug'] ) ) {
					$slugs[] = (string) $color['slug'];
				}
			}
		}

		$slugs = array_values( array_unique( $slugs ) );

		return [] !== $slugs ? $slugs : self::FALLBACK_COLORS;
	}

	/**
	 * Formats the class attribute the editor expects in saved text block markup.
	 *
	 * @since 0.11.0
	 *
	 * @param array $attrs Block attributes: align, textColor, dropCap.
	 *
	 * @return string `' class="..."'` or an empty string when no attribute produces a class.
	 */
	private function text_class_attr( array $attrs ): string {
		$classes = [];

		if ( ! empty( $attrs['align'] ) ) {
			$classes[] = 'has-text-align-' . $attrs['align'];
		}

		if ( ! empty( $attrs['textColor'] ) ) {
			$classes[] = 'has-text-color';
			$classes[] = 'has-' . $attrs['textColor'] . '-color';
		}

		if ( ! empty( $attrs['dropCap'] ) ) {
			$classes[] = 'has-drop-cap';
		}

		if ( [] === $classes ) {
			return '';
		}

		return ' class="' . esc_attr( implode( ' ', $classes ) ) . '"';
	}

	/**
	 * Wraps part of a text in an `<em>`, `<strong>` or `<code>` on some of the blocks.
	 *
	 * @since 0.11.0
	 *
	 * @param string $text Text to decorate.
	 *
	 * @return string
	 */
	private function maybe_apply_inline( string $text ): string {
		if ( $this->generator->numberBetween( 0, 100 ) > 35 ) {
			return $text;
		}

		$element = $this->generator->randomElement( [ 'strong', 'em', 'code' ] );

		return (string) $this->html->random_apply_element( $element, $this->generator->numberBetween( 1, 3 ), $text );
	}

	/**
	 * Escapes random text while keeping the inline tags the generator itself produced.
	 *
	 * Lorem output is plain text, so anything that looks like markup in it must not reach post content.
	 *
	 * @since 0.11.0
	 *
	 * @param string $text Text with optional generated inline tags.
	 *
	 * @return string
	 */
	private function escape_generated( string $text ): string {
		$text = esc_html( $text );

		$text = str_replace(
			[ '&lt;strong&gt;', '&lt;/strong&gt;', '&lt;em&gt;', '&lt;/em&gt;', '&lt;code&gt;', '&lt;/code&gt;' ],
			[ '<strong>', '</strong>', '<em>', '</em>', '<code>', '</code>' ],
			$text
		);

		// Anchor tags come with href and title attributes from random_apply_element(); restore those too.
		return (string) preg_replace_callback(
			'/&lt;a (.*?)&gt;(.*?)&lt;\/a&gt;/s',
			static function ( $matches ) {
				$attr  = html_entity_decode( $matches[1], ENT_QUOTES, get_bloginfo( 'charset' ) );
				$href  = '';
				$title = '';

				if ( preg_match( '/href="([^"]*)"/', $attr, $m ) ) {
					$href = esc_url( $m[1] );
				}
				if ( preg_match( '/title="([^"]*)"/', $attr, $m ) ) {
					$title = esc_attr( $m[1] );
				}

				if ( '' === $href ) {
					return $matches[2];
				}

				return '<a href="' . $href . '"' . ( '' !== $title ? ' title="' . $title . '"' : '' ) . '>' . $matches[2] . '</a>';
			},
			$text
		);
	}
}
