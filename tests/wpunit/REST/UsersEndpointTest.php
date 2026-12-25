<?php
/**
 * Tests for the Users generation REST endpoint.
 *
 * @since 0.9.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Module\User;
use FakerPress\Provider\WP_User as User_Provider;
use FakerPress\Tests\Traits\REST_Test_Case;
use FakerPress\ThirdParty\Faker\Factory;

/**
 * Class UsersEndpointTest
 *
 * Tests POST /fakerpress/v1/users/generate (requires create_users).
 *
 * @since 0.9.0
 */
class UsersEndpointTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The route being tested.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	private string $route = '/fakerpress/v1/users/generate';

	/**
	 * Set up each test.
	 *
	 * @since 0.9.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
	}

	/**
	 * Verify that the generate route is registered.
	 *
	 * @test
	 */
	public function it_should_register_the_generate_route(): void {
		$routes = $this->server->get_routes();

		$this->assertArrayHasKey( $this->route, $routes );
	}

	/**
	 * Verify that unauthenticated requests are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_unauthenticated_requests(): void {
		wp_set_current_user( 0 );

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1 ] );

		$this->assert_error_response( $response, 'rest_not_logged_in', 401 );
	}

	/**
	 * Verify that users without create_users are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_users_without_create_users(): void {
		$this->set_user_with_role( 'subscriber' );

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1 ] );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Verify that users can be generated with defaults.
	 *
	 * @test
	 */
	public function it_should_generate_users_with_defaults(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 2 ] );

		$this->assert_success_response( $response );

		$data = $response->get_data();
		$this->assertSame( 2, $data['data']['generated'] );
		$this->assertCount( 2, $data['data']['ids'] );
	}

	/**
	 * Verify the correct response structure.
	 *
	 * @test
	 */
	public function it_should_return_correct_response_structure(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 1 ] );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'success', $data );
		$this->assertArrayHasKey( 'data', $data );
		$this->assertArrayHasKey( 'message', $data );

		$this->assert_generation_response_structure( $data['data'] );
	}

	/**
	 * Verify that the role parameter is accepted.
	 *
	 * @test
	 */
	public function it_should_accept_role_parameter(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity' => 1,
				'role'     => 'editor',
			]
		);

		$this->assert_success_response( $response );

		$data    = $response->get_data();
		$user_id = $data['data']['ids'][0];
		$user    = get_userdata( $user_id );

		$this->assertNotFalse( $user );
		$this->assertContains( 'editor', $user->roles );
	}

	/**
	 * Verify that generated IDs correspond to real WordPress users.
	 *
	 * @test
	 */
	public function it_should_generate_actual_wordpress_users(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 2 ] );
		$data     = $response->get_data();

		foreach ( $data['data']['ids'] as $user_id ) {
			$user = get_userdata( $user_id );
			$this->assertNotFalse( $user, "User ID {$user_id} should exist in the database." );
		}
	}

	/**
	 * Verify that the plural `roles` parameter — the exact key the admin form submits —
	 * assigns the selected role. Regression for #216 (bulk generation always assigned
	 * Subscriber because the singular alias's `subscriber` default overwrote the selection).
	 *
	 * @test
	 */
	public function it_should_assign_the_selected_role_via_roles_plural(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity' => 3,
				'roles'    => 'administrator',
			]
		);

		$this->assert_success_response( $response );

		$data = $response->get_data();
		$this->assertCount( 3, $data['data']['ids'] );

		foreach ( $data['data']['ids'] as $user_id ) {
			$user = get_userdata( $user_id );
			$this->assertNotFalse( $user );
			$this->assertContains( 'administrator', $user->roles );
			$this->assertNotContains( 'subscriber', $user->roles );
		}
	}

	/**
	 * Verify that the plural `roles` value wins over the singular `role` alias, so the alias
	 * can never silently force generated users to Subscriber.
	 *
	 * @test
	 */
	public function it_should_prefer_roles_over_singular_alias(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity' => 3,
				'roles'    => 'editor',
				'role'     => 'subscriber',
			]
		);

		$this->assert_success_response( $response );

		$data = $response->get_data();
		foreach ( $data['data']['ids'] as $user_id ) {
			$user = get_userdata( $user_id );
			$this->assertNotFalse( $user );
			$this->assertContains( 'editor', $user->roles );
		}
	}

	/**
	 * Verify that when no role is requested, generated users take the site's configured default
	 * role (Settings > General), not a hard-coded Subscriber. Second half of #216.
	 *
	 * @test
	 */
	public function it_should_use_the_site_default_role_when_none_requested(): void {
		$this->set_admin_user();
		update_option( 'default_role', 'author' );

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => 2 ] );

		$this->assert_success_response( $response );

		$data = $response->get_data();
		foreach ( $data['data']['ids'] as $user_id ) {
			$user = get_userdata( $user_id );
			$this->assertNotFalse( $user );
			$this->assertContains( 'author', $user->roles );
		}
	}

	/**
	 * Verify that a comma-separated `roles` value samples across the requested roles and never
	 * produces an unrequested role.
	 *
	 * @test
	 */
	public function it_should_accept_multiple_roles_as_csv(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			$this->route,
			[
				'quantity' => 6,
				'roles'    => 'editor,author',
			]
		);

		$this->assert_success_response( $response );

		$data = $response->get_data();
		$this->assertCount( 6, $data['data']['ids'] );

		foreach ( $data['data']['ids'] as $user_id ) {
			$user = get_userdata( $user_id );
			$this->assertNotFalse( $user );
			$this->assertNotEmpty( array_intersect( [ 'editor', 'author' ], $user->roles ) );
		}
	}

	/**
	 * An email held by an account with a different login, such as a scrambled one, is not given to a new user.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_not_reuse_an_email_held_by_an_account_with_another_login(): void {
		$this->set_admin_user();

		foreach ( [ 'com', 'net', 'org' ] as $tld ) {
			static::factory()->user->create(
				[
					'user_login' => "real.person.{$tld}",
					'user_email' => "jane.doe@example.{$tld}",
				]
			);
		}

		$ids = $this->generate_users_named( 'Jane', 'Doe', 3 );

		foreach ( $ids as $index => $id ) {
			$user = get_userdata( $id );

			$this->assertSame( 'jane.doe-' . ( $index + 1 ), $user->user_login );
			$this->assertMatchesRegularExpression( '/^' . preg_quote( $user->user_login, '/' ) . '@example\.(com|net|org)$/', $user->user_email );
		}
	}

	/**
	 * A very long name still makes a user, also when its login needs a counter for the login and one for the email.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_save_users_with_a_very_long_name(): void {
		$this->set_admin_user();

		$login = str_repeat( 'a', 30 ) . '.' . str_repeat( 'b', 9 );
		static::factory()->user->create( [ 'user_login' => $login ] );

		foreach ( [ 'com', 'net', 'org' ] as $tld ) {
			static::factory()->user->create( [ 'user_email' => "{$login}-1@example.{$tld}" ] );
		}

		$ids = $this->generate_users_named( str_repeat( 'a', 30 ), str_repeat( 'b', 30 ), 2 );

		$this->assertSame( "{$login}-1-1", get_userdata( $ids[0] )->user_login );
		$this->assertSame( "{$login}-1-2", get_userdata( $ids[1] )->user_login );
	}

	/**
	 * Generates users who all have the same name, over REST.
	 *
	 * @since 0.12.2
	 *
	 * @param string $first    First name.
	 * @param string $last     Last name.
	 * @param int    $quantity How many users to generate.
	 *
	 * @return int[] The user IDs.
	 */
	private function generate_users_named( string $first, string $last, int $quantity ): array {
		$provider = new class( Factory::create() ) extends User_Provider {
			public static string $first = '';
			public static string $last  = '';

			public function first_name( ?string $first_name = null, array $gender = [] ): ?string {
				return self::$first;
			}

			public function last_name( ?string $last_name = null ): ?string {
				return self::$last;
			}
		};

		$provider::$first = $first;
		$provider::$last  = $last;

		// The factory keeps one instance per class, so use a class it has not booted yet.
		add_filter( 'fakerpress.modules', static fn() => [ new class() extends User {} ] );
		add_filter( 'fakerpress.module.users.provider_class', static fn() => get_class( $provider ) );

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'quantity' => $quantity ] );

		$this->assert_success_response( $response );

		$ids = $response->get_data()['data']['ids'];
		$this->assertCount( $quantity, $ids );

		return $ids;
	}
}
