<?php
/**
 * The posts of a run whose uploads a gallery shows.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * Which posts of a run a gallery elsewhere shows the uploads of, and where that gallery is.
 *
 * @since 0.12.2
 */
class Shown_Posts {

	/**
	 * Builds the result.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]             $used    IDs of the posts something other than a post of the run shows.
	 * @param array<int, int[]> $holders IDs of the posts of the run that show one, keyed by the ID of the post they show.
	 */
	public function __construct( public readonly array $used, public readonly array $holders ) {}
}
