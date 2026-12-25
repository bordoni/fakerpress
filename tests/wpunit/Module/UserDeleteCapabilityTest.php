<?php
/**
 * Tests for the capability check in User::delete().
 *
 * @since 0.12.1
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\User;

/**
 * Class UserDeleteCapabilityTest
 *
 * `wp_delete_user()` checks no capability, so the module does: a logged-in user who may not delete
 * (or on Multisite remove) the account gets `false`, while WP-CLI and cron, with no user, may.
 *
 * @since 0.12.1
 */
class UserDeleteCapabilityTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Create a user the way the Users module saves one.
	 *
	 * @return int User ID.
	 */
	private function generated_user(): int {
		$user_id = static::factory()->user->create( [ 'user_email' => 'generated.' . wp_generate_password( 6, false ) . '@example.org' ] );
		update_user_meta( $user_id, User::get_flag(), 1 );
		update_user_meta( $user_id, User::META_KEY_MODULE, User::get_slug() );

		return $user_id;
	}

	/**
	 * A user with `manage_options` but without the capability to delete users cannot erase one.
	 *
	 * @test
	 */
	public function it_should_refuse_a_user_who_may_not_delete_users(): void {
		add_role( 'fp_options_only', 'Options only', [ 'manage_options' => true ] );
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'fp_options_only' ] ) );

		$user_id = $this->generated_user();

		$this->assertFalse( User::delete( $user_id ) );
		$this->assertNotFalse( get_userdata( $user_id ) );

		remove_role( 'fp_options_only' );
	}

	/**
	 * An administrator can erase a generated user.
	 *
	 * @test
	 */
	public function it_should_let_an_administrator_delete(): void {
		$admin = static::factory()->user->create( [ 'role' => 'administrator' ] );

		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}

		wp_set_current_user( $admin );
		$user_id = $this->generated_user();

		$this->assertTrue( User::delete( $user_id ) );
		$this->assertFalse( is_user_member_of_blog( $user_id ) );
	}

	/**
	 * With no user logged in, as in WP-CLI or cron, the check is skipped.
	 *
	 * @test
	 */
	public function it_should_delete_with_no_user_logged_in(): void {
		wp_set_current_user( 0 );
		$user_id = $this->generated_user();

		$this->assertTrue( User::delete( $user_id ) );
	}

	/**
	 * On Multisite a site admin, who may remove users from the site but not delete accounts, can erase one.
	 *
	 * @test
	 */
	public function it_should_let_a_site_admin_remove_a_user_on_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$user_id = $this->generated_user();

		$this->assertTrue( User::delete( $user_id ) );
		$this->assertFalse( is_user_member_of_blog( $user_id ) );
	}
}
