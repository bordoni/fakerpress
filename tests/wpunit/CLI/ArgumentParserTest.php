<?php
/**
 * Tests for the CLI argument parser.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Tests\CLI
 */

namespace FakerPress\Tests\CLI;

use FakerPress\CLI\Argument_Parser;
use FakerPress\Exceptions\Invalid_Config_Exception;

/**
 * Class ArgumentParserTest
 *
 * @since 0.11.2
 */
class ArgumentParserTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The parser under test.
	 *
	 * @var Argument_Parser
	 */
	private Argument_Parser $parser;

	/**
	 * @inheritDoc
	 */
	public function set_up(): void {
		parent::set_up();

		$this->parser = new Argument_Parser();
	}

	/**
	 * Singular, plural and media module names all resolve to a service item type.
	 *
	 * @test
	 */
	public function it_should_resolve_module_aliases(): void {
		$this->assertSame( 'post', $this->parser->normalize_item_type( 'posts' ) );
		$this->assertSame( 'post', $this->parser->normalize_item_type( ' post ' ) );
		$this->assertSame( 'user', $this->parser->normalize_item_type( 'USERS' ) );
		$this->assertSame( 'term', $this->parser->normalize_item_type( 'terms' ) );
		$this->assertSame( 'comment', $this->parser->normalize_item_type( 'comments' ) );
		$this->assertSame( 'attachment', $this->parser->normalize_item_type( 'media' ) );
	}

	/**
	 * An unknown module name is refused with the list of valid modules.
	 *
	 * @test
	 */
	public function it_should_refuse_an_unknown_module(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->normalize_item_type( 'widgets' );
	}

	/**
	 * List parameters become the comma-separated string the modules split, whichever shape arrives.
	 *
	 * @test
	 */
	public function it_should_join_list_parameters_into_a_string(): void {
		$params = $this->parser->parse(
			'post',
			[
				'post_types'     => [ 'post', 'page' ],
				'html_tags'      => 'p, strong, em',
				'author'         => [ 1, '2' ],
				'comment_status' => 'open,closed',
				'post_status'    => 'publish',
			]
		);

		$this->assertSame( 'post,page', $params['post_types'] );
		$this->assertSame( 'p,strong,em', $params['html_tags'] );
		$this->assertSame( '1,2', $params['author'] );
		$this->assertSame( 'open,closed', $params['comment_status'] );
		$this->assertSame( 'publish', $params['post_status'] );
	}

	/**
	 * The singular aliases resolve to the canonical parameter, like the REST endpoints do.
	 *
	 * @test
	 */
	public function it_should_resolve_parameter_aliases(): void {
		$posts = $this->parser->parse( 'post', [ 'post_type' => 'post', 'author_ids' => [ 1, 2 ] ] );
		$this->assertSame( 'post', $posts['post_types'] );
		$this->assertSame( '1,2', $posts['author'] );

		$users = $this->parser->parse( 'user', [ 'role' => 'subscriber' ] );
		$this->assertSame( 'subscriber', $users['roles'] );

		$terms = $this->parser->parse( 'term', [ 'taxonomy' => 'category' ] );
		$this->assertSame( 'category', $terms['taxonomies'] );
	}

	/**
	 * An ID list cannot contain a slug that would otherwise become zero.
	 *
	 * @test
	 */
	public function it_should_refuse_non_numeric_ids(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->parse( 'post', [ 'author' => 'admin' ] );
	}

	/**
	 * A list entry that sanitizes to an empty string is an error, not a value to drop.
	 *
	 * @test
	 */
	public function it_should_refuse_list_entries_that_sanitize_to_empty(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->parse( 'user', [ 'roles' => [ 'subscriber', '!!!' ] ] );
	}

	/**
	 * Sending both an alias and its canonical name is refused instead of picking one silently.
	 *
	 * @test
	 */
	public function it_should_refuse_an_alias_sent_next_to_its_canonical_name(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->parse( 'post', [ 'post_type' => 'post', 'post_types' => 'page' ] );
	}

	/**
	 * Aliases resolve to the canonical name, and the resolver is the shared check for both sources.
	 *
	 * @test
	 */
	public function it_should_resolve_parameter_names(): void {
		$this->assertSame(
			[ 'roles' => 'editor', 'description_size' => 5 ],
			$this->parser->resolve_parameter_names( 'user', [ 'role' => 'editor', 'description_size' => 5 ] )
		);

		$this->expectException( Invalid_Config_Exception::class );
		$this->parser->resolve_parameter_names( 'user', [ 'role' => 'editor', 'roles' => 'subscriber' ] );
	}

	/**
	 * A typo in a parameter name is an error, not a silently ignored setting.
	 *
	 * @test
	 */
	public function it_should_refuse_an_unknown_parameter(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->parse( 'post', [ 'post_typos' => 'post' ] );
	}

	/**
	 * Boolean flags accept the forms a JSON file and a shell send.
	 *
	 * @test
	 */
	public function it_should_normalize_boolean_values(): void {
		$this->assertTrue( $this->parser->parse( 'post', [ 'use_html' => true ] )['use_html'] );
		$this->assertTrue( $this->parser->parse( 'post', [ 'use_html' => 'true' ] )['use_html'] );
		$this->assertTrue( $this->parser->parse( 'post', [ 'use_html' => '1' ] )['use_html'] );
		$this->assertFalse( $this->parser->parse( 'post', [ 'use_html' => '0' ] )['use_html'] );
		$this->assertFalse( $this->parser->parse( 'post', [ 'use_html' => false ] )['use_html'] );
	}

	/**
	 * Ranges accept a count, a pair or a min/max object and reject a reversed range.
	 *
	 * @test
	 */
	public function it_should_normalize_ranges(): void {
		$this->assertSame( 5, $this->parser->parse( 'post', [ 'content_size' => 5 ] )['content_size'] );
		$this->assertSame( [ 2, 4 ], $this->parser->parse( 'post', [ 'content_size' => [ 2, 4 ] ] )['content_size'] );
		$this->assertSame( [ 2, 4 ], $this->parser->parse( 'post', [ 'content_size' => [ 'min' => 2, 'max' => 4 ] ] )['content_size'] );

		$this->expectException( Invalid_Config_Exception::class );
		$this->parser->parse( 'post', [ 'content_size' => [ 4, 2 ] ] );
	}

	/**
	 * Date ranges need both ends, because the modules read both.
	 *
	 * @test
	 */
	public function it_should_require_both_ends_of_a_date_range(): void {
		$range = $this->parser->parse( 'post', [ 'interval_date' => [ 'min' => '-30 days', 'max' => 'now' ] ] );

		$this->assertSame( [ 'min' => '-30 days', 'max' => 'now' ], $range['interval_date'] );

		$this->expectException( Invalid_Config_Exception::class );
		$this->parser->parse( 'post', [ 'interval_date' => [ 'min' => '-30 days' ] ] );
	}

	/**
	 * Comment statuses map onto the comment_approved value the module consumes.
	 *
	 * @test
	 */
	public function it_should_map_comment_status_to_comment_approved(): void {
		$this->assertSame( '1', $this->parser->parse( 'comment', [ 'comment_status' => 'approve' ] )['comment_approved'] );
		$this->assertSame( '0', $this->parser->parse( 'comment', [ 'comment_status' => 'hold' ] )['comment_approved'] );
		$this->assertSame( 'spam', $this->parser->parse( 'comment', [ 'comment_status' => 'spam' ] )['comment_approved'] );
		$this->assertSame( 'trash', $this->parser->parse( 'comment', [ 'comment_status' => 'trash' ] )['comment_approved'] );
		$this->assertSame( '1', $this->parser->parse( 'comment', [ 'comment_approved' => true ] )['comment_approved'] );
		$this->assertSame( '0', $this->parser->parse( 'comment', [ 'comment_approved' => '0' ] )['comment_approved'] );

		$this->expectException( Invalid_Config_Exception::class );
		$this->parser->parse( 'comment', [ 'comment_status' => 'approve', 'comment_approved' => '0' ] );
	}

	/**
	 * Taxonomy rules keep only the keys the post provider reads and validates each one.
	 *
	 * @test
	 */
	public function it_should_normalize_taxonomy_rules(): void {
		$params = $this->parser->parse(
			'post',
			[
				'taxonomy' => [
					[
						'taxonomies' => [ 'category', 'post_tag' ],
						'terms'      => [ 1, 2 ],
						'qty'        => [ 1, 3 ],
						'rate'       => 75,
					],
				],
			]
		);

		$this->assertSame(
			[
				[
					'taxonomies' => 'category,post_tag',
					'terms'      => '1,2',
					'qty'        => [ 1, 3 ],
					'rate'       => 75,
				],
			],
			$params['taxonomy']
		);
	}

	/**
	 * A taxonomy rule without taxonomies cannot assign anything, so it is rejected.
	 *
	 * @test
	 */
	public function it_should_refuse_a_taxonomy_rule_without_taxonomies(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->parse( 'post', [ 'taxonomy' => [ [ 'terms' => [ 1 ] ] ] ] );
	}

	/**
	 * Meta rules need the type and name the modules forward to the meta module.
	 *
	 * @test
	 */
	public function it_should_require_a_type_and_name_on_meta_rules(): void {
		$valid = [ [ 'type' => 'text', 'name' => 'testimonial', 'weight' => 100 ] ];

		$this->assertSame( $valid, $this->parser->parse( 'post', [ 'meta' => $valid ] )['meta'] );

		$this->expectException( Invalid_Config_Exception::class );
		$this->parser->parse( 'post', [ 'meta' => [ [ 'type' => 'text' ] ] ] );
	}

	/**
	 * Attachment options are validated against the providers and file types the module supports.
	 *
	 * @test
	 */
	public function it_should_validate_attachment_parameters(): void {
		$params = $this->parser->parse(
			'attachment',
			[
				'provider'     => 'lorempicsum',
				'aspect_ratio' => '1.5',
				'width'        => [ 'min' => 300, 'max' => 600 ],
				'height'       => 300,
				'post_parent'  => 5,
			]
		);

		$this->assertSame( 'lorempicsum', $params['provider'] );
		$this->assertSame( 1.5, $params['aspect_ratio'] );
		$this->assertSame( [ 'min' => 300, 'max' => 600 ], $params['width'] );
		$this->assertSame( [ 'min' => 300, 'max' => 300 ], $params['height'] );
		$this->assertSame( 5, $params['post_parent'] );

		$this->expectException( Invalid_Config_Exception::class );
		$this->parser->parse( 'attachment', [ 'provider' => 'unsplash' ] );
	}

	/**
	 * A dimension range keeps the min and max keys the attachment module reads.
	 *
	 * @test
	 */
	public function it_should_keep_dimension_range_keys_for_attachments(): void {
		$width = $this->parser->parse( 'attachment', [ 'width' => [ 300, 600 ] ] )['width'];

		$this->assertSame( [ 'min' => 300, 'max' => 600 ], $width );
	}

	/**
	 * The attachment module does not read file_types, so accepting it would advertise a no-op option.
	 *
	 * @test
	 */
	public function it_should_not_accept_file_types_that_the_module_ignores(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->parse( 'attachment', [ 'file_types' => [ 'png' ] ] );
	}

	/**
	 * Unregistered post types, roles, taxonomies and statuses are rejected before any generation.
	 *
	 * @test
	 */
	public function it_should_refuse_values_the_site_has_not_registered(): void {
		$invalid = [
			[ 'post', [ 'post_types' => [ 'not_a_cpt' ] ] ],
			[ 'comment', [ 'post_types' => 'not_a_cpt' ] ],
			[ 'user', [ 'roles' => [ 'not_a_role' ] ] ],
			[ 'term', [ 'taxonomies' => [ 'not_a_taxonomy' ] ] ],
			[ 'post', [ 'post_status' => 'not_a_status' ] ],
			[ 'post', [ 'taxonomy' => [ [ 'taxonomies' => [ 'not_a_taxonomy' ] ] ] ] ],
			[ 'post', [ 'taxonomy' => [ [ 'taxonomies' => [ 'category' ], 'qty' => 'abc' ] ] ] ],
			[ 'post', [ 'taxonomy' => [ [ 'taxonomies' => [ 'category' ], 'rate' => 150 ] ] ] ],
		];

		foreach ( $invalid as $args ) {
			try {
				$this->parser->parse( $args[0], $args[1] );
				$this->fail( 'Value should be rejected: ' . wp_json_encode( $args ) );
			} catch ( Invalid_Config_Exception $exception ) {
				$this->assertNotSame( '', $exception->getMessage() );
			}
		}
	}

	/**
	 * Quantities must be whole positive numbers, whether they arrive as JSON or as a flag.
	 *
	 * @test
	 */
	public function it_should_validate_quantities(): void {
		$this->assertSame( 20, $this->parser->parse_quantity( 20 ) );
		$this->assertSame( 20, $this->parser->parse_quantity( '20' ) );

		foreach ( [ 0, -1, 'abc', '1.5', true, null ] as $invalid ) {
			try {
				$this->parser->parse_quantity( $invalid );
				$this->fail( 'Quantity should be rejected: ' . var_export( $invalid, true ) );
			} catch ( Invalid_Config_Exception $exception ) {
				$this->assertStringContainsString( 'whole number', $exception->getMessage() );
			}
		}
	}

	/**
	 * A number above PHP_INT_MAX is rejected rather than clamped by the cast.
	 *
	 * @test
	 */
	public function it_should_refuse_numbers_beyond_the_integer_limit(): void {
		$too_big = '9223372036854775808';

		$this->assertSame( PHP_INT_MAX, $this->parser->parse_quantity( (string) PHP_INT_MAX ) );

		$invalid = [
			[ 'post', [ 'author' => $too_big ] ],
			[ 'post', [ 'content_size' => $too_big ] ],
			[ 'post', [ 'content_size' => [ $too_big, $too_big ] ] ],
		];

		foreach ( $invalid as $args ) {
			try {
				$this->parser->parse( $args[0], $args[1] );
				$this->fail( 'Value should be rejected: ' . wp_json_encode( $args ) );
			} catch ( Invalid_Config_Exception $exception ) {
				$this->assertNotSame( '', $exception->getMessage() );
			}
		}

		try {
			$this->parser->parse_quantity( $too_big );
			$this->fail( 'A quantity above PHP_INT_MAX should be rejected.' );
		} catch ( Invalid_Config_Exception $exception ) {
			$this->assertNotSame( '', $exception->getMessage() );
		}
	}

	/**
	 * An object with keys such as minimum and maximum is a typo, not a range.
	 *
	 * @test
	 */
	public function it_should_refuse_range_objects_with_unrecognised_keys(): void {
		$invalid = [
			[ 'minimum' => 2, 'maximum' => 4 ],
			[ 'min' => 2, 'maximum' => 4 ],
			[ 'min' => 2 ],
			[ 'min' => 2, 'max' => 4, 'unit' => 'words' ],
		];

		foreach ( $invalid as $range ) {
			try {
				$this->parser->parse( 'post', [ 'content_size' => $range ] );
				$this->fail( 'Range should be rejected: ' . wp_json_encode( $range ) );
			} catch ( Invalid_Config_Exception $exception ) {
				$this->assertNotSame( '', $exception->getMessage() );
			}
		}

		$this->assertSame( [ 2, 4 ], $this->parser->parse( 'post', [ 'content_size' => [ 'min' => 2, 'max' => 4 ] ] )['content_size'] );
		$this->assertSame( [ 2, 4 ], $this->parser->parse( 'post', [ 'content_size' => [ 2, 4 ] ] )['content_size'] );
	}

	/**
	 * Date strings the providers cannot parse are refused during validation.
	 *
	 * @test
	 */
	public function it_should_refuse_dates_php_cannot_parse(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->parse( 'post', [ 'interval_date' => [ 'min' => 'not-a-date', 'max' => 'now' ] ] );
	}

	/**
	 * A zero lower bound would be dropped by Utils::get_qty_from_range(), so only exact zero is allowed.
	 *
	 * @test
	 */
	public function it_should_refuse_a_zero_lower_bound_on_a_taxonomy_qty_range(): void {
		$rule = [
			'taxonomies' => [ 'category' ],
			'qty'        => [ 0, 2 ],
		];

		try {
			$this->parser->parse( 'post', [ 'taxonomy' => [ $rule ] ] );
			$this->fail( 'A zero-based qty range should be rejected.' );
		} catch ( Invalid_Config_Exception $exception ) {
			$this->assertNotSame( '', $exception->getMessage() );
		}

		$rule['qty'] = 0;

		$params = $this->parser->parse( 'post', [ 'taxonomy' => [ $rule ] ] );

		$this->assertSame( 0, $params['taxonomy'][0]['qty'] );
	}

	/**
	 * The aspect ratio keeps the same bounds as the REST schema.
	 *
	 * @test
	 */
	public function it_should_bound_the_aspect_ratio_to_the_rest_schema(): void {
		$this->assertSame( 0.5, $this->parser->parse( 'attachment', [ 'aspect_ratio' => '0.5' ] )['aspect_ratio'] );

		foreach ( [ '1e100', '0.05', '0', '-1' ] as $ratio ) {
			try {
				$this->parser->parse( 'attachment', [ 'aspect_ratio' => $ratio ] );
				$this->fail( 'Aspect ratio should be rejected: ' . $ratio );
			} catch ( Invalid_Config_Exception $exception ) {
				$this->assertNotSame( '', $exception->getMessage() );
			}
		}
	}

	/**
	 * The user module filters roles through get_editable_roles(), so validation uses the same set.
	 *
	 * @test
	 */
	public function it_should_check_roles_against_the_editable_roles(): void {
		$this->assertSame( 'subscriber', $this->parser->parse( 'user', [ 'roles' => 'subscriber' ] )['roles'] );

		add_filter(
			'editable_roles',
			static function ( array $roles ): array {
				unset( $roles['subscriber'] );

				return $roles;
			}
		);

		$this->expectException( Invalid_Config_Exception::class );

		$this->parser->parse( 'user', [ 'roles' => 'subscriber' ] );
	}
}
