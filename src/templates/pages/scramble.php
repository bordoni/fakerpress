<?php
/**
 * Admin page template for the scramble users screen.
 *
 * Prints the mount point the React admin app renders the scramble screen into, plus a notice when JavaScript is off.
 *
 * @since 0.11.0
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Admin\View\Abstract_View;

defined( 'ABSPATH' ) || exit;

/**
 * @var Abstract_View $this The instance of the Template that we are using to build this view.
 */
?>
<div class='wrap'>
	<div id="fakerpress-react-root" data-fp-root data-page="scramble"></div>
	<noscript>
		<p><?php esc_html_e( 'FakerPress requires JavaScript to be enabled.', 'fakerpress' ); ?></p>
	</noscript>
</div>
