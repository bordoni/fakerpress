<?php
/**
 * Fixture admin view whose hook reads the factory back.
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Fixtures;

use FakerPress\Admin\View\Abstract_View;
use FakerPress\Admin\View\Factory;

/**
 * A view that calls `Factory::get_all()` from `hook()`, which used to recurse.
 */
class Test_Reentrant_View extends Abstract_View {

	/**
	 * How many times `hook()` was called on instances of this class.
	 *
	 * @var int
	 */
	public static int $hook_calls = 0;

	/**
	 * Factory the hook reads back, null to disable the re-entry.
	 *
	 * @var Factory|null
	 */
	public static ?Factory $factory = null;

	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'test-reentrant-view';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return 'Test Reentrant View';
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return 'Test Reentrant View';
	}

	/**
	 * @inheritDoc
	 */
	public function setup_template(): void {
		// Nothing to set up, the test is about hook() re-entering the factory.
	}

	/**
	 * @inheritDoc
	 */
	public function hook(): void {
		static::$hook_calls++;

		if ( static::$factory instanceof Factory ) {
			static::$factory->get_all();
		}
	}
}
