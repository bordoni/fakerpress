<?php
/**
 * Upper bounds on what one generation request may ask for.
 *
 * @package FakerPress
 */

namespace FakerPress;

defined( 'ABSPATH' ) || exit;

/**
 * The ceilings the generators apply whatever the request says, so one request cannot run out of memory or time.
 *
 * They sit well above what the admin screens use: the defaults there are sizes under 20 and a handful of rules.
 *
 * @since 0.12.0
 */
final class Limits {
	/**
	 * Paragraphs, words or HTML elements in one generated value (content, excerpt, description, name, meta).
	 *
	 * @since 0.12.0
	 *
	 * @var int
	 */
	public const SIZE = 200;

	/**
	 * Meta rules applied to each generated item.
	 *
	 * @since 0.12.0
	 *
	 * @var int
	 */
	public const META_RULES = 50;

	/**
	 * Characters in a regular expression template, a separator or a date format.
	 *
	 * @since 0.12.0
	 *
	 * @var int
	 */
	public const TEMPLATE_LENGTH = 500;

	/**
	 * Repetitions one quantifier of a regular expression template may ask for, as in `{1,100}`.
	 *
	 * @since 0.12.0
	 *
	 * @var int
	 */
	public const QUANTIFIER = 100;

	/**
	 * Repetitions a quantifier on a group may ask for, as in `(ab){1,10}`: a group can hold quantifiers of its own.
	 *
	 * @since 0.12.0
	 *
	 * @var int
	 */
	public const GROUP_QUANTIFIER = 10;

	/**
	 * Images one request may download, see the `fakerpress.module.attachment.download_budget` filter.
	 *
	 * @since 0.12.0
	 *
	 * @var int
	 */
	public const DOWNLOADS = 50;
}
