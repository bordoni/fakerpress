<?php
/**
 * Faker provider for lorem ipsum text.
 *
 * @package FakerPress
 */

namespace FakerPress\Provider\Text;

use FakerPress\ThirdParty\Faker\Provider\Base as Faker_Base;

defined( 'ABSPATH' ) || exit;

/**
 * Generates lorem ipsum words, sentences, paragraphs and text, following Faker's Lorem provider API.
 */
class Base extends Faker_Base {
	/**
	 * Latin words the generated text is built from.
	 *
	 * @var string[]
	 */
	public static $wordList = [ // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase -- Faker-compatible public property, subclasses and callers use this name.
		'alias',
		'consequatur',
		'aut',
		'perferendis',
		'sit',
		'voluptatem',
		'accusantium',
		'doloremque',
		'aperiam',
		'eaque',
		'ipsa',
		'quae',
		'ab',
		'illo',
		'inventore',
		'veritatis',
		'et',
		'quasi',
		'architecto',
		'beatae',
		'vitae',
		'dicta',
		'sunt',
		'explicabo',
		'aspernatur',
		'aut',
		'odit',
		'aut',
		'fugit',
		'sed',
		'quia',
		'consequuntur',
		'magni',
		'dolores',
		'eos',
		'qui',
		'ratione',
		'voluptatem',
		'sequi',
		'nesciunt',
		'neque',
		'dolorem',
		'ipsum',
		'quia',
		'dolor',
		'sit',
		'amet',
		'consectetur',
		'adipisci',
		'velit',
		'sed',
		'quia',
		'non',
		'numquam',
		'eius',
		'modi',
		'tempora',
		'incidunt',
		'ut',
		'labore',
		'et',
		'dolore',
		'magnam',
		'aliquam',
		'quaerat',
		'voluptatem',
		'ut',
		'enim',
		'ad',
		'minima',
		'veniam',
		'quis',
		'nostrum',
		'exercitationem',
		'ullam',
		'corporis',
		'nemo',
		'enim',
		'ipsam',
		'voluptatem',
		'quia',
		'voluptas',
		'sit',
		'suscipit',
		'laboriosam',
		'nisi',
		'ut',
		'aliquid',
		'ex',
		'ea',
		'commodi',
		'consequatur',
		'quis',
		'autem',
		'vel',
		'eum',
		'iure',
		'reprehenderit',
		'qui',
		'in',
		'ea',
		'voluptate',
		'velit',
		'esse',
		'quam',
		'nihil',
		'molestiae',
		'et',
		'iusto',
		'odio',
		'dignissimos',
		'ducimus',
		'qui',
		'blanditiis',
		'praesentium',
		'laudantium',
		'totam',
		'rem',
		'voluptatum',
		'deleniti',
		'atque',
		'corrupti',
		'quos',
		'dolores',
		'et',
		'quas',
		'molestias',
		'excepturi',
		'sint',
		'occaecati',
		'cupiditate',
		'non',
		'provident',
		'sed',
		'ut',
		'perspiciatis',
		'unde',
		'omnis',
		'iste',
		'natus',
		'error',
		'similique',
		'sunt',
		'in',
		'culpa',
		'qui',
		'officia',
		'deserunt',
		'mollitia',
		'animi',
		'id',
		'est',
		'laborum',
		'et',
		'dolorum',
		'fuga',
		'et',
		'harum',
		'quidem',
		'rerum',
		'facilis',
		'est',
		'et',
		'expedita',
		'distinctio',
		'nam',
		'libero',
		'tempore',
		'cum',
		'soluta',
		'nobis',
		'est',
		'eligendi',
		'optio',
		'cumque',
		'nihil',
		'impedit',
		'quo',
		'porro',
		'quisquam',
		'est',
		'qui',
		'minus',
		'id',
		'quod',
		'maxime',
		'placeat',
		'facere',
		'possimus',
		'omnis',
		'voluptas',
		'assumenda',
		'est',
		'omnis',
		'dolor',
		'repellendus',
		'temporibus',
		'autem',
		'quibusdam',
		'et',
		'aut',
		'consequatur',
		'vel',
		'illum',
		'qui',
		'dolorem',
		'eum',
		'fugiat',
		'quo',
		'voluptas',
		'nulla',
		'pariatur',
		'at',
		'vero',
		'eos',
		'et',
		'accusamus',
		'officiis',
		'debitis',
		'aut',
		'rerum',
		'necessitatibus',
		'saepe',
		'eveniet',
		'ut',
		'et',
		'voluptates',
		'repudiandae',
		'sint',
		'et',
		'molestiae',
		'non',
		'recusandae',
		'itaque',
		'earum',
		'rerum',
		'hic',
		'tenetur',
		'a',
		'sapiente',
		'delectus',
		'ut',
		'aut',
		'reiciendis',
		'voluptatibus',
		'maiores',
		'doloribus',
		'asperiores',
		'repellat',
	];

	// phpcs:disable WordPress.NamingConventions.ValidVariableName -- Faker-compatible public API: $wordList and the camelCase parameters mirror Faker's Lorem provider, renaming them breaks overrides and named arguments.

	/**
	 * Picks a random word from the word list.
	 *
	 * @example 'Lorem'
	 *
	 * @return string The word.
	 */
	public static function word() {
		return static::randomElement( static::$wordList );
	}

	/**
	 * Generate an array of random words
	 *
	 * @example [ 'Lorem', 'ipsum', 'dolor' ]
	 * @param integer $nb     How many words to return.
	 * @param bool    $asText If true the words are returned as one space-separated string.
	 * @return array|string
	 */
	public static function words( $nb = 3, $asText = false ) {
		$words = [];
		for ( $i = 0; $i < $nb; $i++ ) {
			$words[] = static::word();
		}

		return $asText ? join( ' ', $words ) : $words;
	}

	/**
	 * Generate a random sentence
	 *
	 * @example 'Lorem ipsum dolor sit amet.'
	 * @param integer $nbWords         Around how many words the sentence should contain.
	 * @param boolean $variableNbWords Set to false if you want exactly $nbWords returned,
	 *                                 otherwise $nbWords may vary by +/-40% with a minimum of 1.
	 * @return string
	 */
	public static function sentence( $nbWords = 6, $variableNbWords = true ) {
		if ( $nbWords <= 0 ) {
			return '';
		}
		if ( $variableNbWords ) {
			$nbWords = self::randomize_nb_elements( $nbWords );
		}

		$words    = static::words( $nbWords );
		$words[0] = ucwords( $words[0] );

		return join( ' ', $words ) . '.';
	}

	/**
	 * Generate an array of sentences
	 *
	 * @example [ 'Lorem ipsum dolor sit amet.', 'Consectetur adipisicing eli.' ]
	 * @param integer $nb     How many sentences to return.
	 * @param bool    $asText If true the sentences are returned as one string.
	 * @return array|string
	 */
	public static function sentences( $nb = 3, $asText = false ) {
		$sentences = [];
		for ( $i = 0; $i < $nb; $i++ ) {
			$sentences[] = static::sentence();
		}

		return $asText ? join( ' ', $sentences ) : $sentences;
	}

	/**
	 * Generate a single paragraph
	 *
	 * @example 'Sapiente sunt omnis. Ut pariatur ad autem ducimus et. Voluptas rem voluptas sint modi dolorem amet.'
	 * @param integer $nbSentences         Around how many sentences the paragraph should contain.
	 * @param boolean $variableNbSentences Set to false if you want exactly $nbSentences returned,
	 *                                     otherwise $nbSentences may vary by +/-40% with a minimum of 1.
	 * @return string
	 */
	public static function paragraph( $nbSentences = 3, $variableNbSentences = true ) {
		if ( $nbSentences <= 0 ) {
			return '';
		}
		if ( $variableNbSentences ) {
			$nbSentences = self::randomize_nb_elements( $nbSentences );
		}

		return join( ' ', static::sentences( $nbSentences ) );
	}

	/**
	 * Generate an array of paragraphs
	 *
	 * @example [ $paragraph1, $paragraph2, $paragraph3 ]
	 * @param integer $nb     How many paragraphs to return.
	 * @param bool    $asText If true the paragraphs are returned as one string, separated by two newlines.
	 * @return array|string
	 */
	public static function paragraphs( $nb = 3, $asText = false ) {
		$paragraphs = [];
		for ( $i = 0; $i < $nb; $i++ ) {
			$paragraphs[] = static::paragraph();
		}

		return $asText ? join( "\n\n", $paragraphs ) : $paragraphs;
	}

	/**
	 * Generate a text string.
	 * Depending on the $maxNbChars, returns a string made of words, sentences, or paragraphs.
	 *
	 * @example 'Sapiente sunt omnis. Ut pariatur ad autem ducimus et. Voluptas rem voluptas sint modi dolorem amet.'
	 * @param integer $maxNbChars Maximum number of characters the text should contain (minimum 5).
	 * @return string
	 *
	 * @throws \InvalidArgumentException When `$maxNbChars` is lower than 5.
	 */
	public static function text( $maxNbChars = 200 ) {
		$text = [];
		if ( $maxNbChars < 5 ) {
			throw new \InvalidArgumentException( 'text() can only generate text of at least 5 characters' );
		} elseif ( $maxNbChars < 25 ) {
			// Join words.
			while ( empty( $text ) ) {
				$size = 0;
				// Determine how many words are needed to reach the $maxNbChars once.
				while ( $size < $maxNbChars ) {
					$word   = ( $size ? ' ' : '' ) . static::word();
					$text[] = $word;
					$size  += strlen( $word );
				}
				array_pop( $text );
			}
			$text[0][0]                  = static::toUpper( $text[0][0] );
			$text[ count( $text ) - 1 ] .= '.';
		} elseif ( $maxNbChars < 100 ) {
			// Join sentences.
			while ( empty( $text ) ) {
				$size = 0;
				// Determine how many sentences are needed to reach the $maxNbChars once.
				while ( $size < $maxNbChars ) {
					$sentence = ( $size ? ' ' : '' ) . static::sentence();
					$text[]   = $sentence;
					$size    += strlen( $sentence );
				}
				array_pop( $text );
			}
		} else {
			// Join paragraphs.
			while ( empty( $text ) ) {
				$size = 0;
				// Determine how many paragraphs are needed to reach the $maxNbChars once.
				while ( $size < $maxNbChars ) {
					$paragraph = ( $size ? "\n" : '' ) . static::paragraph();
					$text[]    = $paragraph;
					$size     += strlen( $paragraph );
				}
				array_pop( $text );
			}
		}

		return join( '', $text );
	}

	// phpcs:enable WordPress.NamingConventions.ValidVariableName

	/**
	 * Varies a count by -40% to +40% and adds one, so the result is never below 1.
	 *
	 * @param int $nb_elements The count to vary.
	 *
	 * @return int The varied count.
	 */
	protected static function randomize_nb_elements( $nb_elements ) {
		return (int) ( $nb_elements * mt_rand( 60, 140 ) / 100 ) + 1; // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Faker seeds mt_rand(), wp_rand() would make seeded output unpredictable.
	}
}
