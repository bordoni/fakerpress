<?php
/**
 * Tests for the meta the generators write.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\Security
 */

namespace FakerPress\Tests\Security;

use FakerPress\Exceptions\Meta_Value_Refused;
use FakerPress\Module\Attachment;
use FakerPress\Module\Meta;
use FakerPress\Module\Post;
use FakerPress\Tests\Traits\Erases_Over_REST;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use FakerPress\Tests\Traits\REST_Test_Case;

use function FakerPress\get_meta_key_targets;
use function FakerPress\guard_meta_value;
use function FakerPress\make;
use function FakerPress\normalize_meta_key;

/**
 * Class MetaKeysTest
 *
 * Every key can be written; guard_meta_value() checks the values of the few keys that name files, give
 * access or are printed as HTML. Covers it, the Meta module that calls it and the REST endpoints on top.
 *
 * @since 0.12.0
 */
class MetaKeysTest extends \Codeception\TestCase\WPTestCase {
	use REST_Test_Case;
	use Mocks_Image_Requests;
	use Erases_Over_REST;

	/**
	 * A file outside the uploads folder that must survive every test.
	 *
	 * @var string
	 */
	private string $outside_file;

	/**
	 * Set up each test.
	 *
	 * @since 0.12.0
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();

		// These tests are about a site that lets other roles generate: by default only administrators reach the endpoints.
		add_filter( 'fakerpress.rest.access_capability', static fn() => 'read' );

		$this->mock_image_requests();

		wp_mkdir_p( wp_get_upload_dir()['basedir'] );

		$this->outside_file = dirname( wp_get_upload_dir()['basedir'] ) . '/fp-outside-uploads.txt';
		file_put_contents( $this->outside_file, 'keep' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
	}

	/**
	 * Clean up after each test.
	 *
	 * @since 0.12.0
	 */
	public function tear_down(): void {
		@unlink( $this->outside_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
		@unlink( wp_get_upload_dir()['basedir'] . '/fp-link' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.

		parent::tear_down();
	}

	/**
	 * Builds a `raw` meta rule, the type that stores the value it is given.
	 *
	 * @since 0.12.0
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
	 * Generates one item over REST with the given meta rules.
	 *
	 * @since 0.12.0
	 *
	 * @param string $module The endpoint module.
	 * @param array  $rules  Meta rules.
	 * @param array  $body   Other request parameters.
	 *
	 * @return array The response `data`: `ids`, `meta_skipped` and the rest.
	 */
	private function generate( string $module, array $rules, array $body = [] ): array {
		$response = $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$module}/generate", $body + [ 'quantity' => 1, 'meta' => $rules ] );

		$this->assert_success_response( $response );

		return $response->get_data()['data'];
	}

	/**
	 * Makes the current user one WordPress does not trust with raw HTML, like a site administrator on a network.
	 *
	 * @since 0.12.0
	 */
	private function deny_unfiltered_html(): void {
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return $cap === 'unfiltered_html' ? [ 'do_not_allow' ] : $caps;
			},
			10,
			2
		);
	}

	/**
	 * The test data FakerPress exists to generate: keys of WordPress and of plugins, in any language, with any value.
	 *
	 * @return array<string,array{string,string,mixed}>
	 */
	public function everyday_meta(): array {
		return [
			'page template'       => [ 'posts', '_wp_page_template', 'templates/full-width.php' ],
			'image alt text'      => [ 'attachments', '_wp_attachment_image_alt', 'A lighthouse at dusk' ],
			'plugin key'          => [ 'posts', '_price', '9.99' ],
			'edit lock'           => [ 'posts', '_edit_lock', '1765238400:1' ],
			'old slug'            => [ 'posts', '_wp_old_slug', 'pricing' ],
			'key with spaces'     => [ 'posts', 'Stock Level', '12' ],
			'key with upper case' => [ 'posts', '_EventStartDate', '2026-12-08 10:00:00' ],
			'non-ASCII key'       => [ 'posts', "pre\u{00E7}o_\u{4FA1}\u{683C}", '10' ],
			'key with backslash'  => [ 'posts', 'plain\\key', 'kept' ],
			'value with slashes'  => [ 'posts', 'fp_pattern', 'C:\\data\\"quoted"' ],
			'repeater rows'       => [ 'posts', 'fp_repeater', [ [ 'title' => 'One', 'tags' => [ 'a', 'b' ] ], [ 'title' => 'Two', 'tags' => [] ] ] ],
			'attachment metadata' => [ 'posts', '_wp_attachment_metadata', [ 'width' => 10, 'height' => 10, 'file' => '2026/12/sample.jpg', 'sizes' => [ 'thumbnail' => [ 'file' => 'sample-150x150.jpg' ] ] ] ],
			'user first name'     => [ 'users', 'first_name', 'Ana' ],
			'user last name'      => [ 'users', 'last_name', 'Souza' ],
			'user bio'            => [ 'users', 'description', 'Writes about lighthouses.' ],
			'user nickname'       => [ 'users', 'nickname', 'ana' ],
			'user preference'     => [ 'users', 'admin_color', 'midnight' ],
			'protected user key'  => [ 'users', '_fp_protected', 'kept' ],
			'protected term key'  => [ 'terms', '_fp_protected', 'kept' ],
			'comment key'         => [ 'comments', '_fp_rating', '5' ],
		];
	}

	/**
	 * Whoever may generate writes any key, protected ones included: an author for content, an administrator for users.
	 *
	 * @test
	 * @dataProvider everyday_meta
	 *
	 * @param string $module The endpoint module.
	 * @param string $key    Meta key.
	 * @param mixed  $value  Value to store.
	 */
	public function it_should_write_every_key( string $module, string $key, mixed $value ): void {
		$this->set_user_with_role( in_array( $module, [ 'posts', 'attachments' ], true ) ? 'author' : 'administrator' );

		$body = $module === 'terms' ? [ 'taxonomies' => 'category' ] : [];
		$type = [ 'users' => 'user', 'terms' => 'term', 'comments' => 'comment' ][ $module ] ?? 'post';

		if ( $module === 'comments' ) {
			static::factory()->post->create();
		}

		$data = $this->generate( $module, [ $this->raw_rule( $key, $value ) ], $body );

		$this->assertSame( [], $data['meta_skipped'] );
		$this->assertSame( $value, get_metadata( $type, $data['ids'][0], $key, true ) );
	}

	/**
	 * Spellings a database collation matches to `_wp_attached_file` reduce to it; other keys stay themselves.
	 *
	 * @test
	 */
	public function it_should_normalize_keys_the_way_collations_compare_them(): void {
		$spellings = [
			'_WP_ATTACHED_FILE',
			"\u{FF3F}wp_attached_file",
			"\u{FF3F}\u{FF37}\u{FF30}_attached_file",
			"_wp_attach\u{00E9}d_file",
			'_wp_attached_file ',
			' _wp_attached_file',
			"_wp_\x01attached_file",
			"_wp_attached_file\u{200B}",
			"_wp_attached_file\n",
		];

		foreach ( $spellings as $spelling ) {
			$this->assertSame( '_wp_attached_file', normalize_meta_key( $spelling ), wp_json_encode( $spelling ) );
		}

		$this->assertSame( '_price', normalize_meta_key( '_price' ) );
		$this->assertSame( 'stock level', normalize_meta_key( 'Stock Level' ) );
		$this->assertSame( [ '_price' ], get_meta_key_targets( '_price', 'post', 0 ) );
	}

	/**
	 * A key the database matches to a stored key is checked as that key, whatever characters it is written with.
	 *
	 * @test
	 */
	public function it_should_check_a_key_as_the_stored_key_the_database_matches(): void {
		global $wpdb;

		$this->set_admin_user();

		$post_id = static::factory()->post->create();
		$key     = null;

		update_post_meta( $post_id, '_wp_attached_file', '2026/12/real.jpg' );

		// A circled letter, a ligature and a mathematical letter: which ones equal plain letters depends on the collation.
		foreach ( [ "_wp_attached_\u{24D5}ile", "_wp_attached_\u{FB01}le", "_wp_attached_\u{1D41F}ile" ] as $spelling ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asks the test database whether its collation matches the two keys.
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $post_id, $spelling ) ) ) {
				$key = $spelling;
				break;
			}
		}

		if ( $key === null ) {
			$this->markTestSkipped( 'The collation of this database matches none of the spellings to the plain key.' );
		}

		$this->assertNotSame( '_wp_attached_file', normalize_meta_key( $key ), 'Only the database knows this one.' );

		$this->assertContains( '_wp_attached_file', get_meta_key_targets( $key, 'post', $post_id ) );
		$this->assertFalse( make( Meta::class )->object( $post_id )->with( 'raw', $key, [ 100, '../../outside.jpg' ] )->generate()->save() );
		$this->assertSame( '2026/12/real.jpg', get_post_meta( $post_id, '_wp_attached_file', true ) );
	}

	/**
	 * File records that leave the uploads folder, for each key that names files.
	 *
	 * @return array<string,array{string,mixed}>
	 */
	public function file_records_outside_uploads(): array {
		return [
			'parent folder'            => [ '_wp_attached_file', '../../outside.jpg' ],
			'parent folder, mid path'  => [ '_wp_attached_file', '2026/../../outside.jpg' ],
			'backslashes'              => [ '_wp_attached_file', '..\\..\\outside.jpg' ],
			'absolute path'            => [ '_wp_attached_file', '/etc/passwd' ],
			'drive letter'             => [ '_wp_attached_file', 'C:\\Windows\\win.ini' ],
			'stream wrapper'           => [ '_wp_attached_file', 'phar://2026/12/archive.phar' ],
			'null byte'                => [ '_wp_attached_file', "2026/12/a.jpg\0.txt" ],
			'folder that is a link'    => [ '_wp_attached_file', 'fp-link/outside.jpg' ],
			'not a path'               => [ '_wp_attached_file', [ '2026/12/a.jpg' ] ],
			'upper case key'           => [ '_WP_ATTACHED_FILE', '../../outside.jpg' ],
			'full-width key'           => [ "\u{FF3F}wp_attached_file", '../../outside.jpg' ],
			'metadata file'            => [ '_wp_attachment_metadata', [ 'file' => '../../outside.jpg' ] ],
			'metadata size'            => [ '_wp_attachment_metadata', [ 'file' => '2026/12/a.jpg', 'sizes' => [ 'thumbnail' => [ 'file' => '../../outside.jpg' ] ] ] ],
			'metadata size in a folder' => [ '_wp_attachment_metadata', [ 'sizes' => [ 'thumbnail' => [ 'file' => 'other/a.jpg' ] ] ] ],
			'metadata original image'  => [ '_wp_attachment_metadata', [ 'file' => '2026/12/a.jpg', 'original_image' => '../outside.jpg' ] ],
			'metadata thumb'           => [ '_wp_attachment_metadata', [ 'thumb' => './../outside.jpg' ] ],
			'metadata source image'    => [ '_wp_attachment_metadata', [ 'source_image' => '../outside.jpg' ] ],
			'metadata video companion' => [ '_wp_attachment_metadata', [ 'animated_video' => 'folder/outside.mp4' ] ],
			'metadata nested file'     => [ '_wp_attachment_metadata', [ 'sizes' => [ 'thumbnail' => [ 'sources' => [ 'image/webp' => [ 'file' => '../outside.webp' ] ] ] ] ] ],
			'backup size, not a list'  => [ '_wp_attachment_backup_sizes', [ 'file' => '../outside.jpg' ] ],
			'backup size'              => [ '_wp_attachment_backup_sizes', [ 'full-orig' => [ 'file' => '../../outside.jpg' ] ] ],
		];
	}

	/**
	 * A file record is written only when every path in it stays inside the uploads folder.
	 *
	 * @test
	 * @dataProvider file_records_outside_uploads
	 *
	 * @param string $key   Meta key.
	 * @param mixed  $value File record.
	 */
	public function it_should_refuse_file_records_outside_uploads( string $key, mixed $value ): void {
		$this->set_admin_user();
		symlink( dirname( wp_get_upload_dir()['basedir'] ), wp_get_upload_dir()['basedir'] . '/fp-link' );

		$this->expectException( Meta_Value_Refused::class );

		guard_meta_value( $key, $value, 'post', static::factory()->post->create() );
	}

	/**
	 * File records inside the uploads folder are written, and the same keys on users, terms and comments are plain meta.
	 *
	 * @test
	 */
	public function it_should_write_file_records_inside_uploads(): void {
		$this->set_admin_user();
		$post_id = static::factory()->post->create();

		foreach ( [ '2026/12/a.jpg', 'a.jpg', 'new-folder/deeper/a.jpg', '' ] as $path ) {
			$this->assertSame( $path, guard_meta_value( '_wp_attached_file', $path, 'post', $post_id ) );
		}

		$metadata = [ 'file' => '2026/12/a.jpg', 'original_image' => 'a-original.jpg', 'sizes' => [ 'thumbnail' => [ 'file' => 'a-150x150.jpg' ] ] ];

		$this->assertSame( $metadata, guard_meta_value( '_wp_attachment_metadata', $metadata, 'post', $post_id ) );
		$this->assertSame( '../../outside.jpg', guard_meta_value( '_wp_attached_file', '../../outside.jpg', 'term', 1 ) );
	}

	/**
	 * An attachment generated with file records that point outside the uploads folder deletes nothing out there.
	 *
	 * The rules are skipped and the response says so; deleting the attachment, by hand or with the Settings
	 * erase, removes its own file only.
	 *
	 * @test
	 * @dataProvider roles_that_generate_attachments
	 *
	 * @param string $role Role of the user generating.
	 */
	public function it_should_delete_nothing_outside_uploads( string $role ): void {
		$this->set_user_with_role( $role );

		$outside  = '../' . basename( $this->outside_file );
		$sizes    = [ 'thumbnail' => [ 'file' => basename( $this->outside_file ) ] ];
		$variants = [
			'relative path and a size'  => [ $this->raw_rule( '_wp_attached_file', '../holder.jpg' ), $this->raw_rule( '_wp_attachment_metadata', [ 'sizes' => $sizes ] ) ],
			'upper-case keys'           => [ $this->raw_rule( '_WP_ATTACHED_FILE', '../holder.jpg' ), $this->raw_rule( '_WP_ATTACHMENT_METADATA', [ 'sizes' => $sizes ] ) ],
			'absolute path and a size'  => [ $this->raw_rule( '_wp_attached_file', dirname( $this->outside_file ) . '/holder.jpg' ), $this->raw_rule( '_wp_attachment_metadata', [ 'sizes' => $sizes ] ) ],
			'metadata and backup sizes' => [ $this->raw_rule( '_wp_attachment_metadata', [ 'file' => '../holder.jpg', 'sizes' => [] ] ), $this->raw_rule( '_wp_attachment_backup_sizes', [ 'full-orig' => [ 'file' => basename( $this->outside_file ) ] ] ) ],
			'the file itself'           => [ $this->raw_rule( '_wp_attached_file', $outside ), $this->raw_rule( 'fp_plain', 'kept' ) ],
		];

		foreach ( $variants as $variant => $rules ) {
			$data     = $this->generate( 'attachments', $rules );
			$own_file = get_attached_file( $data['ids'][0] );

			$this->assertSame( array_diff( array_column( $rules, 'name' ), [ 'fp_plain' ] ), array_column( $data['meta_skipped'], 'key' ), $variant );
			$this->assertFileExists( $own_file, $variant );
			$this->assertTrue( Attachment::has_contained_files( $data['ids'][0] ), $variant );

			wp_delete_attachment( $data['ids'][0], true );

			$this->assertFileDoesNotExist( $own_file, $variant );
			$this->assertFileExists( $this->outside_file, $variant );
		}

		$this->assertStringContainsString( 'its own files', $data['meta_skipped'][0]['message'] );

		$erased = $this->generate( 'attachments', $variants['the file itself'] )['ids'][0];

		$this->assertSame( 'kept', get_post_meta( $erased, 'fp_plain', true ) );

		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->erase_all();

		$this->assertNull( get_post( $erased ) );
		$this->assertFileExists( $this->outside_file );
	}

	/**
	 * An attachment's file records never name another file inside the uploads folder, such as someone else's upload.
	 *
	 * @test
	 * @dataProvider roles_that_generate_attachments
	 *
	 * @param string $role Role of the user generating.
	 */
	public function it_should_keep_other_uploads_when_a_generated_attachment_is_deleted( string $role ): void {
		$upload = wp_upload_bits( 'fp-someone-elses.png', null, 'image' );
		$other  = _wp_relative_upload_path( $upload['file'] );

		$this->set_user_with_role( $role );

		$rules = [
			$this->raw_rule( '_wp_attached_file', $other ),
			$this->raw_rule( '_wp_attachment_metadata', [ 'file' => $other, 'sizes' => [] ] ),
			$this->raw_rule( '_wp_attachment_metadata', [ 'sizes' => [ 'thumbnail' => [ 'file' => basename( $other ) ] ] ] ),
			$this->raw_rule( '_wp_attachment_metadata', [ 'thumb' => basename( $other ) ] ),
			$this->raw_rule( '_wp_attachment_metadata', [ 'original_image' => basename( $other ) ] ),
			$this->raw_rule( '_wp_attachment_metadata', [ 'source_image' => basename( $other ) ] ),
			$this->raw_rule( '_wp_attachment_metadata', [ 'animated_video' => basename( $other ) ] ),
			$this->raw_rule( '_wp_attachment_metadata', [ 'a_key_of_a_later_release' => basename( $other ) ] ),
			$this->raw_rule( '_wp_attachment_metadata', basename( $other ) ),
			$this->raw_rule( '_wp_attachment_backup_sizes', [ 'full-orig' => [ 'file' => basename( $other ) ] ] ),
		];
		$data  = $this->generate( 'attachments', $rules );
		$id    = $data['ids'][0];
		$own   = get_post_meta( $id, '_wp_attached_file', true );

		$this->assertSame( [ '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ], array_column( $data['meta_skipped'], 'key' ) );
		$this->assertSame( 8, $data['meta_skipped'][1]['count'], 'Every metadata rule.' );
		$this->assertNotSame( $other, $own );

		// The details that name no file can change, around the records the download made.
		$stored   = get_post_meta( $id, '_wp_attachment_metadata', true );
		$metadata = [ 'width' => 640, 'height' => 480, 'image_meta' => [ 'caption' => 'A lighthouse' ] ] + $stored;

		$this->assertNotFalse( make( Meta::class )->object( $id )->with( 'raw', '_wp_attachment_metadata', [ 100, $metadata ] )->generate()->save() );
		$this->assertSame( $metadata, get_post_meta( $id, '_wp_attachment_metadata', true ) );
		$this->assertSame( $own, guard_meta_value( '_wp_attached_file', $own, 'post', $id ) );

		// Not even to a name it has: a file name in another folder is another file.
		foreach ( [ basename( $own ), '', 'other/' . basename( $own ) ] as $path ) {
			$this->assertFalse( make( Meta::class )->object( $id )->with( 'raw', '_wp_attached_file', [ 100, $path ] )->generate()->save(), $path );
		}

		$this->assertFalse( make( Meta::class )->object( $id )->with( 'raw', '_wp_attachment_metadata', [ 100, [ 'file' => basename( $own ) ] + $stored ] )->generate()->save() );
		$this->assertSame( $own, get_post_meta( $id, '_wp_attached_file', true ) );

		wp_delete_attachment( $id, true );

		$this->assertFileExists( $upload['file'] );

		// On a post the same record is plain meta: WordPress deletes no file with a post.
		$post_id = $this->generate( 'posts', [ $this->raw_rule( '_wp_attached_file', $other ) ], [ 'author' => (string) get_current_user_id() ] )['ids'][0];

		$this->assertSame( $other, get_post_meta( $post_id, '_wp_attached_file', true ) );

		wp_delete_post( $post_id, true );

		$this->assertFileExists( $upload['file'] );

		unlink( $upload['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
	}

	/**
	 * A generated attachment that already names another attachment's file, from an older release, leaves that file alone.
	 *
	 * @test
	 */
	public function it_should_keep_a_file_another_attachment_records(): void {
		$this->set_admin_user();

		$upload   = wp_upload_bits( 'fp-shared.png', null, 'image' );
		$other_id = static::factory()->attachment->create_object( [ 'file' => $upload['file'], 'post_mime_type' => 'image/png' ] );
		$id       = $this->generate( 'attachments', [] )['ids'][0];
		$own_file = get_attached_file( $id );

		// A post that names a generated file is no owner: the attachment still deletes its own file.
		$named      = $this->generate( 'attachments', [] )['ids'][0];
		$named_file = get_attached_file( $named );
		update_post_meta( static::factory()->post->create(), '_wp_attached_file', get_post_meta( $named, '_wp_attached_file', true ) );
		wp_delete_attachment( $named, true );

		$this->assertFileDoesNotExist( $named_file );

		// Written the way releases without the value check allowed.
		update_post_meta( $id, '_wp_attached_file', get_post_meta( $other_id, '_wp_attached_file', true ) );

		wp_delete_attachment( $id, true );

		$this->assertNull( get_post( $id ) );
		$this->assertFileExists( $upload['file'] );

		// Other files in the folder, recorded as its size, backup or original, next to a main file that is its own or made up.
		$folder  = dirname( _wp_relative_upload_path( $upload['file'] ) );
		$records = static function ( int $id ) use ( $upload, $folder ): array {
			$stem     = pathinfo( get_attached_file( $id ), PATHINFO_FILENAME );
			$copy     = wp_upload_bits( "{$stem}-1.png", null, 'image' )['file'];
			$metadata = (array) get_post_meta( $id, '_wp_attachment_metadata', true );
			$other    = basename( $upload['file'] );

			return [
				'size'                       => [ $copy, [ '_wp_attachment_metadata' => [ 'sizes' => [ 'thumbnail' => [ 'file' => $other ] ] ] + $metadata ] ],
				'backup'                     => [ $copy, [ '_wp_attachment_backup_sizes' => [ 'full-orig' => [ 'file' => $other ] ] ] ],
				'second upload of its name'  => [ $copy, [ '_wp_attachment_metadata' => [ 'original_image' => basename( $copy ) ] + $metadata ] ],
				'made-up main file'          => [ $copy, [ '_wp_attached_file' => "{$folder}/f.png", '_wp_attachment_metadata' => [ 'sizes' => [ 'thumbnail' => [ 'file' => $other ] ] ] ] ],
				'main file one folder up'    => [ $copy, [ '_wp_attached_file' => 'f.png', '_wp_attachment_metadata' => [ 'sizes' => [ 'thumbnail' => [ 'file' => "{$folder}/{$other}" ] ] ] ] ],
				'main file named like a size' => [ $copy, [ '_wp_attached_file' => "{$folder}/fp-shared-scaled.png", '_wp_attachment_metadata' => [ 'original_image' => $other ] ] ],
				'its name, one folder up'    => [ wp_get_upload_dir()['basedir'] . "/{$stem}.gif", [ '_wp_attached_file' => "{$stem}.gif" ] ],
				'backups in another folder'  => [ wp_get_upload_dir()['basedir'] . "/{$stem}.gif", [ '_wp_attachment_metadata' => [ 'file' => "{$stem}.gif" ], '_wp_attachment_backup_sizes' => [ 'full-orig' => [ 'file' => "{$stem}.gif" ] ] ] ],
				'backups, file "0"'          => [ wp_get_upload_dir()['basedir'] . "/{$stem}.gif", [ '_wp_attachment_metadata' => [ 'file' => '0' ], '_wp_attachment_backup_sizes' => [ 'full-orig' => [ 'file' => "{$stem}.gif" ] ] ] ],
				'backups, file 0'            => [ wp_get_upload_dir()['basedir'] . "/{$stem}.gif", [ '_wp_attachment_metadata' => [ 'file' => 0 ], '_wp_attachment_backup_sizes' => [ 'full-orig' => [ 'file' => "{$stem}.gif" ] ] ] ],
				'backups, empty file'        => [ wp_get_upload_dir()['basedir'] . "/{$stem}.gif", [ '_wp_attachment_metadata' => [ 'file' => '' ], '_wp_attachment_backup_sizes' => [ 'full-orig' => [ 'file' => "{$stem}.gif" ] ] ] ],
				'backups, no file'           => [ wp_get_upload_dir()['basedir'] . "/{$stem}.gif", [ '_wp_attachment_metadata' => [ 'width' => 1 ], '_wp_attachment_backup_sizes' => [ 'full-orig' => [ 'file' => "{$stem}.gif" ] ] ] ],
				'backups, no metadata'       => [ wp_get_upload_dir()['basedir'] . "/{$stem}.gif", [ '_wp_attachment_metadata' => 'none', '_wp_attachment_backup_sizes' => [ 'full-orig' => [ 'file' => "{$stem}.gif" ] ] ] ],
				'main file named as a format' => [ wp_get_upload_dir()['basedir'] . "/{$folder}/{$stem}-png.gif", [ '_wp_attached_file' => "{$folder}/{$stem}-png.gif" ] ],
			];
		};
		$cases   = [ 'size', 'backup', 'second upload of its name', 'made-up main file', 'main file one folder up', 'main file named like a size', 'its name, one folder up', 'backups in another folder', 'backups, file "0"', 'backups, file 0', 'backups, empty file', 'backups, no file', 'backups, no metadata', 'main file named as a format' ];

		foreach ( $cases as $case ) {
			$leftover           = $this->generate( 'attachments', [] )['ids'][0];
			$main               = get_attached_file( $leftover );
			[ $copy, $written ] = $records( $leftover )[ $case ];

			// A file of the same name in the uploads folder itself, for the cases that point there.
			copy( $upload['file'], $copy );

			foreach ( $written as $key => $value ) {
				update_post_meta( $leftover, $key, wp_slash( $value ) );
			}

			wp_delete_attachment( $leftover, true );

			$this->assertNull( get_post( $leftover ), $case );
			$this->assertFileExists( $upload['file'], $case );
			$this->assertFileExists( $copy, $case );

			@unlink( $main ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
			@unlink( $copy ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
		}

		// An image edited in the media library keeps its history: the files WordPress named after the upload all go with it.
		$edited = $this->generate( 'attachments', [] )['ids'][0];
		$main   = get_attached_file( $edited );
		$stem   = pathinfo( $main, PATHINFO_FILENAME );
		$now    = dirname( $main ) . "/{$stem}-e1765238400000.gif";
		$thumb  = dirname( $main ) . "/{$stem}-e1765238400000-150x150.gif";

		copy( $main, $now );
		copy( $main, $thumb );
		update_post_meta( $edited, '_wp_attached_file', _wp_relative_upload_path( $now ) );
		update_post_meta( $edited, '_wp_attachment_metadata', [ 'file' => _wp_relative_upload_path( $now ), 'sizes' => [ 'thumbnail' => [ 'file' => basename( $thumb ), 'sources' => [ 'image/webp' => [ 'file' => "{$stem}-e1765238400000-150x150-gif.webp" ] ] ] ] ] );
		update_post_meta( $edited, '_wp_attachment_backup_sizes', [ 'full-orig' => [ 'file' => basename( $main ) ] ] );

		wp_delete_attachment( $edited, true );

		$this->assertFileDoesNotExist( $now );
		$this->assertFileDoesNotExist( $thumb );
		$this->assertFileDoesNotExist( $main );

		// The same file under its full path, as older WordPress releases recorded it.
		$id = $this->generate( 'attachments', [] )['ids'][0];
		update_post_meta( $id, '_wp_attached_file', wp_slash( $upload['file'] ) );

		wp_delete_attachment( $id, true );

		$this->assertFileExists( $upload['file'] );

		wp_delete_attachment( $other_id, true );

		$this->assertFileDoesNotExist( $upload['file'], 'Its real owner still deletes it.' );

		@unlink( $own_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
	}

	/**
	 * A site that keeps its uploads in one folder, or in folders of its own, still deletes a generated attachment's files and no other.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 * @dataProvider upload_folders
	 *
	 * @param string $subdir Folder below the uploads folder that uploads go in.
	 */
	public function it_should_delete_its_own_files_wherever_the_site_keeps_uploads( string $subdir ): void {
		add_filter(
			'upload_dir',
			static function ( array $uploads ) use ( $subdir ): array {
				$uploads['subdir'] = $subdir;
				$uploads['path']   = $uploads['basedir'] . $subdir;
				$uploads['url']    = $uploads['baseurl'] . $subdir;

				return $uploads;
			}
		);

		$this->set_admin_user();

		$basedir = wp_get_upload_dir()['basedir'];
		$id      = $this->generate( 'attachments', [] )['ids'][0];
		$file    = get_attached_file( $id );

		$this->assertSame( $basedir . $subdir, dirname( $file ) );

		wp_delete_attachment( $id, true );

		$this->assertFileDoesNotExist( $file );

		// The same name in another folder is another file: one folder up, or the dated folder without the site's own.
		foreach ( [ dirname( $subdir ), (string) preg_replace( '#^.*?(?=/\d{4}/\d{2}$)#', '', $subdir ) ] as $elsewhere ) {
			$elsewhere = $elsewhere === '/' || $elsewhere === '.' ? '' : $elsewhere;

			if ( $elsewhere === $subdir || $subdir === '' ) {
				continue;
			}

			$id    = $this->generate( 'attachments', [] )['ids'][0];
			$file  = get_attached_file( $id );
			$other = $basedir . $elsewhere . '/' . basename( $file );

			wp_mkdir_p( dirname( $other ) );
			copy( $file, $other );
			// Both records moved, the way a rule of an older release could write them.
			$record = ltrim( $elsewhere . '/' . basename( $file ), '/' );
			update_post_meta( $id, '_wp_attached_file', $record );
			update_post_meta( $id, '_wp_attachment_metadata', [ 'file' => $record ] );

			wp_delete_attachment( $id, true );

			$this->assertFileExists( $other, $elsewhere );

			unlink( $other ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
		}
	}

	/**
	 * Ways a site lays out its uploads folder.
	 *
	 * @since 0.12.0
	 *
	 * @return array<string,array{string}>
	 */
	public function upload_folders(): array {
		return [
			'one folder'          => [ '' ],
			'a folder of its own' => [ '/fp-custom' ],
			'dated, in its own'   => [ '/fp-custom/2026/12' ],
			'dated twice'         => [ '/2020/01/2026/12' ],
		];
	}

	/**
	 * Roles that can reach the attachments endpoint once the generate capability lets them.
	 *
	 * @return array<string,array{string}>
	 */
	public function roles_that_generate_attachments(): array {
		return [
			'author'        => [ 'author' ],
			'administrator' => [ 'administrator' ],
		];
	}

	/**
	 * The posts endpoint does not create attachments: those are records of files, made by the attachments endpoint.
	 *
	 * @test
	 */
	public function it_should_refuse_the_attachment_post_type_over_rest(): void {
		$this->set_user_with_role( 'author' );
		$before = wp_count_posts( 'attachment' )->inherit + wp_count_posts( 'attachment' )->publish;

		foreach ( [ [ 'post_types' => 'attachment' ], [ 'post_types' => 'post,attachment' ], [ 'post_types' => [ 'attachment' ] ], [ 'post_type' => 'attachment' ] ] as $body ) {
			$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', $body + [ 'quantity' => 1 ] );
			$data     = $response->get_data();

			// Named with another type it is left out; named alone nothing is left.
			if ( ( $body['post_types'] ?? '' ) === 'post,attachment' ) {
				$this->assertSame( 200, $response->get_status(), wp_json_encode( $data ) );
				$this->assertSame( 'post', get_post_type( $data['data']['ids'][0] ) );
				$this->assertSame( [ 'fakerpress_post_type_not_allowed' ], wp_list_pluck( $data['data']['warnings'], 'code' ) );
				continue;
			}

			$this->assertSame( 400, $response->get_status(), wp_json_encode( $data ) );
			$this->assertSame( 'fakerpress_no_post_type', $data['code'] );
		}

		$this->assertSame( $before, wp_count_posts( 'attachment' )->inherit + wp_count_posts( 'attachment' )->publish );
		$this->assertNotContains( 'attachment', Post::get_allowed_post_types() );
	}

	/**
	 * A role written as raw user meta follows the `roles` field: only roles the current user may give.
	 *
	 * @test
	 */
	public function it_should_only_write_roles_the_user_may_give(): void {
		global $wpdb;

		$this->set_admin_user();

		$roles_key = $wpdb->get_blog_prefix() . 'capabilities';
		$level_key = $wpdb->get_blog_prefix() . 'user_level';
		$data      = $this->generate( 'users', [ $this->raw_rule( $roles_key, [ 'editor' => true ] ), $this->raw_rule( $level_key, 7 ) ], [ 'roles' => 'subscriber' ] );

		$this->assertSame( [], $data['meta_skipped'] );
		$this->assertSame( [ 'editor' ], get_userdata( $data['ids'][0] )->roles );

		// A site where administrators may not hand out their own role.
		add_filter(
			'editable_roles',
			static function ( $roles ) {
				return array_diff_key( $roles, [ 'administrator' => true ] );
			}
		);

		$rules = [
			$this->raw_rule( $roles_key, [ 'administrator' => true ] ),
			$this->raw_rule( strtoupper( $roles_key ), [ 'administrator' => true ] ),
			$this->raw_rule( $roles_key, [ 'subscriber' => true, 'manage_options' => true ] ),
			$this->raw_rule( $level_key, 10 ),
			$this->raw_rule( $level_key, 0.5 ),
			$this->raw_rule( 'fp_plain', 'kept' ),
		];
		$data  = $this->generate( 'users', $rules, [ 'roles' => 'subscriber' ] );
		$user  = get_userdata( $data['ids'][0] );

		$this->assertSame( [ $roles_key, strtoupper( $roles_key ), $level_key ], array_column( $data['meta_skipped'], 'key' ) );
		$this->assertSame( 2, $data['meta_skipped'][0]['count'] );
		$this->assertSame( 2, $data['meta_skipped'][2]['count'], 'Every level that is not one of an editable role.' );
		$this->assertFalse( make( Meta::class )->object( $user->ID, 'user' )->with( 'raw', $level_key, [ 100, 1e64 ] )->generate()->save(), 'Too large to be a level.' );
		$this->assertSame( [ 'subscriber' ], $user->roles );
		$this->assertFalse( $user->has_cap( 'manage_options' ) );
		$this->assertSame( 'kept', get_user_meta( $user->ID, 'fp_plain', true ) );

		// Changing roles takes the capability WordPress asks for, whatever roles the site lists as editable.
		remove_all_filters( 'editable_roles' );
		$this->set_user_with_role( 'author' );

		$this->assertFalse( make( Meta::class )->object( $user->ID, 'user' )->with( 'raw', $roles_key, [ 100, [ 'administrator' => true ] ] )->generate()->save() );
		$this->assertFalse( make( Meta::class )->object( get_current_user_id(), 'user' )->with( 'raw', $level_key, [ 100, 10 ] )->generate()->save() );
		$this->assertSame( [ 'subscriber' ], get_userdata( $user->ID )->roles );

		// A plugin's key that only ends like a role key is plain meta.
		$this->assertSame( 42, guard_meta_value( 'membership_user_level', 42, 'user', $user->ID ) );
		$this->assertSame( [ 'administrator' => true ], guard_meta_value( 'integration_capabilities', [ 'administrator' => true ], 'user', $user->ID ) );
		$this->assertSame( 'gold', guard_meta_value( $level_key, 'gold', 'user', $user->ID ), 'Not a level.' );
		$this->assertSame( [ 'editor' => true ], guard_meta_value( $roles_key, [ 'editor' => true ], 'post', 1 ) );
	}

	/**
	 * Sessions and application passwords are written for users whose sessions the current user could manage in WordPress.
	 *
	 * @test
	 */
	public function it_should_only_write_sessions_for_users_the_user_may_edit(): void {
		$other_id = static::factory()->user->create( [ 'role' => 'editor' ] );
		$rules    = [ 'session_tokens' => [ 'token' => [ 'expiration' => 2000000000 ] ], '_application_passwords' => [ [ 'name' => 'app' ] ] ];

		$this->set_user_with_role( 'author' );

		foreach ( $rules as $key => $value ) {
			$this->assertFalse( make( Meta::class )->object( $other_id, 'user' )->with( 'raw', $key, [ 100, $value ] )->generate()->save(), $key );
			$this->assertNotSame( $value, get_user_meta( $other_id, $key, true ) );

			$this->assertNotFalse( make( Meta::class )->object( get_current_user_id(), 'user' )->with( 'raw', $key, [ 100, $value ] )->generate()->save(), 'Their own.' );
		}

		// An administrator manages those for every user in WordPress too.
		$this->set_admin_user();

		// Unless the site keeps application passwords from them: editing users is not enough.
		$deny = static function ( $caps, $cap ) {
			return $cap === 'create_app_password' ? [ 'do_not_allow' ] : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 2 );

		$this->assertTrue( current_user_can( 'edit_user', $other_id ) );
		$this->assertFalse( make( Meta::class )->object( $other_id, 'user' )->with( 'raw', '_application_passwords', [ 100, $rules['_application_passwords'] ] )->generate()->save() );

		remove_filter( 'map_meta_cap', $deny, 10 );

		$data = $this->generate( 'users', [ $this->raw_rule( 'session_tokens', $rules['session_tokens'] ), $this->raw_rule( '_application_passwords', $rules['_application_passwords'] ) ] );

		$this->assertSame( [], $data['meta_skipped'] );
		$this->assertSame( $rules['_application_passwords'], get_user_meta( $data['ids'][0], '_application_passwords', true ) );
	}

	/**
	 * Values WordPress prints as HTML are cleaned for users it does not trust with raw HTML, and kept for those it does.
	 *
	 * @test
	 */
	public function it_should_clean_html_for_users_without_unfiltered_html(): void {
		$this->set_admin_user();

		$html  = '<p>Hello</p><script>alert(1)</script><img src="x.jpg" onerror="alert(1)">';
		$clean = wp_kses_post( $html );

		$this->assertStringNotContainsString( 'script', $clean );
		$this->assertStringNotContainsString( 'onerror', $clean );
		$post  = [ $this->raw_rule( '_oembed_0123456789abcdef', $html ), $this->raw_rule( '_OEMBED_ABC', [ 'html' => $html, 'width' => 5 ] ), $this->raw_rule( 'fp_plain', $html ) ];
		$user  = [ $this->raw_rule( 'description', $html ), $this->raw_rule( 'first_name', $html ) ];

		$post_id = $this->generate( 'posts', $post )['ids'][0];
		$user_id = $this->generate( 'users', $user )['ids'][0];

		$this->assertSame( $html, get_post_meta( $post_id, '_oembed_0123456789abcdef', true ), 'An administrator who may post raw HTML.' );
		$this->assertSame( $html, get_user_meta( $user_id, 'description', true ) );

		$this->deny_unfiltered_html();

		$post_id = $this->generate( 'posts', $post )['ids'][0];
		$user_id = $this->generate( 'users', $user )['ids'][0];

		$this->assertSame( $clean, get_post_meta( $post_id, '_oembed_0123456789abcdef', true ) );
		$this->assertSame( [ 'html' => $clean, 'width' => 5 ], get_post_meta( $post_id, '_OEMBED_ABC', true ) );
		$this->assertSame( $html, get_post_meta( $post_id, 'fp_plain', true ), 'A key nothing prints is saved as generated.' );
		$this->assertSame( $clean, get_user_meta( $user_id, 'description', true ) );
		$this->assertSame( $clean, get_user_meta( $user_id, 'first_name', true ) );
		$this->assertSame( $clean, guard_meta_value( 'fp_markup', $html, 'post', $post_id, 'html' ), 'Anything the html meta type generates.' );
	}

	/**
	 * A weight above 100 counts as 100 instead of failing the request, so rules saved before the limit keep working.
	 *
	 * @test
	 */
	public function it_should_read_a_weight_above_100_as_100(): void {
		$this->set_admin_user();

		$rule = [ 'weight' => 150 ] + $this->raw_rule( 'fp_heavy', 'kept' );
		$data = $this->generate( 'posts', [ $rule ] );

		$this->assertSame( 'kept', get_post_meta( $data['ids'][0], 'fp_heavy', true ) );
	}

	/**
	 * A rule that does not fit the `meta` schema is a 400 that names the parameter, and nothing is generated.
	 *
	 * @test
	 */
	public function it_should_refuse_rules_that_do_not_fit_the_schema(): void {
		$this->set_admin_user();

		$before = wp_count_posts()->publish;
		$rules  = [
			'negative weight' => [ 'weight' => -5 ] + $this->raw_rule( 'fp_plain' ),
			'name too long'   => $this->raw_rule( str_repeat( 'a', 256 ) ),
			'name not text'   => [ 'name' => [ 'fp_plain' ] ] + $this->raw_rule( 'fp_plain' ),
			'unknown type'    => [ 'type' => 'raw; drop' ] + $this->raw_rule( 'fp_plain' ),
			'rule not a rule' => 'fp_plain',
		];

		foreach ( $rules as $case => $rule ) {
			$response = $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 1, 'meta' => [ $rule ] ] );
			$data     = $response->get_data();

			$this->assertSame( 400, $response->get_status(), $case );
			$this->assertArrayHasKey( 'meta', $data['data']['params'], $case );
		}

		$this->assertSame( $before, wp_count_posts()->publish );
	}

	/**
	 * The `raw` meta type returns what it is given, arrays included.
	 *
	 * @test
	 */
	public function it_should_return_arrays_from_the_raw_meta_type(): void {
		$faker = make( Meta::class )->get_faker();

		$this->assertSame( [ 'nested' => [ 'value' ] ], $faker->meta_type_raw( 100, [ 'nested' => [ 'value' ] ] ) );
		$this->assertSame( [ 'default' ], $faker->meta_type_raw( -1, 'value', [ 'default' ] ) );
		$this->assertSame( 'value', $faker->meta_type_raw( 100, 'value' ) );
		$this->assertSame( 7, $faker->meta_type_raw( 100, 7 ) );
	}

	/**
	 * The filter refuses a key no check refuses, and allows a value a check refused.
	 *
	 * @test
	 */
	public function it_should_let_the_filter_refuse_and_allow(): void {
		$this->set_admin_user();

		add_filter(
			'fakerpress.module.meta.is_key_allowed',
			static function ( $allowed, $key, $object_type, $object_id, $value ) {
				if ( $key === 'fp_blocked' ) {
					return false;
				}

				return $value === '../trusted.jpg' ? true : $allowed;
			},
			10,
			5
		);

		$rules = [ $this->raw_rule( 'fp_blocked', 'x' ), $this->raw_rule( '_wp_attached_file', '../trusted.jpg' ), $this->raw_rule( '_wp_attached_file ', '../other.jpg' ), $this->raw_rule( 'fp_plain', 'kept' ) ];
		$data  = $this->generate( 'posts', $rules );

		$this->assertSame( [ 'fp_blocked', '_wp_attached_file ' ], array_column( $data['meta_skipped'], 'key' ) );
		$this->assertStringContainsString( 'fp_blocked', $this->dispatch_rest_request( 'POST', '/fakerpress/v1/posts/generate', [ 'quantity' => 1, 'meta' => $rules ] )->get_data()['message'] );
		$this->assertFalse( metadata_exists( 'post', $data['ids'][0], 'fp_blocked' ) );
		$this->assertSame( '../trusted.jpg', get_post_meta( $data['ids'][0], '_wp_attached_file', true ) );
		$this->assertSame( 'kept', get_post_meta( $data['ids'][0], 'fp_plain', true ) );
	}

	/**
	 * The Meta module checks the value against the object it is really saved to.
	 *
	 * @test
	 */
	public function it_should_check_the_value_when_saving(): void {
		$this->set_user_with_role( 'author' );

		$post_id  = static::factory()->post->create( [ 'post_author' => get_current_user_id() ] );
		$other_id = static::factory()->user->create();

		// Fine on a post, refused on another user: the rule is set for a post, then pointed at the user.
		$saved = make( Meta::class )->object( $post_id, 'post' )->with( 'raw', 'session_tokens', [ 100, [ 'forged' => [] ] ] )->object( $other_id, 'user' )->generate()->save();

		$this->assertFalse( $saved );
		$this->assertSame( '', get_user_meta( $other_id, 'session_tokens', true ) );
	}
}
