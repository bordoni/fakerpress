<?php
/**
 * Tests for the capability required to generate.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\Security
 */

namespace FakerPress\Tests\Security;

use FakerPress\Admin;
use FakerPress\Admin\View\Attachment_View;
use FakerPress\Admin\View\Post_View;
use FakerPress\Admin\View\Settings_View;
use FakerPress\Admin\View\User_View;
use FakerPress\Assets;
use FakerPress\Module\Meta;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\get_generate_capability;
use function FakerPress\make;
use const FakerPress\GENERATE_CAPABILITY_OPTION;

/**
 * Class GenerateCapabilityTest
 *
 * The capability is a FakerPress setting, `manage_options` by default, that a filter can override. The REST
 * endpoints, the admin pages and their menu, the legacy posted forms and the `wp_query` meta type all ask for it.
 *
 * @since 0.12.0
 */
class GenerateCapabilityTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;
	use Mocks_Image_Requests;

	/**
	 * Request globals saved before each test.
	 *
	 * @var array
	 */
	private array $saved = [];

	/**
	 * Set up each test.
	 *
	 * @since 0.12.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->mock_image_requests();

		$this->saved = [
			'get'     => $_GET,
			'post'    => $_POST,
			'request' => $_REQUEST,
			'method'  => $_SERVER['REQUEST_METHOD'] ?? null,
		];

		// Queued notices are static; start each test without the earlier ones.
		( new \ReflectionProperty( Admin::class, 'messages' ) )->setValue( null, [] );
	}

	/**
	 * Clean up after each test.
	 *
	 * @since 0.12.0
	 */
	public function tear_down(): void {
		$_GET     = $this->saved['get'];
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		unset( $_SERVER['REQUEST_METHOD'], $GLOBALS['menu'], $GLOBALS['submenu'] );

		if ( null !== $this->saved['method'] ) {
			$_SERVER['REQUEST_METHOD'] = $this->saved['method'];
		}

		parent::tear_down();
	}

	/**
	 * Asks the posts endpoint for one post written by the current user.
	 *
	 * @since 0.12.0
	 *
	 * @return int The response status.
	 */
	private function generate_post_status(): int {
		return $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/posts/generate',
			[
				'quantity'   => 1,
				'post_types' => 'post',
				'author'     => (string) get_current_user_id(),
			]
		)->get_status();
	}

	/**
	 * Whether the current user may run a posted legacy generate form for posts.
	 *
	 * @since 0.12.0
	 *
	 * @return bool
	 */
	private function can_post_legacy_form(): bool {
		$can_generate = new \ReflectionMethod( Post_View::class, 'current_user_can_generate' );
		$can_generate->setAccessible( true );

		return $can_generate->invoke( make( Post_View::class ) );
	}

	/**
	 * Posts the Settings form that saves the capability, as the React page sends it.
	 *
	 * @since 0.12.0
	 *
	 * @param mixed $capability The capability to save.
	 */
	private function post_setting( mixed $capability ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [
			'_wpnonce'   => wp_create_nonce( Settings_View::get_request_nonce_action() ),
			'fakerpress' => [
				'generate_capability' => $capability,
				'actions'             => [ 'save' => '1' ],
			],
		];
		$_REQUEST                  = $_POST;

		make( Settings_View::class )->parse_request();
	}

	/**
	 * Until the setting changes, only administrators generate, reach the pages or run the `wp_query` meta type.
	 *
	 * @test
	 */
	public function it_should_only_let_administrators_generate_by_default(): void {
		$page_id = static::factory()->post->create( [ 'post_type' => 'page' ] );

		$this->assertSame( 'manage_options', get_generate_capability() );

		foreach ( [ 'editor', 'author' ] as $role ) {
			$this->set_user_with_role( $role );

			$this->assertSame( 403, $this->generate_post_status(), $role );
			$this->assertFalse( $this->can_post_legacy_form(), $role );
			$this->assertFalse( make( Post_View::class )->current_user_can_access(), $role );
			$this->assertSame( 'do_not_allow', make( Post_View::class )->get_menu_capability(), $role );
			$this->assertSame( 'do_not_allow', make( Settings_View::class )->get_menu_capability(), $role );
			$this->assertNull( make( Meta::class )->get_faker()->meta_type_wp_query( "post_type=page&p={$page_id}", 100 ), $role );
		}

		$this->set_admin_user();

		$this->assertSame( 200, $this->generate_post_status() );
		$this->assertTrue( $this->can_post_legacy_form() );
		$this->assertSame( 'manage_options', make( Post_View::class )->get_menu_capability() );
		$this->assertSame( 'manage_options', make( Settings_View::class )->get_menu_capability() );
		$this->assertSame( $page_id, make( Meta::class )->get_faker()->meta_type_wp_query( "post_type=page&p={$page_id}", 100 ) );
	}

	/**
	 * With the setting at `edit_posts`, editors and authors generate what their role allows and reach those pages.
	 *
	 * @test
	 */
	public function it_should_let_the_roles_the_setting_names_generate(): void {
		$page_id = static::factory()->post->create( [ 'post_type' => 'page' ] );

		update_option( GENERATE_CAPABILITY_OPTION, 'edit_posts' );

		foreach ( [ 'editor', 'author' ] as $role ) {
			$this->set_user_with_role( $role );

			$this->assertSame( 200, $this->generate_post_status(), $role );
			$this->assertSame( 200, $this->dispatch_rest_request( 'POST', '/fakerpress/v1/attachments/generate', [ 'quantity' => 1 ] )->get_status(), $role );
			$this->assertSame( 403, $this->dispatch_rest_request( 'POST', '/fakerpress/v1/users/generate', [ 'quantity' => 1 ] )->get_status(), 'Still needs create_users.' );
			$this->assertFalse( $this->can_post_legacy_form(), 'A posted form skips the checks the endpoint makes, so it stays for administrators.' );
			$this->assertSame( 'edit_posts', make( Post_View::class )->get_menu_capability(), $role );
			$this->assertSame( 'do_not_allow', make( User_View::class )->get_menu_capability(), $role );
			$this->assertSame( 'edit_posts', make( Settings_View::class )->get_menu_capability(), 'The top menu the generators sit under.' );
			$this->assertFalse( make( Settings_View::class )->current_user_can_access(), 'The Settings page stays for administrators.' );
			$this->assertSame( $page_id, make( Meta::class )->get_faker()->meta_type_wp_query( "post_type=page&p={$page_id}", 100 ), $role );
		}

		// A contributor has the capability, but no generator's own: nothing to open.
		$this->set_user_with_role( 'contributor' );

		$this->assertSame( 403, $this->generate_post_status() );
		$this->assertSame( 'do_not_allow', make( Post_View::class )->get_menu_capability() );
		$this->assertSame( 'do_not_allow', make( Settings_View::class )->get_menu_capability() );

		$this->set_user_with_role( 'subscriber' );

		$this->assertSame( 403, $this->generate_post_status() );

		$this->set_admin_user();

		$this->assertSame( 200, $this->generate_post_status() );
		$this->assertSame( 'manage_options', make( Settings_View::class )->get_menu_capability() );
	}

	/**
	 * A user who generates gets the pages their role can use, with a 403 for the rest, and no Settings in the menu.
	 *
	 * @test
	 */
	public function it_should_only_open_the_pages_a_role_can_use(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		update_option( GENERATE_CAPABILITY_OPTION, 'publish_posts' );
		$this->set_user_with_role( 'author' );

		do_action( 'admin_menu' );

		$this->assertSame( [ 'fakerpress&view=attachments', 'fakerpress&view=posts' ], array_values( array_column( $GLOBALS['submenu']['fakerpress'], 2 ) ) );

		$page_data = new \ReflectionMethod( Post_View::class, 'get_page_data' );
		$page_data->setAccessible( true );

		$this->assertSame( [ 'post' ], array_column( $page_data->invoke( make( Post_View::class ) )['post_types'], 'name' ), 'Only what an author can publish.' );

		foreach ( [ 'settings' => Settings_View::class, 'users' => User_View::class ] as $slug => $view ) {
			$_GET     = [
				'page' => 'fakerpress',
				'view' => $slug,
			];
			$_REQUEST = $_GET;

			wp_scripts()->remove( 'fakerpress-admin-react' );
			wp_register_script( 'fakerpress-admin-react', 'https://example.org/admin.js', [], '1', true );
			make( $view )->localize_page_config();

			$this->assertFalse( wp_scripts()->get_data( 'fakerpress-admin-react', 'data' ), "No page data for {$slug}." );

			wp_scripts()->remove( 'fakerpress-admin-react' );
			make( Assets::class )->register_react_assets();

			$this->assertFalse( wp_script_is( 'fakerpress-admin-react', 'registered' ), "No bundle for {$slug}." );
			wp_register_script( 'fakerpress-admin-react', 'https://example.org/admin.js', [], '1', true );

			foreach ( [ [ make( $view ), 'render_view' ], [ make( Admin\Menu::class ), 'correctly_set_current_screen' ] ] as $refuses ) {
				try {
					$refuses( null );
					$this->fail( "The {$slug} page opened." );
				} catch ( \WPDieException $refusal ) {
					$this->assertStringContainsString( 'not allowed', $refusal->getMessage() );
				}
			}
		}

		$_GET['view'] = 'posts';
		$_REQUEST     = $_GET;

		// The same call does load the bundle for a page this author can open, so the refusals above are not an empty check.
		wp_scripts()->remove( 'fakerpress-admin-react' );
		make( Assets::class )->register_react_assets();

		$this->assertTrue( wp_script_is( 'fakerpress-admin-react', 'registered' ), 'The bundle loads for the posts page.' );

		make( Post_View::class )->localize_page_config();

		$this->assertStringContainsString( 'fakerpressPageConfig', (string) wp_scripts()->get_data( 'fakerpress-admin-react', 'data' ) );

		// An administrator keeps every page, Settings first.
		unset( $GLOBALS['menu'], $GLOBALS['submenu'] );
		$this->set_admin_user();

		do_action( 'admin_menu' );

		$this->assertSame( 'fakerpress', $GLOBALS['submenu']['fakerpress'][0][2] );
		$this->assertContains( 'fakerpress&view=users', array_column( $GLOBALS['submenu']['fakerpress'], 2 ) );
	}

	/**
	 * The filter receives the setting and has the last word.
	 *
	 * @test
	 */
	public function it_should_let_the_filter_override_the_setting(): void {
		$received = [];
		$answer   = 'manage_options';

		add_filter(
			'fakerpress.rest.access_capability',
			static function ( $capability ) use ( &$received, &$answer ) {
				$received[] = $capability;

				return $answer;
			}
		);

		update_option( GENERATE_CAPABILITY_OPTION, 'edit_posts' );
		$this->set_user_with_role( 'author' );

		$this->assertSame( 403, $this->generate_post_status(), 'The setting allows authors, the filter does not.' );
		$this->assertFalse( make( Post_View::class )->current_user_can_access() );
		$this->assertSame( [ 'edit_posts' ], array_unique( $received ) );

		delete_option( GENERATE_CAPABILITY_OPTION );
		$received = [];
		$answer   = 'publish_posts';

		$this->assertSame( 200, $this->generate_post_status(), 'The setting is the default, the filter allows authors.' );
		$this->assertTrue( make( Post_View::class )->current_user_can_access() );
		$this->assertSame( [ 'manage_options' ], array_unique( $received ) );
	}

	/**
	 * A filter that answers for one endpoint opens that endpoint and its page, and no other.
	 *
	 * @test
	 */
	public function it_should_ask_a_page_for_the_capability_of_its_endpoint(): void {
		add_filter(
			'fakerpress.rest.access_capability',
			static function ( $capability, $endpoint ) {
				return $endpoint && $endpoint->get_base_route() === '/posts' ? 'publish_posts' : $capability;
			},
			10,
			2
		);

		$this->set_user_with_role( 'author' );

		$this->assertSame( 200, $this->generate_post_status() );
		$this->assertSame( 403, $this->dispatch_rest_request( 'POST', '/fakerpress/v1/attachments/generate', [ 'quantity' => 1 ] )->get_status() );
		$this->assertTrue( make( Post_View::class )->current_user_can_access() );
		$this->assertFalse( make( Attachment_View::class )->current_user_can_access() );
		$this->assertSame( 'publish_posts', make( Settings_View::class )->get_menu_capability(), 'The top menu opens for the one page.' );
	}

	/**
	 * Only administrators change the setting, and only to a capability a role on the site has.
	 *
	 * @test
	 */
	public function it_should_only_let_administrators_change_the_setting(): void {
		update_option( GENERATE_CAPABILITY_OPTION, 'edit_others_posts' );

		// An editor generates on this site, and still cannot change who does.
		$this->set_user_with_role( 'editor' );
		$this->post_setting( 'edit_posts' );

		$this->assertSame( 'edit_others_posts', get_option( GENERATE_CAPABILITY_OPTION ) );

		$this->set_admin_user();

		foreach ( [ 'not_a_capability', '', [ 'edit_posts' ], 'EDIT_POSTS' ] as $invalid ) {
			$this->post_setting( $invalid );

			$this->assertSame( 'edit_others_posts', get_option( GENERATE_CAPABILITY_OPTION ), wp_json_encode( $invalid ) );
		}

		$this->post_setting( 'publish_posts' );

		$this->assertSame( 'publish_posts', get_option( GENERATE_CAPABILITY_OPTION ) );
		$this->assertSame( 'publish_posts', get_generate_capability() );

		// A value no role has, saved by other means, does not lock everyone out.
		update_option( GENERATE_CAPABILITY_OPTION, 'not_a_capability' );

		$this->assertSame( 'manage_options', get_generate_capability() );
	}

	/**
	 * The Settings page gets the saved capability, the one in effect and the choices it offers.
	 *
	 * @test
	 */
	public function it_should_give_the_settings_page_the_capabilities_to_choose_from(): void {
		$page_data = new \ReflectionMethod( Settings_View::class, 'get_page_data' );
		$page_data->setAccessible( true );

		$this->set_admin_user();

		$data = $page_data->invoke( make( Settings_View::class ) );

		$this->assertSame( 'manage_options', $data['generate_capability'] );
		$this->assertSame( 'manage_options', $data['generate_capability_effective'] );
		$this->assertSame( [ 'manage_options', 'edit_others_posts', 'publish_posts', 'edit_posts' ], array_column( $data['generate_capabilities'], 'value' ) );

		update_option( GENERATE_CAPABILITY_OPTION, 'upload_files' );
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'edit_pages' );

		$data = $page_data->invoke( make( Settings_View::class ) );

		$this->assertSame( 'upload_files', $data['generate_capability'] );
		$this->assertSame( 'edit_pages', $data['generate_capability_effective'] );
		$this->assertContains( 'upload_files', array_column( $data['generate_capabilities'], 'value' ) );
	}
}
