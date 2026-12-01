<?php
/**
 * Locale helpers for FakerPress.
 *
 * @package FakerPress
 */

namespace FakerPress;

/**
 * Returns the Faker locales FakerPress can generate content in.
 *
 * Only locales whose Faker data shipped with the plugin build are listed, so a build
 * that strips a locale folder never offers it in the forms or accepts it over REST.
 *
 * @since 0.11.0
 *
 * @return array<string,string> Locale code => translated label.
 */
function get_available_locales(): array {
	$locales = [
		'en_US' => __( 'English (United States)', 'fakerpress' ),
		'fr_FR' => __( 'French (France)', 'fakerpress' ),
		'de_DE' => __( 'German (Germany)', 'fakerpress' ),
		'es_ES' => __( 'Spanish (Spain)', 'fakerpress' ),
		'pt_BR' => __( 'Portuguese (Brazil)', 'fakerpress' ),
		'it_IT' => __( 'Italian (Italy)', 'fakerpress' ),
		'nl_NL' => __( 'Dutch (Netherlands)', 'fakerpress' ),
		'ja_JP' => __( 'Japanese (Japan)', 'fakerpress' ),
		'zh_CN' => __( 'Chinese (Simplified, China)', 'fakerpress' ),
		'ru_RU' => __( 'Russian (Russia)', 'fakerpress' ),
	];

	return array_filter(
		$locales,
		static fn( $code ) => class_exists( 'FakerPress\\ThirdParty\\Faker\\Provider\\' . $code . '\\Person' ),
		ARRAY_FILTER_USE_KEY
	);
}
