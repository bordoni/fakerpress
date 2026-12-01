<?php
/**
 * Builds the admin links for the items a generation run created.
 *
 * @package FakerPress
 */

namespace FakerPress\Generation;

/**
 * Class Generated_Item_Links.
 *
 * The REST endpoints returned these links through the admin views, which coupled the API to the
 * admin screens. The formats stay the same, so existing clients keep working.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Generation
 */
final class Generated_Item_Links {

	/**
	 * Builds the links for a list of generated items.
	 *
	 * @since 0.11.2
	 *
	 * @param string $item_type Item type: post, user, term, comment or attachment.
	 * @param int[]  $ids       IDs of the generated items.
	 *
	 * @return string[]
	 */
	public function get_links( string $item_type, array $ids ): array {
		$links = [];

		foreach ( $ids as $id ) {
			$links[] = $this->get_link( $item_type, (int) $id );
		}

		return $links;
	}

	/**
	 * Builds the link for one item.
	 *
	 * @since 0.11.2
	 *
	 * @param string $item_type Item type.
	 * @param int    $id        Item ID.
	 *
	 * @return string
	 */
	private function get_link( string $item_type, int $id ): string {
		switch ( $item_type ) {
			case 'post':
				return $this->get_post_link( $id );
			case 'user':
				return $this->get_user_link( $id );
			case 'comment':
				return $this->get_comment_link( $id );
			case 'attachment':
				return $this->get_attachment_link( $id );
			default:
				return $this->get_id( $id );
		}
	}

	/**
	 * Builds the link to edit a post.
	 *
	 * @since 0.11.2
	 *
	 * @param int $id Post ID.
	 *
	 * @return string
	 */
	private function get_post_link( int $id ): string {
		return '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . absint( $id ) . '</a>';
	}

	/**
	 * Builds the link to edit a user.
	 *
	 * @since 0.11.2
	 *
	 * @param int $id User ID.
	 *
	 * @return string
	 */
	private function get_user_link( int $id ): string {
		return '<a href="' . esc_url( get_edit_user_link( $id ) ) . '">' . absint( $id ) . '</a>';
	}

	/**
	 * Builds the link to edit a comment.
	 *
	 * @since 0.11.2
	 *
	 * @param int $id Comment ID.
	 *
	 * @return string
	 */
	private function get_comment_link( int $id ): string {
		return '<a href="' . esc_url( get_edit_comment_link( $id ) ) . '">' . absint( $id ) . '</a>';
	}

	/**
	 * Builds the link to edit an attachment, which falls back to the media library item.
	 *
	 * @since 0.11.2
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return string
	 */
	private function get_attachment_link( int $id ): string {
		$url = get_edit_post_link( $id );

		if ( ! $url ) {
			$url = admin_url( 'upload.php?item=' . $id );
		}

		return '<a href="' . esc_url( $url ) . '">' . absint( $id ) . '</a>';
	}

	/**
	 * Formats an ID that has no admin screen, such as a term.
	 *
	 * @since 0.11.2
	 *
	 * @param int $id Item ID.
	 *
	 * @return string
	 */
	private function get_id( int $id ): string {
		return (string) absint( $id );
	}
}
