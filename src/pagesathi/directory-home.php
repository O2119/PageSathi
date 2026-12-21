<?php
/**
 * PageSathi dashboard.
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
	$can_pages = current_user_can( 'edit_pages' );
	$can_import = current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	$pro = is_callable( [ 'AppSathi_PageSathi_Activation', 'current_status' ] );
	$status = $pro && current_user_can( 'manage_options' ) ? AppSathi_PageSathi_Activation::current_status() : '';
	$recent = $can_pages ? get_posts( [
		'post_type' => 'page', 'post_status' => [ 'publish', 'draft', 'private', 'pending', 'future' ],
		'numberposts' => 15, 'orderby' => 'modified', 'order' => 'DESC', 'perm' => 'editable',
		'meta_key' => '_pagesathi_edit_mode', 'meta_value' => 'builder',
	] ) : [];
	?>
	<div class="wrap ps-home">
		<h1>PageSathi</h1>
		<style>
		.ps-home{max-width:1160px;color:#162541}
		.ps-home .ps-banner{margin:16px 0;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:20px;background:linear-gradient(115deg,#101d38,#203961);border-radius:18px;padding:clamp(20px,3vw,36px);color:white}
		.ps-home .ps-banner h2{font-size:clamp(24px,3vw,33px);line-height:1.2;color:white;margin:0 0 10px}
		.ps-home .ps-banner p{margin:0;color:#d6e2fa;font-size:15px}
		.ps-home .ps-actions{display:flex;flex-wrap:wrap;gap:10px}
		.ps-home .ps-actions a,.ps-home .ps-import .button{display:inline-flex;align-items:center;gap:6px;padding:11px 17px;line-height:1.5;border-radius:9px;background:#fff;color:#172949;border:1px solid #ccd8e7;text-decoration:none;font-weight:600}
		.ps-home .ps-actions a:first-child{background:#ff944f;border-color:#ff944f;color:#121e35}
		.ps-home .ps-actions a:hover,.ps-home .ps-panel a:hover{text-decoration:underline}
		.ps-home .ps-actions a:focus-visible{outline:3px solid white;outline-offset:3px}
		.ps-home .ps-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(265px,1fr);gap:16px}
		.ps-home .ps-panel{padding:22px;background:white;border:1px solid #dbe2eb;border-radius:15px;overflow-wrap:anywhere}
		.ps-home .ps-panel h2,.ps-home .ps-import h2{font-size:18px;line-height:1.4;color:#142642;margin:0 0 13px}
		.ps-home .ps-panel a{color:#165ba3;font-weight:600;text-decoration:none}
		.ps-home .ps-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 0;border-top:1px solid #e6eaf1}
		.ps-home .ps-row small{display:block;color:#58657a;margin-top:5px;font-size:12px}
		.ps-home .ps-state{background:#edf2fa;border-radius:20px;padding:5px 12px;font-weight:600}
		.ps-home .ps-active{color:#09654d;background:#ddf7ed}
		.ps-home .ps-panel summary{cursor:pointer;color:#203656;font-weight:600;margin:12px 0;line-height:1.5}
		.ps-home .ps-import{scroll-margin-top:52px}
		.ps-home .ps-import select{max-width:100%;min-height:42px}
		.ps-home .ps-import form>*{margin-bottom:6px}
		.ps-home .ps-import .button-primary{background:#1b4c95;color:white;border-color:#1b4c95}
		.ps-home .ps-import .button:hover{box-shadow:inset 0 0 0 2px #759bcd}
		@media(max-width:850px){.ps-home .ps-grid{grid-template-columns:1fr}}
		</style>
		<section class="ps-banner">
			<div><h2><?php esc_html_e( 'Welcome to PageSathi', 'pagesathi' ); ?></h2>
			<p><?php esc_html_e( 'Create a page or pick up where you left off.', 'pagesathi' ); ?></p></div>
			<div class="ps-actions">
			<?php if ( $can_pages ) : ?>
				<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><span aria-hidden="true" class="dashicons dashicons-plus-alt2"></span><?php esc_html_e( 'Create New Page', 'pagesathi' ); ?></a>
			<?php endif; ?>
			<?php if ( $can_import ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=pagesathi-migrations' ) ); ?>"><?php esc_html_e( 'Migration Manager', 'pagesathi' ); ?></a>
				<a href="#ps-import"><?php esc_html_e( 'Import from Elementor', 'pagesathi' ); ?></a>
			<?php endif; ?>
			</div>
		</section>
		<div class="ps-grid">
			<section class="ps-panel">
				<h2><?php esc_html_e( 'Recently Edited Pages', 'pagesathi' ); ?></h2>
				<?php
				$count = 0;
				foreach ( $recent as $item ) :
					if ( ! current_user_can( 'edit_post', $item->ID ) || get_post_meta( $item->ID, '_pagesathi_switch_source', true ) ) {
						continue;
					}
					$edit = add_query_arg( [ 'post' => $item->ID, 'action' => 'pagesathi' ], admin_url( 'post.php' ) );
					?>
					<div class="ps-row"><div>
						<a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( get_the_title( $item ) ?: __( 'Untitled page', 'pagesathi' ) ); ?></a>
						<small><?php echo esc_html( get_the_modified_date( 'M j, Y', $item ) ); ?></small>
					</div><span class="ps-state"><?php echo esc_html( get_post_status_object( $item->post_status )->label ); ?></span></div>
					<?php
					if ( ++$count >= 4 ) { break; }
				endforeach;
				if ( ! $count ) : ?>
					<p><?php esc_html_e( 'Pages you edit with PageSathi will appear here.', 'pagesathi' ); ?></p>
				<?php endif; ?>
				<?php if ( $can_pages ) : ?><p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'View all pages', 'pagesathi' ); ?> &rarr;</a></p><?php endif; ?>
			</section>
			<section class="ps-panel">
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<h2><?php esc_html_e( 'License Status', 'pagesathi' ); ?></h2>
					<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:18px">
					<?php if ( $pro ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=pagesathi-license' ) ); ?>">PageSathi Pro &rarr;</a>
						<span class="ps-state <?php echo 'active' === $status ? 'ps-active' : ''; ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span>
					<?php else : ?>
						<span>PageSathi</span><span class="ps-state"><?php esc_html_e( 'Free', 'pagesathi' ); ?></span>
					<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( post_type_exists( 'pagesathi_library' ) && current_user_can( get_post_type_object( 'pagesathi_library' )->cap->edit_posts ) ) : ?>
				<div class="ps-row"><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=pagesathi_library' ) ); ?>"><span class="dashicons dashicons-screenoptions" aria-hidden="true"></span> <?php esc_html_e( 'Template Library', 'pagesathi' ); ?> &rarr;</a></div>
				<?php endif; ?>
				<div class="ps-row"><a href="<?php echo esc_url( admin_url( 'admin.php?page=pagesathi-help-center' ) ); ?>"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span> <?php esc_html_e( 'Help & Tutorials', 'pagesathi' ); ?> &rarr;</a></div>
				<details><summary><?php esc_html_e( 'How to create your first page', 'pagesathi' ); ?></summary>
				<p><?php esc_html_e( 'Select Create New Page, enter a title and save the draft. Choose Edit with PageSathi, add a container and drag in a Heading widget. Preview your work before publishing.', 'pagesathi' ); ?></p></details>
			</section>
		</div>
		<?php if ( $can_import ) : ?>
			<div id="ps-import" class="ps-import"><?php PageSathi_Migration::screen(); ?></div>
		<?php endif; ?>
	</div>
	<?php
}
