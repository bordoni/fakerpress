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
 * @since 0.12.2
 */
enum Run_Item_Type: string {
	case COMMENTS    = 'comments';
	case POSTS       = 'posts';
	case TERMS       = 'terms';
	case USERS       = 'users';
	case ATTACHMENTS = 'attachments';
}
