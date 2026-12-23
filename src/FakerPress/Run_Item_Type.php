<?php
/**
 * The types of items a run can have.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * The types of items a run can have, as module slugs, in the order they are undone.
 *
 * What depends on something comes before what it depends on: comments before their posts, posts before their
 * terms and authors, and images last, since any other item can have one in its meta.
 *
 * @since 0.12.2
 */
enum Run_Item_Type: string {
	case COMMENTS    = 'comments';
	case POSTS       = 'posts';
	case TERMS       = 'terms';
	case USERS       = 'users';
	case ATTACHMENTS = 'attachments';
}
