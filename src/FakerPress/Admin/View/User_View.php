<?php
/**
 * Admin view for the users generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin;
use FakerPress\Module\User;
use FakerPress\Plugin;
use function FakerPress\get_request_var;
use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the users generator page: React mount point plus the legacy form handler.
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

	/**
	 * @inheritDoc
	 * @deprecated 0.11.0 Use the REST API endpoint /fakerpress/v1/users/generate instead.
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return null;
		}

		_deprecated_function( __METHOD__, '0.11.0', 'the REST API endpoint /fakerpress/v1/users/generate' );

		// After this point we are safe to say that we have a good POST request.
		$results = make( User::class )->parse_request( $this->get_request_qty(), get_request_var( Plugin::$slug, [] ) );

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
					_n( 'user', 'users', count( $results ), 'fakerpress' ),
					implode( ', ', array_map( [ $this, 'format_link' ], $results ) )
				)
			);
		}

		return null;
	}
}
