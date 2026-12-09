<?php
/**
 * Meta helpers for FakerPress.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * Whether a generator meta rule may write a meta key.
 *
 * The one gate every module and REST endpoint shares, in three steps:
 *
 * 1. Keys must be plain printable ASCII without surrounding spaces or backslashes. Database collations
 *    treat letter case, accents, full-width characters, control characters and trailing spaces as equal,
 *    and WordPress strips backslashes from a key when it saves, so any other key could land on a key
 *    refused below.
 * 2. Keys WordPress manages itself are refused for everyone and no filter brings them back:
 *    `_wp_*` (attachment files and metadata, page templates, trash and old slug records), the edit
 *    lock, the ping queues, the embed cache (`_oembed_*`, printed as HTML) and the marks FakerPress keeps
 *    on what it generated (`_fakerpress_*`). On users also roles,
 *    levels, sessions, application passwords, pending email changes, the profile fields
 *    `wp_insert_user()` sanitizes and saves, and the account settings WordPress keeps. Their own APIs
 *    write them.
 * 3. Protected keys (`is_protected_meta()`, by default any key starting with an underscore) belong to
 *    WordPress and plugins. `_thumbnail_id` on posts is allowed, as anyone who can edit a post can set
 *    its featured image. Any other is allowed for administrators (`manage_options`; on a network only
 *    network administrators, `manage_network_options`), who generate plugin data such as `_price`,
 *    and for users WordPress itself lets write that key on that object.
 *
 * @since 0.11.1
 *
 * @param string $key         Meta key.
 * @param string $object_type Meta object type: post, user, term or comment.
 * @param int    $object_id   ID of the object the meta is for, 0 when it does not exist yet.
 *
 * @return bool
 */
function is_meta_key_allowed( string $key, string $object_type = 'post', int $object_id = 0 ): bool {
	if ( strlen( $key ) > 255 || str_contains( $key, '\\' ) || ! preg_match( '/^[\x21-\x7E]([\x20-\x7E]*[\x21-\x7E])?$/D', $key ) ) {
		return false;
	}

	$lowercase = strtolower( $key );

	if ( preg_match( '/^_wp_|^_oembed_|^_fakerpress_|^_(edit_lock|edit_last|encloseme|pingme|trackbackme)$/D', $lowercase ) ) {
		return false;
	}

	// Every site of a network keeps its roles in `{prefix}capabilities`, so any key ending like one is refused.
	if ( $object_type === 'user' && preg_match( '/(capabilities|user_level|user-settings|user-settings-time|persisted_preferences)$|^(session_tokens|_application_passwords|_new_email)$/D', $lowercase ) ) {
		return false;
	}

	$user_keys = [ 'nickname', 'first_name', 'last_name', 'description', 'rich_editing', 'syntax_highlighting', 'comment_shortcuts', 'admin_color', 'use_ssl', 'show_admin_bar_front', 'locale', 'primary_blog', 'source_domain', 'default_password_nag', 'dismissed_wp_pointers' ];

	if ( $object_type === 'user' && in_array( $lowercase, $user_keys, true ) ) {
		return false;
	}

	$allowed = true;

	if ( is_protected_meta( $key, $object_type ) ) {
		$allowed = ( $object_type === 'post' && $key === '_thumbnail_id' )
			|| current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' )
			|| ( $object_id > 0 && current_user_can( "edit_{$object_type}_meta", $object_id, $key ) );
	}

	/**
	 * Filters whether a generator meta rule may write a meta key.
	 *
	 * Runs only for keys that passed the character rules and are not managed by WordPress itself.
	 *
	 * @since 0.11.1
	 *
	 * @param bool   $allowed     Whether the key may be written.
	 * @param string $key         Meta key.
	 * @param string $object_type Meta object type: post, user, term or comment.
	 * @param int    $object_id   ID of the object the meta is for, 0 when it does not exist yet.
	 */
	return (bool) apply_filters( 'fakerpress.module.meta.is_key_allowed', $allowed, $key, $object_type, $object_id );
}
