<?php
/**
 * Why undoing a run kept an item.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * The reasons an item of a run stays on the site when the run is undone.
 *
 * @since 0.12.2
 */
enum Kept_Reason: string {
	case HAS_COMMENTS  = 'has_comments';
	case HAS_CHILDREN  = 'has_children';
	case IN_USE        = 'in_use';
	case OWNS_CONTENT  = 'owns_content';
	case CURRENT_USER  = 'current_user';
	case NOT_CONFIRMED = 'not_confirmed';
	case FAILED        = 'failed';

	/**
	 * Gets the reason in words, for the person who undid the run.
	 *
	 * @since 0.12.2
	 *
	 * @return string
	 */
	public function get_message(): string {
		return match ( $this ) {
			self::HAS_COMMENTS  => __( 'they have comments from outside this run.', 'fakerpress' ),
			self::HAS_CHILDREN  => __( 'something that stays on the site is nested under them.', 'fakerpress' ),
			self::IN_USE        => __( 'content that stays on the site uses them.', 'fakerpress' ),
			self::OWNS_CONTENT  => __( 'they own content that stays on the site.', 'fakerpress' ),
			self::CURRENT_USER  => __( 'this is the account you are signed in with.', 'fakerpress' ),
			self::NOT_CONFIRMED => __( 'they changed since, so FakerPress cannot confirm it made them.', 'fakerpress' ),
			self::FAILED        => __( 'WordPress could not delete them.', 'fakerpress' ),
		};
	}
}
