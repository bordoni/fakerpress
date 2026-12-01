<?php
/**
 * Fixture module added through the legacy modules filter.
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Fixtures;

use FakerPress\Module\Abstract_Module;

/**
 * A second module so filter tests do not share state with Registry tests.
 */
class Test_Filter_Module extends Abstract_Module {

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
		return 'test-filter-things';
	}

	/**
	 * @inheritDoc
	 */
	public function hook(): void {
		static::$hook_calls++;
	}

	/**
	 * @inheritDoc
	 */
	public static function delete( $item ) {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	public static function fetch( array $args = [] ): array {
		return [];
	}

	/**
	 * @inheritDoc
	 */
	protected function filter_save_response( $response, array $data, Abstract_Module $module ) {
		return $response;
	}
}
