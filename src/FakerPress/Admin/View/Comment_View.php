<?php
/**
 * Admin view for the comments generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin;
use FakerPress\Module\Comment;
use FakerPress\Plugin;
use function FakerPress\get_request_var;
use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the comments generator page: React mount point plus the legacy form handler.
 *
 * @since 0.6.4
 *
 * @package FakerPress\Admin\View
 */
class Comment_View extends Abstract_View {
	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'comments';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'Comments', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Generate Comments', 'fakerpress' );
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
		$post_types = get_post_types( [ 'public' => true ], 'objects' );
		unset( $post_types['attachment'] );

		return [
			'post_types'    => array_map(
				static function ( $pt ) {
					return [
						'name'  => $pt->name,
						'label' => $pt->label,
					];
				},
				$post_types 
			),
			'comment_types' => [ 'default' ],
			'html_tags'     => [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'div', 'p', 'blockquote' ],
		];
	}

	/**
	 * Format the Administration edit link for each comment instance.
	 *
	 * @since 0.6.0
	 *
	 * @param int $id ID of the comment.
	 *
	 * @return string Link to the comment edit screen, labelled with the ID.
	 */
	public function format_link( $id ) {
		return '<a href="' . esc_url( get_edit_comment_link( $id ) ) . '">' . absint( $id ) . '</a>';
	}

	/**
	 * @inheritDoc
	 * @deprecated 0.11.0 Use the REST API endpoint /fakerpress/v1/comments/generate instead.
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return null;
		}

		_deprecated_function( __METHOD__, '0.11.0', 'the REST API endpoint /fakerpress/v1/comments/generate' );

		// After this point we are safe to say that we have a good POST request.
		$results = make( Comment::class )->parse_request( $this->get_request_qty(), get_request_var( Plugin::$slug, [] ) );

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
					_n( 'comment', 'comments', count( $results ), 'fakerpress' ),
					implode( ', ', array_map( [ $this, 'format_link' ], $results ) )
				)
			);
		}

		return null;
	}
}
