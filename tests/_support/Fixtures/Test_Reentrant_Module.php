<?php
/**
 * Fixture module whose hook reads the factory back.
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Fixtures;

use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Factory;

/**
 * A module that calls `Factory::get_all()` from `hook()`, which used to recurse.
 */
class Test_Reentrant_Module extends Abstract_Module {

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
		return 'test-reentrant-things';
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
