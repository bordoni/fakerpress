<?php
/**
 * Admin page template shown when a FakerPress page cannot be found.
 *
 * Prints the mount point the React admin app renders the 404 page into, plus a plain fallback when JavaScript is off.
 *
 * @since 0.11.0 Renders the React 404 page instead of the Twitter prompt.
 *
 * @package FakerPress
 */

namespace FakerPress;

?>
<div class='wrap'>
	<div id="fakerpress-react-root" data-fp-root data-page="error"></div>
	<noscript>
		<h1><?php esc_html_e( 'Page not found', 'fakerpress' ); ?></h1>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Plugin::$slug ) ); ?>">
				<?php esc_html_e( 'Go to FakerPress', 'fakerpress' ); ?>
			</a>
		</p>
	</noscript>
</div>
