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
		$count = count( explode( ' ', $title ) );

		return $count >= 4 && $count <= 8 && ucfirst( $title ) === $title && self::only_has_list_words( $title );
	}

	/**
	 * Whether all the text in a post body could have come from `WP_Post::post_content()`.
	 *
	 * A body without any text, such as a lone image, does not match: it shows nothing either way.
	 *
	 * @since 0.11.0
	 *
	 * @param string $content Post content, HTML or plain text.
	 *
	 * @return bool
	 */
	public static function matches_body( string $content ): bool {
		// List items follow each other without a space, so tags become one instead of being stripped.
		return self::only_has_list_words( (string) preg_replace( '/<[^>]*>/', ' ', $content ) );
	}

	/**
	 * Whether a text has words, and all of them are in Faker's list.
	 *
	 * @since 0.11.0
	 *
	 * @param string $text Text without HTML.
	 *
	 * @return bool
	 */
	private static function only_has_list_words( string $text ): bool {
		$words = preg_split( '/[\s.]+/', strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );

		return $words && array_diff( $words, self::$wordList ) === []; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Faker's property.
	}
}
