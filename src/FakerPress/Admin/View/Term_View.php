<?php
/**
 * Admin view for the terms generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin;
use FakerPress\Module\Term;
use FakerPress\Plugin;
use function FakerPress\get_request_var;
use function FakerPress\make;

/**
 * Admin view for the terms generator page: React mount point plus the legacy form handler.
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

	/**
	 * @inheritDoc
	 * @deprecated 0.11.0 Use the REST API endpoint /fakerpress/v1/terms/generate instead.
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return null;
		}

		_deprecated_function( __METHOD__, '0.11.0', 'the REST API endpoint /fakerpress/v1/terms/generate' );

		// After this point we are safe to say that we have a good POST request.
		$results = make( Term::class )->parse_request( $this->get_request_qty(), get_request_var( Plugin::$slug, [] ) );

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
					_n( 'term', 'terms', count( $results ), 'fakerpress' ),
					implode( ', ', array_map( [ $this, 'format_link' ], $results ) )
				)
			);
		}

		return null;
	}
}
