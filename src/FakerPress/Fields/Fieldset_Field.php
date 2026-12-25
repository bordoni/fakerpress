<?php
/**
 * Fieldset field: groups child fields.
 *
 * @package FakerPress
 */

namespace FakerPress\Fields;

defined( 'ABSPATH' ) || exit;

_deprecated_file( 'src/FakerPress/Fields/Fieldset_Field.php', '0.11.0', '', 'Use the React admin components instead.' );

/**
 * Field that renders its child fields as a nested table, using the `fieldset` template.
 *
 * @deprecated 0.11.0 Use the React admin components instead.
 */
class Fieldset_Field extends Field_Abstract {
	/**
	 * {@inheritDoc}
	 *
	 * @var string
	 */
	protected static $slug = 'fieldset';
}
