<?php
/**
 * Faker provider for Openverse image searches.
 *
 * @package FakerPress
 */

namespace FakerPress\Provider\Image;

use FakerPress\Exceptions\Openverse_Exception;
use FakerPress\ThirdParty\Faker\Generator;
use FakerPress\ThirdParty\Faker\Provider\Base;

defined( 'ABSPATH' ) || exit;

/**
 * Selects random images from a cached Openverse search.
 *
 * @since TBD
 *
 * @package FakerPress\Provider\Image
 */
class Openverse extends Base {
	/**
	 * Provider identifier used by generators and REST requests.
	 *
	 * @var string
	 */
	public const ID = 'openverse';

	/**
	 * Search client.
	 *
	 * @var Openverse_Client
	 */
	private Openverse_Client $client;

	/**
	 * Image selected by the most recent formatter call.
	 *
	 * @var Openverse_Image|null
	 */
	private ?Openverse_Image $last_image = null;

	/**
	 * Sets up the provider through the attachment module.
	 *
	 * @param Generator        $generator Faker generator.
	 * @param Openverse_Client $client    API client.
	 */
	public function __construct( Generator $generator, Openverse_Client $client ) {
		parent::__construct( $generator );
		$this->client = $client;
	}

	/**
	 * Finds a random image matching optional text and dimension filters.
	 *
	 * @since TBD
	 *
	 * @param array|int       $width  Fixed width or a [ min, max ] range.
	 * @param float|array|int $height Fixed height, a range, or a width/height ratio.
	 * @param string          $query  Optional free-text search.
	 *
	 * @return string URL to download from Openverse.
	 * @throws Openverse_Exception When no result can supply an image.
	 */
	public function openverse( $width = [ 800, 1280 ], $height = 1.5, string $query = '' ): string {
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
			throw Openverse_Exception::no_results();
		}

		$this->last_image = $this->generator->randomElement( $images );

		return $this->last_image->url;
	}

	/**
	 * Gets attribution and source metadata for the last selected image.
	 *
	 * @since TBD
	 *
	 * @return Openverse_Image|null Image metadata, null before a successful call.
	 */
	public function get_last_image(): ?Openverse_Image {
		return $this->last_image;
	}
}
