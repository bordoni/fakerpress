<?php
/**
 * Field template for the children of a fieldset, printed as a nested table.
 *
 * Expects `$field` (Fieldset_Field) in the template context.
 *
 * @deprecated 0.11.0 Use the React admin components instead.
 *
 * @package FakerPress
 */

defined( 'ABSPATH' ) || exit;

?>
<table class="fakerpress-fieldset-table" style="display: table;">
	<tbody>
	<?php foreach ( $field->get_children() as $children ) : ?>
		<?php $children->get_html(); ?>
	<?php endforeach; ?>
	</tbody>
</table>
