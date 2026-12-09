<?php
/**
 * Recognizes the post titles and bodies FakerPress generates.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Provider;

use FakerPress\ThirdParty\Faker\Provider\Lorem;

defined( 'ABSPATH' ) || exit;

/**
 * Tells generated post text from text a person wrote, using the word list Faker builds it from.
 *
 * Every release before 0.11.0 took titles and bodies from that list only, whatever the options.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Provider
 */
final class Lorem_Text extends Lorem {
	/**
	 * Whether a title is one `WP_Post::post_title()` could have made.
	 *
	 * Those titles are always a five-word `sentence()`, which Faker varies between four and eight words.
	 *
	 * @since 0.11.0
	 *
	 * @param string $title Post title.
	 *
	 * @return bool
	 */
	public static function matches_title( string $title ): bool {
		return preg_match( '/^[A-Z][a-z]*(?: [a-z]+){3,7}$/D', $title ) && self::only_has_list_words( $title );
	}

	/**
	 * Whether a whole post body could have come from `WP_Post::post_content()`, markup included.
	 *
	 * Only tags with the attributes `HTML::element()` writes count, in any order, so an image, embed or block
	 * someone added makes the body theirs. A body without any text does not match either: it shows nothing either way.
	 *
	 * @since 0.11.0
	 *
	 * @param string $content Post content, HTML or plain text.
	 *
	 * @return bool
	 */
	public static function matches_body( string $content ): bool {
		$names = implode( '|', array_diff( array_merge( ...array_values( HTML::$sets ) ), [ 'a', 'img' ] ) );
		$uuid  = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}'; // Every image FakerPress downloads is named with one.
		$tags  = [
			'#<(?:' . $names . ')>|</(?:' . $names . '|a)>#',
			// The attributes match in any order: WordPress 7.2 sorts them by name when it saves.
			'#<a(?=[^>]* title="([^">]*)")(?=[^>]* href=")(?: (?:title|href)="[^">]*"){2}>#',
			'#<img(?=(?:[^>]* alt="([^">]*)")?)(?: (?:class="align(?:center|left|right)"|alt="[^">]*"|src="[^">]*/' . $uuid . '(?:-scaled)?\.[a-z]+")){0,3}>#',
		];

		// Link titles and alt texts are generated too, so they stay in the text. Any other markup fails the word check.
		return self::only_has_list_words( (string) preg_replace( $tags, ' $1 ', $content ) );
	}

	/**
	 * Whether a text is one or more of Faker's words and nothing else, like the names `WP_Term::name()` makes.
	 *
	 * @since 0.11.1
	 *
	 * @param string $text Text to check, such as a term name.
	 *
	 * @return bool
	 */
	public static function matches_words( string $text ): bool {
		return preg_match( '/^[A-Za-z ]+$/D', $text ) && self::only_has_list_words( $text );
	}

	/**
	 * Whether a text has words, and all of them are in Faker's list.
	 *
	 * @since 0.11.0
	 *
	 * @param string $text Text to check.
	 *
	 * @return bool
	 */
	private static function only_has_list_words( string $text ): bool {
		$words = preg_split( '/[\s.]+/', strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );

		return $words && array_diff( $words, self::$wordList ) === []; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Faker's property.
	}
}
