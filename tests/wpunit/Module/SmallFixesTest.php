<?php
/**
 * Tests for small module fixes.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Meta;
use FakerPress\Module\Post;

/**
 * Class SmallFixesTest
 *
 * @since 0.11.0
 */
class SmallFixesTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The flag filters get the module class that asked, not the abstract parent.
	 *
	 * @test
	 */
	public function it_should_pass_the_calling_module_class_to_the_flag_filters(): void {
		$seen = [];
		$spy  = static function ( $flag, $module_class ) use ( &$seen ) {
			$seen[] = $module_class;

			return $flag;
		};

		add_filter( 'fakerpress.module.flag', $spy, 10, 2 );
		add_filter( 'fakerpress.module.posts.flag', $spy, 10, 2 );

		Post::get_flag();

		$this->assertSame( [ Post::class, Post::class ], $seen );
	}

	/**
	 * Meta::fetch() returns an empty array instead of raising a TypeError.
	 *
	 * @test
	 */
	public function it_should_fetch_an_empty_array_for_meta(): void {
		$this->assertSame( [], Meta::fetch() );
	}
}
