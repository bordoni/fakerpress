<?php
/**
 * Value object for a Pixabay image search hit.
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
class Pixabay_Image {
	/**
	 * Pixabay image ID.
	 *
	 * @var int
	 */
	public readonly int $id;

	/**
	 * Download URL.
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * Contributor name.
	 *
	 * @var string
	 */
	public readonly string $author;

	/**
	 * Public image page.
	 *
	 * @var string
	 */
	public readonly string $page_url;

	/**
	 * Comma-separated tags.
	 *
	 * @var string
	 */
	public readonly string $tags;

	/**
	 * Image width in pixels.
	 *
	 * @var int
	 */
	public readonly int $width;

	/**
	 * Image height in pixels.
	 *
	 * @var int
	 */
	public readonly int $height;

	/**
	 * Sets up a validated image result.
	 *
	 * @param int    $id       Pixabay image ID.
	 * @param string $url      Download URL.
	 * @param string $author   Contributor name.
	 * @param string $page_url Public image page.
	 * @param string $tags     Comma-separated tags.
	 * @param int    $width    Rendition width in pixels.
	 * @param int    $height   Rendition height in pixels.
	 */
	public function __construct(
		int $id,
		string $url,
		string $author,
		string $page_url,
		string $tags,
		int $width,
		int $height
	) {
		$this->id       = $id;
		$this->url      = $url;
		$this->author   = $author;
		$this->page_url = $page_url;
		$this->tags     = $tags;
		$this->width    = $width;
		$this->height   = $height;
	}
}
