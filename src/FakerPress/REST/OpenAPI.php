<?php
/**
 * OpenAPI documentation utilities for FakerPress REST API.
 *
 * Provides helper methods for generating OpenAPI documentation schemas.
 *
 * @since TBD
 * @package FakerPress
 */

namespace FakerPress\REST;

use FakerPress\Plugin;

defined( 'ABSPATH' ) || exit;

// phpcs:disable StellarWP.Classes.ValidClassName.NotSnakeCase -- Public class name, renaming it breaks code that references the class.
/**
 * Class OpenAPI
 *
 * Utilities for generating OpenAPI documentation.
 *
 * @since 0.9.0
 */
class OpenAPI {
	// phpcs:enable StellarWP.Classes.ValidClassName.NotSnakeCase

	/**
	 * Get the base OpenAPI specification structure.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Declares OpenAPI 3.1, whose JSON Schema allows the array-valued `type` the args use.
	 *
	 * @return array
	 */
	public static function get_base_spec() {
		return [
			'openapi'    => '3.1.0',
			'info'       => [
				'title'       => __( 'FakerPress REST API', 'fakerpress' ),
				'description' => __( 'REST API endpoints for FakerPress fake data generation plugin.', 'fakerpress' ),
				'version'     => Plugin::VERSION,
				'contact'     => [
					'name' => 'Gustavo Bordoni',
					'url'  => 'https://bordoni.me',
				],
				'license'     => [
					'name' => 'GPL v2 or later',
					'url'  => 'https://www.gnu.org/licenses/gpl-2.0.html',
				],
			],
			'servers'    => [
				[
					'url'         => rest_url( Controller::get_namespace() ),
					'description' => __( 'FakerPress REST API Server', 'fakerpress' ),
				],
			],
			'paths'      => [],
			'components' => [
				'schemas'         => self::get_common_schemas(),
				'securitySchemes' => self::get_security_schemes(),
			],
		];
	}

	/**
	 * Get common schemas used across endpoints.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	public static function get_common_schemas() {
		return [
			'SuccessResponse'  => [
				'type'       => 'object',
				'properties' => [
					'success' => [
						'type'        => 'boolean',
						'description' => __( 'Indicates if the request was successful.', 'fakerpress' ),
						'examples'    => [ true ],
					],
					'data'    => [
						'type'        => 'object',
						'description' => __( 'The response data.', 'fakerpress' ),
					],
					'message' => [
						'type'        => 'string',
						'description' => __( 'Optional success message.', 'fakerpress' ),
						'examples'    => [ __( 'Operation completed successfully.', 'fakerpress' ) ],
					],
				],
				'required'   => [ 'success' ],
			],
			'ErrorResponse'    => [
				'type'       => 'object',
				'properties' => [
					'success' => [
						'type'        => 'boolean',
						'description' => __( 'Indicates if the request was successful.', 'fakerpress' ),
						'examples'    => [ false ],
					],
					'code'    => [
						'type'        => 'string',
						'description' => __( 'Error code.', 'fakerpress' ),
						'examples'    => [ 'rest_error' ],
					],
					'message' => [
						'type'        => 'string',
						'description' => __( 'Error message.', 'fakerpress' ),
						'examples'    => [ __( 'An error occurred.', 'fakerpress' ) ],
					],
					'data'    => [
						'type'        => 'object',
						'description' => __( 'Optional error data. A request with nothing left to generate from lists what was left out under warnings, in the shape the success response uses.', 'fakerpress' ),
					],
				],
				'required'   => [ 'success', 'code', 'message' ],
			],
			'GenerationResult' => [
				'type'       => 'object',
				'properties' => [
					'generated'    => [
						'type'        => 'integer',
						'description' => __( 'Number of items generated.', 'fakerpress' ),
						'examples'    => [ 10 ],
					],
					'failed'       => [
						'type'        => 'integer',
						'description' => __( 'Number of items that failed to save.', 'fakerpress' ),
						'examples'    => [ 0 ],
					],
					'run_id'       => [
						'type'        => 'string',
						'description' => __( 'ID of the generation run, the same on every batch of one run. Send it back on later batches.', 'fakerpress' ),
						'examples'    => [ '01936c1e-8f2a-7c3b-9d4e-5f60718293a4' ],
					],
					'seed'         => [
						'type'        => [ 'integer', 'null' ],
						'description' => __( 'Seed the run was started with, or null when the run was not seeded.', 'fakerpress' ),
						'examples'    => [ 42 ],
					],
					'errors'       => [
						'type'        => 'array',
						'description' => __( 'One error per item that failed to save.', 'fakerpress' ),
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'code'    => [ 'type' => 'string' ],
								'message' => [ 'type' => 'string' ],
							],
						],
					],
					'meta_skipped' => [
						'type'        => 'array',
						'description' => __( 'One entry per meta key whose generated values were not saved, with the reason.', 'fakerpress' ),
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'key'     => [ 'type' => 'string' ],
								'message' => [ 'type' => 'string' ],
								'count'   => [ 'type' => 'integer' ],
							],
						],
					],
					'warnings'     => [
						'type'        => 'array',
						'description' => __( 'One warning per value the request asked for and the user cannot use (a post type, taxonomy, author or parent). Those values are left out and the rest is generated. When nothing is left the request is answered with a 400 error that carries the same list under data.warnings.', 'fakerpress' ),
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'code'    => [
									'type'        => 'string',
									'description' => __( 'Stable code, such as fakerpress_post_type_not_allowed, fakerpress_unknown_post_type, fakerpress_taxonomy_not_allowed, fakerpress_unknown_taxonomy, fakerpress_author_not_allowed, fakerpress_unknown_author or fakerpress_parent_not_allowed.', 'fakerpress' ),
								],
								'message' => [
									'type'        => 'string',
									'description' => __( 'What was left out and why.', 'fakerpress' ),
									'examples'    => [ __( 'Skipped post type "product": you can\'t create and publish Products.', 'fakerpress' ) ],
								],
								'data'    => [
									'type'       => 'object',
									'properties' => [
										'field' => [
											'type'        => 'string',
											'description' => __( 'The request field the value came in.', 'fakerpress' ),
										],
										'value' => [
											'type'        => [ 'string', 'integer' ],
											'description' => __( 'The value that was left out.', 'fakerpress' ),
										],
									],
								],
							],
						],
					],
					'ids'          => [
						'type'        => 'array',
						'description' => __( 'Array of generated item IDs.', 'fakerpress' ),
						'items'       => [
							'type' => 'integer',
						],
						'examples'    => [ [ 1, 2, 3, 4, 5 ] ],
					],
					'links'        => [
						'type'        => 'array',
						'description' => __( 'Array of formatted links to generated items.', 'fakerpress' ),
						'items'       => [
							'type' => 'string',
						],
						'examples'    => [ [ '<a href="...">Item 1</a>', '<a href="...">Item 2</a>' ] ],
					],
					'time'         => [
						'type'        => 'number',
						'description' => __( 'Time taken to generate items in seconds.', 'fakerpress' ),
						'examples'    => [ 1.23 ],
					],
					'items'        => [
						'type'        => 'array',
						'description' => __( 'Each generated item: title, summary, edit and view links, thumbnail, and its full data under `details`.', 'fakerpress' ),
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'id'        => [ 'type' => 'integer' ],
								'title'     => [ 'type' => 'string' ],
								'type'      => [ 'type' => 'string' ],
								'status'    => [ 'type' => [ 'string', 'null' ] ],
								'date'      => [
									'type'   => [ 'string', 'null' ],
									'format' => 'date-time',
								],
								'summary'   => [
									'type'  => 'array',
									'items' => [
										'type'       => 'object',
										'properties' => [
											'label' => [ 'type' => 'string' ],
											'value' => [ 'type' => 'string' ],
										],
									],
								],
								'edit_url'  => [ 'type' => [ 'string', 'null' ] ],
								'view_url'  => [ 'type' => [ 'string', 'null' ] ],
								'thumbnail' => [ 'type' => [ 'string', 'null' ] ],
								'details'   => [ 'type' => 'object' ],
							],
						],
					],
					'list_url'     => [
						'type'        => [ 'string', 'null' ],
						'description' => __( 'Admin screen listing items like the generated ones, when they share one list.', 'fakerpress' ),
					],
					'is_capped'    => [
						'type'        => 'boolean',
						'description' => __( 'Whether the generation was capped due to limits (batching).', 'fakerpress' ),
						'examples'    => [ false ],
					],
					'offset'       => [
						'type'        => 'integer',
						'description' => __( 'Current offset for batched generation.', 'fakerpress' ),
						'examples'    => [ 50 ],
					],
					'total'        => [
						'type'        => 'integer',
						'description' => __( 'Total number of items to generate across all batches.', 'fakerpress' ),
						'examples'    => [ 100 ],
					],
				],
				'required'   => [ 'generated' ],
			],
		];
	}

	/**
	 * Get security schemes for authentication.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	public static function get_security_schemes() {
		return [
			'cookieAuth' => [
				'type'        => 'apiKey',
				'in'          => 'cookie',
				'name'        => 'wordpress_logged_in',
				'description' => __( 'WordPress authentication cookie.', 'fakerpress' ),
			],
			'nonceAuth'  => [
				'type'        => 'apiKey',
				'in'          => 'header',
				'name'        => 'X-WP-Nonce',
				'description' => __( 'WordPress nonce for CSRF protection.', 'fakerpress' ),
			],
		];
	}

	/**
	 * Generate parameter schema for common parameters.
	 *
	 * @since 0.9.0
	 *
	 * @param string $type Parameter type (quantity, meta, etc.).
	 *
	 * @return array
	 */
	public static function get_parameter_schema( $type ) {
		switch ( $type ) {
			case 'quantity':
				return [
					'type'        => 'integer',
					'description' => __( 'Number of items to generate.', 'fakerpress' ),
					'minimum'     => 1,
					'maximum'     => 1000,
					'default'     => 10,
					'examples'    => [ 10 ],
				];

			case 'seed':
				return [
					'type'        => 'integer',
					'description' => __( 'Seed for reproducible generation: the same seed and settings generate the same content on the same FakerPress version and PHP version. Omit for random content; every later batch of the run must send the same seed. Images from external providers such as Picsum and Unsplash are not reproducible.', 'fakerpress' ),
					'minimum'     => 0,
					'examples'    => [ 42 ],
				];

			case 'meta':
				return [
					'type'                 => 'object',
					'description'          => __( 'Meta data to assign to generated items.', 'fakerpress' ),
					'additionalProperties' => [
						'type' => 'string',
					],
					'examples'             => [
						[
							'custom_field' => 'custom_value',
						],
					],
				];

			case 'date_range':
				return [
					'type'        => 'object',
					'description' => __( 'Date range for generated items.', 'fakerpress' ),
					'properties'  => [
						'start' => [
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => __( 'Start date (ISO 8601 format).', 'fakerpress' ),
							'examples'    => [ '2023-01-01T00:00:00Z' ],
						],
						'end'   => [
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => __( 'End date (ISO 8601 format).', 'fakerpress' ),
							'examples'    => [ '2023-12-31T23:59:59Z' ],
						],
					],
				];

			case 'author_ids':
				return [
					'type'        => 'array',
					'description' => __( 'Array of author IDs to assign to generated items.', 'fakerpress' ),
					'items'       => [
						'type' => 'integer',
					],
					'examples'    => [ [ 1, 2, 3 ] ],
				];

			default:
				return [
					'type'        => 'string',
					'description' => __( 'Parameter value.', 'fakerpress' ),
				];
		}
	}

	/**
	 * Generate tags for endpoint categorization.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	public static function get_tags() {
		return [
			[
				'name'        => 'posts',
				'description' => __( 'Generate fake posts and custom post types.', 'fakerpress' ),
			],
			[
				'name'        => 'users',
				'description' => __( 'Generate fake users.', 'fakerpress' ),
			],
			[
				'name'        => 'terms',
				'description' => __( 'Generate fake taxonomy terms.', 'fakerpress' ),
			],
			[
				'name'        => 'comments',
				'description' => __( 'Generate fake comments.', 'fakerpress' ),
			],
			[
				'name'        => 'attachments',
				'description' => __( 'Generate fake media attachments.', 'fakerpress' ),
			],
			[
				'name'        => 'meta',
				'description' => __( 'Generate fake meta data.', 'fakerpress' ),
			],
			[
				'name'        => 'erase',
				'description' => __( 'Count and erase the data FakerPress generated.', 'fakerpress' ),
			],
		];
	}
} 
