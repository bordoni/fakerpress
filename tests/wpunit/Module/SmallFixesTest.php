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
use FakerPress\Module\User;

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

	/**
	 * User::delete() removes a FakerPress user and loads wp_delete_user() itself.
	 *
	 * @test
	 */
	public function it_should_delete_a_fakerpress_user(): void {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, User::get_flag(), 1 );

		$this->assertTrue( User::delete( $user_id ) );
		$this->assertTrue( function_exists( 'wp_delete_user' ) );
		$this->assertFalse( get_userdata( $user_id ) );
	}
}
