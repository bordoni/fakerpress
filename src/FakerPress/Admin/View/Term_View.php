<?php
/**
 * Admin view for the terms generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Module\Term;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the terms generator page: the React mount point and its page data.
 *
 * @since 0.6.4
 *
 * @package FakerPress\Admin\View
 */
class Term_View extends Abstract_View {
	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'terms';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'Terms', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Generate Terms', 'fakerpress' );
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
		// The same taxonomies the generator accepts.
		$taxonomies = array_map( 'get_taxonomy', Term::get_allowed_taxonomies() );

		return [
			'taxonomies' => array_map(
				static function ( $tax ) {
					return [
						'name'  => $tax->name,
						'label' => $tax->label,
					];
				},
				$taxonomies 
			),
		];
	}

	/**
	 * Formats a generated term for the results notice. Terms get no link, only their ID.
	 *
	 * @since 0.6.0
	 *
	 * @param int $id ID of the term.
	 *
	 * @return int The term ID.
	 */
	public function format_link( $id ) {
		return absint( $id );
	}
}
