<?php
/**
 * Tests for the files WordPress deletes with a FakerPress attachment.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Attachment;
use FakerPress\Module\Post;
use FakerPress\Tests\Traits\Erases_Over_REST;
use FakerPress\Tests\Traits\Mocks_Image_Requests;

use function FakerPress\make;

/**
 * Class AttachmentFilesTest
 *
 * An attachment whose file records were changed must not take other files with it when it is deleted.
 *
 * @since 0.12.0
 */
class AttachmentFilesTest extends \Codeception\TestCase\WPTestCase {
	use Mocks_Image_Requests;
	use Erases_Over_REST;

	/**
	 * Files the test wrote, removed afterwards: the database rolls back, the disk does not.
	 *
	 * @var string[]
	 */
	private array $files = [];

	/**
	 * Path of the image a generation test downloaded.
	 *
	 * @var string
	 */
	private string $downloaded = '';

	/**
	 * ID of the attachment a generation test could not remove.
	 *
	 * @var int
	 */
	private int $kept_id = 0;

	/**
	 * @inheritDoc
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}

		parent::tear_down();
	}

	/**
	 * Writes a file and remembers it for cleanup.
	 *
	 * @since 0.12.0
	 *
	 * @param string $path Absolute path.
	 *
	 * @return string The path.
	 */
	private function write_file( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $path, 'keep me' );
		$this->files[] = $path;

		return $path;
	}

	/**
	 * Uploads a file into the media library.
	 *
	 * @since 0.12.0
	 *
	 * @param bool $generated Whether to mark it the way the Attachment module marks what it generates.
	 *
	 * @return int The attachment ID.
	 */
	private function upload( bool $generated = true ): int {
		$upload        = wp_upload_bits( uniqid( 'fp-files-' ) . '.txt', null, 'uploaded' );
		$this->files[] = $upload['file'];

		$id = wp_insert_attachment(
			[
				'post_title'     => 'FakerPress files test',
				'post_mime_type' => 'text/plain',
				// As WordPress records an upload: the address of the file it made.
				'guid'           => $upload['url'],
			],
			$upload['file']
		);

		if ( $generated ) {
			update_post_meta( $id, Attachment::get_flag(), 1 );
			update_post_meta( $id, Attachment::$meta_key_original_url, 'https://example.org/image.jpg' );
		}

		return $id;
	}

	/**
	 * Points an attachment's file records at the folder above uploads and a file in it.
	 *
	 * @since 0.12.0
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return string The file outside uploads its records now name.
	 */
	private function point_outside_uploads( int $id ): string {
		$outside = $this->write_file( dirname( wp_get_upload_dir()['basedir'] ) . '/' . uniqid( 'fp-outside-' ) . '.txt' );

		update_post_meta( $id, '_wp_attached_file', '../not-there.jpg' );
		update_post_meta( $id, '_wp_attachment_metadata', [ 'sizes' => [ 'any' => [ 'file' => basename( $outside ) ] ] ] );

		return $outside;
	}

	/**
	 * A normal upload is contained; one whose file or metadata names a folder outside uploads is not.
	 *
	 * @test
	 */
	public function it_should_tell_when_files_are_outside_uploads(): void {
		$id = $this->upload();

		$this->assertTrue( Attachment::has_contained_files( $id ) );

		update_post_meta( $id, '_wp_attachment_metadata', [ 'file' => '../image.jpg' ] );
		$this->assertFalse( Attachment::has_contained_files( $id ), 'The backup sizes are deleted from the folder the metadata names.' );

		update_post_meta( $id, '_wp_attachment_metadata', [ 'file' => 'no-such-folder/image.jpg' ] );
		$this->assertTrue( Attachment::has_contained_files( $id ), 'A folder that does not exist holds nothing to delete.' );

		$this->point_outside_uploads( $id );
		$this->assertFalse( Attachment::has_contained_files( $id ) );

		update_post_meta( $id, '_wp_attached_file', ABSPATH . 'index.php' );
		$this->assertFalse( Attachment::has_contained_files( $id ), 'An absolute path outside uploads.' );

		$this->assertTrue( Attachment::has_contained_files( static::factory()->post->create() ), 'No file records at all.' );
	}

	/**
	 * Deleting a FakerPress attachment whose records point outside uploads deletes the attachment and no file.
	 *
	 * @test
	 */
	public function it_should_not_delete_files_outside_uploads(): void {
		$id      = $this->upload();
		$outside = $this->point_outside_uploads( $id );

		$this->assertNotEmpty( wp_delete_attachment( $id, true ) );

		$this->assertNull( get_post( $id ) );
		$this->assertFileExists( $outside );
	}

	/**
	 * A folder named through a stream wrapper is not contained, and deleting the attachment deletes no file there.
	 *
	 * @test
	 */
	public function it_should_not_delete_files_named_through_a_stream_wrapper(): void {
		$id      = $this->upload();
		$outside = $this->write_file( dirname( wp_get_upload_dir()['basedir'] ) . '/' . uniqid( 'fp-outside-' ) . '.txt' );

		update_post_meta( $id, '_wp_attachment_metadata', [ 'file' => 'file://' . dirname( $outside ) . '/not-there.jpg' ] );
		update_post_meta( $id, '_wp_attachment_backup_sizes', [ 'full-orig' => [ 'file' => basename( $outside ) ] ] );

		$this->assertFalse( Attachment::has_contained_files( $id ) );
		$this->assertNotEmpty( wp_delete_attachment( $id, true ) );

		$this->assertNull( get_post( $id ) );
		$this->assertFileExists( $outside );
	}

	/**
	 * When another plugin stops the deletion, the attachment stays and keeps its file records.
	 *
	 * @test
	 */
	public function it_should_keep_the_file_records_when_the_deletion_is_stopped(): void {
		$id      = $this->upload();
		$outside = $this->point_outside_uploads( $id );

		add_filter( 'pre_delete_attachment', '__return_false' );

		$this->assertFalse( wp_delete_attachment( $id, true ) );

		$this->assertInstanceOf( \WP_Post::class, get_post( $id ) );
		$this->assertSame( '../not-there.jpg', get_post_meta( $id, '_wp_attached_file', true ) );
		$this->assertNotEmpty( get_post_meta( $id, '_wp_attachment_metadata', true ) );
		$this->assertFileExists( $outside );
	}

	/**
	 * An attachment whose file records leave the uploads folder while it is generated is removed and reported.
	 *
	 * @test
	 */
	public function it_should_remove_a_generated_attachment_whose_records_leave_uploads(): void {
		$this->mock_image_requests();

		$outside = $this->write_file( dirname( wp_get_upload_dir()['basedir'] ) . '/' . uniqid( 'fp-outside-' ) . '.txt' );

		// Something other than a meta rule moves the records, right after the attachment is flagged.
		$move = function ( $meta_id, $attachment_id, $meta_key ) use ( $outside ) {
			if ( $meta_key !== Attachment::$meta_key_original_url ) {
				return;
			}

			$this->downloaded = get_attached_file( $attachment_id );

			update_post_meta( $attachment_id, '_wp_attached_file', '../not-there.jpg' );
			update_post_meta( $attachment_id, '_wp_attachment_metadata', [ 'sizes' => [ 'any' => [ 'file' => basename( $outside ) ] ] ] );
		};
		add_action( 'added_post_meta', $move, 10, 3 );

		$module = make( Attachment::class );
		$before = Attachment::fetch();

		$this->assertSame( [], $module->parse_request( 1, [] ) );

		$this->assertSame( [ 'fakerpress_attachment_outside_uploads' ], array_map( static fn( $error ) => $error->get_error_code(), $module->get_errors() ) );
		$this->assertSame( $before, Attachment::fetch(), 'The attachment is gone.' );
		$this->assertFileExists( $outside );
		$this->assertNotSame( '', $this->downloaded );
		$this->assertFileDoesNotExist( $this->downloaded, 'The image it downloaded is not left behind.' );
	}

	/**
	 * When something stops that removal, the attachment is still left out and has its own file records back.
	 *
	 * @test
	 */
	public function it_should_restore_the_records_when_a_generated_attachment_cannot_be_removed(): void {
		$this->mock_image_requests();

		$move = function ( $meta_id, $attachment_id, $meta_key ) {
			if ( $meta_key !== Attachment::$meta_key_original_url ) {
				return;
			}

			$this->files[] = get_attached_file( $attachment_id );
			$this->kept_id = (int) $attachment_id;

			update_post_meta( $attachment_id, '_wp_attached_file', '../not-there.jpg' );
		};
		add_action( 'added_post_meta', $move, 10, 3 );
		add_filter( 'pre_delete_attachment', '__return_false' );

		$module = make( Attachment::class );

		$this->assertSame( [], $module->parse_request( 1, [] ) );
		$this->assertCount( 1, $module->get_errors() );
		$this->assertInstanceOf( \WP_Post::class, get_post( $this->kept_id ) );
		$this->assertSame( end( $this->files ), get_attached_file( $this->kept_id ) );
		$this->assertTrue( Attachment::has_contained_files( $this->kept_id ) );
	}

	/**
	 * Erasing faked data from the Settings page takes that attachment and leaves the file outside uploads.
	 *
	 * @test
	 */
	public function it_should_not_delete_files_outside_uploads_when_erasing(): void {
		$id      = $this->upload();
		$outside = $this->point_outside_uploads( $id );

		$counts = $this->erase_all();

		$this->assertSame( 1, $counts[ Attachment::get_slug() ]->deleted );
		$this->assertNull( get_post( $id ) );
		$this->assertFileExists( $outside );
	}

	/**
	 * An attachment-type post the Posts generator made never had a file: deleting it leaves the file it names.
	 *
	 * @test
	 */
	public function it_should_not_delete_the_file_an_attachment_post_from_the_posts_generator_names(): void {
		$owner = $this->upload( false );
		$file  = get_attached_file( $owner );

		$id = static::factory()->post->create( [ 'post_type' => 'attachment' ] );
		update_post_meta( $id, Post::get_flag(), 1 );
		update_post_meta( $id, Post::META_KEY_MODULE, Post::get_slug() );
		update_post_meta( $id, '_wp_attached_file', get_post_meta( $owner, '_wp_attached_file', true ) );

		$this->assertNotEmpty( wp_delete_attachment( $id, true ) );

		$this->assertNull( get_post( $id ) );
		$this->assertFileExists( $file );
	}

	/**
	 * Deleting a generated attachment still deletes its own file, and other attachments are left to WordPress.
	 *
	 * @test
	 */
	public function it_should_still_delete_an_attachments_own_file(): void {
		$generated = $this->upload();
		$file      = get_attached_file( $generated );

		$this->assertNotEmpty( Attachment::delete( $generated ) );
		$this->assertFileDoesNotExist( $file );

		$other = $this->upload( false );
		update_post_meta( $other, '_wp_attached_file', '../not-there.jpg' );

		wp_delete_attachment( $other, true );

		$this->assertNull( get_post( $other ), 'Attachments FakerPress did not make are deleted the way WordPress deletes them.' );
	}
}
