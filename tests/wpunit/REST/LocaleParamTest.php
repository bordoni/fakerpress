<?php
/**
 * Tests for the locale argument shared by the generation endpoints.
 *
 * @since 0.10.3
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Tests\Traits\REST_Test_Case;
use WP_REST_Response;

/**
 * Class LocaleParamTest
 *
 * @since 0.10.3
 */
class LocaleParamTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * Set up each test.
	 *
	 * @since 0.10.3
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->set_admin_user();
	}

	/**
	 * Verify every generation endpoint advertises the locale argument.
	 *
	 * @test
	 */
	public function it_should_expose_locale_arg_on_every_generate_endpoint(): void {
		$routes = [
			'/fakerpress/v1/posts/generate',
			'/fakerpress/v1/users/generate',
			'/fakerpress/v1/terms/generate',
			'/fakerpress/v1/comments/generate',
			'/fakerpress/v1/attachments/generate',
		];

		$registered = rest_get_server()->get_routes();

		foreach ( $routes as $route ) {
			$this->assertArrayHasKey( $route, $registered, $route . ' should be registered.' );
			$this->assertArrayHasKey( 'locale', $registered[ $route ][0]['args'], $route . ' should expose the locale arg.' );
		}
	}

	/**
	 * Verify an unknown locale is rejected before generation runs.
	 *
	 * @test
	 */
	public function it_should_reject_an_unknown_locale(): void {
		$response = $this->generate_with_locale( 'users', 'xx_XX' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] ?? '' );
	}

	/**
	 * Verify a non-string locale is rejected instead of fatally erroring.
	 *
	 * @test
	 */
	public function it_should_reject_a_non_string_locale(): void {
		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/users/generate',
			[
				'qty'    => [
					'min' => 1,
					'max' => 1,
				],
				'locale' => [ 'fr_FR' ],
			]
		);

		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * Verify a shipped locale is accepted.
	 *
	 * @test
	 */
	public function it_should_accept_a_known_locale(): void {
		$response = $this->generate_with_locale( 'users', 'fr_FR' );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Verify non-ASCII locales still produce unique, valid user logins.
	 *
	 * @test
	 */
	public function it_should_generate_unique_ascii_logins_for_non_ascii_names(): void {
		$response = $this->generate_with_locale( 'users', 'ja_JP', 2 );

		$this->assertSame( 200, $response->get_status() );

		$ids    = $response->get_data()['data']['ids'];
		$logins = [];

		$this->assertCount( 2, $ids );

		foreach ( $ids as $id ) {
			$user = get_userdata( $id );

			$this->assertNotFalse( $user );
			$this->assertMatchesRegularExpression( '/^[a-z0-9_.@-]+$/', $user->user_login );
			$this->assertNotSame( '', preg_replace( '/[^a-z0-9]/', '', $user->user_login ) );
			$logins[] = $user->user_login;
		}

		$this->assertCount( 2, array_unique( $logins ) );
	}

	/**
	 * Verify meta values follow the selected locale.
	 *
	 * @test
	 */
	public function it_should_localize_generated_meta_values(): void {
		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/posts/generate',
			[
				'qty'        => [
					'min' => 1,
					'max' => 1,
				],
				'post_types' => 'post',
				'locale'     => 'ja_JP',
				'meta'       => [
					[
						'type'     => 'person',
						'name'     => 'fp_locale_person',
						'template' => '{% first_name %}|{% last_name %}',
						'gender'   => 'female',
						'weight'   => 100,
					],
				],
			]
		);

		$this->assertSame( 200, $response->get_status() );

		$ids = $response->get_data()['data']['ids'];
		$this->assertNotEmpty( $ids );

		$value = get_post_meta( $ids[0], 'fp_locale_person', true );

		$this->assertMatchesRegularExpression( '/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u', $value );
	}

	/**
	 * Dispatch a single-item generate request with a locale.
	 *
	 * @since 0.10.3
	 *
	 * @param string $module Endpoint name, e.g. 'users'.
	 * @param string $locale Locale code to send.
	 * @param int    $qty    Exact quantity to generate.
	 *
	 * @return WP_REST_Response
	 */
	private function generate_with_locale( string $module, string $locale, int $qty = 1 ): WP_REST_Response {
		return $this->dispatch_rest_request(
			'POST',
			"/fakerpress/v1/{$module}/generate",
			[
				'qty'    => [
					'min' => $qty,
					'max' => $qty,
				],
				'locale' => $locale,
			]
		);
	}
}
