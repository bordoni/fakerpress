<?php
/**
 * Admin view for the generation history page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

/**
 * Admin view that lists past generation runs and lets an administrator erase one.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Admin\View
 */
class History_View extends Abstract_View {
	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'history';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'History', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Generation History', 'fakerpress' );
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
	public function get_menu_priority(): int {
		return 20;
	}

	/**
	 * @inheritDoc
	 */
	public function get_capability_required(): string {
		return 'manage_options';
	}
}
