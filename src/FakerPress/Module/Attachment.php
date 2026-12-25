<?php
/**
 * Generation module for image attachments downloaded from the image providers.
 *
 * @package FakerPress
 */

namespace FakerPress\Module;

use FakerPress\Provider\Image\Placeholder;
use FakerPress\Provider\Image\LoremPicsum;
use WP_Error;
use FakerPress;
use function FakerPress\get;
use function FakerPress\get_attachment_record_file_names;

defined( 'ABSPATH' ) || exit;

/**
 * Generates attachments: builds image URLs for Placehold.co or Lorem Picsum, sideloads them into the media library,
 * fills in title, caption, alt text and meta, and flags them as FakerPress content.
 */
class Attachment extends Abstract_Module {

	/**
	 * Holds the key for the meta value of the original URL from where
	 * a given attachment was downloaded from.
	 *
	 * @since 0.5.0
	 *
	 * @var string
	 */
	public static $meta_key_original_url = '_fakerpress_original_url';

	/**
	 * Faker providers this module needs besides the WP_Attachment provider.
	 *
	 * @var string[]
	 */
	protected $dependencies = [
		FakerPress\ThirdParty\Faker\Provider\Lorem::class,
		FakerPress\ThirdParty\Faker\Provider\DateTime::class,
		FakerPress\Provider\HTML::class,
		FakerPress\Provider\Image\Placeholder::class,
		FakerPress\Provider\Image\LoremPicsum::class,
	];

	/**
	 * Faker provider that generates the attachment fields.
	 *
	 * @var string
	 */
	protected $provider_class = FakerPress\Provider\WP_Attachment::class;

	/**
	 * Gets the slug of the module.
	 *
	 * @return string
	 */
	public static function get_slug(): string {
		return 'attachments';
	}

	/**
	 * @inheritDoc
	 */
	public function get_meta_type(): string {
		return 'post';
	}

	/**
	 * Binds the check that runs before WordPress deletes an attachment and its files.
	 *
	 * @since 0.12.0 Hooks `pre_delete_attachment`, last, so it knows whether another plugin stopped the deletion.
	 *
	 * @return void
	 */
	public function hook(): void {
		add_filter( 'pre_delete_attachment', [ $this, 'filter_pre_delete_attachment' ], PHP_INT_MAX, 2 );
	}

	/**
	 * Whether the files WordPress deletes with an attachment all sit inside the uploads folder.
	 *
	 * WordPress deletes the attached file, and looks for the other sizes in that file's folder and for
	 * the backup sizes in the folder its metadata names. Both folders come from meta values.
	 *
	 * @since 0.12.0
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return bool
	 */
	public static function has_contained_files( int $attachment_id ): bool {
		$uploads = wp_get_upload_dir()['basedir'];
		$meta    = wp_get_attachment_metadata( $attachment_id, true );
		$files   = [ get_attached_file( $attachment_id, true ) ];

		// WordPress deletes through a stream wrapper path as it is written, and realpath() cannot resolve one.
		foreach ( [ get_post_meta( $attachment_id, '_wp_attached_file', true ), is_array( $meta ) ? ( $meta['file'] ?? '' ) : '' ] as $record ) {
			if ( is_string( $record ) && wp_is_stream( $record ) ) {
				return false;
			}
		}

		if ( is_array( $meta ) && ! empty( $meta['file'] ) && is_string( $meta['file'] ) ) {
			$files[] = path_join( $uploads, $meta['file'] );
		}

		$uploads = realpath( $uploads );

		foreach ( $files as $file ) {
			// No file recorded: realpath() would read an empty path as the working directory.
			if ( ! is_string( $file ) || $file === '' ) {
				continue;
			}

			$folder = realpath( dirname( $file ) );

			// A folder that does not exist holds nothing WordPress could delete.
			if ( $folder === false ) {
				continue;
			}

			if ( $uploads === false || ! str_starts_with( trailingslashit( wp_normalize_path( $folder ) ), trailingslashit( wp_normalize_path( $uploads ) ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether another attachment records the same file as this one.
	 *
	 * Each download gets a file of its own, so a file two attachments name was not made for both. The file
	 * is looked up as a path relative to the uploads folder and as a full path, the two ways WordPress records it.
	 *
	 * @since 0.12.0
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return bool
	 */
	protected static function shares_attached_file( int $attachment_id ): bool {
		global $wpdb;

		$file = get_attached_file( $attachment_id, true );

		if ( ! is_string( $file ) || $file === '' ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Looks a file up by its record, once, right before an attachment is deleted.
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta.post_id FROM {$wpdb->postmeta} meta INNER JOIN {$wpdb->posts} posts ON posts.ID = meta.post_id
				WHERE posts.post_type = 'attachment' AND meta.meta_key = '_wp_attached_file' AND meta.meta_value IN ( %s, %s ) AND meta.post_id <> %d LIMIT 1",
				$file,
				_wp_relative_upload_path( $file ),
				$attachment_id
			)
		);
	}

	/**
	 * Whether the files an attachment records are the ones its own upload made.
	 *
	 * The file records are meta, which older releases let a generator rule write. The attachment's `guid`
	 * is not: it is set once, to the address of the uploaded file. So the main file has to be that file, in
	 * that folder, and every other file has to sit next to it under a name WordPress derives from it:
	 * scaled, rotated or edited versions, sizes, previews and other formats. Any other name is some other file.
	 *
	 * An attachment whose `guid` is not the address of its file, because something rewrote one of the two,
	 * cannot be told apart from one that names someone else's file: its files stay on disk when it is deleted.
	 *
	 * @since 0.12.0
	 *
	 * @param \WP_Post $attachment Attachment.
	 *
	 * @return bool
	 */
	protected static function has_own_file_names( \WP_Post $attachment ): bool {
		// What WordPress adds to the name of the main file, and to the names of the files it makes from it.
		$replaced = '(?:-(?:scaled|rotated|e\d+))*';
		$derived  = '(?:-(?:scaled|rotated|pdf|e\d+|\d+x\d+|jpe?g|png|gif|webp|avif))*';
		$file     = _wp_relative_upload_path( (string) get_post_meta( $attachment->ID, '_wp_attached_file', true ) );
		$stem     = (string) preg_replace( "/{$replaced}$/D", '', pathinfo( $file, PATHINFO_FILENAME ) );
		$folder   = dirname( $file ) === '.' ? '' : dirname( $file ) . '/';
		$upload   = rawurldecode( (string) wp_parse_url( $attachment->guid, PHP_URL_PATH ) );
		$made_in  = trailingslashit( dirname( $upload ) );
		$uploads  = trailingslashit( rawurldecode( (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ) ) );

		if ( $stem === '' || $stem !== preg_replace( "/{$replaced}$/D", '', pathinfo( $upload, PATHINFO_FILENAME ) ) ) {
			return false;
		}

		// The upload's folder as the address has it. Only when the uploads folder has moved since, its year and month have to do.
		$moved = ! str_starts_with( $made_in, $uploads ) && preg_match( '#/(\d{4}/\d{2}/)$#D', $made_in, $dated ) && $folder === $dated[1];

		if ( $made_in !== $uploads . $folder && ! $moved ) {
			return false;
		}

		$metadata = get_post_meta( $attachment->ID, '_wp_attachment_metadata', true );
		$metadata = is_array( $metadata ) ? $metadata : [];
		$backups  = get_attachment_record_file_names( get_post_meta( $attachment->ID, '_wp_attachment_backup_sizes', true ) );
		$recorded = $metadata['file'] ?? null;

		// WordPress looks for the backups in the folder of the file the metadata names, whatever that value is.
		if ( ( $backups || array_key_exists( 'file', $metadata ) ) && ( ! is_string( $recorded ) || dirname( _wp_relative_upload_path( $recorded ) ) !== dirname( $file ) ) ) {
			return false;
		}

		$names = array_merge( get_attachment_record_file_names( array_diff_key( $metadata, [ 'file' => true ] ) ), $backups );

		foreach ( $names as $name ) {
			if ( $name !== '' && ( ! is_string( $name ) || ! preg_match( '/^' . preg_quote( $stem, '/' ) . $derived . '\.\w+$/D', $name ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Drops the file records of a FakerPress attachment that does not own them, before WordPress deletes it.
	 *
	 * That is an attachment with the FakerPress flag whose file meta points outside the uploads folder, at a
	 * file another attachment records too or at files its own upload did not make, or an attachment-type post made
	 * by the Posts generator, which never had a file. Deleting those would delete
	 * files they do not own; without the records only the attachment itself goes. When something else has
	 * already stopped the deletion the attachment stays, and so do its records.
	 *
	 * @since 0.12.0
	 *
	 * @param mixed $check Whether to short-circuit the deletion; passed through untouched.
	 * @param mixed $post  The attachment about to be deleted.
	 *
	 * @return mixed The unchanged `$check`.
	 */
	public function filter_pre_delete_attachment( mixed $check, mixed $post ): mixed {
		if ( $check !== null || ! $post instanceof \WP_Post ) {
			return $check;
		}

		$from_posts_generator = metadata_exists( 'post', $post->ID, Post::META_KEY_MODULE );
		$flagged              = metadata_exists( 'post', $post->ID, static::get_flag() );

		if ( $from_posts_generator || ( $flagged && ( ! static::has_contained_files( $post->ID ) || static::shares_attached_file( $post->ID ) || ! static::has_own_file_names( $post ) ) ) ) {
			delete_post_meta( $post->ID, '_wp_attached_file' );
			delete_post_meta( $post->ID, '_wp_attachment_metadata' );
			delete_post_meta( $post->ID, '_wp_attachment_backup_sizes' );
		}

		return $check;
	}

	/**
	 * To use the Attachment Module the current user must have at least the `upload_files` permission.
	 *
	 * @since 0.6.0
	 *
	 * @return string
	 */
	public static function get_permission_required(): string {
		return 'upload_files';
	}

	/**
	 * Fetches the IDs of every attachment flagged as created by FakerPress, trashed ones included.
	 *
	 * @since 0.11.0 Lists trashed attachments too, so erasing removes them and their files.
	 *
	 * @param array $args WP_Query arguments that override the defaults.
	 *
	 * @return int[] Attachment IDs.
	 */
	public static function fetch( array $args = [] ): array {
		$query_posts = new \WP_Query( static::fetch_args( $args ) );

		return array_map( 'absint', $query_posts->posts );
	}

	/**
	 * Builds the WP_Query arguments `fetch()` and `count()` use.
	 *
	 * @since 0.12.1
	 *
	 * @param array $args WP_Query arguments that override the defaults.
	 *
	 * @return array
	 */
	protected static function fetch_args( array $args = [] ): array {
		$defaults = [
			'post_type'      => 'attachment',
			'post_status'    => [ 'any', 'trash' ],
			'nopaging'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.nopaging_nopaging -- Callers need every generated item, not one page (bulk delete, reuse of generated images).
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Lists every item FakerPress generated, found by its flag meta (bulk delete, reuse of generated images).
				[
					'key'   => static::get_flag(),
					'value' => true,
					'type'  => 'BINARY',
				],
			],
		];

		return wp_parse_args( $args, $defaults );
	}

	/**
	 * Counts the attachments `fetch()` lists, without loading their IDs.
	 *
	 * @since 0.12.1
	 *
	 * @return int
	 */
	public static function count(): int {
		$query = new \WP_Query(
			static::fetch_args(
				[
					'nopaging'       => false,
					'posts_per_page' => 1,
					'no_found_rows'  => false,
				]
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Whether FakerPress generated an attachment, which the flag alone does not prove, see `Post::is_generated()`.
	 *
	 * Generated attachments also have the URL they were downloaded from, since 0.5.0.
	 *
	 * @since 0.11.0
	 *
	 * @param \WP_Post $attachment Attachment.
	 *
	 * @return bool
	 */
	public static function is_generated( \WP_Post $attachment ): bool {
		if ( ! get_post_meta( $attachment->ID, static::get_flag(), true ) ) {
			return false;
		}

		// Releases before 0.9.0 misspelled the key.
		return get_post_meta( $attachment->ID, static::$meta_key_original_url, true )
			|| get_post_meta( $attachment->ID, '_fakerpress_orginal_url', true );
	}

	/**
	 * Permanently deletes an attachment, or a list of attachments, created by FakerPress, files included.
	 *
	 * Attachments FakerPress did not generate are left alone, see `is_generated()`, and so are generated ones
	 * that have comments FakerPress did not create, because deleting an attachment deletes all of its comments.
	 *
	 * @since 0.11.0
	 *
	 * @param int|\WP_Post|array $item Attachment ID, attachment post, or a list of either.
	 *
	 * @return array|\WP_Post|false|null Results keyed by attachment ID for a list, otherwise the `wp_delete_attachment()` result, or false when the attachment is missing, not generated, or has comments FakerPress did not create.
	 */
	public static function delete( $item ) {
		if ( is_array( $item ) ) {
			$deleted = [];

			foreach ( $item as $id ) {
				$id = $id instanceof \WP_Post ? $id->ID : $id;

				if ( ! is_numeric( $id ) ) {
					continue;
				}

				$deleted[ $id ] = static::delete( $id );
			}

			return $deleted;
		}

		if ( is_numeric( $item ) ) {
			$item = \WP_Post::get_instance( $item );
		}

		if ( ! $item instanceof \WP_Post || $item->post_type !== 'attachment' ) {
			return false;
		}

		if ( ! static::is_generated( $item ) ) {
			return false;
		}

		if ( Comment::has_unflagged( $item->ID ) ) {
			return false;
		}

		return wp_delete_attachment( $item->ID, true );
	}

	/**
	 * Loads the WordPress admin includes required to sideload attachments.
	 *
	 * Each include is guarded by a function it actually provides. WordPress 7.0 loads
	 * `wp-admin/includes/file.php` (which defines `download_url()`) earlier during bootstrap,
	 * so a single `download_url()` guard would skip `media.php` and `image.php` and fatal on
	 * `media_handle_sideload()`. See https://github.com/bordoni/fakerpress/issues/221.
	 *
	 * @since 0.9.2
	 *
	 * @return void
	 */
	protected function load_media_dependencies() {
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'wp_read_image_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
	}

	/**
	 * Runs a callback with the PHP 8.1+ `E_DEPRECATED` level temporarily disabled.
	 *
	 * Works around a WordPress core bug in `Requests/src/Iri.php::scheme_normalization()`, which
	 * uses a null scheme as an array offset ("Using null as an array offset is deprecated") while
	 * parsing the URLs FakerPress fetches from external image services. See
	 * https://github.com/bordoni/fakerpress/issues/188.
	 *
	 * @since 0.9.2
	 *
	 * @param callable $callback The work to run with deprecation notices suppressed.
	 *
	 * @return mixed The callback's return value.
	 */
	protected function without_iri_deprecations( callable $callback ) {
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- Deliberate, bounded suppression of the WP core IRI E_DEPRECATED notice, always restored in finally. See #188.
		$level = error_reporting();
		error_reporting( $level & ~E_DEPRECATED );

		try {
			return $callback();
		} finally {
			error_reporting( $level );
		}
		// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
	}

	/**
	 * Performs an HTTP GET request without leaking the PHP 8.1+ core IRI deprecation.
	 *
	 * @since 0.9.2
	 * @since 0.12.0 Uses `wp_safe_remote_get()`, which refuses URLs and redirects that point at private addresses.
	 *
	 * @param string $url  The URL to request.
	 * @param array  $args Optional. Request arguments passed to `wp_safe_remote_get()`. Default empty array.
	 *
	 * @return array|WP_Error The response array, or a WP_Error on failure.
	 */
	protected function safe_remote_get( $url, $args = [] ) {
		$url = esc_url_raw( $url );

		return $this->without_iri_deprecations(
			static function () use ( $url, $args ) {
				return wp_safe_remote_get( $url, $args );
			}
		);
	}

	/**
	 * Handle the downloads of Attachments given a URL and Post Parent ID, which will default to 0.
	 * Currently only support images.
	 *
	 * @since 0.5.0
	 * @since 0.12.0 Respects the multisite upload space, accepts JPEG, PNG, GIF, WebP and AVIF images only, and always
	 *               deletes the temporary file.
	 * @since 0.12.2 Refuses a URL without an http(s) scheme and a host before any request is made. The request checks the host.
	 *
	 * @param string  $url            Which URL we are using to download.
	 * @param integer $post_parent_id Which post this will be attached to.
	 *
	 * @return int|WP_Error            Attachment ID or WP_Error.
	 */
	protected function handle_download( $url, $post_parent_id = 0 ) {
		$url_parts = wp_parse_url( (string) $url );

		if ( empty( $url_parts['host'] ) || ! in_array( strtolower( $url_parts['scheme'] ?? '' ), [ 'http', 'https' ], true ) ) {
			return new WP_Error( 'fakerpress_invalid_url', __( 'The image URL is not valid.', 'fakerpress' ) );
		}

		if ( is_multisite() && ! is_upload_space_available() ) {
			return new WP_Error( 'fakerpress_upload_space', __( 'This site has used all of its upload space.', 'fakerpress' ) );
		}

		// Include WordPress core functions, these are not present on the REST API context.
		$this->load_media_dependencies();

		/**
		 * Allows filtering of the attachment download_url timeout, which is here just to
		 * prevent fakerpress timing out.
		 *
		 * @since 0.5.0
		 *
		 * @param int    $timeout         Download timeout.
		 * @param string $url             Which url we are downloading it for.
		 * @param int    $post_parent_id  Which post this will be attached to.
		 */
		$timeout = apply_filters( 'fakerpress.module.attachment.download_url_timeout', 10, $url, $post_parent_id );

		// Download temp file (suppressing the PHP 8.1+ core IRI deprecation while the URL is parsed).
		$temporary_file = $this->without_iri_deprecations(
			static function () use ( $url, $timeout ) {
				return download_url( $url, $timeout );
			}
		);

		// A failed download leaves no file behind.
		if ( is_wp_error( $temporary_file ) ) {
			return $temporary_file;
		}

		try {
			return $this->sideload( $temporary_file, (int) $post_parent_id );
		} finally {
			// download_url() leaves the file for its caller to delete; a sideload that worked has already moved it.
			if ( file_exists( $temporary_file ) ) {
				wp_delete_file( $temporary_file );
			}
		}
	}

	/**
	 * Turns a downloaded file into an attachment, when it is an image WordPress accepts and the site has room for it.
	 *
	 * @since 0.12.0
	 *
	 * @param string $temporary_file Path of the downloaded file.
	 * @param int    $post_parent_id Which post this will be attached to.
	 *
	 * @return int|WP_Error Attachment ID or WP_Error.
	 */
	protected function sideload( string $temporary_file, int $post_parent_id ): int|WP_Error {
		// WordPress applies the network's upload limits to uploads from the admin screens only.
		if ( is_multisite() && ! get_site_option( 'upload_space_check_disabled' ) ) {
			$size = (int) filesize( $temporary_file );

			if ( $size > get_upload_space_available() || $size > KB_IN_BYTES * (int) get_site_option( 'fileupload_maxk', 1500 ) ) {
				return new WP_Error( 'fakerpress_upload_space', __( 'The image is larger than the upload space this site has left, or than the largest file it accepts.', 'fakerpress' ) );
			}
		}

		// First try to get mime type for standard images.
		$mime_type = wp_get_image_mime( $temporary_file );

		// If that fails, check if it's an SVG or other file type.
		if ( ! $mime_type ) {
			$finfo     = finfo_open( FILEINFO_MIME_TYPE );
			$mime_type = finfo_file( $finfo, $temporary_file );
			finfo_close( $finfo );
		}

		// Checked for either answer: from PHP 8.5 on the image functions name an SVG themselves.
		if ( $mime_type === 'image/svg+xml' || $mime_type === 'text/xml' ) {
			return new WP_Error( 'svg-not-supported', __( 'SVG images are not supported. Please use a different image provider or format.', 'fakerpress' ) );
		}

		if ( ! $mime_type ) {
			return new WP_Error( 'empty-mimetype', __( 'Empty MimeType', 'fakerpress' ) );
		}

		// The image formats the providers serve, each with the extension its file gets.
		$extensions = [
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
		];

		// A format this site does not accept as an upload is refused too.
		if ( ! isset( $extensions[ $mime_type ] ) || ! in_array( $mime_type, get_allowed_mime_types(), true ) ) {
			return new WP_Error(
				'invalid-image-mimetype',
				sprintf(
					/* translators: %s: MIME type of the downloaded file. */
					__( 'Invalid image MimeType (%s)', 'fakerpress' ),
					$mime_type
				)
			);
		}

		$file = [
			'name'     => $this->get_faker()->uuid() . '.' . $extensions[ $mime_type ],
			'tmp_name' => $temporary_file,
		];

		// Uploads as an attachment to WP.
		return media_handle_sideload( $file, $post_parent_id );
	}

	/**
	 * Downloads the generated image URL into the media library and flags the attachment as created by FakerPress.
	 *
	 * Also stores the original URL in the `_fakerpress_original_url` meta.
	 *
	 * @param mixed           $response Response so far, ignored.
	 * @param array           $data     Generated attachment data, `attachment_url` is required.
	 * @param Abstract_Module $module   Module being saved.
	 *
	 * @return int|WP_Error|false The attachment ID, the download error, or false when there is no URL.
	 */
	public function filter_save_response( $response, array $data, Abstract_Module $module ) {
		if ( empty( $data['attachment_url'] ) ) {
			return false;
		}

		// A random Picsum URL is resolved to a fixed photo ID first, so the download and its credit match.
		$download_url  = $this->resolve_picsum_image_url( (string) $data['attachment_url'] );
		$attachment_id = $this->handle_download( $download_url );

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		// Flag the Object as FakerPress.
		update_post_meta( $attachment_id, static::get_flag(), 1 );

		// Add the Original URL to the meta of the attachment.
		update_post_meta( $attachment_id, static::$meta_key_original_url, $download_url );

		$this->add_picsum_credit_to_description( $attachment_id, $download_url );

		return $attachment_id;
	}

	/**
	 * Resolves a random Picsum URL to the specific image it selected.
	 *
	 * The ranged request returns the image ID. The ID-specific URL is then used for the actual download,
	 * so the stored image and the later credit lookup refer to the same photograph.
	 *
	 * @since 0.11.0
	 *
	 * @param string $url Generated image URL.
	 *
	 * @return string ID-specific Picsum URL, or the original URL when no ID can be resolved.
	 */
	protected function resolve_picsum_image_url( string $url ): string {
		$url  = esc_url_raw( $url );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( 'picsum.photos' !== $host || str_starts_with( $path, '/id/' ) ) {
			return $url;
		}

		if ( ! preg_match( '#^/(\d+)(?:/(\d+))?#', $path, $matches ) ) {
			return $url;
		}

		$width  = absint( $matches[1] );
		$height = absint( $matches[2] ?? $matches[1] );

		if ( ! $width || ! $height ) {
			return $url;
		}

		$response = $this->safe_remote_get(
			$url,
			[
				'timeout' => 5, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- Bounded lookup for generated image credit.
				'headers' => [ 'Range' => 'bytes=0-1' ],
			]
		);

		if ( is_wp_error( $response ) || ! in_array( wp_remote_retrieve_response_code( $response ), [ 200, 206 ], true ) ) {
			return $url;
		}

		$image_id = wp_remote_retrieve_header( $response, 'picsum-id' );

		if ( '' === $image_id ) {
			return $url;
		}

		return sprintf( 'https://picsum.photos/id/%d/%d/%d', absint( $image_id ), $width, $height );
	}

	/**
	 * Adds a linked Lorem Picsum credit to an attachment description.
	 *
	 * @since 0.11.0
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $url           Downloaded image URL.
	 *
	 * @return void
	 */
	protected function add_picsum_credit_to_description( int $attachment_id, string $url ): void {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( 'picsum.photos' !== $host || ! str_starts_with( $path, '/id/' ) ) {
			return;
		}

		$picsum = $this->get_picsum_image_data( $url );
		$credit = $this->get_attachment_credit_link( LoremPicsum::ID, $picsum['author'], $picsum['source_url'] );

		if ( '' === $credit ) {
			return;
		}

		$description = (string) get_post_field( 'post_content', $attachment_id, 'raw' );
		$updated     = $this->append_credit_to_description( $description, $credit );

		if ( $updated === $description ) {
			return;
		}

		wp_update_post(
			wp_slash(
				[
					'ID'           => $attachment_id,
					'post_content' => $updated,
				]
			),
			true
		);
	}

	/**
	 * Gets the author and original photo URL for a Lorem Picsum image.
	 *
	 * Random Picsum URLs have no ID, so the image ID is read from a small ranged request.
	 *
	 * @since 0.11.0
	 *
	 * @param string $url Image URL.
	 *
	 * @return array{author: string, source_url: string}
	 */
	protected function get_picsum_image_data( string $url ): array {
		$data = [
			'author'     => '',
			'source_url' => '',
		];

		$url  = esc_url_raw( $url );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		if ( 'picsum.photos' !== $host ) {
			return $data;
		}

		$image_id = null;

		if ( preg_match( '#/id/(\d+)/#', (string) wp_parse_url( $url, PHP_URL_PATH ), $matches ) ) {
			$image_id = absint( $matches[1] );
		}

		if ( null === $image_id ) {
			$response = $this->safe_remote_get(
				$url,
				[
					'timeout' => 5, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- Bounded lookup for generated image credit.
					'headers' => [ 'Range' => 'bytes=0-1' ],
				]
			);

			if ( ! is_wp_error( $response ) && in_array( wp_remote_retrieve_response_code( $response ), [ 200, 206 ], true ) ) {
				$header = wp_remote_retrieve_header( $response, 'picsum-id' );

				if ( '' !== $header ) {
					$image_id = absint( $header );
				}
			}
		}

		if ( null === $image_id ) {
			return $data;
		}

		$response = $this->safe_remote_get(
			sprintf( 'https://picsum.photos/id/%d/info', $image_id ),
			[ 'timeout' => 5 ] // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- Bounded lookup for generated image credit.
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $data;
		}

		$metadata = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $metadata ) ) {
			return $data;
		}

		if ( isset( $metadata['author'] ) && is_string( $metadata['author'] ) ) {
			$data['author'] = sanitize_text_field( $metadata['author'] );
		}

		if ( isset( $metadata['url'] ) && is_string( $metadata['url'] ) ) {
			$data['source_url'] = $this->validate_unsplash_url( $metadata['url'] );
		}

		return $data;
	}

	/**
	 * Validates an Unsplash photo URL before it is added to generated content.
	 *
	 * @since 0.11.0
	 *
	 * @param string $url URL from the Lorem Picsum API.
	 *
	 * @return string The valid HTTPS URL, or an empty string.
	 */
	protected function validate_unsplash_url( string $url ): string {
		$url    = esc_url_raw( $url );
		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );

		if ( 'https' !== $scheme || ! in_array( $host, [ 'unsplash.com', 'www.unsplash.com' ], true ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Builds the photographer credit for an attachment description.
	 *
	 * @since 0.11.0
	 *
	 * @param string $provider   Image provider ID.
	 * @param string $author     Photographer name.
	 * @param string $source_url Original photo URL.
	 *
	 * @return string Credit HTML, or an empty string when the image has no photographer.
	 */
	protected function get_attachment_credit_link( string $provider, string $author, string $source_url ): string {
		$author     = esc_html( $author );
		$source_url = esc_url( $source_url );

		if ( LoremPicsum::ID !== $provider ) {
			return '';
		}

		if ( '' !== $author && '' !== $source_url ) {
			/* translators: 1: Photographer name, 2: Original photo URL. */
			$credit = sprintf( __( 'Photo by <a href="%2$s">%1$s</a> on Unsplash', 'fakerpress' ), $author, $source_url );
		} elseif ( '' !== $author ) {
			/* translators: %s: Photographer name. */
			$credit = sprintf( __( 'Photo by %s on Unsplash', 'fakerpress' ), $author );
		} elseif ( '' !== $source_url ) {
			/* translators: %s: Original photo URL. */
			$credit = sprintf( __( 'Photo from <a href="%s">Unsplash</a>', 'fakerpress' ), $source_url );
		} else {
			$credit = __( 'Photo from Unsplash via Lorem Picsum', 'fakerpress' );
		}

		return wp_kses_post( $credit );
	}

	/**
	 * Appends a credit to an existing description.
	 *
	 * @since 0.11.0
	 *
	 * @param string $description Existing description.
	 * @param string $credit      Credit HTML.
	 *
	 * @return string Description with the credit.
	 */
	protected function append_credit_to_description( string $description, string $credit ): string {
		$description = trim( $description );

		if ( '' === $description ) {
			return $credit;
		}

		if ( false !== strpos( $description, $credit ) ) {
			return $description;
		}

		return $description . "\n\n" . $credit;
	}

	/**
	 * Gets the image providers the attachment module can use.
	 *
	 * @return array List of providers, each with `id`, `text` (label) and `type`.
	 */
	public static function get_providers(): array {
		return [
			[
				'id'   => Placeholder::ID,
				'text' => esc_attr__( 'Placehold.co', 'fakerpress' ),
				'type' => 'image',
			],
			[
				'id'   => LoremPicsum::ID,
				'text' => esc_attr__( 'Lorem Picsum', 'fakerpress' ),
				'type' => 'image',
			],
		];
	}

	/**
	 * Parses the request data and generates the attachments.
	 *
	 * Each attachment gets an image URL from the chosen provider, is sideloaded, flagged as FakerPress content and
	 * then gets its title, author, date, caption, alt text and meta. Failed downloads are skipped.
	 *
	 * @since 0.6.4
	 *
	 * @throws \Exception Exceptions from the Faker generators are not caught.
	 *
	 * @param int   $qty     Number of attachments to generate, at least one is always generated.
	 * @param array $request The request data: provider, width, height, aspect_ratio, author, post_parent, interval_date, generate_* flags and meta.
	 *
	 * @since 0.11.0 Attachments that fail to download or save are left out and their errors kept, see `get_errors()`.
	 * @since 0.12.0 Without an author the attachments belong to the current user, no longer to user 1.
	 *
	 * @return int[] IDs of the created attachments.
	 */
	public function parse_request( $qty, $request = [] ) {
		$this->errors = [];

		// The quantity is already calculated by the REST endpoint or passed directly
		// We should use the $qty parameter, not recalculate from request.

		$this->set_locale( get( $request, 'locale', null ) );

		// Process date range.
		if ( isset( $request['interval_date'] ) ) {
			$date_range = [
				'min' => $request['interval_date']['min'] ?? '-30 days',
				'max' => $request['interval_date']['max'] ?? 'now',
			];
		} else {
			$date_range = [
				'min' => '-30 days',
				'max' => 'now',
			];
		}

		// Process author - it comes as a comma-separated string.
		$author_ids = array_values( array_filter( wp_parse_id_list( $request['author'] ?? [] ) ) );
		if ( ! $author_ids ) {
			$current_user = get_current_user_id();
			$author_ids   = [ $current_user > 0 ? $current_user : 1 ];
		}

		// Process width range.
		$width = [
			'min' => 200,
			'max' => 1200,
		];
		if ( isset( $request['width'] ) && is_array( $request['width'] ) ) {
			// A range with one bound is that exact size.
			$width = [
				'min' => absint( $request['width']['min'] ?? $request['width']['max'] ?? 200 ),
				'max' => absint( $request['width']['max'] ?? $request['width']['min'] ?? 1200 ),
			];
		}

		// Process height range.
		$height = null;
		if ( isset( $request['height'] ) && is_array( $request['height'] ) ) {
			$min_height = absint( $request['height']['min'] ?? $request['height']['max'] ?? 0 );
			$max_height = absint( $request['height']['max'] ?? $request['height']['min'] ?? 0 );
			
			// Only set height if at least one value is non-zero.
			if ( $min_height > 0 || $max_height > 0 ) {
				$height = [
					'min' => $min_height,
					'max' => $max_height,
				];
			}
		}

		$defaults = [
			'provider'             => $request['provider'] ?? 'placeholder',
			'width'                => $width,
			'height'               => $height,
			'aspect_ratio'         => floatval( $request['aspect_ratio'] ?? 1.5 ),
			'file_types'           => [ 'jpg' ],
			'post_parent'          => $request['post_parent'] ?? 0,
			'author_ids'           => $author_ids,
			'generate_alt_text'    => ! empty( $request['generate_alt_text'] ),
			'generate_caption'     => ! empty( $request['generate_caption'] ),
			'generate_description' => ! empty( $request['generate_description'] ),
			'date_range'           => $date_range,
			'meta'                 => $request['meta'] ?? [],
		];

		// Merge with defaults.
		$request = wp_parse_args( $request, $defaults );

		// Initialize results array.
		$results = [];

		// Use the quantity passed in - it's already calculated by the REST endpoint.
		$quantity = absint( $qty );
		
		// Ensure we have at least 1.
		if ( $quantity < 1 ) {
			$quantity = 1;
		}
		
		// Debug logging.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'FakerPress Attachment: Generating ' . $quantity . ' attachments' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug trace, only runs when WP_DEBUG is on.
		}

		// Generate attachments.
		for ( $i = 0; $i < $quantity; $i++ ) {
			$attachment_data = $this->generate_attachment_data( $request );

			if ( empty( $attachment_data['attachment_url'] ) ) {
				$this->errors[] = new WP_Error( 'fakerpress_attachment_no_url', __( 'The image provider did not return an image URL.', 'fakerpress' ) );
				continue;
			}

			// Handle the download and creation of the attachment.
			$attachment_id = $this->handle_download( $attachment_data['attachment_url'], $attachment_data['post_parent'] ?? 0 );

			if ( is_wp_error( $attachment_id ) ) {
				// Log the error for debugging.
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'FakerPress Attachment Error: ' . $attachment_id->get_error_message() . ' for URL: ' . $attachment_data['attachment_url'] ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logs skipped downloads, only when WP_DEBUG is on.
				}
				$this->errors[] = $attachment_id;
				continue;
			}

			if ( $attachment_id ) {
				// The file records as the download made them.
				$attached_file = get_post_meta( $attachment_id, '_wp_attached_file', true );
				$metadata      = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
				$was_contained = static::has_contained_files( $attachment_id );

				// Flag the Object as FakerPress.
				update_post_meta( $attachment_id, static::get_flag(), 1 );

				// Add the Original URL to the meta of the attachment.
				update_post_meta( $attachment_id, static::$meta_key_original_url, $attachment_data['attachment_url'] );

				// parse_request() sideloads directly, so it never reaches save() and has to store the run ID here.
				$this->store_run_id( $attachment_id );

				// Update additional fields.
				$this->update_attachment_fields( $attachment_id, $attachment_data, $request );

				// Nothing above may move the file records out of the uploads folder; if something did, the attachment is left out.
				if ( $was_contained && ! static::has_contained_files( $attachment_id ) ) {
					// With its own records back, WordPress deletes the files the download made and no other, and the attachment is harmless if something stops the deletion.
					update_post_meta( $attachment_id, '_wp_attached_file', wp_slash( $attached_file ) );
					update_post_meta( $attachment_id, '_wp_attachment_metadata', wp_slash( $metadata ) );
					delete_post_meta( $attachment_id, '_wp_attachment_backup_sizes' );
					wp_delete_attachment( $attachment_id, true );
					$this->errors[] = new WP_Error( 'fakerpress_attachment_outside_uploads', __( 'An attachment was left out because its file records pointed outside the uploads folder.', 'fakerpress' ) );
					continue;
				}

				$results[] = $attachment_id;
			}
		}

		return $results;
	}

	/**
	 * Generate attachment data based on request parameters.
	 *
	 * @since TBD
	 *
	 * @param array $request Request parameters.
	 *
	 * @return array
	 */
	protected function generate_attachment_data( $request ) {
		$faker = $this->get_faker();
		
		// Determine dimensions.
		$width = $this->get_random_dimension( $request['width'], 800 );
		
		if ( $request['height'] !== null ) {
			$height = $this->get_random_dimension( $request['height'], 600 );
		} else {
			// Use aspect ratio.
			$height = round( $width / $request['aspect_ratio'] );
		}

		// Select provider.
		$provider         = $request['provider'];
		$attachment_url   = '';
		$image_author     = '';
		$image_source_url = '';

		switch ( $provider ) {
			case 'lorempicsum':
				// Use a specific image ID so we can fetch metadata.
				$image_id       = $faker->numberBetween( 0, 1084 ); // Lorem Picsum has ~1084 images.
				$attachment_url = sprintf( 'https://picsum.photos/id/%d/%d/%d', $image_id, $width, $height );
				$picsum         = $this->get_picsum_image_data( $attachment_url );

				$image_author     = $picsum['author'];
				$image_source_url = $picsum['source_url'];
				break;
			case 'placeholder':
			default:
				// Add .png to get PNG format instead of SVG.
				$attachment_url = sprintf( 'https://placehold.co/%dx%d.png', $width, $height );
				break;
		}

		// Generate text content.
		$data = [
			'attachment_url'   => $attachment_url,
			'post_title'       => $faker->sentence( $faker->numberBetween( 3, 8 ) ),
			'post_author'      => $faker->randomElement( (array) $request['author_ids'] ),
			'post_date'        => $faker->dateTimeBetween( $request['date_range']['min'], $request['date_range']['max'] )->format( 'Y-m-d H:i:s' ),
			'image_author'     => $image_author, // Store author for later use.
			'image_source_url' => $image_source_url,
		];

		// Add description if requested.
		if ( $request['generate_description'] ) {
			$data['post_content'] = $faker->paragraph( $faker->numberBetween( 3, 5 ) );
		}

		// Always add caption with attribution.
		$caption = '';
		if ( $request['generate_caption'] ) {
			$caption = $faker->sentence( $faker->numberBetween( 10, 20 ) );
		}
		
		// Always add attribution based on provider.
		if ( ! empty( $image_author ) ) {
			// Lorem Picsum with known author.
			/* translators: %s: Name of the photographer. */
			$attribution = sprintf( __( 'Photo by %s on Unsplash', 'fakerpress' ), $image_author );
		} elseif ( $provider === 'lorempicsum' ) {
			// Lorem Picsum without author info (fallback).
			$attribution = __( 'Photo from Unsplash via Lorem Picsum', 'fakerpress' );
		} else {
			// Placehold.co images have no photographer to credit.
			$attribution = __( 'Image from Placehold.co', 'fakerpress' );
		}
		
		// Combine caption with attribution.
		$data['post_excerpt'] = $caption ? $caption . ' ' . $attribution : $attribution;

		// Add the linked credit to the description.
		$credit = $this->get_attachment_credit_link( $provider, $image_author, $image_source_url );

		if ( '' !== $credit ) {
			$data['post_content'] = $this->append_credit_to_description( $data['post_content'] ?? '', $credit );
		}

		// Add parent post if specified.
		if ( ! empty( $request['post_parent'] ) ) {
			if ( is_array( $request['post_parent'] ) ) {
				$data['post_parent'] = $faker->randomElement( $request['post_parent'] );
			} else {
				$data['post_parent'] = absint( $request['post_parent'] );
			}
		} else {
			$data['post_parent'] = 0;
		}

		return $data;
	}

	/**
	 * Update attachment fields after creation.
	 *
	 * @since TBD
	 *
	 * @param int   $attachment_id The attachment ID.
	 * @param array $attachment_data The attachment data.
	 * @param array $request The request parameters.
	 *
	 * @return void
	 */
	protected function update_attachment_fields( $attachment_id, $attachment_data, $request ) {
		$faker = $this->get_faker();

		// Update post fields if needed.
		$update_data = [
			'ID'            => $attachment_id,
			'post_title'    => $attachment_data['post_title'],
			'post_content'  => $attachment_data['post_content'] ?? '',
			'post_excerpt'  => $attachment_data['post_excerpt'] ?? '',
			'post_author'   => $attachment_data['post_author'],
			'post_date'     => $attachment_data['post_date'],
			'post_date_gmt' => get_gmt_from_date( $attachment_data['post_date'] ),
		];

		if ( ! empty( $attachment_data['post_parent'] ) ) {
			$update_data['post_parent'] = $attachment_data['post_parent'];
		}

		wp_update_post( $update_data );

		// Add alt text if requested.
		if ( $request['generate_alt_text'] ) {
			// If we have an image author from Lorem Picsum, include attribution.
			if ( ! empty( $attachment_data['image_author'] ) ) {
				$alt_text = sprintf( 
					/* translators: 1: Generated alt text sentence, 2: Name of the photographer. */
					__( '%1$s - Photo by %2$s on Unsplash', 'fakerpress' ),
					$faker->sentence( $faker->numberBetween( 3, 8 ) ),
					$attachment_data['image_author']
				);
			} else {
				$alt_text = $faker->sentence( $faker->numberBetween( 3, 8 ) );
			}
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt_text );
		}

		// Generate the meta field rules ( type, name, config, weight ), like the other modules do.
		if ( ! empty( $request['meta'] ) && is_array( $request['meta'] ) ) {
			foreach ( $request['meta'] as $meta ) {
				if ( ! is_array( $meta ) || ! isset( $meta['type'], $meta['name'] ) ) {
					continue;
				}

				$type = $meta['type'];
				$name = $meta['name'];
				unset( $meta['type'], $meta['name'] );

				$weight         = absint( $meta['weight'] ?? 100 );
				$meta['weight'] = $weight > 0 ? $weight : 100;

				FakerPress\make( Meta::class )->set_locale( $this->get_locale() )->object( $attachment_id )->with( $type, $name, $meta )->generate()->save();
			}
		}
	}

	/**
	 * Get random dimension value from input.
	 *
	 * @since TBD
	 *
	 * @param mixed $dimension Dimension value or range.
	 * @param int   $fallback Value used when no dimension was given.
	 *
	 * @return int
	 */
	protected function get_random_dimension( $dimension, $fallback = 800 ) {
		if ( is_numeric( $dimension ) ) {
			return absint( $dimension );
		}

		if ( is_array( $dimension ) || is_object( $dimension ) ) {
			$dimension = (array) $dimension;
			// A range with one bound is that exact size.
			$min = absint( $dimension['min'] ?? $dimension['max'] ?? $fallback );
			$max = absint( $dimension['max'] ?? $min );

			return $this->get_faker()->numberBetween( $min, $max );
		}

		return $fallback;
	}
}
