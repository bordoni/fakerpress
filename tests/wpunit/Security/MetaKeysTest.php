<?php
/**
 * Tests for the meta keys the generators may write.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests\Security
 */

namespace FakerPress\Tests\Security;

use FakerPress\Module\Attachment;
use FakerPress\Module\Meta;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\is_meta_key_allowed;
use function FakerPress\make;

/**
 * Class MetaKeysTest
 *
 * Covers is_meta_key_allowed(), the REST validation built on it and the modules that write meta rules.
 *
 * @since 0.11.1
 */
class MetaKeysTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;
	use Mocks_Image_Requests;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.1
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		// These tests are about a site that lets other roles generate: by default only administrators reach the endpoints.
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'read' );

		$this->mock_image_requests();
	}

	/**
	 * Builds a `raw` meta rule, the type that stores the value it is given.
	 *
	 * @since 0.11.1
	 *
	 * @param string $name  Meta key.
	 * @param mixed  $value Value to store.
	 *
	 * @return array
	 */
	private function raw_rule( string $name, mixed $value = 'value' ): array {
		return [
			'type'   => 'raw',
			'name'   => $name,
			'weight' => 100,
			'value'  => $value,
		];
	}

	/**
	 * Asserts a generate request was refused with a 400 that names the parameter.
	 *
	 * @since 0.11.1
	 *
	 * @param \WP_REST_Response $response The response.
	 * @param string            $param    The parameter the error must name.
	 */
	private function assert_refused_param( \WP_REST_Response $response, string $param ): void {
		$data = $response->get_data();

		$this->assertSame( 400, $response->get_status(), wp_json_encode( $data ) );
		$this->assertSame( 'rest_invalid_param', $data['code'] );
		$this->assertArrayHasKey( $param, $data['data']['params'] );
	}

	/**
	 * Keys WordPress manages itself, and every spelling the database would treat as one of them.
	 *
	 * @return array<string,array{string,string}>
	 */
	public function wordpress_keys(): array {
		return [
			'attached file'            => [ '_wp_attached_file', 'post' ],
			'attachment metadata'      => [ '_wp_attachment_metadata', 'post' ],
			'attachment backup sizes'  => [ '_wp_attachment_backup_sizes', 'post' ],
			'any _wp_ key'             => [ '_wp_page_template', 'post' ],
			'edit lock'                => [ '_edit_lock', 'post' ],
			'edit last'                => [ '_edit_last', 'post' ],
			'embed cache'              => [ '_oembed_0123456789abcdef', 'post' ],
			'upper case'               => [ '_WP_ATTACHED_FILE', 'post' ],
			'full-width underscore'    => [ "\u{FF3F}wp_attached_file", 'post' ],
			'accented letter'          => [ "_wp_attach\u{00E9}d_file", 'post' ],
			'trailing space'           => [ '_wp_attached_file ', 'post' ],
			'leading space'            => [ ' _wp_attached_file', 'post' ],
			'control character'        => [ "_wp_\x01attached_file", 'post' ],
			'trailing line break'      => [ "plain_key\n", 'post' ],
			'backslash, stripped on save' => [ '\\_wp_attached_file', 'post' ],
			'backslash in a plain key' => [ 'plain\\key', 'post' ],
			'backslash in a user key'  => [ 'wp_capabilitie\\s', 'user' ],
			'primary site'             => [ 'primary_blog', 'user' ],
			'user settings'            => [ 'wp_user-settings', 'user' ],
			'profile field, line break' => [ "description\n", 'user' ],
			'empty'                    => [ '', 'post' ],
			'too long'                 => [ str_repeat( 'a', 256 ), 'post' ],
			'user roles'               => [ 'wp_capabilities', 'user' ],
			'user roles, another site' => [ 'wp_2_capabilities', 'user' ],
			'user roles, upper case'   => [ 'WP_CAPABILITIES', 'user' ],
			'user level'               => [ 'wp_user_level', 'user' ],
			'user sessions'            => [ 'session_tokens', 'user' ],
			'application passwords'    => [ '_application_passwords', 'user' ],
			'pending email change'     => [ '_new_email', 'user' ],
			'profile field: bio'       => [ 'description', 'user' ],
			'profile field: name'      => [ 'first_name', 'user' ],
		];
	}

	/**
	 * Keys WordPress manages are refused for administrators too, and no filter brings them back.
	 *
	 * @test
	 * @dataProvider wordpress_keys
	 *
	 * @param string $key  Meta key.
	 * @param string $type Meta object type.
	 */
	public function it_should_refuse_wordpress_keys_for_everyone( string $key, string $type ): void {
		$this->set_admin_user();
		add_filter( 'fakerpress.module.meta.is_key_allowed', '__return_true' );

		$this->assertFalse( is_meta_key_allowed( $key, $type ) );
	}

	/**
	 * Protected keys are for administrators; other users get plain keys and the featured image.
	 *
	 * @test
	 */
	public function it_should_keep_protected_keys_for_administrators(): void {
		$this->set_user_with_role( 'author' );
		$post_id = static::factory()->post->create( [ 'post_author' => get_current_user_id() ] );

		$this->assertTrue( is_meta_key_allowed( 'fp_plain', 'post', $post_id ) );
		$this->assertTrue( is_meta_key_allowed( 'Plain Key-1', 'post', $post_id ) );
		$this->assertTrue( is_meta_key_allowed( '_thumbnail_id', 'post', $post_id ) );
		$this->assertFalse( is_meta_key_allowed( '_price', 'post', $post_id ) );
		$this->assertFalse( is_meta_key_allowed( '_thumbnail_id', 'term' ) );
		$this->assertTrue( is_meta_key_allowed( 'wp_capabilities', 'post', $post_id ), 'Only a user key on users.' );
		$this->assertTrue( is_meta_key_allowed( 'description', 'term' ), 'Only a profile field on users.' );

		$this->set_admin_user();

		$this->assertTrue( is_meta_key_allowed( '_price', 'post', $post_id ) );
		$this->assertTrue( is_meta_key_allowed( '_EventStartDate', 'post' ) );
		$this->assertTrue( is_meta_key_allowed( '_fp_protected', 'user' ) );
	}

	/**
	 * A protected key WordPress lets the user write on that object (register_meta()) is allowed, and so is one a filter allows.
	 *
	 * @test
	 */
	public function it_should_follow_wordpress_and_the_filter_for_protected_keys(): void {
		$this->set_user_with_role( 'author' );
		$post_id = static::factory()->post->create( [ 'post_author' => get_current_user_id() ] );

		register_meta(
			'post',
			'_fp_registered',
			[
				'object_subtype' => 'post',
				'auth_callback'  => '__return_true',
			]
		);

		$this->assertTrue( is_meta_key_allowed( '_fp_registered', 'post', $post_id ) );
		$this->assertFalse( is_meta_key_allowed( '_fp_registered', 'post' ), 'No object, no WordPress check.' );

		unregister_meta_key( 'post', '_fp_registered', 'post' );

		$allow = static fn( $allowed, $key ) => $key === '_fp_filtered' ? true : $allowed;
		add_filter( 'fakerpress.module.meta.is_key_allowed', $allow, 10, 2 );

		$this->assertTrue( is_meta_key_allowed( '_fp_filtered', 'post' ) );
		$this->assertFalse( is_meta_key_allowed( '_fp_other', 'post' ) );
	}

	/**
	 * The attachments endpoint refuses rules on the attachment's own file records, whoever asks.
	 *
	 * @test
	 * @dataProvider attachment_file_rules
	 *
	 * @param string $role Role of the user asking.
	 * @param array  $rule Meta rule.
	 */
	public function it_should_refuse_attachment_file_keys_over_rest( string $role, array $rule ): void {
		$this->set_user_with_role( $role );
		$before = Attachment::fetch();

		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/attachments/generate',
			[
				'quantity' => 1,
				'meta'     => [ $rule ],
			]
		);

		$this->assert_refused_param( $response, 'meta' );
		$this->assertSame( $before, Attachment::fetch(), 'Nothing is generated for a refused request.' );
	}

	/**
	 * Rules on an attachment's file records, as an author and as an administrator.
	 *
	 * @return array<string,array{string,array}>
	 */
	public function attachment_file_rules(): array {
		$file     = $this->raw_rule( '_wp_attached_file', '../../outside.jpg' );
		$metadata = $this->raw_rule( '_wp_attachment_metadata', [ 'sizes' => [ 'any' => [ 'file' => 'other.txt' ] ] ] );

		return [
			'author, attached file'        => [ 'author', $file ],
			'author, metadata'             => [ 'author', $metadata ],
			'administrator, attached file' => [ 'administrator', $file ],
			'administrator, metadata'      => [ 'administrator', $metadata ],
			'administrator, upper case'    => [ 'administrator', $this->raw_rule( '_WP_ATTACHED_FILE', '../../outside.jpg' ) ],
		];
	}

	/**
	 * Without REST in front (the legacy forms, other code), the Attachment module skips those rules and keeps its file records.
	 *
	 * @test
	 */
	public function it_should_keep_attachment_file_records_in_the_module(): void {
		$this->set_admin_user();

		$ids = make( Attachment::class )->parse_request(
			1,
			[
				'meta' => [
					$this->raw_rule( '_wp_attached_file', '../../outside.jpg' ),
					$this->raw_rule( '_WP_ATTACHED_FILE', '../../outside.jpg' ),
					$this->raw_rule( '\\_wp_attached_file', '../../outside.jpg' ),
					$this->raw_rule( '_wp_attachment_metadata', 'replaced' ),
					$this->raw_rule( 'fp_plain', 'kept' ),
				],
			]
		);

		$this->assertCount( 1, $ids );

		$file = get_post_meta( $ids[0], '_wp_attached_file', true );

		$this->assertStringNotContainsString( '..', $file );
		$this->assertFileExists( path_join( wp_get_upload_dir()['basedir'], $file ) );
		$this->assertNotSame( 'replaced', get_post_meta( $ids[0], '_wp_attachment_metadata', true ) );
		$this->assertTrue( Attachment::has_contained_files( $ids[0] ) );
		$this->assertSame( 'kept', get_post_meta( $ids[0], 'fp_plain', true ) );
	}

	/**
	 * The posts endpoint does not create attachments: those are records of files, made by the attachments endpoint.
	 *
	 * @test
	 */
	public function it_should_refuse_the_attachment_post_type_over_rest(): void {
		$this->set_user_with_role( 'author' );
		$before = wp_count_posts( 'attachment' )->inherit + wp_count_posts( 'attachment' )->publish;

		foreach ( [ 'attachment', 'post,attachment', [ 'attachment' ] ] as $post_types ) {
			$response = $this->dispatch_rest_request(
				'POST',
				'/fakerpress/v1/posts/generate',
				[
					'quantity'    => 1,
					'post_types'  => $post_types,
					'post_status' => 'publish',
				]
			);

			// Named with another type it is left out; named alone nothing is left.
			if ( $post_types === 'post,attachment' ) {
				$this->assertSame( 200, $response->get_status() );
				$this->assertSame( 'post', get_post_type( $response->get_data()['data']['ids'][0] ) );
				$this->assertSame( [ 'fakerpress_post_type_not_allowed' ], wp_list_pluck( $response->get_data()['data']['warnings'], 'code' ) );
				continue;
			}

			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'fakerpress_no_post_type', $response->get_data()['code'] );
		}

		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/posts/generate',
			[
				'quantity'  => 1,
				'post_type' => 'attachment',
			]
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'fakerpress_no_post_type', $response->get_data()['code'] );
		$this->assertSame( $before, wp_count_posts( 'attachment' )->inherit + wp_count_posts( 'attachment' )->publish );
	}

	/**
	 * The posts endpoint refuses a rule that would point a post at a file, for any meta type.
	 *
	 * @test
	 */
	public function it_should_refuse_the_attached_file_key_on_posts_over_rest(): void {
		$this->set_user_with_role( 'author' );

		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/posts/generate',
			[
				'quantity'   => 1,
				'post_types' => 'post',
				'meta'       => [
					[
						'type'     => 'lexify',
						'name'     => '_wp_attached_file',
						'template' => '2026/12/someone-elses.jpg',
						'weight'   => 100,
					],
				],
			]
		);

		$this->assert_refused_param( $response, 'meta' );
	}

	/**
	 * Without REST in front, the Post module never makes an attachment and skips the file rule.
	 *
	 * @test
	 */
	public function it_should_not_generate_attachment_posts_in_the_module(): void {
		$this->set_user_with_role( 'author' );

		$this->assertNotContains( 'attachment', Post::get_allowed_post_types() );
		$this->assertContains( 'page', Post::get_allowed_post_types() );

		$ids = make( Post::class )->parse_request(
			2,
			[
				'post_types' => 'attachment',
				'meta'       => [
					[
						'type'     => 'lexify',
						'name'     => '_wp_attached_file',
						'template' => '2026/12/someone-elses.jpg',
						'weight'   => 100,
					],
				],
			]
		);

		$this->assertCount( 2, $ids );

		foreach ( $ids as $id ) {
			$this->assertNotSame( 'attachment', get_post_type( $id ) );
			$this->assertFalse( metadata_exists( 'post', $id, '_wp_attached_file' ) );
		}
	}

	/**
	 * The users endpoint refuses the keys that hold roles and sessions, and the User module skips them.
	 *
	 * @test
	 */
	public function it_should_refuse_role_keys_on_users(): void {
		global $wpdb;

		$this->set_admin_user();

		$roles_key = $wpdb->get_blog_prefix() . 'capabilities';
		$rule      = $this->raw_rule( $roles_key, 'administrator' );

		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/users/generate',
			[
				'quantity' => 1,
				'roles'    => 'subscriber',
				'meta'     => [ $rule ],
			]
		);

		$this->assert_refused_param( $response, 'meta' );

		$ids = make( User::class )->parse_request(
			1,
			[
				'roles' => 'subscriber',
				'meta'  => [ $rule, $this->raw_rule( strtoupper( $roles_key ), 'administrator' ), $this->raw_rule( 'fp_plain', 'kept' ) ],
			]
		);

		$this->assertCount( 1, $ids );
		$this->assertSame( [ 'subscriber' ], get_userdata( $ids[0] )->roles );
		$this->assertSame( 'kept', get_user_meta( $ids[0], 'fp_plain', true ) );
	}

	/**
	 * A protected key on terms: refused for an editor, over REST and in the module, and generated for an administrator.
	 *
	 * @test
	 */
	public function it_should_keep_protected_term_keys_for_administrators(): void {
		$request = [
			'quantity'   => 1,
			'taxonomies' => 'category',
			'meta'       => [ $this->raw_rule( '_fp_protected', 'secret' ), $this->raw_rule( 'fp_plain', 'kept' ) ],
		];

		$this->set_user_with_role( 'editor' );

		$this->assert_refused_param( $this->dispatch_rest_request( 'POST', '/fakerpress/v1/terms/generate', $request ), 'meta' );

		$ids = make( Term::class )->parse_request( 1, $request );

		$this->assertCount( 1, $ids );
		$this->assertFalse( metadata_exists( 'term', $ids[0], '_fp_protected' ) );
		$this->assertSame( 'kept', get_term_meta( $ids[0], 'fp_plain', true ) );

		$this->set_admin_user();

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/terms/generate', $request );

		$this->assert_success_response( $response );
		$this->assertSame( 'secret', get_term_meta( $response->get_data()['data']['ids'][0], '_fp_protected', true ) );
	}

	/**
	 * Everyday rules keep working over REST: plain keys and the featured image for an author, plugin keys for an administrator.
	 *
	 * @test
	 */
	public function it_should_still_generate_allowed_meta_over_rest(): void {
		$image_id = static::factory()->attachment->create();
		$request  = [
			'quantity'   => 1,
			'post_types' => 'post',
			'meta'       => [
				[
					'type'   => 'email',
					'name'   => 'fp_email',
					'weight' => 100,
				],
				[
					'type'   => 'numbers',
					'name'   => 'Stock Level',
					'number' => [ 10, 20 ],
					'weight' => 100,
				],
				[
					'type'   => 'raw',
					'name'   => '_thumbnail_id',
					'weight' => 100,
					'value'  => $image_id,
				],
				// A blank rule, as the rules UI can send it, is skipped.
				[
					'type'   => '',
					'name'   => '',
					'weight' => 90,
				],
			],
		];

		$this->set_user_with_role( 'author' );
		$request['author'] = (string) get_current_user_id();

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', $request );

		$this->assert_success_response( $response );

		$post_id = $response->get_data()['data']['ids'][0];

		$this->assertNotFalse( is_email( get_post_meta( $post_id, 'fp_email', true ) ) );
		$this->assertContains( (int) get_post_meta( $post_id, 'Stock Level', true ), range( 10, 20 ) );
		$this->assertSame( $image_id, (int) get_post_thumbnail_id( $post_id ) );

		$this->set_admin_user();
		$request['meta'] = [ $this->raw_rule( '_price', '9.99' ), $this->raw_rule( '_EventStartDate', '2026-12-08 10:00:00' ) ];

		$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', $request );

		$this->assert_success_response( $response );

		$post_id = $response->get_data()['data']['ids'][0];

		$this->assertSame( '9.99', get_post_meta( $post_id, '_price', true ) );
		$this->assertSame( '2026-12-08 10:00:00', get_post_meta( $post_id, '_EventStartDate', true ) );
	}

	/**
	 * The `raw` meta type stores plain values only, over REST and in the provider.
	 *
	 * @test
	 */
	public function it_should_only_store_plain_raw_values(): void {
		$this->set_admin_user();

		$response = $this->dispatch_rest_request(
			'POST',
			'/fakerpress/v1/posts/generate',
			[
				'quantity' => 1,
				'meta'     => [ $this->raw_rule( 'fp_structured', [ 'nested' => [ 'value' ] ] ) ],
			]
		);

		$this->assert_refused_param( $response, 'meta' );

		$faker = make( Meta::class )->get_faker();

		$this->assertNull( $faker->meta_type_raw( 100, [ 'nested' => 'value' ] ) );
		$this->assertNull( $faker->meta_type_raw( 100, (object) [ 'nested' => 'value' ] ) );
		$this->assertNull( $faker->meta_type_raw( -1, 'value', [ 'default' ] ) );
		$this->assertSame( 'value', $faker->meta_type_raw( 100, 'value' ) );
		$this->assertSame( 7, $faker->meta_type_raw( 100, 7 ) );
		$this->assertSame( 'fallback', $faker->meta_type_raw( -1, 'value', 'fallback' ) );
	}

	/**
	 * The Meta module saves nothing under a refused key, even when the object is set after the rule.
	 *
	 * @test
	 */
	public function it_should_check_the_key_again_when_saving(): void {
		$this->set_user_with_role( 'author' );
		$post_id = static::factory()->post->create( [ 'post_author' => get_current_user_id() ] );
		$user_id = get_current_user_id();

		// Allowed on a post, refused on a user: the rule is set for a post, then pointed at a user.
		$saved = make( Meta::class )->object( $post_id, 'post' )->with( 'raw', 'session_tokens', [ 100, 'forged' ] )->object( $user_id, 'user' )->generate()->save();

		$this->assertFalse( $saved );
		$this->assertNotSame( 'forged', get_user_meta( $user_id, 'session_tokens', true ) );

		// A refused key is skipped before its value is generated: an attachment rule downloads nothing.
		$before = Attachment::fetch();
		make( Meta::class )->object( $post_id, 'post' )->with( 'attachment', '_wp_attached_file', [ 'id', 'placeholder', 100 ] )->generate()->save();
		$this->assertSame( $before, Attachment::fetch() );

		$this->assertNotFalse( make( Meta::class )->object( $post_id, 'post' )->with( 'raw', 'fp_plain', [ 100, 'kept' ] )->generate()->save() );
		$this->assertSame( 'kept', get_post_meta( $post_id, 'fp_plain', true ) );
	}
}
