<?php
/**
 * Admin view for the users generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the users generator page: the React mount point and its page data.
 *
 * @since 0.6.4
 *
 * @package FakerPress\Admin\View
 */
class User_View extends Abstract_View {
	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'users';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'Users', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Generate Users', 'fakerpress' );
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
		$roles = wp_roles()->get_names();

		return [
			'roles'     => array_map(
				static function ( $label, $value ) {
					return [
						'value' => $value,
						'label' => $label,
					];
				},
				$roles,
				array_keys( $roles ) 
			),
			'html_tags' => [ 'h3', 'h4', 'h5', 'h6', 'p' ],
		];
	}

	/**
	 * Format the Administration edit link for each user instance.
	 *
	 * @since 0.6.0
	 *
	 * @param int $id ID of the user.
	 *
	 * @return string Link to the user edit screen, labelled with the ID.
	 */
	public function format_link( $id ) {
		return '<a href="' . esc_url( get_edit_user_link( $id ) ) . '">' . absint( $id ) . '</a>';
	}
}
