<?php
/**
 * Faker provider for Pixabay image searches.
 *
 * @package FakerPress
 */

namespace FakerPress\Provider\Image;

use FakerPress\Exceptions\Pixabay_Exception;
use FakerPress\ThirdParty\Faker\Generator;
use FakerPress\ThirdParty\Faker\Provider\Base;

defined( 'ABSPATH' ) || exit;

/**
 * Selects random photos from a cached Pixabay search.
 *
 * @since TBD
 *
 * @package FakerPress\Provider\Image
 */
class Pixabay extends Base {
	/**
	 * Provider identifier used by generators and REST requests.
	 *
	 * @var string
	 */
	public const ID = 'pixabay';

	/**
	 * Search client with the site's API key.
	 *
	 * @var Pixabay_Client
	 */
	private Pixabay_Client $client;

	/**
	 * Image selected by the most recent formatter call.
	 *
	 * @var Pixabay_Image|null
	 */
	private ?Pixabay_Image $last_image = null;

	/**
	 * Sets up the provider through the attachment module.
	 *
	 * @param Generator      $generator Faker generator.
	 * @param Pixabay_Client $client    Configured API client.
	 */
	public function __construct( Generator $generator, Pixabay_Client $client ) {
		parent::__construct( $generator );
		$this->client = $client;
	}

	/**
	 * Finds a random photo matching optional text and dimension filters.
	 *
	 * @since TBD
	 *
	 * @param array|int       $width  Fixed width or a [ min, max ] range.
	 * @param float|array|int $height Fixed height, a range, or a width/height ratio.
	 * @param string          $query  Optional free-text search.
	 *
	 * @return string URL to download from Pixabay.
	 * @throws Pixabay_Exception When no configured client result can supply an image.
	 */
	public function pixabay( $width = [ 800, 1280 ], $height = 1.25, string $query = '' ): string {
		$this->last_image = null;

		if ( is_array( $width ) ) {
			$width = call_user_func_array( [ $this->generator, 'numberBetween' ], $width );
		}

		$width = absint( $width );

		if ( is_float( $height ) ) {
			$height = (int) floor( $width / $height );
		} elseif ( is_array( $height ) ) {
			$height = call_user_func_array( [ $this->generator, 'numberBetween' ], $height );
		}

		$height = absint( $height );
		$images = $this->client->search( $query, $width, $height );

		if ( empty( $images ) ) {
			throw Pixabay_Exception::no_results();
		}

		$this->last_image = $this->generator->randomElement( $images );

		return $this->last_image->url;
	}

	/**
	 * Gets contributor and source metadata for the last selected image.
	 *
	 * @since TBD
	 *
	 * @return Pixabay_Image|null Image metadata, null before a successful call.
	 */
	public function get_last_image(): ?Pixabay_Image {
		return $this->last_image;
	}
}
