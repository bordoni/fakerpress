<?php
/**
 * Fixture admin view added through the legacy views filter.
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Fixtures;

use FakerPress\Admin\View\Abstract_View;

/**
 * A second view so filter tests do not share state with Registry tests.
 */
class Test_Filter_View extends Abstract_View {

	/**
	 * How many times `setup_template()` was called on instances of this class.
	 *
	 * @var int
	 */
	public static int $setup_template_calls = 0;

	/**
	 * How many times `hook()` was called on instances of this class.
	 *
	 * @var int
	 */
	public static int $hook_calls = 0;

	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'test-filter-view';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return 'Test Filter View';
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return 'Test Filter View';
	}

	/**
	 * @inheritDoc
	 */
	public function setup_template(): void {
		static::$setup_template_calls++;
	}

	/**
	 * @inheritDoc
	 */
	public function hook(): void {
		static::$hook_calls++;
	}
}
