<?php
/**
 * Tests for the generation presets REST endpoint.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Presets\Repository;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\make;

/**
 * Class PresetsEndpointTest
 *
 * Tests /fakerpress/v1/presets/{module}, which stores form configurations per
 * user and module. Routes derive their capability from the module slug, so each
 * module behaves like its generate endpoint.
 *
 * @since 0.11.0
 */
class PresetsEndpointTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * The list/save route being tested.
	 *
	 * @since 0.11.0
	 *
	 * @var string
	 */
	private string $route = '/fakerpress/v1/presets/posts';

	/**
	 * A valid preset payload (a `posts` form snapshot).
	 *
	 * @since 0.11.0
	 *
	 * @param string $name Preset name.
	 *
	 * @return array
	 */
	private function preset_payload( string $name = 'Seed content' ): array {
		return [
			'name'     => $name,
			'settings' => [
				'qty'      => [ 'min' => 3, 'max' => 12 ],
				'locale'   => 'en_US',
				'use_html' => true,
				'meta'     => [],
			],
		];
	}

	/**
	 * Set up each test.
	 *
	 * @since 0.11.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
	}

	/**
	 * Verify that both preset routes are registered.
	 *
	 * @test
	 */
	public function it_should_register_the_preset_routes(): void {
		$routes = $this->server->get_routes();

		$this->assertArrayHasKey( '/fakerpress/v1/presets/(?P<module>[a-z_]+)', $routes );
		$this->assertArrayHasKey( '/fakerpress/v1/presets/(?P<module>[a-z_]+)/(?P<id>[A-Za-z0-9\-]+)', $routes );
	}

	/**
	 * Verify that a new preset is created and can be listed back.
	 *
	 * @test
	 */
	public function it_should_create_and_list_a_preset(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload() );
		$this->assert_success_response( $response, 200 );

		$data   = $response->get_data();
		$preset = $data['data']['preset'];

		$this->assertSame( 'Seed content', $preset['name'] );
		$this->assertSame( 'posts', $preset['module'] );
		$this->assertArrayHasKey( 'settings', $preset );

		$list = $this->dispatch_rest_request( 'GET', $this->route );
		$this->assert_success_response( $list, 200 );

		$presets = $list->get_data()['data']['presets'];
		$this->assertCount( 1, $presets );
		$this->assertSame( $preset['id'], $presets[0]['id'] );
	}

	/**
	 * Verify that saving with an existing ID updates the preset in place.
	 *
	 * @test
	 */
	public function it_should_update_an_existing_preset_by_id(): void {
		$this->set_admin_user();

		$created = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload() )->get_data()['data']['preset'];

		$payload = $this->preset_payload( 'Seed content v2' );
		$payload['id'] = $created['id'];
		$payload['settings']['qty'] = [ 'min' => 5, 'max' => 5 ];

		$updated = $this->dispatch_rest_request( 'POST', $this->route, $payload );
		$this->assert_success_response( $updated, 200 );

		$preset = $updated->get_data()['data']['preset'];
		$this->assertSame( $created['id'], $preset['id'] );
		$this->assertSame( 'Seed content v2', $preset['name'] );

		$list = $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'];
		$this->assertCount( 1, $list );
		$this->assertSame( [ 'min' => 5, 'max' => 5 ], $list[0]['settings']['qty'] );
	}

	/**
	 * Verify that a second preset with the same name (any case) is rejected.
	 *
	 * @test
	 */
	public function it_should_reject_a_duplicate_name_with_409(): void {
		$this->set_admin_user();

		$this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( 'Seed content' ) );

		$response = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( 'seed content' ) );

		$this->assert_error_response( $response, 'fakerpress_preset_duplicate_name', 409 );
	}

	/**
	 * Verify that a preset can be deleted and a second delete reports 404.
	 *
	 * @test
	 */
	public function it_should_delete_a_preset(): void {
		$this->set_admin_user();

		$created = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload() )->get_data()['data']['preset'];

		$response = $this->dispatch_rest_request( 'DELETE', "{$this->route}/{$created['id']}" );
		$this->assert_success_response( $response, 200 );

		$second = $this->dispatch_rest_request( 'DELETE', "{$this->route}/{$created['id']}" );
		$this->assert_error_response( $second, 'preset_not_found', 404 );

		$list = $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'];
		$this->assertCount( 0, $list );
	}

	/**
	 * Verify that updates against an unknown ID report 404, not a silent create.
	 *
	 * @test
	 */
	public function it_should_report_404_when_updating_an_unknown_preset(): void {
		$this->set_admin_user();

		$payload = $this->preset_payload();
		$payload['id'] = wp_generate_uuid4();

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );

		$this->assert_error_response( $response, 'preset_not_found', 404 );
	}

	/**
	 * Verify that an invalid module slug is rejected by schema validation.
	 *
	 * @test
	 */
	public function it_should_reject_an_unknown_module_slug(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/presets/widgets', $this->preset_payload() );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		$this->assertArrayHasKey( 'module', $response->get_data()['data']['params'] );
	}

	/**
	 * Verify that a malformed UUID is rejected before anything is stored.
	 *
	 * @test
	 */
	public function it_should_reject_a_malformed_preset_id(): void {
		$this->set_admin_user();

		$payload = $this->preset_payload();
		$payload['id'] = 'not-a-uuid';

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );

		$this->assertSame( 400, $response->get_status() );
		// WordPress's `uuid` format validation or our own ID check both reject it.
		$this->assertContains( $response->get_data()['code'], [ 'rest_invalid_param', 'fakerpress_preset_invalid_id' ] );
	}

	/**
	 * Verify that empty settings are rejected with a 400.
	 *
	 * @test
	 */
	public function it_should_reject_empty_settings(): void {
		$this->set_admin_user();

		$payload = [ 'name' => 'Empty one', 'settings' => [] ];

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'fakerpress_preset_empty_settings', $response->get_data()['code'] );
	}

	/**
	 * Verify that a missing name is named in the 400's params.
	 *
	 * @test
	 */
	public function it_should_reject_a_missing_name(): void {
		$this->set_admin_user();

		$payload = [ 'settings' => [ 'qty' => [ 'min' => 1, 'max' => 1 ] ] ];

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );

		$this->assertSame( 400, $response->get_status() );
		// WordPress's required-args check names a missing required parameter this way.
		$this->assertSame( 'rest_missing_callback_param', $response->get_data()['code'] );
		$this->assertContains( 'name', $response->get_data()['data']['params'] );
	}

	/**
	 * Verify that a blank-after-trim name is rejected with a 400.
	 *
	 * @test
	 */
	public function it_should_reject_a_blank_name(): void {
		$this->set_admin_user();

		$payload = $this->preset_payload( '   ' );

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'fakerpress_preset_invalid_name', $response->get_data()['code'] );
	}

	/**
	 * Verify that one user cannot see or delete another user's presets.
	 *
	 * @test
	 */
	public function it_should_keep_presets_isolated_per_user(): void {
		$owner_id = $this->set_admin_user();

		$created = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload() )->get_data()['data']['preset'];

		$other_id = $this->set_admin_user();

		$list = $this->dispatch_rest_request( 'GET', $this->route );
		$this->assert_success_response( $list, 200 );
		$this->assertCount( 0, $list->get_data()['data']['presets'] );

		$delete = $this->dispatch_rest_request( 'DELETE', "{$this->route}/{$created['id']}" );
		$this->assert_error_response( $delete, 'preset_not_found', 404 );

		wp_set_current_user( $owner_id );

		$own = $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'];
		$this->assertCount( 1, $own );
		$this->assertSame( $created['id'], $own[0]['id'] );

		$repository = make( Repository::class );
		$this->assertCount( 1, $repository->for_module( $owner_id, 'posts' ) );
		$this->assertCount( 0, $repository->for_module( $other_id, 'posts' ) );
	}

	/**
	 * Verify that presets are separated by module boundary.
	 *
	 * @test
	 */
	public function it_should_separate_presets_by_module(): void {
		$this->set_admin_user();

		$this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( 'Posts preset' ) );
		$this->dispatch_rest_request( 'POST', '/fakerpress/v1/presets/terms', $this->preset_payload( 'Terms preset' ) );

		$posts = $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'];
		$terms = $this->dispatch_rest_request( 'GET', '/fakerpress/v1/presets/terms' )->get_data()['data']['presets'];

		$this->assertCount( 1, $posts );
		$this->assertCount( 1, $terms );
		$this->assertSame( 'Posts preset', $posts[0]['name'] );
		$this->assertSame( 'Terms preset', $terms[0]['name'] );
	}

	/**
	 * A user with the module's capability still needs the one set under "Who can generate".
	 *
	 * @since 0.13.0
	 *
	 * @test
	 */
	public function it_should_require_the_access_capability(): void {
		$this->set_user_with_role( 'editor' );

		$response = $this->dispatch_rest_request( 'GET', '/fakerpress/v1/presets/posts' );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Verify that the module in the URL drives the required capability.
	 *
	 * A user with publish_posts (author) can use posts presets but cannot use
	 * users presets, which need create_users. The site-wide access capability is lowered, so
	 * only the module's own one decides.
	 *
	 * @test
	 */
	public function it_should_require_the_module_generate_capability(): void {
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'read' );
		$this->set_user_with_role( 'author' );

		$posts = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload() );
		$this->assert_success_response( $posts, 200 );

		$users = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/presets/users', $this->preset_payload() );
		$this->assertSame( 403, $users->get_status() );
		$this->assertSame( 'rest_forbidden', $users->get_data()['code'] );
	}

	/**
	 * Verify that logged-out requests are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_unauthenticated_requests(): void {
		wp_set_current_user( 0 );

		$save   = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload() );
		$list   = $this->dispatch_rest_request( 'GET', $this->route );
		$delete = $this->dispatch_rest_request( 'DELETE', "{$this->route}/" . wp_generate_uuid4() );

		$this->assert_error_response( $save, 'rest_not_logged_in', 401 );
		$this->assert_error_response( $list, 'rest_not_logged_in', 401 );
		$this->assert_error_response( $delete, 'rest_not_logged_in', 401 );
	}

	/**
	 * Verify that another user cannot update a preset by ID.
	 *
	 * @test
	 */
	public function it_should_return_404_when_updating_another_users_preset(): void {
		$owner_id = $this->set_admin_user();

		$created = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( 'My seed' ) )->get_data()['data']['preset'];

		// A second user who shares the capability must not be able to reach by ID.
		$this->set_admin_user();

		$payload           = $this->preset_payload( 'Hijacked' );
		$payload['id']     = $created['id'];
		$payload['settings'] = [
			'qty'    => [ 'min' => 99, 'max' => 99 ],
			'locale' => 'fr_FR',
		];

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );
		$this->assert_error_response( $response, 'preset_not_found', 404 );

		// The owner's preset is untouched.
		wp_set_current_user( $owner_id );

		$own = $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'];
		$this->assertCount( 1, $own );
		$this->assertSame( 'My seed', $own[0]['name'] );
		$this->assertSame( 3, $own[0]['settings']['qty']['min'] ?? null );
	}

	/**
	 * Verify that an ID saved for one module cannot be used in another module.
	 *
	 * @test
	 */
	public function it_should_reject_an_id_from_another_module(): void {
		$this->set_admin_user();

		$created = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( 'Posts only' ) )->get_data()['data']['preset'];

		$payload           = $this->preset_payload( 'Wrong module' );
		$payload['id']     = $created['id'];

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/presets/terms', $payload );
		$this->assert_error_response( $response, 'preset_not_found', 404 );

		// The posts preset is still there, in the right module.
		$posts = $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'];
		$this->assertCount( 1, $posts );
		$this->assertSame( $created['id'], $posts[0]['id'] );
	}

	/**
	 * Verify that the same name can exist in different modules.
	 *
	 * @test
	 */
	public function it_should_allow_the_same_name_in_another_module(): void {
		$this->set_admin_user();

		$posts = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( 'Seed' ) );
		$this->assert_success_response( $posts, 200 );

		$terms = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/presets/terms', $this->preset_payload( 'Seed' ) );
		$this->assert_success_response( $terms, 200 );

		$posts_list = $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'];
		$terms_list = $this->dispatch_rest_request( 'GET', '/fakerpress/v1/presets/terms' )->get_data()['data']['presets'];

		$this->assertCount( 1, $posts_list );
		$this->assertCount( 1, $terms_list );
		$this->assertSame( 'Seed', $posts_list[0]['name'] );
		$this->assertSame( 'Seed', $terms_list[0]['name'] );
	}

	/**
	 * Verify that a name longer than the limit is rejected without storing.
	 *
	 * @test
	 */
	public function it_should_reject_a_name_over_100_characters(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( str_repeat( 'a', 101 ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		$this->assertArrayHasKey( 'name', $response->get_data()['data']['params'] );

		$this->assertCount( 0, $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'] );
	}

	/**
	 * Verify that settings which are not an object are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_non_object_settings(): void {
		$this->set_admin_user();

		$payload = [ 'name' => 'Bad shape', 'settings' => 'not-an-object' ];

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		$this->assertArrayHasKey( 'settings', $response->get_data()['data']['params'] );
	}

	/**
	 * Verify that settings nested beyond the allowed depth are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_settings_nested_too_deep(): void {
		$this->set_admin_user();

		$settings = [ 'level' => 'leaf' ];
		for ( $i = 0; $i < 9; $i++ ) {
			$settings = [ 'level' => $settings ];
		}

		$payload = [ 'name' => 'Deep', 'settings' => $settings ];

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'fakerpress_preset_settings_too_deep', $response->get_data()['code'] );
	}

	/**
	 * Verify that settings larger than the byte budget are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_oversized_settings(): void {
		$this->set_admin_user();

		$settings = [];
		for ( $i = 0; $i < 8; $i++ ) {
			$settings[ "field_{$i}" ] = str_repeat( 'x', 10000 );
		}

		$response = $this->dispatch_rest_request( 'POST', $this->route, [ 'name' => 'Huge', 'settings' => $settings ] );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'fakerpress_preset_settings_too_large', $response->get_data()['code'] );
	}

	/**
	 * Verify that saving an unchanged preset is a success, not a 500.
	 *
	 * WordPress's update_user_meta() returns false when the value did not change,
	 * so the repository must treat an unchanged value as a successful save.
	 *
	 * @test
	 */
	public function it_should_accept_an_idempotent_save(): void {
		$this->set_admin_user();

		$payload = $this->preset_payload( 'No-op' );

		$created = $this->dispatch_rest_request( 'POST', $this->route, $payload );
		$this->assert_success_response( $created, 200 );

		$payload['id'] = $created->get_data()['data']['preset']['id'];

		// Saving the exact same preset again should succeed rather than fail.
		$again = $this->dispatch_rest_request( 'POST', $this->route, $payload );
		$this->assert_success_response( $again, 200 );

		$this->assertCount( 1, $this->dispatch_rest_request( 'GET', $this->route )->get_data()['data']['presets'] );
	}

	/**
	 * Verify the per-module preset cap.
	 *
	 * @test
	 */
	public function it_should_stop_at_the_per_module_preset_cap(): void {
		$this->set_admin_user();

		for ( $i = 1; $i <= 50; $i++ ) {
			$response = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( "Preset {$i}" ) );
			$this->assert_success_response( $response, 200 );
		}

		$overflow = $this->dispatch_rest_request( 'POST', $this->route, $this->preset_payload( 'One too many' ) );
		$this->assertSame( 400, $overflow->get_status() );
		$this->assertSame( 'fakerpress_preset_limit_reached', $overflow->get_data()['code'] );

		// Other modules are still writable.
		$other = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/presets/terms', $this->preset_payload( 'Terms fine' ) );
		$this->assert_success_response( $other, 200 );
	}

	/**
	 * Verify that stored settings round-trip faithfully.
	 *
	 * Settings are opaque form values, so ordinary content (percent-escapes,
	 * markup, query templates) is preserved on save and only control bytes are
	 * removed. Output escaping at render time is what protects the admin page.
	 *
	 * @test
	 */
	public function it_should_preserve_settings_except_control_bytes(): void {
		$this->set_admin_user();

		$payload = $this->preset_payload( 'Round trip' );
		unset( $payload['settings'] );
		$payload['settings'] = [
			'query_template' => 'meta_key=foo&meta_value=100%20bar',
			'html_sample'    => '<b>Seed</b>',
			'nested'         => [
				'label'   => "Control\x01byte",
				'min'     => 3,
				'enabled' => true,
				'id'      => null,
			],
			'meta'                  => [
				[
					'type'   => 'wp_query',
					'name'   => '_price',
					'config' => [ 'query' => 'meta_key=price&meta_value_num>5' ],
				],
			],
		];

		$response = $this->dispatch_rest_request( 'POST', $this->route, $payload );
		$this->assert_success_response( $response, 200 );

		$settings = $response->get_data()['data']['preset']['settings'];

		// Ordinary content is preserved exactly, so query templates and HTML restore intact.
		$this->assertSame( 'meta_key=foo&meta_value=100%20bar', $settings['query_template'] );
		$this->assertSame( '<b>Seed</b>', $settings['html_sample'] );
		$this->assertSame( 3, $settings['nested']['min'] );
		$this->assertTrue( $settings['nested']['enabled'] );
		$this->assertNull( $settings['nested']['id'] );
		$this->assertSame( 'Controlbyte', $settings['nested']['label'] );
		$this->assertSame( 'meta_key=price&meta_value_num>5', $settings['meta'][0]['config']['query'] );
	}
}
