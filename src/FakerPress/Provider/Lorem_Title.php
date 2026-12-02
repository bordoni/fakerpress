<?php
/**
 * Recognizes the post titles FakerPress generates.
 *
 * @since 0.11.0
 *
 * @package FakerPress
 */

namespace FakerPress\Provider;

use FakerPress\ThirdParty\Faker\Provider\Lorem;

/**
 * Tells a generated post title from one a person wrote, using the word list Faker builds it from.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Provider
 */
final class Lorem_Title extends Lorem {
	/**
	 * Whether a title is one `WP_Post::post_title()` could have made in any release before 0.11.0.
	 *
	 * Those titles are always a five-word `sentence()`, which Faker varies between four and eight words.
	 *
	 * @since 0.11.0
	 *
	 * @param string $title Post title.
	 *
	 * @return bool
	 */
	public static function matches( string $title ): bool {
		$words = explode( ' ', lcfirst( $title ) );
		$count = count( $words );

		return $count >= 4 && $count <= 8 && array_diff( $words, self::$wordList ) === []; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Faker's property.
	}
}
