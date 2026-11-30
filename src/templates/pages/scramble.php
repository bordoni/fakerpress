<?php
/**
 * Scramble users template.
 *
 * @since 0.10.3
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Admin\View\Abstract_View;

/**
 * @var Abstract_View $this The instance of the Template that we are using to build this view.
 */

$fields[] = new Field(
	'text',
	[
		'id'          => 'scramble_phrase',
		'placeholder' => esc_attr__( 'Scramble the real data away!', 'fakerpress' ),
	],
	[
		'label'       => __( 'Scramble real users', 'fakerpress' ),
		'description' => __( 'Replaces the names and emails stored on existing user accounts with realistic fake data, so you can demo this site without exposing those account details. Usernames are not changed and may still contain a real name or email. Existing comments keep the author name they were posted with. On a network, this changes the shared account on every site the user belongs to. To proceed type "<b>Scramble</b>". <i>This cannot be undone, back up your database first!</i>', 'fakerpress' ),
		'actions'     => [
			'scramble' => __( 'Scramble!', 'fakerpress' ),
		],
	]
);

?>
<div class='wrap'>
	<h2><?php echo esc_html( $this->get_title() ); ?></h2>

	<form method='post'>
		<?php wp_nonce_field( $this::get_request_nonce_action() ); ?>
		<table class="form-table" style="display: table;">
			<tbody>
				<?php foreach ( $fields as $field ) : ?>
					<?php $field->output( true ); ?>
				<?php endforeach; ?>
			</tbody>
		</table>
	</form>
</div>
