<?php
/**
 * Local getting-started screen for the WordPress.org edition.
 *
 * @package PageSathi
 */

defined( 'ABSPATH' ) || exit;

function pagesathi_directory_menu() {
	add_menu_page(
		'PageSathi',
		'PageSathi',
		'edit_posts',
		'pagesathi-home',
		'pagesathi_directory_home',
		'dashicons-layout',
		58
	);
}
add_action( 'admin_menu', 'pagesathi_directory_menu', 5 );

function pagesathi_directory_home() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	?>
	<div class="wrap" style="max-width:920px">
		<h1>PageSathi</h1>
		<section style="padding:clamp(18px,4vw,42px);background:#064b35;color:white;border-radius:16px;margin-top:16px">
			<h2 style="color:#fff7e8;font-size:clamp(22px,3vw,34px);margin:0;line-height:1.3"><?php esc_html_e( 'Welcome to PageSathi', 'pagesathi' ); ?></h2>
			<p style="font-size:16px"><?php esc_html_e( 'Start with a page, add your business details, then preview it on mobile.', 'pagesathi' ); ?></p>
			<?php if ( current_user_can( 'edit_pages' ) ) : ?>
				<a class="button button-hero" style="background:#fff;color:#064b35;border-color:#fff;font-weight:600;margin:4px 4px 4px 0" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Start fresh', 'pagesathi' ); ?></a>
				<a class="button button-hero" style="background:#fff;color:#064b35;border-color:#fff;font-weight:600;margin:4px 4px 4px 0" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Edit a page', 'pagesathi' ); ?></a>
			<?php endif; ?>
		</section>
		<?php PageSathi_Migration::screen(); ?>
		<section style="padding:22px;background:#fff;border:1px solid #ddd;border-radius:14px;margin-top:20px">
			<h2><?php esc_html_e( 'Add a Local Card', 'pagesathi' ); ?></h2>
			<p><?php esc_html_e( 'In the WordPress editor, insert PageSathi Local Card and open its block settings. In the PageSathi visual editor, add a Shortcode widget and paste this example.', 'pagesathi' ); ?></p>
			<pre style="padding:14px;white-space:pre-wrap;overflow-wrap:anywhere;background:#f0f5f4">[pagesathi_local_card name="Lotus Studio" hindi="कमल स्टूडियो" area="Jaipur" hours="Mon–Sat 10 am–6 pm"]</pre>
			<p><?php esc_html_e( 'Replace the example details. Add the phone attribute with a public WhatsApp number to enable contact buttons. Visitors choose whether to call or open WhatsApp.', 'pagesathi' ); ?></p>
			<p lang="hi">नाम, इलाका और दुकान का समय भरें। कॉल और WhatsApp के लिए अपने व्यवसाय का सार्वजनिक नंबर जोड़ें। प्रकाशित करने से पहले मोबाइल पर प्रीव्यू देखें।</p>
		</section>
	</div>
	<?php
}
