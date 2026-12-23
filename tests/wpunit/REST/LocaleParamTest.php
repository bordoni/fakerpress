<?php
/**
 * Tests for the locale argument shared by the generation endpoints.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Module\Meta;
use FakerPress\Module\User;
use FakerPress\Tests\Traits\REST_Test_Case;
use WP_REST_Response;

use function FakerPress\get_available_locales;
use function FakerPress\make;

/**
 * Class LocaleParamTest
 *
 * @since 0.11.0
 */
class LocaleParamTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.0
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
		$this->require_intl();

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
		$this->require_intl();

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
	 * Verify the REST arg lists the available locales as a schema enum.
	 *
	 * @test
	 */
	public function it_should_declare_the_locale_enum(): void {
		$args = rest_get_server()->get_routes()['/fakerpress/v1/users/generate'][0]['args'];

		$this->assertSame( array_keys( get_available_locales() ), $args['locale']['enum'] );
		$this->assertSame( 'en_US', $args['locale']['default'] );
	}

	/**
	 * Verify every listed locale has its Faker data in the build.
	 *
	 * @test
	 */
	public function it_should_only_list_shipped_locales(): void {
		$locales = get_available_locales();

		$this->assertArrayHasKey( 'en_US', $locales );

		foreach ( array_keys( $locales ) as $code ) {
			$this->assertTrue( class_exists( 'FakerPress\\ThirdParty\\Faker\\Provider\\' . $code . '\\Person' ), $code . ' should ship.' );
		}
	}

	/**
	 * Verify hosts without intl are not offered the locales Faker cannot transliterate.
	 *
	 * @test
	 */
	public function it_should_leave_out_non_latin_locales_without_intl(): void {
		$without = get_available_locales( false );

		$this->assertArrayHasKey( 'fr_FR', $without );
		$this->assertArrayNotHasKey( 'ja_JP', $without );
		$this->assertArrayNotHasKey( 'zh_CN', $without );
		$this->assertArrayNotHasKey( 'ru_RU', $without );
		$this->assertArrayHasKey( 'ja_JP', get_available_locales( true ) );
	}

	/**
	 * Verify set_locale() falls back to the default for anything that is not an available locale.
	 *
	 * @test
	 */
	public function it_should_ignore_unknown_or_non_string_locales_on_the_module(): void {
		$module = make( User::class );

		$this->assertSame( 'fr_FR', $module->set_locale( 'fr_FR' )->get_locale() );

		foreach ( [ null, '', 'xx_XX', '../en_US', [ 'fr_FR' ], 42 ] as $value ) {
			$this->assertNull( $module->set_locale( $value )->get_locale() );
			$this->assertNotNull( $module->get_faker() );
		}
	}

	/**
	 * Verify a raw request with an array locale (the admin POST path skips REST validation) does not fatal.
	 *
	 * @test
	 */
	public function it_should_generate_with_the_default_locale_when_the_raw_request_locale_is_invalid(): void {
		$ids = make( User::class )->parse_request(
			1,
			[
				'qty'    => 1,
				'locale' => [ 'fr_FR' ],
			]
		);

		$this->assertIsArray( $ids );
		$this->assertCount( 1, $ids );
		$this->assertNull( make( User::class )->get_locale() );
	}

	/**
	 * Verify names that strip to nothing get distinct random logins rather than a shared counter.
	 *
	 * @test
	 */
	public function it_should_not_share_one_fallback_login_base(): void {
		$this->require_intl();

		$response = $this->generate_with_locale( 'users', 'ru_RU', 3 );

		$this->assertSame( 200, $response->get_status() );

		$logins = array_map(
			static fn( $id ) => get_userdata( $id )->user_login,
			$response->get_data()['data']['ids']
		);

		foreach ( $logins as $login ) {
			$this->assertMatchesRegularExpression( '/^user\.[a-z0-9]{8}$/', $login );
		}

		$this->assertCount( 3, array_unique( $logins ) );
	}

	/**
	 * Verify meta tags that only en_US defines (suffix, bs, state...) still work in every locale.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_en_us_formatters_a_locale_lacks(): void {

		// One rule per tag, so a formatter that throws for any single tag fails the request.
		$tags  = [
			'person'  => [ 'suffix' ],
			'company' => [ 'suffix', 'catch_phrase', 'bs' ],
			'geo'     => [ 'city_prefix', 'state', 'state_abbr', 'secondary_address', 'country_code', 'country_abbr' ],
		];
		$rules = [];
		foreach ( $tags as $type => $names ) {
			foreach ( $names as $tag ) {
				// Rule args reach the formatter positionally, so only the person rule carries a gender.
				$rules[] = array_merge(
					[
						'type'     => $type,
						'name'     => "fp_{$type}_{$tag}",
						'template' => "{% {$tag} %}",
					],
					$type === 'person' ? [ 'gender' => 'female' ] : [],
					[ 'weight' => 100 ]
				);
			}
		}

		foreach ( array_keys( get_available_locales() ) as $locale ) {
			$response = $this->dispatch_rest_request(
				'POST',
				'/fakerpress/v1/posts/generate',
				[
					'qty'        => [
						'min' => 1,
						'max' => 1,
					],
					'post_types' => 'post',
					'locale'     => $locale,
					'meta'       => $rules,
				]
			);

			$this->assertSame( 200, $response->get_status(), $locale . ' should generate.' );

			$id = $response->get_data()['data']['ids'][0];
			foreach ( $rules as $rule ) {
				// Written, not necessarily non-empty: it_IT defines its own suffix() over an empty list.
				$this->assertTrue( metadata_exists( 'post', $id, $rule['name'] ), "{$locale} {$rule['name']} should be written." );
			}
		}
	}

	/**
	 * Verify the country code tags still find codes when the locale names countries in its own language.
	 *
	 * @test
	 */
	public function it_should_build_country_codes_in_every_locale(): void {
		foreach ( array_keys( get_available_locales() ) as $locale ) {
			$faker = make( Meta::class )->set_locale( $locale )->get_faker();
			$codes = [];

			// Some English names have no entry in the code table and come back empty, so sample.
			for ( $i = 0; $i < 50; $i++ ) {
				$codes[] = $faker->meta_type_geo( '{% country_code %}', 100 );
			}

			foreach ( $codes as $code ) {
				$this->assertMatchesRegularExpression( '/^([A-Z]{2})?$/', $code, $locale . ' should only build country codes.' );
			}
			$this->assertNotEmpty( array_filter( $codes ), $locale . ' should find country codes.' );
		}

		make( Meta::class )->set_locale( null );
	}

	/**
	 * Verify changing the locale rebuilds a generator that was already built.
	 *
	 * @test
	 */
	public function it_should_rebuild_the_cached_faker_when_the_locale_changes(): void {
		$this->require_intl();

		$module  = make( User::class )->set_locale( null );
		$english = $module->get_faker();

		$this->assertSame( $english, $module->get_faker() );

		$module->set_locale( 'ja_JP' );
		$japanese = $module->get_faker();

		$this->assertNotSame( $english, $japanese );
		$this->assertMatchesRegularExpression( '/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u', $japanese->lastName() );

		$module->set_locale( null );
		$this->assertNotSame( $japanese, $module->get_faker() );
	}

	/**
	 * Verify user meta follows the locale and a quantity range keeps it.
	 *
	 * @test
	 */
	public function it_should_localize_users_and_their_meta_with_a_quantity_range(): void {
		$this->require_intl();

		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/users/generate',
			[
				'qty'    => [
					'min' => 2,
					'max' => 3,
				],
				'locale' => 'ja_JP',
				'meta'   => [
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

		$cjk = '/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u';
		foreach ( $response->get_data()['data']['ids'] as $id ) {
			$this->assertMatchesRegularExpression( $cjk, get_userdata( $id )->first_name );
			$this->assertMatchesRegularExpression( $cjk, get_user_meta( $id, 'fp_locale_person', true ) );
		}
	}

	/**
	 * Verify generated names become clean, lowercase, unique logins.
	 *
	 * @test
	 */
	public function it_should_build_clean_unique_logins(): void {
		$build = new \ReflectionMethod( User::class, 'build_unique_user_login' );
		$build->setAccessible( true );
		$user = make( User::class );

		$this->assertSame( 'ana.da.silva', $build->invoke( $user, 'Ana.da Silva' ) );
		$this->assertSame( 'elodie.dupont', $build->invoke( $user, 'Élodie.Dupont' ) );
		$this->assertMatchesRegularExpression( '/^user\.[a-z0-9]{8}$/', $build->invoke( $user, 'Анна-Мария.Иванова' ) );

		self::factory()->user->create( [ 'user_login' => 'john.doe' ] );
		self::factory()->user->create( [ 'user_login' => 'john.doe-1' ] );

		$this->assertSame( 'john.doe-2', $build->invoke( $user, 'John.Doe' ) );
	}

	/**
	 * Verify an email owned by an unrelated login also gets a unique local part.
	 *
	 * @since 0.12.2
	 *
	 * @test
	 */
	public function it_should_avoid_an_email_that_belongs_to_another_login(): void {
		$build = new \ReflectionMethod( User::class, 'build_unique_user_login_for_email' );
		$build->setAccessible( true );
		$user = make( User::class );

		self::factory()->user->create(
			[
				'user_login' => 'someone.else',
				'user_email' => 'jane.doe@example.org',
			]
		);

		$this->assertSame( 'jane.doe', $build->invoke( $user, 'jane.doe', 'example.net' ) );
		$this->assertSame( 'jane.doe-1', $build->invoke( $user, 'jane.doe', 'example.org' ) );
	}

	/**
	 * Verify email and domain meta stay valid in locales whose names are not Latin.
	 *
	 * @test
	 */
	public function it_should_build_valid_emails_and_domains_in_non_latin_locales(): void {
		$this->require_intl();

		foreach ( [ 'ja_JP', 'zh_CN', 'ru_RU' ] as $locale ) {
			$faker = make( User::class )->set_locale( $locale )->get_faker();

			for ( $i = 0; $i < 20; $i++ ) {
				$this->assertNotFalse( is_email( $faker->email() ), $locale . ' email should be valid.' );
				$this->assertMatchesRegularExpression( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $faker->domainName(), $locale . ' domain should be valid.' );
			}
		}

		make( User::class )->set_locale( null );
	}

	/**
	 * Verify locale providers resolve nested formatters on the module's generator.
	 *
	 * @test
	 */
	public function it_should_resolve_nested_formatters_on_the_module_generator(): void {
		$faker = make( User::class )->set_locale( 'fr_FR' )->get_faker();
		$faker->addProvider(
			new class( $faker ) extends \FakerPress\ThirdParty\Faker\Provider\Base {
				/**
				 * Overrides the locale's last names.
				 *
				 * @return string
				 */
				public function lastName(): string {
					return 'Zebulon';
				}
			}
		);

		$this->assertStringContainsString( 'Zebulon', $faker->name() );

		// Drop the patched generator so later tests get a clean one.
		make( User::class )->set_locale( null );
	}

	/**
	 * Verify comments and terms follow the locale in their meta.
	 *
	 * @test
	 */
	public function it_should_localize_comment_and_term_meta(): void {
		$this->require_intl();

		self::factory()->post->create();

		$cases = [
			'comments' => [
				'body' => [ 'post_types' => 'post' ],
				'get'  => 'get_comment_meta',
			],
			'terms'    => [
				'body' => [ 'taxonomies' => 'category' ],
				'get'  => 'get_term_meta',
			],
		];

		foreach ( $cases as $module => $case ) {
			$response = $this->dispatch_rest_request(
				'POST',
				"/fakerpress/v1/{$module}/generate",
				array_merge(
					$case['body'],
					[
						'qty'    => [
							'min' => 1,
							'max' => 1,
						],
						'locale' => 'ja_JP',
						'meta'   => [
							[
								'type'     => 'person',
								'name'     => 'fp_locale_person',
								'template' => '{% first_name %}|{% last_name %}',
								'gender'   => 'female',
								'weight'   => 100,
							],
						],
					]
				)
			);

			$this->assertSame( 200, $response->get_status(), $module . ' should generate.' );

			$id = $response->get_data()['data']['ids'][0];
			$this->assertMatchesRegularExpression( '/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u', call_user_func( $case['get'], $id, 'fp_locale_person', true ), $module . ' meta should be Japanese.' );
		}
	}

	/**
	 * Skip a test that needs Japanese, Chinese or Russian, which hosts without intl do not offer.
	 *
	 * @return void
	 */
	private function require_intl(): void {
		if ( ! class_exists( \Transliterator::class ) ) {
			$this->markTestSkipped( 'Needs the intl extension for non-Latin locales.' );
		}
	}

	/**
	 * Dispatch a single-item generate request with a locale.
	 *
	 * @since 0.11.0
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
