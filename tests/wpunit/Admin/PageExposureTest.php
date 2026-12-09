<?php
/**
 * Tests for which requests count as a FakerPress admin page, and for the legacy markup helpers.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin;
use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Assets;
use FakerPress\Field;
use FakerPress\Utils;

use function FakerPress\make;

/**
 * Class PageExposureTest
 *
 * Only the query string says which admin page is open, the value WordPress checks page access against,
 * and the page configuration is only printed for a user who can use the view.
 *
 * @since 0.12.0
 */
class PageExposureTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The request superglobals as they were before the test.
	 *
	 * @var array<string, array>
	 */
	private array $saved = [];

	/**
	 * @inheritDoc
	 */
	public function setUp(): void {
		parent::setUp();

		$this->saved = [
			'get'     => $_GET,
			'post'    => $_POST,
			'request' => $_REQUEST,
		];

		if ( ! class_exists( Field::class, false ) ) {
			$this->setExpectedDeprecated( 'src/FakerPress/Field.php' );
			class_exists( Field::class );
		}
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_GET     = $this->saved['get'];
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		wp_dequeue_script( 'fakerpress-admin-react' );
		wp_deregister_script( 'fakerpress-admin-react' );
		wp_dequeue_style( 'fakerpress-admin-react-styles' );
		wp_deregister_style( 'fakerpress-admin-react-styles' );

		parent::tearDown();
	}

	/**
	 * Sets the request up as one role opening a view, with the values in the query string or in the body.
	 *
	 * @since 0.12.0
	 *
	 * @param string $role   Role of the current user.
	 * @param string $view   View slug.
	 * @param bool   $posted Whether `page` and `view` come in the request body instead of the query string.
	 *
	 * @return void
	 */
	private function visit( string $role, string $view, bool $posted = false ): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => $role ] ) );

		$values = [
			'page' => 'fakerpress',
			'view' => $view,
		];

		$_GET     = $posted ? [] : $values;
		$_POST    = $posted ? $values : [];
		$_REQUEST = $values;
	}

	/**
	 * Registers the React bundle the way a FakerPress page does, and returns the configuration printed for a view.
	 *
	 * @since 0.12.0
	 *
	 * @param string $view View slug.
	 *
	 * @return string The inline script, empty when nothing is printed.
	 */
	private function get_printed_config( string $view ): string {
		make( Assets::class )->register_react_assets();
		make( View_Factory::class )->get( $view )->localize_page_config();

		return (string) wp_scripts()->get_data( 'fakerpress-admin-react', 'data' );
	}

	/**
	 * `page` and `view` in a request body do not make another admin screen a FakerPress page.
	 *
	 * @test
	 */
	public function it_should_not_take_the_page_from_the_request_body(): void {
		foreach ( [ 'subscriber', 'administrator' ] as $role ) {
			$this->visit( $role, 'users', true );

			$this->assertFalse( make( Admin::class )->is_active(), $role );
			$this->assertFalse( make( View_Factory::class )->get( 'users' )->is_current_view(), $role );
			$this->assertFalse( make( View_Factory::class )->get( 'error' )->is_current_view(), $role );
			$this->assertNull( make( View_Factory::class )->get_current_view(), $role );
			$this->assertSame( '', $this->get_printed_config( 'users' ), $role );
			$this->assertFalse( wp_script_is( 'fakerpress-admin-react', 'enqueued' ), $role );
		}
	}

	/**
	 * The page configuration and the bundle are only for a user who can use the view.
	 *
	 * @test
	 */
	public function it_should_only_print_the_page_config_for_a_user_who_can_use_the_view(): void {
		$this->visit( 'subscriber', 'users' );

		$this->assertSame( '', $this->get_printed_config( 'users' ) );
		$this->assertFalse( wp_script_is( 'fakerpress-admin-react', 'enqueued' ) );

		// An editor can use the generator views, not the settings.
		$this->visit( 'editor', 'settings' );

		$this->assertSame( '', $this->get_printed_config( 'settings' ) );
		$this->assertFalse( wp_script_is( 'fakerpress-admin-react', 'enqueued' ) );

		$this->visit( 'administrator', 'users' );

		$this->assertTrue( make( Admin::class )->is_active() );
		$this->assertTrue( make( View_Factory::class )->get( 'users' )->is_current_view() );
		$this->assertStringContainsString( 'requestNonce', $this->get_printed_config( 'users' ) );
		$this->assertTrue( wp_script_is( 'fakerpress-admin-react', 'enqueued' ) );
	}

	/**
	 * A `page` that is not a string is not a FakerPress page, and is not an error.
	 *
	 * @test
	 */
	public function it_should_ignore_a_page_that_is_not_a_string(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$_GET     = [
			'page' => [ 'fakerpress' ],
			'view' => [ 'users' ],
		];
		$_REQUEST = $_GET;

		$this->assertFalse( make( Admin::class )->is_active() );
		$this->assertNull( make( View_Factory::class )->get_current_view() );
	}

	/**
	 * Attribute names and values are escaped.
	 *
	 * @test
	 */
	public function it_should_escape_attributes(): void {
		$html = Utils::attr(
			[
				'value'        => '"><script>alert(1)</script>',
				'x" onclick="' => 'y',
				'">'           => 'dropped',
				'_config'      => [ 'a' => '"<b>' ],
				'class'        => [ 'one', 'two"three' ],
				'disabled'     => true,
				'hidden'       => false,
			]
		);

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( ' onclick', $html );
		$this->assertStringContainsString( ' xonclick="y"', $html );
		$this->assertStringContainsString( 'value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html );
		$this->assertStringContainsString( 'data-config="{&quot;a&quot;:&quot;\&quot;&lt;b&gt;&quot;}"', $html );
		$this->assertStringContainsString( 'class="fp-one fp-twothree"', $html );
		$this->assertStringContainsString( ' disabled ', $html );
		$this->assertStringNotContainsString( 'hidden', $html );
		$this->assertStringNotContainsString( 'dropped', $html );
	}

	/**
	 * The legacy field label, description and heading keep safe markup only.
	 *
	 * @test
	 */
	public function it_should_filter_the_legacy_field_texts(): void {
		$text      = 'See <a href="https://example.org">the docs</a><script>alert(1)</script><img src=x onerror=alert(1)>';
		$container = (object) [
			'type'        => 'text',
			'id'          => [ 'sample' ],
			'label'       => $text,
			'description' => $text,
		];

		$outputs = [
			Field::label( $container ),
			Field::description( $container ),
			Field::type_heading(
				[
					'type'        => 'heading',
					'title'       => $text,
					'description' => $text,
				]
			),
		];

		foreach ( $outputs as $output ) {
			$this->assertStringContainsString( '<a href="https://example.org">the docs</a>', $output );
			$this->assertStringNotContainsString( '<script>', $output );
			$this->assertStringNotContainsString( 'onerror', $output );
		}
	}
}
