<?php

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\View\Attachment_View;
use FakerPress\Admin\View\Comment_View;
use FakerPress\Admin\View\Post_View;
use FakerPress\Admin\View\Term_View;
use FakerPress\Admin\View\User_View;
use FakerPress\Ajax;
use FakerPress\Field;
use FakerPress\Fields;
use FakerPress\Plugin;
use function FakerPress\make;

/**
 * Tests for the legacy deprecation notices.
 *
 * @since 0.11.0
 */
class LegacyDeprecationTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Request globals saved before each test.
	 *
	 * @var array
	 */
	private $saved = [];

	/**
	 * @inheritDoc
	 */
	public function setUp(): void {
		parent::setUp();

		$this->saved = [
			'post'    => $_POST,
			'request' => $_REQUEST,
			'method'  => $_SERVER['REQUEST_METHOD'] ?? null,
		];

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		$_POST    = $this->saved['post'];
		$_REQUEST = $this->saved['request'];

		unset( $_SERVER['REQUEST_METHOD'] );

		if ( $this->saved['method'] !== null ) {
			$_SERVER['REQUEST_METHOD'] = $this->saved['method'];
		}

		parent::tearDown();
	}

	/**
	 * Legacy generator views and the REST resource that replaces each.
	 *
	 * @since 0.11.0
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function legacy_view_provider(): array {
		return [
			'posts'       => [ Post_View::class, 'posts' ],
			'users'       => [ User_View::class, 'users' ],
			'terms'       => [ Term_View::class, 'terms' ],
			'comments'    => [ Comment_View::class, 'comments' ],
			'attachments' => [ Attachment_View::class, 'attachments' ],
		];
	}

	/**
	 * Verify a nonce-valid legacy POST reports the handler's deprecation.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 * @dataProvider legacy_view_provider
	 *
	 * @param string $view     View class.
	 * @param string $resource REST resource that replaces it.
	 */
	public function it_should_deprecate_the_legacy_view_request_handler( string $view, string $resource ): void {
		$method   = $view . '::parse_request';
		$captured = null;

		$this->setExpectedDeprecated( $method );

		// Stop right after the notice: generating content is not what this test covers.
		$stop = static function ( $function, $replacement, $version ) use ( $method, &$captured ) {
			if ( $function !== $method ) {
				return;
			}

			$captured = [ $replacement, $version ];

			throw new \RuntimeException( 'Stop after the deprecation notice.' );
		};

		add_action( 'deprecated_function_run', $stop, 20, 3 );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [ '_wpnonce' => wp_create_nonce( $view::get_request_nonce_action() ) ];
		$_REQUEST                  = $_POST;

		try {
			make( $view )->parse_request();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		} finally {
			remove_action( 'deprecated_function_run', $stop, 20 );
		}

		$this->assertNotNull( $captured, 'The legacy handler should trigger a deprecation notice.' );
		$this->assertSame( '0.11.0', $captured[1] );
		$this->assertStringContainsString( "/fakerpress/v1/{$resource}/generate", $captured[0] );
	}

	/**
	 * Verify a plain page load never reaches the legacy handler's notice.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 * @dataProvider legacy_view_provider
	 *
	 * @param string $view View class.
	 */
	public function it_should_not_notice_on_a_get_request( string $view ): void {
		$_SERVER['REQUEST_METHOD'] = 'GET';

		// Any deprecation notice here fails the test.
		$this->assertNull( make( $view )->parse_request() );
	}

	/**
	 * Verify loading the legacy Field class reports the file's deprecation.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_deprecate_the_legacy_field_file(): void {
		if ( class_exists( Field::class, false ) ) {
			$this->markTestSkipped( 'Field.php was already loaded by an earlier test.' );
		}

		$this->setExpectedDeprecated( 'src/FakerPress/Field.php' );

		$this->assertTrue( class_exists( Field::class ) );
	}

	/**
	 * Verify the AJAX term search reports its deprecation.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_deprecate_the_ajax_term_search(): void {
		$captured = [];

		// setExpectedDeprecated() checks the notice fired; this listener also checks its version and replacement.
		$listener = static function ( $function, $replacement, $version ) use ( &$captured ) {
			$captured[] = [
				'function'    => $function,
				'replacement' => $replacement,
				'version'     => $version,
			];
		};

		add_action( 'deprecated_function_run', $listener, 10, 3 );

		$this->setExpectedDeprecated( Ajax::class . '::search_terms' );

		try {
			$response = make( Ajax::class )->search_terms(
				[
					'search'     => '',
					'post_type'  => [],
					'taxonomies' => [ 'category' ],
					'exclude'    => [],
					'page'       => 1,
					'page_limit' => 10,
					'nonce'      => wp_create_nonce( Plugin::$slug . '-select2-search_terms' ),
				]
			);
		} finally {
			remove_action( 'deprecated_function_run', $listener, 10 );
		}

		$this->assertIsObject( $response, 'The non-AJAX call should return the response object.' );

		$notices = array_values(
			array_filter(
				$captured,
				static function ( $notice ) {
					return $notice['function'] === Ajax::class . '::search_terms';
				}
			)
		);

		$this->assertNotEmpty( $notices, 'The term search should trigger a deprecation notice.' );

		$notice = $notices[0];

		$this->assertSame( '0.11.0', $notice['version'] );
		$this->assertStringContainsString( '/fakerpress/v1/terms/search', $notice['replacement'] );
	}

	/**
	 * Verify a term search with a bad nonce is rejected without a deprecation notice.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_not_notice_on_a_rejected_term_search(): void {
		// Any deprecation notice here fails the test.
		$response = make( Ajax::class )->search_terms( [ 'nonce' => 'not-a-nonce' ] );

		$this->assertFalse( $response->status );
	}

	/**
	 * Verify a term search from a user without the capability is rejected without a deprecation notice.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_not_notice_on_an_unauthorized_term_search(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		// Any deprecation notice here fails the test.
		$response = make( Ajax::class )->search_terms( [ 'nonce' => wp_create_nonce( Plugin::$slug . '-select2-search_terms' ) ] );

		$this->assertFalse( $response->status );
	}

	/**
	 * Verify hooking the legacy field types filter reports its deprecation.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_deprecate_the_fields_filter(): void {
		$this->setExpectedDeprecated( 'fakerpress.fields' );

		// Each legacy field file reports itself once, the first time it loads.
		$files = [
			'src/FakerPress/Fields/Factory.php'         => Fields\Factory::class,
			'src/FakerPress/Fields/Field_Interface.php' => Fields\Field_Interface::class,
			'src/FakerPress/Fields/Field_Abstract.php'  => Fields\Field_Abstract::class,
			'src/FakerPress/Fields/Raw_Field.php'       => Fields\Raw_Field::class,
			'src/FakerPress/Fields/Fieldset_Field.php'  => Fields\Fieldset_Field::class,
		];

		foreach ( $files as $file => $class ) {
			if ( ! class_exists( $class, false ) && ! interface_exists( $class, false ) ) {
				$this->setExpectedDeprecated( $file );
			}
		}

		$callback = static function ( $types ) {
			return $types;
		};

		add_filter( 'fakerpress.fields', $callback );

		try {
			$types = make( Fields\Factory::class )->get_all_types();
		} finally {
			remove_filter( 'fakerpress.fields', $callback );
		}

		$this->assertArrayHasKey( Fields\Raw_Field::get_slug(), $types, 'The legacy types still resolve.' );
	}
}
