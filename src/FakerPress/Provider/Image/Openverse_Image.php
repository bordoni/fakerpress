<?php
/**
 * Value object for an Openverse image search result.
 *
 * @package FakerPress
 */

namespace FakerPress\Provider\Image;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the image fields used by the attachment module.
 *
 * @since TBD
 *
 * @package FakerPress\Provider\Image
 */
class Openverse_Image {
	/**
	 * Openverse image UUID.
	 *
	 * @var string
	 */
	public readonly string $id;

	/**
	 * Download URL.
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * Creator name.
	 *
	 * @var string
	 */
	public readonly string $author;

	/**
	 * Public source page for the image.
	 *
	 * @var string
	 */
	public readonly string $page_url;

	/**
	 * Plain-text attribution, including the license when Openverse supplies it.
	 *
	 * @var string
	 */
	public readonly string $attribution;

	/**
	 * Sets up a validated image result.
	 *
	 * @param string $id          Openverse image UUID.
	 * @param string $url         Download URL.
	 * @param string $author      Creator name.
	 * @param string $page_url    Public source page.
	 * @param string $attribution Plain-text attribution.
	 */
	public function __construct( string $id, string $url, string $author, string $page_url, string $attribution ) {
		$this->id          = $id;
		$this->url         = $url;
		$this->author      = $author;
		$this->page_url    = $page_url;
		$this->attribution = $attribution;
	}
}
