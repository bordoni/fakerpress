<?php
/**
 * Tests for the generate endpoints' request schemas.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\REST
 */

namespace FakerPress\Tests\REST;

use FakerPress\Module\Factory;
use FakerPress\REST\Abstract_Endpoint;
use FakerPress\REST\Endpoints\Attachments;
use FakerPress\REST\Endpoints\Comments;
use FakerPress\REST\Endpoints\Posts;
use FakerPress\REST\Endpoints\Terms;
use FakerPress\REST\Endpoints\Users;
use FakerPress\Tests\Traits\REST_Test_Case;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

use function FakerPress\make;

/**
 * Class RequestSchemaTest
 *
 * Every list argument accepts a comma-separated string or an array, and the module always gets
 * the comma-separated string. Invalid input is a 400 that names the field, never a 500.
 *
 * @since 0.11.0
 */
class RequestSchemaTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;

	/**
	 * Endpoint class per module.
	 *
	 * @since 0.11.0
	 *
	 * @var array<string, class-string<Abstract_Endpoint>>
	 */
	private const ENDPOINTS = [
		'posts'       => Posts::class,
		'users'       => Users::class,
		'terms'       => Terms::class,
		'comments'    => Comments::class,
		'attachments' => Attachments::class,
	];

	/**
	 * Set up each test.
	 *
	 * @since 0.11.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->set_admin_user();

		// Comments need posts to land on.
		static::factory()->post->create();
		static::factory()->post->create( [ 'post_type' => 'page' ] );

		// Attachments download their image; fail fast instead of reaching the network.
		add_filter( 'pre_http_request', [ $this, 'block_http' ] );
	}

	/**
	 * Tear down each test.
	 *
	 * @since 0.11.0
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', [ $this, 'block_http' ] );
		parent::tear_down();
	}

	/**
	 * Refuse every HTTP request.
	 *
	 * @since 0.11.0
	 *
	 * @return WP_Error
	 */
	public function block_http(): WP_Error {
		return new WP_Error( 'http_blocked', 'HTTP is blocked in tests.' );
	}

	/**
	 * Every list argument, as [ module, param, items ].
	 *
	 * @since 0.11.0
	 *
	 * @return array<string, array{0: string, 1: string, 2: array}>
	 */
	public function list_args_provider(): array {
		return [
			'posts post_types'     => [ 'posts', 'post_types', [ 'post', 'page' ] ],
			'posts post_parent'    => [ 'posts', 'post_parent', [ 3, 4 ] ],
			'posts author'         => [ 'posts', 'author', [ 1, 2 ] ],
			'posts comment_status' => [ 'posts', 'comment_status', [ 'open', 'closed' ] ],
			'posts html_tags'      => [ 'posts', 'html_tags', [ 'p', '!--more--' ] ],
			'posts images_origin'  => [ 'posts', 'images_origin', [ 'placeholder', 'lorempicsum', 'openverse' ] ],
			'users roles'          => [ 'users', 'roles', [ 'editor', 'author' ] ],
			'users html_tags'      => [ 'users', 'html_tags', [ 'p', 'b' ] ],
			'terms taxonomies'     => [ 'terms', 'taxonomies', [ 'category', 'post_tag' ] ],
			'comments type'        => [ 'comments', 'type', [ 'comment', 'pingback' ] ],
			'comments post_types'  => [ 'comments', 'post_types', [ 'post', 'page' ] ],
			'comments html_tags'   => [ 'comments', 'html_tags', [ 'p', 'blockquote' ] ],
			'attachments author'   => [ 'attachments', 'author', [ 1, 2 ] ],
		];
	}

	/**
	 * Dispatch a JSON generate request, as the admin and most API clients send it.
	 *
	 * @since 0.11.0
	 *
	 * @param string $module Endpoint name, e.g. 'posts'.
	 * @param array  $body   Request body.
	 *
	 * @return WP_REST_Response
	 */
	private function generate( string $module, array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/fakerpress/v1/{$module}/generate" );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * The schema describes every list argument as an array or a string of items.
	 *
	 * @test
	 * @dataProvider list_args_provider
	 *
	 * @param string $module The endpoint module.
	 * @param string $param  The list argument.
	 */
	public function it_should_describe_list_args_in_the_request_schema( string $module, string $param ): void {
		$endpoint   = make( self::ENDPOINTS[ $module ] );
		$properties = $endpoint->get_request_schema()['properties'];

		$this->assertArrayHasKey( $param, $properties );
		$this->assertSame( [ 'array', 'string' ], $properties[ $param ]['type'] );
		$this->assertArrayHasKey( 'items', $properties[ $param ] );
	}

	/**
	 * A comma-separated string and an array both reach the module as the same string.
	 *
	 * @test
	 * @dataProvider list_args_provider
	 *
	 * @param string $module The endpoint module.
	 * @param string $param  The list argument.
	 * @param array  $items  Valid items for the argument.
	 */
	public function it_should_normalize_string_and_array_input_to_one_string( string $module, string $param, array $items ): void {
		$endpoint = make( self::ENDPOINTS[ $module ] );
		$expected = implode( ',', $items );

		foreach ( [ $expected, $items ] as $input ) {
			$request = new WP_REST_Request( 'POST', "/fakerpress/v1/{$module}/generate" );
			$request->set_param( $param, $input );

			$this->assertTrue( $endpoint->validate_request( $request ), wp_json_encode( $input ) );
			$this->assertSame( $expected, $endpoint->sanitize_request( $request )[ $param ], wp_json_encode( $input ) );
		}
	}

	/**
	 * Sending a list argument as a string or an array generates instead of failing.
	 *
	 * @test
	 * @dataProvider list_args_provider
	 *
	 * @param string $module The endpoint module.
	 * @param string $param  The list argument.
	 * @param array  $items  Valid items for the argument.
	 */
	public function it_should_generate_with_string_and_array_input( string $module, string $param, array $items ): void {
		// A parent has to be a post the user can edit, so these have to exist.
		if ( $param === 'post_parent' ) {
			$items = static::factory()->post->create_many( 2 );
		}

		foreach ( [ implode( ',', $items ), $items ] as $input ) {
			$response = $this->generate(
				$module,
				[
					'quantity' => 1,
					$param     => $input,
				]
			);

			$this->assertSame( 200, $response->get_status(), wp_json_encode( [ $param => $input, 'response' => $response->get_data() ] ) );
		}
	}

	/**
	 * A list item of the wrong type is a 400 naming the field, for both shapes.
	 *
	 * @test
	 * @dataProvider list_args_provider
	 *
	 * @param string $module The endpoint module.
	 * @param string $param  The list argument.
	 * @param array  $items  Valid items for the argument.
	 */
	public function it_should_reject_invalid_list_items_with_a_field_error( string $module, string $param, array $items ): void {
		$is_integer_list = is_int( $items[0] );
		$invalid_inputs  = $is_integer_list ? [ 'abc', [ 'abc' ], [ [ 1 ] ] ] : [ [ [ 'nested' ] ], [ true ] ];

		foreach ( $invalid_inputs as $input ) {
			$response = $this->generate(
				$module,
				[
					'quantity' => 1,
					$param     => $input,
				]
			);

			$this->assert_error_response( $response, 'rest_invalid_param', 400 );
			$this->assertArrayHasKey( $param, $response->get_data()['data']['params'], wp_json_encode( $input ) );
		}
	}

	/**
	 * The posts endpoint applies the module's list values: an array of post types is honored.
	 *
	 * @test
	 */
	public function it_should_generate_posts_of_the_post_types_sent_as_an_array(): void {
		$response = $this->generate(
			'posts',
			[
				'quantity'   => 2,
				'post_types' => [ 'page' ],
			]
		);

		$this->assert_success_response( $response );
		foreach ( $response->get_data()['data']['ids'] as $id ) {
			$this->assertSame( 'page', get_post_type( $id ) );
		}
	}

	/**
	 * The users endpoint applies an array of roles.
	 *
	 * @test
	 */
	public function it_should_generate_users_with_the_roles_sent_as_an_array(): void {
		$response = $this->generate(
			'users',
			[
				'quantity' => 2,
				'roles'    => [ 'editor' ],
			]
		);

		$this->assert_success_response( $response );
		foreach ( $response->get_data()['data']['ids'] as $id ) {
			$this->assertSame( [ 'editor' ], get_userdata( $id )->roles );
		}
	}

	/**
	 * The terms endpoint applies an array of taxonomies.
	 *
	 * @test
	 */
	public function it_should_generate_terms_in_the_taxonomies_sent_as_an_array(): void {
		$response = $this->generate(
			'terms',
			[
				'quantity'   => 2,
				'taxonomies' => [ 'post_tag' ],
			]
		);

		$this->assert_success_response( $response );
		foreach ( $response->get_data()['data']['ids'] as $id ) {
			$this->assertSame( 'post_tag', get_term( $id )->taxonomy );
		}
	}

	/**
	 * Role and taxonomy slugs are case-folded, as they were for arrays before 0.11.0, so the module finds them.
	 *
	 * @test
	 */
	public function it_should_fold_role_and_taxonomy_slugs_to_keys(): void {
		foreach ( [ [ 'EDITOR' ], 'EDITOR' ] as $roles ) {
			$response = $this->generate(
				'users',
				[
					'quantity' => 1,
					'roles'    => $roles,
				]
			);

			$this->assert_success_response( $response );
			$this->assertSame( [ 'editor' ], get_userdata( $response->get_data()['data']['ids'][0] )->roles, wp_json_encode( $roles ) );
		}

		foreach ( [ [ 'POST_TAG' ], 'POST_TAG' ] as $taxonomies ) {
			$response = $this->generate(
				'terms',
				[
					'quantity'   => 1,
					'taxonomies' => $taxonomies,
				]
			);

			$this->assert_success_response( $response );
			$this->assertSame( 'post_tag', get_term( $response->get_data()['data']['ids'][0] )->taxonomy, wp_json_encode( $taxonomies ) );
		}
	}

	/**
	 * Called directly, validate_request() returns a 400 rest_invalid_param error naming every bad field.
	 *
	 * @test
	 */
	public function it_should_return_field_errors_from_validate_request(): void {
		$request = new WP_REST_Request( 'POST', '/fakerpress/v1/posts/generate' );
		$request->set_param( 'author', [ 'abc' ] );
		$request->set_param( 'quantity', -5 );
		$request->set_param( 'post_types', 'post' );

		$error = make( Posts::class )->validate_request( $request );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'rest_invalid_param', $error->get_error_code() );
		$this->assertSame( 400, $error->get_error_data()['status'] );
		$this->assertEqualsCanonicalizing( [ 'author', 'quantity' ], array_keys( $error->get_error_data()['params'] ) );
	}

	/**
	 * A required arg that is missing is reported under its name.
	 *
	 * @test
	 */
	public function it_should_report_a_missing_required_param(): void {
		$endpoint = new class() extends Posts {
			/**
			 * Posts args with post_types required.
			 *
			 * @return array
			 */
			protected function get_endpoint_args(): array {
				$args                           = parent::get_endpoint_args();
				$args['post_types']['required'] = true;

				return $args;
			}
		};

		$error = $endpoint->validate_request( new WP_REST_Request( 'POST', '/fakerpress/v1/posts/generate' ) );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertArrayHasKey( 'post_types', $error->get_error_data()['params'] );

		$schema = $endpoint->get_request_schema();
		$this->assertSame( [ 'post_types' ], $schema['required'], 'JSON Schema lists required properties on the object.' );
		$this->assertArrayNotHasKey( 'required', $schema['properties']['post_types'] );
	}

	/**
	 * Each generate callback, called directly, answers invalid input with a 400 that carries the field errors.
	 *
	 * @test
	 */
	public function it_should_return_field_errors_from_each_generate_callback(): void {
		$callbacks = [
			'posts'       => 'generate_posts',
			'users'       => 'generate_users',
			'terms'       => 'generate_terms',
			'comments'    => 'generate_comments',
			'attachments' => 'generate_attachments',
		];

		foreach ( $callbacks as $module => $callback ) {
			$request = new WP_REST_Request( 'POST', "/fakerpress/v1/{$module}/generate" );
			$request->set_param( 'quantity', 'abc' );

			$response = make( self::ENDPOINTS[ $module ] )->{$callback}( $request );

			$this->assert_error_response( $response, 'rest_invalid_param', 400 );
			$this->assertArrayHasKey( 'quantity', $response->get_data()['data']['params'], $module );
		}
	}

	/**
	 * Posts' taxonomy rules must be a list of rule objects.
	 *
	 * @test
	 */
	public function it_should_reject_taxonomy_rules_that_are_not_objects(): void {
		$response = $this->generate(
			'posts',
			[
				'quantity' => 1,
				'taxonomy' => 'category',
			]
		);

		$this->assert_error_response( $response, 'rest_invalid_param', 400 );
		$this->assertArrayHasKey( 'taxonomy', $response->get_data()['data']['params'] );
	}

	/**
	 * Invalid taxonomy rules, as [ rule ].
	 *
	 * @since 0.11.0
	 *
	 * @return array<string, array{0: array}>
	 */
	public function invalid_taxonomy_rules_provider(): array {
		return [
			'nested taxonomy list' => [
				[
					'taxonomies' => [ [ 'category' ] ],
					'terms'      => [ 1 ],
				],
			],
			'rate above 100'       => [
				[
					'taxonomies' => 'category',
					'rate'       => 150,
				],
			],
			'qty item not integer' => [
				[
					'taxonomies' => 'category',
					'qty'        => [ 'a' ],
				],
			],
			'qty with three items' => [
				[
					'taxonomies' => 'category',
					'qty'        => [ 1, 2, 3 ],
				],
			],
			'qty with a stray key' => [
				[
					'taxonomies' => 'category',
					'qty'        => [ 'foo' => 1 ],
				],
			],
			'negative qty'         => [
				[
					'taxonomies' => 'category',
					'qty'        => -1,
				],
			],
		];
	}

	/**
	 * A taxonomy rule with a malformed field is a 400 naming `taxonomy`, not a 500 from the provider.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 * @dataProvider invalid_taxonomy_rules_provider
	 *
	 * @param array $rule The taxonomy rule.
	 */
	public function it_should_reject_a_malformed_taxonomy_rule( array $rule ): void {
		$response = $this->generate(
			'posts',
			[
				'quantity' => 1,
				'taxonomy' => [ $rule ],
			]
		);

		$this->assert_error_response( $response, 'rest_invalid_param', 400 );
		$this->assertArrayHasKey( 'taxonomy', $response->get_data()['data']['params'] );
	}

	/**
	 * A taxonomy rule in the shape the admin sends, with comma strings, or with a { min, max } qty
	 * like the default rule, assigns its terms.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_apply_a_valid_taxonomy_rule(): void {
		$term_id = static::factory()->term->create( [ 'taxonomy' => 'post_tag' ] );
		$rules   = [
			[ [ 'post_tag' ], [ $term_id ], [ 1, 1 ] ],
			[ 'post_tag', (string) $term_id, 1 ],
			[
				[ 'post_tag' ],
				[ $term_id ],
				[
					'min' => 1,
					'max' => 1,
				],
			],
		];

		foreach ( $rules as [ $taxonomies, $terms, $qty ] ) {
			$response = $this->generate(
				'posts',
				[
					'quantity' => 1,
					'taxonomy' => [
						[
							'taxonomies' => $taxonomies,
							'terms'      => $terms,
							'rate'       => 100,
							'qty'        => $qty,
						],
					],
				]
			);

			$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
			$post_id = $response->get_data()['data']['ids'][0];
			$this->assertSame( [ $term_id ], wp_get_post_terms( $post_id, 'post_tag', [ 'fields' => 'ids' ] ), wp_json_encode( $qty ) );
		}
	}

	/**
	 * Attachment width and height take a { min, max } object or an integer; a list is a field error,
	 * over REST, called directly, and in the published schema.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_reject_a_list_as_an_attachment_dimension(): void {
		$endpoint   = make( Attachments::class );
		$properties = $endpoint->get_openapi_schema()['/attachments/generate']['post']['requestBody']['content']['application/json']['schema']['properties'];

		foreach ( [ 'width', 'height' ] as $dimension ) {
			$this->assertFalse( $properties[ $dimension ]['additionalProperties'], $dimension );

			$response = $this->generate(
				'attachments',
				[
					'quantity' => 1,
					$dimension => [ 'a' ],
				]
			);

			$this->assert_error_response( $response, 'rest_invalid_param', 400 );
			$this->assertArrayHasKey( $dimension, $response->get_data()['data']['params'] );

			$request = new WP_REST_Request( 'POST', '/fakerpress/v1/attachments/generate' );
			$request->set_param( 'quantity', 1 );
			$request->set_param( $dimension, [ 'a' ] );
			$response = $endpoint->generate_attachments( $request );

			$this->assertSame( 400, $response->get_status(), $dimension );
			$this->assertArrayHasKey( $dimension, $response->get_data()['data']['params'] );
		}
	}

	/**
	 * The request schema keeps the JSON Schema keywords of an arg, without WordPress's callbacks, a false required or a null default.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 */
	public function it_should_keep_every_schema_keyword_of_an_arg(): void {
		$quantity = make( Posts::class )->get_request_schema()['properties']['quantity'];

		$this->assertArrayNotHasKey( 'validate_callback', $quantity );
		$this->assertArrayNotHasKey( 'sanitize_callback', $quantity );
		$this->assertArrayNotHasKey( 'required', $quantity, 'An optional arg is not marked required.' );
		$this->assertArrayNotHasKey( 'default', $quantity, 'A null default is left out.' );
		$this->assertSame( [ 'publish' ], make( Posts::class )->get_request_schema()['properties']['post_status']['examples'] );
		$this->assertSame( 1, $quantity['minimum'] );
	}

	/**
	 * Attachment dimensions with one bound, as [ dimension, bounds, expected size ].
	 *
	 * @since 0.11.0
	 *
	 * @return array<string, array{0: string, 1: array, 2: int}>
	 */
	public function one_bound_dimensions_provider(): array {
		return [
			'width min above the default max' => [ 'width', [ 'min' => 1500 ], 1500 ],
			'width max below the default min' => [ 'width', [ 'max' => 100 ], 100 ],
			'height min only'                 => [ 'height', [ 'min' => 300 ], 300 ],
			'height max only'                 => [ 'height', [ 'max' => 300 ], 300 ],
		];
	}

	/**
	 * An attachment dimension with one bound is that exact size, without a PHP warning.
	 *
	 * @since 0.11.0
	 *
	 * @test
	 * @dataProvider one_bound_dimensions_provider
	 *
	 * @param string $dimension width or height.
	 * @param array  $bounds    The one bound sent.
	 * @param int    $expected  The size the image should be requested at.
	 */
	public function it_should_use_the_one_bound_sent_for_an_attachment_dimension( string $dimension, array $bounds, int $expected ): void {
		$urls = [];
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$urls ) {
				$urls[] = $url;
				return $pre;
			},
			5,
			3
		);

		$response = $this->generate(
			'attachments',
			[
				'quantity' => 1,
				'provider' => 'placeholder',
				$dimension => $bounds,
			]
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotEmpty( $urls );
		$this->assertMatchesRegularExpression( '/\/(\d+)x(\d+)\.png$/', $urls[0] );
		preg_match( '/\/(\d+)x(\d+)\.png$/', $urls[0], $size );
		$this->assertSame( $expected, (int) $size[ $dimension === 'width' ? 1 : 2 ], $urls[0] );
	}

	/**
	 * A quantity that absint() would coerce into a valid count is a field error, not a generation.
	 *
	 * @test
	 */
	public function it_should_reject_an_invalid_quantity_with_a_field_error(): void {
		foreach ( [ 'abc', -5, '5abc', 1.5, true, [ 1 ], 0 ] as $quantity ) {
			$response = $this->generate( 'posts', [ 'quantity' => $quantity ] );

			$this->assert_error_response( $response, 'rest_invalid_param', 400 );
			$this->assertArrayHasKey( 'quantity', $response->get_data()['data']['params'], wp_json_encode( $quantity ) );
		}
	}

	/**
	 * Large quantities keep working: the endpoint batches them instead of refusing.
	 *
	 * @test
	 */
	public function it_should_accept_a_quantity_above_one_batch(): void {
		$endpoint = make( Terms::class );
		$request  = new WP_REST_Request( 'POST', '/fakerpress/v1/terms/generate' );
		$request->set_param( 'quantity', 5000 );

		$this->assertTrue( $endpoint->validate_request( $request ) );
	}

	/**
	 * Params the schema does not describe pass through to the module untouched.
	 *
	 * @test
	 */
	public function it_should_keep_params_the_schema_does_not_describe(): void {
		$endpoint = make( Posts::class );
		$request  = new WP_REST_Request( 'POST', '/fakerpress/v1/posts/generate' );
		$request->set_param(
			'interval_date',
			[
				'min' => '2026-01-01',
				'max' => '2026-01-31',
			]
		);
		$request->set_param( 'content_size', [ 1, 2 ] );

		$params = $endpoint->sanitize_request( $request );

		$this->assertSame(
			[
				'min' => '2026-01-01',
				'max' => '2026-01-31',
			],
			$params['interval_date']
		);
		$this->assertSame( [ 1, 2 ], $params['content_size'] );
	}

	/**
	 * The schema flag is the one the base class declares, and turning it off empties the schema.
	 *
	 * @test
	 */
	public function it_should_build_the_schema_only_when_the_flag_is_on(): void {
		$this->assertNotEmpty( make( Posts::class )->get_request_schema()['properties'] );

		$endpoint = new class() extends Posts {
			/**
			 * Turn the schema off.
			 *
			 * @var bool
			 */
			protected bool $use_endpoint_args_for_body_schema = false;
		};

		$this->assertSame( [], $endpoint->get_request_schema()['properties'] );
		$this->assertSame( [], $endpoint->get_openapi_schema()['/posts/generate']['post']['requestBody']['content']['application/json']['schema']['properties'] );
	}

	/**
	 * The OpenAPI document puts the request schema in the body, not in parameters.
	 *
	 * @test
	 */
	public function it_should_document_the_request_schema_as_the_request_body(): void {
		$operation = make( Posts::class )->get_openapi_schema()['/posts/generate']['post'];

		$this->assertSame( [], $operation['parameters'] );
		$this->assertArrayHasKey( 'post_types', $operation['requestBody']['content']['application/json']['schema']['properties'] );
	}

	/**
	 * A GET route documents its own args as query parameters, not the generate schema.
	 *
	 * @test
	 */
	public function it_should_document_a_get_route_with_its_own_query_parameters(): void {
		$parameters = make( Terms::class )->get_openapi_schema()['/terms/search']['get']['parameters'];
		$names      = wp_list_pluck( $parameters, 'name' );

		$this->assertContains( 'search', $names );
		$this->assertContains( 'page', $names );
		$this->assertNotContains( 'quantity', $names );
		$this->assertSame( 'query', $parameters[0]['in'] );
	}

	/**
	 * Modules that read lists with explode(), as [ module ].
	 *
	 * @since 0.11.0
	 *
	 * @return array<string, array{0: string}>
	 */
	public function list_modules_provider(): array {
		return [
			'terms'    => [ 'terms' ],
			'comments' => [ 'comments' ],
		];
	}

	/**
	 * The Term and Comment modules no longer pass null to explode() when a list is left out.
	 *
	 * @test
	 * @dataProvider list_modules_provider
	 *
	 * @param string $module The module to generate with an empty request.
	 */
	public function it_should_generate_without_lists_without_deprecations( string $module ): void {
		$deprecations = [];
		set_error_handler(
			static function ( int $errno, string $message ) use ( &$deprecations ): bool {
				$deprecations[] = $message;
				return true;
			},
			E_DEPRECATED
		);

		try {
			$ids = make( Factory::class )->get( $module )->parse_request( 1, [] );
		} finally {
			restore_error_handler();
		}

		$this->assertSame( [], $deprecations );
		$this->assertIsArray( $ids );
	}

	/**
	 * Every size argument, as [ module, param ].
	 *
	 * @since 0.12.0
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function size_args_provider(): array {
		return [
			'posts content_size'     => [ 'posts', 'content_size' ],
			'posts excerpt_size'     => [ 'posts', 'excerpt_size' ],
			'comments content_size'  => [ 'comments', 'content_size' ],
			'users description_size' => [ 'users', 'description_size' ],
			'terms size'             => [ 'terms', 'size' ],
		];
	}

	/**
	 * A size generates in each shape the admin screens and API clients send it in.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 * @dataProvider size_args_provider
	 *
	 * @param string $module Endpoint name.
	 * @param string $param  Size argument name.
	 */
	public function it_should_generate_with_a_size_in_every_shape( string $module, string $param ): void {
		$shapes = [
			3,
			[ 1, 3 ],
			'3',
			[
				'min' => 1,
				'max' => 3,
			],
		];

		foreach ( $shapes as $size ) {
			$response = $this->generate(
				$module,
				[
					'quantity'   => 1,
					'taxonomies' => [ 'post_tag' ],
					$param       => $size,
				]
			);

			$this->assert_success_response( $response );
			$this->assertSame( 1, $response->get_data()['data']['generated'] );
		}
	}

	/**
	 * A size that is not a number, or not one of the shapes, is a 400 that names the field.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 * @dataProvider size_args_provider
	 *
	 * @param string $module Endpoint name.
	 * @param string $param  Size argument name.
	 */
	public function it_should_refuse_a_size_that_is_not_a_number( string $module, string $param ): void {
		foreach ( [ 'many', [ 1, 'many' ], [ 'max' => 'many' ], [ 1, 2, 3 ], -1 ] as $size ) {
			$response = $this->generate(
				$module,
				[
					'quantity' => 1,
					$param     => $size,
				]
			);

			$this->assert_error_response( $response, 'rest_invalid_param', 400 );
			$this->assertArrayHasKey( $param, $response->get_data()['data']['params'], wp_json_encode( $size ) );
		}
	}

	/**
	 * The schema sets no maximum on a size, on the number of meta rules or on the length of a meta setting.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_document_no_maximum_for_sizes_and_meta_rules(): void {
		foreach ( $this->size_args_provider() as [ $module, $param ] ) {
			$properties = make( self::ENDPOINTS[ $module ] )->get_openapi_schema()[ "/{$module}/generate" ]['post']['requestBody']['content']['application/json']['schema']['properties'];
			$size       = $properties[ $param ];
			$meta       = $properties['meta'];

			$this->assertSame( [ 'integer', 'array', 'object' ], $size['type'], $param );
			$this->assertArrayNotHasKey( 'maximum', $size, $param );
			$this->assertArrayNotHasKey( 'maximum', $size['items'], $param );
			$this->assertArrayNotHasKey( 'maximum', $size['properties']['max'], $param );
			$this->assertArrayNotHasKey( 'maxItems', $meta, $module );
			$this->assertArrayNotHasKey( 'maxProperties', $meta, $module );

			foreach ( [ 'template', 'separator', 'format' ] as $setting ) {
				$this->assertArrayNotHasKey( 'maxLength', $meta['items']['properties'][ $setting ], $setting );
			}
		}
	}

	/**
	 * A large content size is generated in full, with nothing left out.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_generate_content_of_a_large_size_in_full(): void {
		$response = $this->generate(
			'posts',
			[
				'quantity'     => 1,
				'use_html'     => 0,
				'content_size' => [ 1000, 1000 ],
			]
		);

		$this->assert_success_response( $response );
		$this->assertSame( [], $response->get_data()['data']['warnings'] );
		$this->assertCount( 1000, explode( "\r\n\r\n", get_post( $response->get_data()['data']['ids'][0] )->post_content ) );
	}

	/**
	 * Builds meta rules that each save one letter.
	 *
	 * @since 0.12.0
	 *
	 * @param int $count How many rules.
	 *
	 * @return array[]
	 */
	private function make_letter_rules( int $count ): array {
		$rules = [];

		for ( $i = 1; $i <= $count; $i++ ) {
			$rules[] = [
				'type'   => 'letter',
				'name'   => "many_rule_{$i}",
				'weight' => 100,
			];
		}

		return $rules;
	}

	/**
	 * A hundred meta rules on one item are all applied, with nothing left out.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_apply_every_one_of_many_meta_rules(): void {
		$response = $this->generate(
			'posts',
			[
				'quantity' => 1,
				'meta'     => $this->make_letter_rules( 100 ),
			]
		);

		$this->assert_success_response( $response );
		$this->assertSame( [], $response->get_data()['data']['warnings'] );
		$this->assertSame( [], $response->get_data()['data']['meta_skipped'] );
		$this->assertCount( 100, array_filter( array_keys( get_post_meta( $response->get_data()['data']['ids'][0] ) ), static fn( $key ) => str_starts_with( (string) $key, 'many_rule_' ) ) );
	}

	/**
	 * Modules and the meta type their items keep rules under, as [ module, meta type ].
	 *
	 * @since 0.12.0
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function meta_modules_provider(): array {
		return [
			'posts'    => [ 'posts', 'post' ],
			'users'    => [ 'users', 'user' ],
			'terms'    => [ 'terms', 'term' ],
			'comments' => [ 'comments', 'comment' ],
		];
	}

	/**
	 * A module called without the REST layer applies every one of many meta rules too.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 * @dataProvider meta_modules_provider
	 *
	 * @param string $module    The module to generate with.
	 * @param string $meta_type The meta type of its items.
	 */
	public function it_should_apply_every_one_of_many_meta_rules_when_called_directly( string $module, string $meta_type ): void {
		$ids = make( Factory::class )->get( $module )->parse_request(
			1,
			[
				'taxonomies' => 'post_tag',
				'meta'       => $this->make_letter_rules( 100 ),
			]
		);

		$this->assertCount( 100, array_filter( array_keys( get_metadata( $meta_type, $ids[0] ) ), static fn( $key ) => str_starts_with( (string) $key, 'many_rule_' ) ) );
	}

	/**
	 * Large meta settings are used as sent: a quantity of 5,000 words, and a long template, separator and date format.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_generate_large_meta_values_in_full(): void {
		$response = $this->generate(
			'posts',
			[
				'quantity' => 1,
				'meta'     => [
					[
						'type'   => 'words',
						'name'   => 'large_words',
						'qty'    => 5000,
						'weight' => 100,
					],
					[
						'type'      => 'text',
						'name'      => 'large_text',
						'text_type' => 'sentences',
						'qty'       => [ 300, 300 ],
						'separator' => str_repeat( '|', 600 ),
						'weight'    => 100,
					],
					[
						'type'     => 'regexify',
						'name'     => 'large_template',
						'template' => str_repeat( '[a]{300}', 100 ),
						'weight'   => 100,
					],
					[
						'type'     => 'date',
						'name'     => 'large_date',
						'interval' => [
							'min' => '2020-01-01',
							'max' => '2020-12-31',
						],
						'format'   => str_repeat( 'Y', 600 ),
						'weight'   => 100,
					],
				],
			]
		);

		$this->assert_success_response( $response );
		$this->assertSame( [], $response->get_data()['data']['warnings'] );
		$this->assertSame( [], $response->get_data()['data']['meta_skipped'] );

		$post_id = $response->get_data()['data']['ids'][0];

		// Faker varies a sentence by up to 40% around the size asked for.
		$this->assertGreaterThanOrEqual( 3000, count( explode( ' ', get_post_meta( $post_id, 'large_words', true ) ) ) );
		$this->assertCount( 300, explode( str_repeat( '|', 600 ), get_post_meta( $post_id, 'large_text', true ) ) );
		$this->assertSame( str_repeat( 'a', 30000 ), get_post_meta( $post_id, 'large_template', true ) );
		$this->assertSame( str_repeat( '2020', 600 ), get_post_meta( $post_id, 'large_date', true ) );
	}
}
