<?php
/**
 * Abstract base class for FakerPress REST API endpoints.
 *
 * Provides common functionality and implements the Interface_Endpoint.
 *
 * @since TBD
 * @package FakerPress
 */

namespace FakerPress\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

use FakerPress\Limits;
use function FakerPress\get_available_locales;
use function FakerPress\is_meta_key_allowed;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract class Abstract_Endpoint
 *
 * Base implementation for all REST API endpoints.
 *
 * @since 0.9.0
 */
abstract class Abstract_Endpoint implements Interface_Endpoint {

	/**
	 * The base route for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @var string
	 */
	protected string $base_route = '';

	/**
	 * The permission required to access this endpoint, if not set, the endpoint is public.
	 *
	 * @since 0.9.0
	 *
	 * @var ?string
	 */
	protected ?string $permission_required = 'manage_options';

	/**
	 * Whether get_request_schema() builds the request schema from the endpoint args.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Defaults to true and is read by get_request_schema().
	 *
	 * @var bool
	 */
	protected bool $use_endpoint_args_for_body_schema = true;

	/**
	 * Register the routes for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function register_routes() {
		$routes = $this->get_routes();

		foreach ( $routes as $route => $config ) {
			register_rest_route(
				Controller::get_namespace(),
				$this->get_base_route() . $route,
				$config
			);
		}
	}

	/**
	 * Get the routes configuration for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	abstract protected function get_routes();

	/**
	 * Get the base route for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @return string
	 */
	public function get_base_route(): string {
		return $this->base_route;
	}

	/**
	 * Get the permission required to access this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @return ?string
	 */
	public function get_permission_required(): ?string {
		return $this->permission_required;
	}

	/**
	 * Check if the current user has permission to access this endpoint.
	 *
	 * Endpoints without a required permission are open; otherwise the user must be logged in and
	 * have the endpoint's capability and the one get_access_capability() returns.
	 *
	 * @since 0.9.0
	 * @since 0.11.1 Also requires the access capability, `manage_options` unless filtered.
	 *
	 * @param WP_REST_Request $request The current request. Not used by the default check.
	 *
	 * @return bool|WP_Error True or false from the capability check, or a 401 error for logged-out users.
	 */
	public function check_permission( WP_REST_Request $request ) {
		$permission = $this->get_permission_required();

		if ( null === $permission ) {
			return true;
		}

		$is_logged_in = is_user_logged_in();
		if ( ! $is_logged_in ) {
			return new WP_Error( 'rest_not_logged_in', __( 'You must be logged in to access this endpoint.', 'fakerpress' ), [ 'status' => 401 ] );
		}

		return current_user_can( $this->get_access_capability() ) && current_user_can( $permission );
	}

	/**
	 * Get the capability every endpoint that requires a permission asks for, on top of its own.
	 *
	 * The FakerPress admin pages only open for administrators, so the REST API behind them asks for the
	 * same. A site that lets other roles generate can lower it: each endpoint's own capability still
	 * applies, the meta key rules too, and the posts and attachments endpoints check the post types,
	 * authors and parents a request asks for against the user.
	 *
	 * @since 0.11.1
	 *
	 * @return string
	 */
	public function get_access_capability(): string {
		/**
		 * Filters the capability every FakerPress REST endpoint that requires a permission asks for, on top of its own.
		 *
		 * @since 0.11.1
		 *
		 * @param string            $capability The capability, `manage_options` by default.
		 * @param Abstract_Endpoint $endpoint   The endpoint being accessed.
		 */
		return (string) apply_filters( 'fakerpress.rest.access_capability', 'manage_options', $this );
	}

	/**
	 * Validate the request parameters against the request schema.
	 *
	 * Uses the same JSON Schema validator WordPress runs on registered route args, so a value that
	 * reaches the endpoint directly gets the same field errors as one sent over HTTP.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Validates with rest_validate_value_from_schema() and reports errors per field.
	 * @since 0.11.0 Reads required params from the schema's `required` list.
	 * @since 0.11.1 Checks the `meta` rules with validate_meta_rules().
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return bool|WP_Error True when valid, or a 400 `rest_invalid_param` error with the failing fields under `params`.
	 */
	public function validate_request( $request ) {
		$errors         = [];
		$request_schema = $this->get_request_schema();
		$required       = (array) ( $request_schema['required'] ?? [] );

		foreach ( $request_schema['properties'] ?? [] as $param => $schema ) {
			$value = $request->get_param( $param );

			if ( $value === null ) {
				// A `required: true` flag on the property is the WordPress arg form, still honored for schemas built elsewhere.
				if ( in_array( $param, $required, true ) || ( $schema['required'] ?? false ) === true ) {
					$errors[ $param ] = sprintf(
						/* translators: %s: parameter name */
						__( 'Missing required parameter: %s', 'fakerpress' ),
						$param
					);
				}
				continue;
			}

			$valid = rest_validate_value_from_schema( $value, $schema, $param );

			if ( $param === 'meta' && ! is_wp_error( $valid ) ) {
				$valid = $this->validate_meta_rules( $value );
			}

			if ( is_wp_error( $valid ) ) {
				$errors[ $param ] = $valid->get_error_message();
			}
		}

		if ( empty( $errors ) ) {
			return true;
		}

		return new WP_Error(
			'rest_invalid_param',
			sprintf(
				/* translators: %s: comma-separated list of parameter names */
				__( 'Invalid parameter(s): %s', 'fakerpress' ),
				implode( ', ', array_keys( $errors ) )
			),
			[
				'status' => 400,
				'params' => $errors,
			]
		);
	}

	/**
	 * Validate a parameter type.
	 *
	 * @since 0.9.0
	 * @deprecated 0.11.0 Use rest_validate_value_from_schema(). Will be removed in 0.12.
	 *
	 * @param mixed  $value The parameter value.
	 * @param string $type  The expected type.
	 *
	 * @return bool
	 */
	protected function validate_parameter_type( $value, $type ) {
		_deprecated_function( __METHOD__, '0.11.0', 'rest_validate_value_from_schema()' );

		switch ( $type ) {
			case 'integer':
				return is_numeric( $value );
			case 'boolean':
				return is_bool( $value ) || in_array( $value, [ '1', '0', 'true', 'false' ], true );
			case 'array':
				return is_array( $value );
			case 'object':
				return is_object( $value ) || is_array( $value );
			case 'string':
			default:
				return is_string( $value ) || is_numeric( $value );
		}
	}

	/**
	 * Sanitize the request parameters against the request schema.
	 *
	 * Parameters the schema does not describe pass through unchanged, so add-ons can still send
	 * their own. List arguments (see get_list_arg()) come out as one comma-separated string, the
	 * shape every module reads, whether the caller sent a string or an array.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Sanitizes with rest_sanitize_value_from_schema(), keeps undescribed params and joins list arguments.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 *
	 * @return array
	 */
	public function sanitize_request( $request ) {
		$params = $request->get_params();

		foreach ( $this->get_request_schema()['properties'] ?? [] as $param => $schema ) {
			if ( ! isset( $params[ $param ] ) ) {
				continue;
			}

			$value = rest_sanitize_value_from_schema( $params[ $param ], $schema, $param );

			if ( $this->is_list_schema( $schema ) ) {
				$value = sanitize_text_field( implode( ',', array_map( 'strval', (array) $value ) ) );
			}

			$params[ $param ] = $value;
		}

		return $params;
	}

	/**
	 * Build the arg for a list parameter, which accepts an array or a comma-separated string.
	 *
	 * WordPress validates each item against `$item_type` for both shapes, and sanitize_request()
	 * joins the result into a comma-separated string for the module.
	 *
	 * @since 0.11.0
	 *
	 * @param string $description The parameter description.
	 * @param string $item_type   The JSON Schema type of each item.
	 *
	 * @return array
	 */
	protected function get_list_arg( string $description, string $item_type = 'string' ): array {
		return [
			'description' => $description,
			'type'        => [ 'array', 'string' ],
			'items'       => [
				'type' => $item_type,
			],
		];
	}

	/**
	 * Build the arg for a size parameter: how many paragraphs, words or HTML elements a generated value has.
	 *
	 * Accepts an exact number, a [ min, max ] pair or a { min, max } range, none above Limits::SIZE.
	 *
	 * @since 0.11.1
	 *
	 * @param string $description The parameter description.
	 *
	 * @return array
	 */
	protected function get_size_arg( string $description ): array {
		$size = [
			'type'    => 'integer',
			'minimum' => 0,
			'maximum' => Limits::SIZE,
		];

		return [
			'description'          => $description,
			'type'                 => [ 'integer', 'array', 'object' ],
			'minimum'              => 0,
			'maximum'              => Limits::SIZE,
			'items'                => $size,
			'maxItems'             => 2,
			'properties'           => [
				'min' => $size,
				'max' => $size,
			],
			'additionalProperties' => false,
		];
	}

	/**
	 * Whether a schema property is a list argument built by get_list_arg().
	 *
	 * @since 0.11.0
	 *
	 * @param array $schema The property schema.
	 *
	 * @return bool
	 */
	protected function is_list_schema( array $schema ): bool {
		return ( $schema['type'] ?? null ) === [ 'array', 'string' ];
	}

	/**
	 * Sanitize a parameter value.
	 *
	 * Sanitizes values based on their type:
	 * - integer: Casts to integer
	 * - boolean: Converts to true/false using rest_sanitize_boolean()
	 * - array: Recursively sanitizes array values
	 * - object: Recursively sanitizes object properties
	 * - string: Sanitizes using sanitize_text_field()
	 *
	 * @since 0.9.0
	 * @deprecated 0.11.0 Use rest_sanitize_value_from_schema(). Will be removed in 0.12.
	 *
	 * @param mixed   $value      The parameter value to sanitize.
	 * @param string  $type       The parameter type (integer, boolean, array, object, string).
	 * @param ?string $param_name Optional. The parameter name for context-specific sanitization.
	 *
	 * @return mixed The sanitized value.
	 */
	protected function sanitize_parameter( $value, string $type, ?string $param_name = null ) {
		_deprecated_function( __METHOD__, '0.11.0', 'rest_sanitize_value_from_schema()' );

		switch ( $type ) {
			case 'integer':
				return (int) $value;
			case 'number':
				return is_float( $value ) ? (float) $value : (int) $value;
			case 'boolean':
				return rest_sanitize_boolean( $value );
			case 'array':
				return $this->sanitize_array_parameter( $value, $param_name );
			case 'object':
				return $this->sanitize_object_parameter( $value, $param_name );
			case 'string':
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Sanitize an array parameter with proper chaining.
	 *
	 * @since 0.9.0
	 * @deprecated 0.11.0 Use rest_sanitize_value_from_schema(). Will be removed in 0.12.
	 *
	 * @param mixed  $value      The array value to sanitize.
	 * @param string $param_name The parameter name for context.
	 *
	 * @return array
	 */
	protected function sanitize_array_parameter( $value, $param_name ) {
		_deprecated_function( __METHOD__, '0.11.0', 'rest_sanitize_value_from_schema()' );

		if ( ! is_array( $value ) ) {
			return [];
		}

		$sanitizer = function ( $item ) {
			if ( is_array( $item ) ) {
				return $this->sanitize_array_parameter( $item, null );
			}
			if ( is_numeric( $item ) ) {
				return is_float( $item ) ? (float) $item : (int) $item;
			}
			if ( is_bool( $item ) ) {
				return $item;
			}
			if ( is_string( $item ) ) {
				return sanitize_text_field( $item );
			}
			return $item;
		};

		return array_map( $sanitizer, $value );
	}

	/**
	 * Sanitize an object parameter with proper chaining.
	 *
	 * @since 0.9.0
	 * @deprecated 0.11.0 Use rest_sanitize_value_from_schema(). Will be removed in 0.12.
	 *
	 * @param mixed  $value      The object value to sanitize.
	 * @param string $param_name The parameter name for context.
	 *
	 * @return array|object
	 */
	protected function sanitize_object_parameter( $value, $param_name ) {
		_deprecated_function( __METHOD__, '0.11.0', 'rest_sanitize_value_from_schema()' );

		if ( ! is_array( $value ) && ! is_object( $value ) ) {
			return (object) [];
		}

		$array_value = (array) $value;

		$sanitized = $this->sanitize_array_parameter( $array_value, $param_name );

		return (object) $sanitized;
	}

	/**
	 * Get the meta type for this endpoint.
	 *
	 * Override this method in child classes to specify the correct meta type.
	 *
	 * @since 0.9.0
	 *
	 * @return string
	 */
	protected function get_meta_type() {
		return 'post';
	}

	/**
	 * Get the meta schema for this endpoint.
	 *
	 * Override this method in child classes to provide specific meta field schemas.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	protected function get_meta_schema() {
		return [];
	}

	/**
	 * Get the endpoint arguments.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	abstract protected function get_endpoint_args(): array;

	/**
	 * Get common batching arguments for generation endpoints.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	protected function get_batching_args(): array {
		return [
			'offset' => [
				'description'       => __( 'Offset for batched generation (used internally).', 'fakerpress' ),
				'type'              => 'integer',
				'minimum'           => 0,
				'default'           => 0,
				'sanitize_callback' => 'absint',
			],
			'total'  => [
				'description'       => __( 'Total items to generate across all batches (used internally).', 'fakerpress' ),
				'type'              => 'integer',
				'minimum'           => 0,
				'default'           => 0,
				'sanitize_callback' => 'absint',
			],
		];
	}

	/**
	 * Get the locale argument definition shared across all generation endpoints.
	 *
	 * @since 0.11.0
	 *
	 * @return array
	 */
	protected function get_locale_args(): array {
		return [
			'locale' => [
				'description' => __( 'Faker locale for names, addresses, companies and phone numbers (e.g. fr_FR, de_DE).', 'fakerpress' ),
				'type'        => 'string',
				'enum'        => array_keys( get_available_locales() ),
				'default'     => 'en_US',
			],
		];
	}

	/**
	 * Keeps the values of a request field the user may use, and adds a warning for each one left out.
	 *
	 * @since 0.11.1
	 *
	 * @param string                 $field    The request field the values came in.
	 * @param array<int, int|string> $values   The values asked for.
	 * @param callable               $refusal  Called with a value: gives the warning code and message when it cannot be used, null when it can.
	 * @param Warnings               $warnings Collects the warnings.
	 *
	 * @return array<int, int|string> The values that can be used.
	 */
	protected function keep_usable( string $field, array $values, callable $refusal, Warnings $warnings ): array {
		$kept = [];

		foreach ( $values as $value ) {
			$refused = $refusal( $value );

			if ( $refused === null ) {
				$kept[] = $value;
				continue;
			}

			$warnings->add( $refused[0], $refused[1], $field, $value );
		}

		return $kept;
	}

	/**
	 * Keeps the authors the current user may create content as: itself, and with the post types'
	 * `edit_others_posts` capability any user of the site.
	 *
	 * @since 0.11.1
	 *
	 * @param int[]    $authors    Author user IDs asked for.
	 * @param string[] $post_types Post types the content is created in.
	 * @param Warnings $warnings   Collects a warning for each author left out.
	 *
	 * @return int[] The authors that can be used.
	 */
	protected function keep_usable_authors( array $authors, array $post_types, Warnings $warnings ): array {
		$can_edit_others = $this->can_edit_others( $post_types );
		$site_users      = $authors && $can_edit_others
			? array_map(
				'intval',
				get_users(
					[
						'include' => $authors,
						'fields'  => 'ID',
					]
				)
			)
			: [];

		return $this->keep_usable(
			'author',
			$authors,
			static function ( int $author ) use ( $can_edit_others, $site_users ): ?array {
				if ( $author === get_current_user_id() ) {
					return null;
				}

				if ( ! $can_edit_others ) {
					/* translators: %d: user ID */
					return [ 'fakerpress_author_not_allowed', sprintf( __( 'Skipped author %d: you can only generate content as yourself.', 'fakerpress' ), $author ) ];
				}

				if ( ! in_array( $author, $site_users, true ) ) {
					/* translators: %d: user ID */
					return [ 'fakerpress_unknown_author', sprintf( __( 'Skipped author %d: no user of this site has that ID.', 'fakerpress' ), $author ) ];
				}

				return null;
			},
			$warnings
		);
	}

	/**
	 * Keeps the parent posts the current user can edit, and zero, which means no parent.
	 *
	 * @since 0.11.1
	 *
	 * @param int[]    $parents  Parent post IDs asked for.
	 * @param Warnings $warnings Collects a warning for each parent left out.
	 *
	 * @return int[] The parents that can be used.
	 */
	protected function keep_usable_parents( array $parents, Warnings $warnings ): array {
		return $this->keep_usable(
			'post_parent',
			$parents,
			// One message for both cases, so the response does not tell which post IDs exist.
			/* translators: %d: post ID */
			static fn( int $parent_id ): ?array => $parent_id === 0 || current_user_can( 'edit_post', $parent_id ) ? null : [ 'fakerpress_parent_not_allowed', sprintf( __( 'Skipped parent %d: no post has that ID, or you can\'t edit it.', 'fakerpress' ), $parent_id ) ],
			$warnings
		);
	}

	/**
	 * Create the 400 response for a request with nothing left to generate from, listing what was left out and why.
	 *
	 * @since 0.11.1
	 *
	 * @param string   $code     Error code, such as `fakerpress_no_post_type`.
	 * @param string   $summary  What the request has nothing left of.
	 * @param Warnings $warnings The warnings collected so far.
	 *
	 * @return WP_REST_Response
	 */
	protected function nothing_left_response( string $code, string $summary, Warnings $warnings ): WP_REST_Response {
		return $this->error_response(
			$summary . ' ' . implode( ' ', array_column( $warnings->get(), 'message' ) ),
			$code,
			400,
			[
				'status'   => 400,
				'warnings' => $warnings->get(),
			]
		);
	}

	/**
	 * Whether the current user may edit other users' content in every one of these post types.
	 *
	 * @since 0.11.1
	 *
	 * @param string[] $post_types Post type names.
	 *
	 * @return bool
	 */
	protected function can_edit_others( array $post_types ): bool {
		if ( ! $post_types ) {
			return false;
		}

		foreach ( $post_types as $post_type ) {
			if ( ! current_user_can( get_post_type_object( $post_type )->cap->edit_others_posts ?? 'do_not_allow' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Create the 400 response for one invalid parameter, in the shape validate_request() errors have.
	 *
	 * @since 0.11.1
	 *
	 * @param string $param   The parameter name.
	 * @param string $message Why it is invalid.
	 *
	 * @return WP_REST_Response
	 */
	protected function invalid_param_response( string $param, string $message ): WP_REST_Response {
		return $this->error_response(
			/* translators: %s: comma-separated list of parameter names */
			sprintf( __( 'Invalid parameter(s): %s', 'fakerpress' ), $param ),
			'rest_invalid_param',
			400,
			[
				'status' => 400,
				'params' => [ $param => $message ],
			]
		);
	}

	/**
	 * Get the `meta` argument definition shared across all generation endpoints.
	 *
	 * A list of rules, each naming a meta key and the meta type that generates its value. The settings the
	 * built-in meta types read are typed; a setting only another meta type reads is passed along as sent.
	 *
	 * Takes up to Limits::META_RULES rules, and templates, separators and date formats up to Limits::TEMPLATE_LENGTH characters.
	 *
	 * @since 0.11.1
	 *
	 * @param string $description The parameter description.
	 *
	 * @return array
	 */
	protected function get_meta_args( string $description ): array {
		$text  = [ 'type' => 'string' ];
		$short = [
			'type'      => 'string',
			'maxLength' => Limits::TEMPLATE_LENGTH,
		];
		$plain = [ 'type' => [ 'string', 'integer', 'number', 'boolean', 'null' ] ];
		$range = [
			'type'                 => [ 'integer', 'string', 'array', 'object', 'null' ],
			'items'                => $plain,
			'additionalProperties' => $plain,
		];
		$rule  = [
			'type'       => 'object',
			'properties' => [
				'type'      => [
					'description' => __( 'Meta type that generates the value, such as numbers, text, date or attachment.', 'fakerpress' ),
					'type'        => 'string',
					'pattern'     => '^[a-z0-9_]*$',
				],
				'name'      => [
					'description' => __( 'Meta key to save the value under. Keys WordPress manages itself are refused, and so are protected keys the current user cannot write.', 'fakerpress' ),
					'type'        => 'string',
					'maxLength'   => 255,
				],
				'weight'    => [
					'description' => __( 'Percentage of items that get a value.', 'fakerpress' ),
					'type'        => 'number',
					'minimum'     => 0,
					'maximum'     => 100,
				],
				'value'     => $plain,
				'default'   => $plain,
				'template'  => $short,
				'elements'  => $text,
				'separator' => $short,
				'text_type' => $text,
				'format'    => $short,
				'store'     => $text,
				'providers' => $text,
				'gender'    => $text,
				'query'     => [ 'type' => [ 'string', 'object' ] ],
				'number'    => $range,
				'qty'       => $range,
				'width'     => $range,
				'height'    => $range,
				'interval'  => [
					'type'                 => [ 'object', 'array' ],
					'items'                => $plain,
					'additionalProperties' => $plain,
				],
			],
		];

		return [
			'meta' => [
				'description'          => $description,
				// A list of rules; an object keyed by anything is read the same way.
				'type'                 => [ 'array', 'object' ],
				'items'                => $rule,
				'maxItems'             => Limits::META_RULES,
				'additionalProperties' => $rule,
				'maxProperties'        => Limits::META_RULES,
			],
		];
	}

	/**
	 * Check a set of meta rules: their keys against is_meta_key_allowed(), and who may use the `wp_query` type.
	 *
	 * Runs before anything is generated, so there is no object yet for WordPress to check a protected key
	 * against: those are refused here unless the user is an administrator or a filter allows the key.
	 *
	 * @since 0.11.1
	 *
	 * @param mixed $rules The `meta` request value, already valid against its schema.
	 *
	 * @return true|WP_Error True, or an error naming the first rule that may not be generated.
	 */
	protected function validate_meta_rules( mixed $rules ): bool|WP_Error {
		foreach ( (array) $rules as $rule ) {
			$name = is_array( $rule ) ? (string) ( $rule['name'] ?? '' ) : '';

			// A rule with no type or no name is skipped when generating, so there is nothing to refuse.
			if ( $name === '' || ( $rule['type'] ?? '' ) === '' ) {
				continue;
			}

			if ( $rule['type'] === 'wp_query' && ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'rest_invalid_param', __( 'The wp_query meta type is for administrators only.', 'fakerpress' ) );
			}

			if ( is_meta_key_allowed( $name, $this->get_meta_type() ) ) {
				continue;
			}

			return new WP_Error(
				'rest_invalid_param',
				sprintf(
					/* translators: %s: meta key */
					__( 'The meta key "%s" cannot be generated: it is not a plain text key, it is managed by WordPress, or it is a protected key your user cannot write.', 'fakerpress' ),
					$name
				)
			);
		}

		return true;
	}

	/**
	 * Convert endpoint args to request schema format.
	 *
	 * This method transforms WordPress REST API endpoint args format
	 * to OpenAPI/JSON Schema format for request body validation.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Keeps every JSON Schema keyword of the arg, lists required args on the object and turns a default into `examples`.
	 *
	 * @return array
	 */
	protected function convert_endpoint_args_to_schema() {
		if ( ! method_exists( $this, 'get_endpoint_args' ) ) {
			return [
				'type'       => 'object',
				'properties' => [],
			];
		}

		$endpoint_args = $this->get_endpoint_args();
		$properties    = [];
		$required      = [];

		foreach ( $endpoint_args as $param => $config ) {
			// Every JSON Schema keyword the arg declares (additionalProperties, maxItems...) carries over; only WordPress's own keys are dropped.
			$property = array_diff_key( $config, array_flip( [ 'validate_callback', 'sanitize_callback', 'arg_options', 'required' ] ) );

			// JSON Schema lists required properties on the object, not as a flag on each one.
			if ( ! empty( $config['required'] ) ) {
				$required[] = $param;
			}

			if ( ! isset( $property['default'] ) ) {
				unset( $property['default'] );
			}

			if ( ! isset( $property['examples'] ) && isset( $property['default'] ) ) {
				$property['examples'] = [ $property['default'] ];
			}

			$properties[ $param ] = $property;
		}

		$schema = [
			'type'       => 'object',
			'properties' => $properties,
		];

		if ( $required ) {
			$schema['required'] = $required;
		}

		return $schema;
	}

	/**
	 * Create a standardized success response.
	 *
	 * @since 0.9.0
	 *
	 * @param mixed  $data    The response data.
	 * @param string $message Optional success message.
	 * @param int    $status  HTTP status code.
	 *
	 * @return WP_REST_Response
	 */
	protected function success_response( $data = null, $message = '', $status = 200 ) {
		$response = [
			'success' => true,
			'data'    => $data,
		];

		if ( ! empty( $message ) ) {
			$response['message'] = $message;
		}

		return new WP_REST_Response( $response, $status );
	}

	/**
	 * Create a standardized error response.
	 *
	 * @since 0.9.0
	 *
	 * @param string $message Error message.
	 * @param string $code    Error code.
	 * @param int    $status  HTTP status code.
	 * @param mixed  $data    Optional error data.
	 *
	 * @return WP_REST_Response
	 */
	protected function error_response( $message, $code = 'rest_error', $status = 400, $data = null ) {
		$response = [
			'success' => false,
			'code'    => $code,
			'message' => $message,
		];

		if ( null !== $data ) {
			$response['data'] = $data;
		}

		return new WP_REST_Response( $response, $status );
	}

	/**
	 * Get the OpenAPI schema for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	public function get_openapi_schema() {
		$routes = $this->get_routes();
		$schema = [];

		foreach ( $routes as $route => $config ) {
			$path = '/' . $this->get_base_route() . $route;
			$path = str_replace( '//', '/', $path );

			$schema[ $path ] = $this->build_openapi_path_schema( $config );
		}

		return $schema;
	}

	/**
	 * Build OpenAPI path schema for a route configuration.
	 *
	 * @since 0.9.0
	 *
	 * @param array $config Route configuration.
	 *
	 * @return array
	 */
	protected function build_openapi_path_schema( array $config ) {
		$path_schema = [];

		if ( is_array( $config ) && isset( $config['methods'] ) ) {
			$config = [ $config ];
		}

		foreach ( $config as $method_config ) {
			$methods = $method_config['methods'] ?? [ WP_REST_Server::READABLE ];

			if ( is_string( $methods ) ) {
				$methods = [ $methods ];
			}

			foreach ( $methods as $method ) {
				$method_lower = strtolower( $method );

				if ( 'GET' === $method ) {
					$method_lower = 'get';
				} elseif ( 'POST' === $method ) {
					$method_lower = 'post';
				} elseif ( 'PUT' === $method ) {
					$method_lower = 'put';
				} elseif ( 'DELETE' === $method ) {
					$method_lower = 'delete';
				}

				$path_schema[ $method_lower ] = [
					'summary'     => $method_config['summary'] ?? '',
					'description' => $method_config['description'] ?? '',
					// The request schema goes in requestBody for these methods; listing it as parameters too would duplicate it.
					'parameters'  => in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ? [] : $this->build_openapi_parameters( $method_config['args'] ?? [] ),
					'responses'   => $this->build_openapi_responses(),
					'tags'        => $this->get_tags(),
				];

				if ( in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
					$path_schema[ $method_lower ]['requestBody'] = [
						'content' => [
							'application/json' => [
								'schema' => $this->get_request_schema(),
							],
						],
					];
				}
			}
		}

		return $path_schema;
	}

	/**
	 * Get the tags for this endpoint.
	 *
	 * @since 0.9.0
	 *
	 * @return array<string>
	 */
	protected function get_tags(): array {
		return [ trim( $this->get_base_route(), '/' ) ];
	}

	/**
	 * Build the OpenAPI query parameters for a route from its args.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Takes the route's args and returns OpenAPI Parameter Objects.
	 *
	 * @param array $args The route's registered args.
	 *
	 * @return array
	 */
	protected function build_openapi_parameters( array $args = [] ) {
		$parameters = [];

		foreach ( $args as $name => $arg ) {
			$parameters[] = [
				'name'        => $name,
				'in'          => 'query',
				'description' => $arg['description'] ?? '',
				'required'    => ! empty( $arg['required'] ),
				'schema'      => array_intersect_key( $arg, array_flip( [ 'type', 'items', 'enum', 'minimum', 'maximum', 'default' ] ) ),
			];
		}

		return $parameters;
	}

	/**
	 * Build OpenAPI responses schema.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	protected function build_openapi_responses() {
		return [
			'200' => [
				'description' => 'Success',
				'content'     => [
					'application/json' => [
						'schema' => $this->get_response_schema(),
					],
				],
			],
			'400' => [
				'description' => 'Bad Request',
				'content'     => [
					'application/json' => [
						'schema' => [
							'type'       => 'object',
							'properties' => [
								'success' => [
									'type'     => 'boolean',
									'examples' => [ false ],
								],
								'code'    => [
									'type'     => 'string',
									'examples' => [ 'rest_error' ],
								],
								'message' => [
									'type'     => 'string',
									'examples' => [ 'Error message' ],
								],
							],
						],
					],
				],
			],
		];
	}

	/**
	 * Get the schema for request parameters.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Built from the endpoint args when $use_endpoint_args_for_body_schema is true.
	 *
	 * @return array
	 */
	public function get_request_schema() {
		if ( ! $this->use_endpoint_args_for_body_schema ) {
			return [
				'type'       => 'object',
				'properties' => [],
			];
		}

		return $this->convert_endpoint_args_to_schema();
	}

	/**
	 * Get the schema for response data.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	abstract public function get_response_schema();
} 
