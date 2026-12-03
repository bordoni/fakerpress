<?php
/**
 * Admin view for the attachments generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin;
use FakerPress\Exceptions\Pixabay_Exception;
use FakerPress\Module\Attachment;
use FakerPress\Plugin;
use FakerPress\Provider\Image\Pixabay;
use FakerPress\Provider\Image\Placeholder;
use FakerPress\Provider\Image\LoremPicsum;
use function FakerPress\get_request_var;
use function FakerPress\make;

/**
 * Admin view for the attachments generator page: React mount point plus the legacy form handler.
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
					'value' => Pixabay::ID,
					'label' => 'Pixabay',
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

	/**
	 * @inheritDoc
	 * @deprecated 0.11.0 Use the REST API endpoint /fakerpress/v1/attachments/generate instead.
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return null;
		}

		_deprecated_function( __METHOD__, '0.11.0', 'the REST API endpoint /fakerpress/v1/attachments/generate' );

		// After this point we are safe to say that we have a good POST request.
		try {
			$results = make( Attachment::class )->parse_request( $this->get_request_qty(), get_request_var( Plugin::$slug, [] ) );
		} catch ( Pixabay_Exception $exception ) {
			return Admin::add_message( $exception->getMessage(), 'error' );
		}

		if ( is_wp_error( $results ) ) {
			return Admin::add_message( $results->get_error_message(), 'error' );
		}

		$results = (array) $results;

		if ( ! empty( $results ) ) {
			return Admin::add_message(
				sprintf(
					/* translators: 1: Number of items created, 2: Item type label (singular or plural), 3: Comma-separated links to the new items. */
					__( 'Faked %1$d new %2$s: [ %3$s ]', 'fakerpress' ),
					count( $results ),
					_n( 'attachment', 'attachments', count( $results ), 'fakerpress' ),
					implode( ', ', array_map( [ $this, 'format_link' ], $results ) )
				)
			);
		}

		return null;
	}
}
