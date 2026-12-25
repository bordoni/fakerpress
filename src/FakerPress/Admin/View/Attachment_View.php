<?php
/**
 * Admin view for the attachments generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Provider\Image\Placeholder;
use FakerPress\Provider\Image\LoremPicsum;
use FakerPress\Provider\Image\Openverse;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the attachments generator page: the React mount point and its page data.
 *
 * @since TBD
 *
 * @package FakerPress\Admin\View
 */
class Attachment_View extends Abstract_View {
	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'attachments';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'Attachments', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Generate Attachments', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function has_menu(): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	protected function get_page_data(): array {
		return [
			'image_providers' => [
				[
					'value' => Placeholder::ID,
					'label' => 'Placehold.co',
				],
				[
					'value' => LoremPicsum::ID,
					'label' => 'Lorem Picsum',
				],
				[
					'value' => Openverse::ID,
					'label' => 'Openverse',
				],
			],
		];
	}

	/**
	 * Format the Administration edit link for each attachment instance.
	 *
	 * @since TBD
	 *
	 * @param int $id ID of the attachment.
	 *
	 * @return string
	 */
	public function format_link( $id ) {
		$url = get_edit_post_link( $id );
		if ( ! $url ) {
			// Fallback to media library link.
			$url = admin_url( 'upload.php?item=' . $id );
		}
		return '<a href="' . esc_url( $url ) . '">' . absint( $id ) . '</a>';
	}
}
