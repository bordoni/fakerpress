<?php
/**
 * Admin view for the comments generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Module\Comment;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the comments generator page: the React mount point and its page data.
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
		// The same post types the generator accepts.
		$post_types = array_map( 'get_post_type_object', Comment::get_allowed_post_types() );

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
}
