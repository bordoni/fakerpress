<?php

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\View\Attachment_View;
use FakerPress\Admin\View\Comment_View;
use FakerPress\Admin\View\Post_View;
use FakerPress\Admin\View\Term_View;
use FakerPress\Admin\View\User_View;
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
	 * Verify a posted generator form, nonce and all, no longer generates anything: only the REST API does.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 * @dataProvider legacy_view_provider
	 *
	 * @param string $view   View class.
	 * @param string $module Slug of the module the form used to reach.
	 */
	public function it_should_not_generate_from_a_posted_form( string $view, string $module ): void {
		static::factory()->post->create();

		$count = static function (): array {
			return [
				'posts'    => array_sum( (array) wp_count_posts( 'post' ) ) + array_sum( (array) wp_count_posts( 'page' ) ) + array_sum( (array) wp_count_posts( 'attachment' ) ),
				'users'    => count_users()['total_users'],
				'terms'    => (int) wp_count_terms(),
				'comments' => get_comments(
					[
						'count'  => true,
						'status' => 'any',
					]
				),
			];
		};
		$before = $count();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [
			'_wpnonce'   => wp_create_nonce( $view::get_request_nonce_action() ),
			'fakerpress' => [
				'qty'        => 3,
				'post_types' => 'page',
				'taxonomies' => 'category',
				'roles'      => 'subscriber',
			],
		];
		$_REQUEST                  = $_POST;

		// No deprecation notice either: nothing of the handler is left to run.
		make( $view )->parse_request();

		$this->assertSame( $before, $count(), $module );
		$this->assertSame( \FakerPress\Admin\View\Abstract_View::class, ( new \ReflectionMethod( $view, 'parse_request' ) )->getDeclaringClass()->getName() );
	}

	/**
	 * Verify the legacy field classes, AJAX term search and REST helpers are gone.
	 *
	 * @since 0.13.0
	 *
	 * @test
	 */
	public function it_should_have_removed_the_deprecated_apis(): void {
		foreach ( [ \FakerPress\Field::class, \FakerPress\Fields\Factory::class, \FakerPress\Fields\Field_Abstract::class, \FakerPress\Fields\Fieldset_Field::class, \FakerPress\Fields\Raw_Field::class ] as $class ) {
			$this->assertFalse( class_exists( $class ), $class . ' should be removed.' );
		}

		$this->assertFalse( interface_exists( \FakerPress\Fields\Field_Interface::class ) );

		$ajax = make( \FakerPress\Ajax::class );

		$this->assertFalse( method_exists( $ajax, 'search_terms' ) );
		$this->assertFalse( has_action( 'wp_ajax_fakerpress.select2-search_terms' ) );

		foreach ( [ 'validate_parameter_type', 'sanitize_parameter', 'sanitize_array_parameter', 'sanitize_object_parameter' ] as $method ) {
			$this->assertFalse( method_exists( \FakerPress\REST\Abstract_Endpoint::class, $method ), $method . ' should be removed.' );
		}

		$this->assertFalse( method_exists( \FakerPress\REST\Controller::class, 'ensure_rest_routes' ) );

		foreach ( [ Post_View::class, User_View::class, Term_View::class, Comment_View::class, Attachment_View::class ] as $view ) {
			$nonces = ( new \ReflectionMethod( $view, 'get_ajax_nonces' ) )->invoke( make( $view ) );

			$this->assertArrayNotHasKey( 'search_terms', $nonces, $view . ' should not register a term search nonce.' );
		}
	}
}
