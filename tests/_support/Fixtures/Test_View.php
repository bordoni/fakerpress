<?php
/**
 * Fixture admin view used by the Registry and factory tests.
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Fixtures;

use FakerPress\Admin\View\Abstract_View;

/**
 * An admin view that only records when it is booted.
 */
class Test_View extends Abstract_View {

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
		return 'test-view';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return 'Test View';
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return 'Test View';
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
