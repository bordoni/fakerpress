<?php
/**
 * Meta helpers for FakerPress.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Exceptions\Meta_Value_Refused;

defined( 'ABSPATH' ) || exit;

/**
 * Reduces a meta key to the plain form database collations compare it by.
 *
 * Collations treat letter case, accents, full-width characters and trailing spaces as equal, so
 * `_WP_ATTACHED_FILE` or a full-width spelling can land on the `_wp_attached_file` row. The result is only
 * used to decide whether a value check in guard_meta_value() applies; the key itself is saved as written.
 *
 * @since 0.11.1
 *
 * @param string $key Meta key.
 *
 * @return string Lowercase printable ASCII.
 */
function normalize_meta_key( string $key ): string {
	$full_width = [ "\xE3\x80\x80" => ' ' ];

	// U+FF01 to U+FF5E are the full-width forms of the printable ASCII characters, in the same order.
	for ( $i = 1; $i <= 94; $i++ ) {
		$full_width[ "\xEF" . chr( 0xBC + ( $i >> 6 ) ) . chr( 0x80 + ( $i & 0x3F ) ) ] = chr( 0x20 + $i );
	}

	$key = remove_accents( strtr( $key, $full_width ) );

	// What is left outside printable ASCII (control and zero-width characters, combining marks) weighs nothing in most collations.
	return strtolower( trim( (string) preg_replace( '/[^\x20-\x7E]/', '', $key ) ) );
}

/**
 * Lists the plain forms of every key a meta write would land on.
 *
 * That is the key itself and, for a key with characters normalize_meta_key() may not know, the keys the
 * object already has that the database compares as equal: `update_metadata()` updates those rows.
 *
 * @since 0.11.1
 *
 * @param string $key         Meta key.
 * @param string $object_type Meta object type: post, user, term or comment.
 * @param int    $object_id   ID of the object the meta is for, 0 when it does not exist yet.
 *
 * @return string[] Normalized keys.
 */
function get_meta_key_targets( string $key, string $object_type, int $object_id ): array {
	global $wpdb;

	$stored = [];
	$table  = _get_meta_table( $object_type );

	if ( $table && $object_id > 0 && preg_match( '/[^\x20-\x7E]/', $key ) ) {
		$column = sanitize_key( $object_type . '_id' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Asks the database which stored keys it treats as this key; table and column names come from WordPress.
		$stored = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$table} WHERE {$column} = %d AND meta_key = %s", $object_id, $key ) );
	}

	return array_unique( array_map( __NAMESPACE__ . '\normalize_meta_key', array_merge( [ $key ], $stored ) ) );
}

/**
 * Whether a file path recorded on an attachment stays inside the uploads folder.
 *
 * WordPress reads these paths as relative to the uploads folder and deletes the files they name with the
 * attachment. Absolute paths, `..`, stream wrappers and folders that are links to somewhere else are out.
 *
 * @since 0.11.1
 *
 * @param mixed $path Path relative to the uploads folder.
 *
 * @return bool
 */
function is_path_inside_uploads( mixed $path ): bool {
	if ( ! is_string( $path ) ) {
		return false;
	}

	// No file recorded.
	if ( $path === '' ) {
		return true;
	}

	$path = wp_normalize_path( $path );

	if ( preg_match( '#[\x00-\x1F:]|^/|(^|/)\.\.(/|$)#', $path ) ) {
		return false;
	}

	$uploads = realpath( wp_get_upload_dir()['basedir'] );

	// No uploads folder yet, so no folder inside it can be a link.
	if ( $uploads === false ) {
		return true;
	}

	$folder = dirname( path_join( $uploads, $path ) );

	// The deepest folder that exists decides where the path really leads.
	while ( ! file_exists( $folder ) && dirname( $folder ) !== $folder ) {
		$folder = dirname( $folder );
	}

	return str_starts_with( trailingslashit( wp_normalize_path( (string) realpath( $folder ) ) ), trailingslashit( wp_normalize_path( $uploads ) ) );
}

/**
 * Lists the values an attachment record holds where WordPress reads a file name, at any depth.
 *
 * Those are the `file` of each size, of each backup size and of anything a plugin nests the same way,
 * plus the keys WordPress keeps companion files under.
 *
 * @since 0.11.1
 *
 * @param mixed $record Attachment metadata or backup sizes.
 *
 * @return array The values, of any type.
 */
function get_attachment_record_file_names( mixed $record ): array {
	$names = [];

	foreach ( is_array( $record ) ? $record : [] as $key => $value ) {
		if ( in_array( $key, [ 'file', 'thumb', 'original_image', 'source_image', 'animated_video', 'animated_video_poster' ], true ) ) {
			$names[] = $value;
			continue;
		}

		$names = array_merge( $names, get_attachment_record_file_names( $value ) );
	}

	return $names;
}

/**
 * Explains why a value may not be saved under one of the keys that name an attachment's files.
 *
 * WordPress deletes every file an attachment names, and a file inside the uploads folder can be someone
 * else's upload. So on an attachment these records stay as its own upload made them, except for the
 * details that name no file. On any other post, where they delete nothing, the paths only have to stay
 * inside the uploads folder.
 *
 * @since 0.11.1
 *
 * @param string $key     Normalized meta key.
 * @param mixed  $value   Value about to be saved.
 * @param int    $post_id ID of the post the meta is for.
 *
 * @return string The reason, empty when the value is fine or the key is not one of them.
 */
function get_attachment_file_meta_refusal( string $key, mixed $value, int $post_id = 0 ): string {
	if ( ! in_array( $key, [ '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ], true ) ) {
		return '';
	}

	if ( get_post_type( $post_id ) === 'attachment' ) {
		// The details that name no file. Anything else has to stay as it is: WordPress reads file names from more keys with each release.
		$details = array_flip( [ 'width', 'height', 'filesize', 'image_meta' ] );
		$stored  = get_post_meta( $post_id, $key, true );

		if ( $key === '_wp_attachment_metadata' && is_array( $value ) && is_array( $stored ) ) {
			$value  = array_diff_key( $value, $details );
			$stored = array_diff_key( $stored, $details );
		}

		return $value === $stored ? '' : __( 'an attachment only keeps the records of its own files', 'fakerpress' );
	}

	$paths = [];
	$names = [];

	if ( $key === '_wp_attached_file' ) {
		$paths[] = $value;
	}

	if ( $key === '_wp_attachment_metadata' && is_array( $value ) ) {
		// The main file is a path; every other file is a name next to it.
		$paths = array_key_exists( 'file', $value ) ? [ $value['file'] ] : [];
		$names = get_attachment_record_file_names( array_diff_key( $value, [ 'file' => true ] ) );
	}

	if ( $key === '_wp_attachment_backup_sizes' ) {
		$names = get_attachment_record_file_names( $value );
	}

	foreach ( $paths as $path ) {
		if ( ! is_path_inside_uploads( $path ) ) {
			return __( 'its file path leaves the uploads folder', 'fakerpress' );
		}
	}

	foreach ( $names as $name ) {
		if ( ! is_string( $name ) || $name !== wp_basename( wp_normalize_path( $name ) ) || ! is_path_inside_uploads( $name ) ) {
			return __( 'one of its file names is a path', 'fakerpress' );
		}
	}

	return '';
}

/**
 * Explains why a value may not be saved under one of the user meta keys that grant access.
 *
 * Roles follow the rule of the generator's own `roles` field, only roles the current user may give, for
 * users whose role the current user may change.
 * Sessions and application passwords need the capability WordPress asks for to manage them for that user.
 *
 * @since 0.11.1
 *
 * @param string $key     Normalized meta key.
 * @param mixed  $value   Value about to be saved.
 * @param int    $user_id ID of the user the meta is for.
 *
 * @return string The reason, empty when the value is fine or the key is not one of them.
 */
function get_user_access_meta_refusal( string $key, mixed $value, int $user_id ): string {
	global $wpdb;

	// The capabilities WordPress asks for to end a user's sessions and to give them an application password.
	$manages = [
		'session_tokens'         => 'edit_user',
		'_application_passwords' => 'create_app_password',
	];

	if ( isset( $manages[ $key ] ) ) {
		return current_user_can( $manages[ $key ], $user_id ) ? '' : __( 'you cannot manage the sessions and application passwords of this user', 'fakerpress' );
	}

	// The keys of this site and, on a network, of its other sites. A plugin's own key that ends the same way is plain meta.
	$prefix = preg_quote( strtolower( $wpdb->base_prefix ), '/' ) . ( is_multisite() ? '(?:\d+_)?' : '' );

	if ( ! preg_match( '/^(' . $prefix . ')(capabilities|user_level)$/D', $key, $matches ) ) {
		return '';
	}

	// Only an array gives roles and only a number gives a level; WordPress ignores any other value here.
	if ( $matches[2] === 'capabilities' ? ! is_array( $value ) : ! is_numeric( $value ) ) {
		return '';
	}

	// Each site of a network keeps its roles under its own prefix.
	if ( is_multisite() && $matches[1] !== strtolower( $wpdb->get_blog_prefix() ) ) {
		return current_user_can( 'manage_network_users' ) ? '' : __( 'it sets roles on another site of the network', 'fakerpress' );
	}

	if ( ! current_user_can( 'promote_user', $user_id ) ) {
		return __( 'you cannot change the role of this user', 'fakerpress' );
	}

	if ( ! function_exists( 'get_editable_roles' ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
	}

	$roles = get_editable_roles();

	if ( $matches[2] === 'capabilities' ) {
		return array_diff_key( $value, $roles ) ? __( 'it gives a role or capability you cannot give', 'fakerpress' ) : '';
	}

	// A role has the levels up to its own as `level_N` capabilities.
	$granted = array_merge( ...array_values( array_map( static fn( $role ) => array_filter( (array) ( $role['capabilities'] ?? [] ) ), $roles ) ) );

	$level = filter_var( $value, FILTER_VALIDATE_INT );

	// A number that is not a whole level counts as one nobody can give.
	return (float) $value > 0 && ( $level === false || empty( $granted[ 'level_' . $level ] ) ) ? __( 'it gives a user level you cannot give', 'fakerpress' ) : '';
}

/**
 * Checks a meta value right before a generator saves it, and returns the value to save.
 *
 * Every key may be written, except the marks FakerPress keeps on what it generated (`_fakerpress_*`),
 * which erasing relies on. Three kinds of keys get their value checked, whatever spelling the database
 * would match to them (see get_meta_key_targets()):
 *
 * 1. Attachment files on posts (`_wp_attached_file`, `_wp_attachment_metadata`,
 *    `_wp_attachment_backup_sizes`): every path has to stay inside the uploads folder, and an
 *    attachment keeps the records its own upload made.
 * 2. Access on users (the site's `{prefix}capabilities` and `{prefix}user_level`, `session_tokens`,
 *    `_application_passwords`): only what the current user could give through WordPress itself.
 * 3. HTML (`_oembed_*` on posts, `description`, `first_name`, `last_name` and `nickname` on users, and
 *    any key filled by the `html` meta type): users without `unfiltered_html` get `wp_kses_post()`.
 *
 * @since 0.11.1
 *
 * @param string $key         Meta key.
 * @param mixed  $value       Generated value.
 * @param string $object_type Meta object type: post, user, term or comment.
 * @param int    $object_id   ID of the object the meta is for.
 * @param string $meta_type   Meta type that generated the value.
 *
 * @throws Meta_Value_Refused When the value may not be saved; the message says why.
 *
 * @return mixed The value to save.
 */
function guard_meta_value( string $key, mixed $value, string $object_type = 'post', int $object_id = 0, string $meta_type = '' ): mixed {
	$targets = get_meta_key_targets( $key, $object_type, $object_id );
	$reason  = preg_grep( '/^_fakerpress_/', $targets ) ? __( 'FakerPress keeps its own records under this key', 'fakerpress' ) : '';

	foreach ( $targets as $target ) {
		if ( $reason === '' && $object_type === 'post' ) {
			$reason = get_attachment_file_meta_refusal( $target, $value, $object_id );
		}

		if ( $reason === '' && $object_type === 'user' ) {
			$reason = get_user_access_meta_refusal( $target, $value, $object_id );
		}
	}

	/**
	 * Filters whether a generator may save a value under a meta key.
	 *
	 * Every key but FakerPress's own is allowed unless one of the value checks of guard_meta_value() refused the value. Returning
	 * false refuses more. Returning true for a refused value saves it as generated: a file an attachment
	 * names, anywhere on the server, gets deleted with that attachment, and a role, session or application password gives
	 * the generated user access the current user could not give. Only do that for users you trust with both.
	 *
	 * @since 0.11.1
	 *
	 * @param bool   $allowed     Whether the value may be saved, false when a value check refused it.
	 * @param string $key         Meta key.
	 * @param string $object_type Meta object type: post, user, term or comment.
	 * @param int    $object_id   ID of the object the meta is for.
	 * @param mixed  $value       Value about to be saved.
	 */
	if ( ! apply_filters( 'fakerpress.module.meta.is_key_allowed', $reason === '', $key, $object_type, $object_id, $value ) ) {
		throw new Meta_Value_Refused( $reason !== '' ? $reason : __( 'a filter on this site refuses it', 'fakerpress' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is printed.
	}

	$html_keys = $object_type === 'user' ? '/^(description|first_name|last_name|nickname)$/D' : '/^_oembed_/';
	$is_html   = $meta_type === 'html' || ( in_array( $object_type, [ 'post', 'user' ], true ) && preg_grep( $html_keys, $targets ) );

	if ( ! $is_html || current_user_can( 'unfiltered_html' ) ) {
		return $value;
	}

	return map_deep(
		$value,
		static function ( $item ) {
			return is_string( $item ) ? wp_kses_post( $item ) : $item;
		}
	);
}
