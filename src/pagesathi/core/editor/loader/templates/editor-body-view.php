<?php
namespace PageSathi\Core\Editor\Loader\Templates;

use PageSathi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$pagesathi_notice = Plugin::$instance->editor->notice_bar->get_notice();
?>

<div id="pagesathi-loading">
	<div class="pagesathi-editor-loader">
		<img src="<?php echo esc_url( PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg' ); ?>" width="64" height="64" alt="" fetchpriority="high">
		<div class="pagesathi-editor-loader__name">PageSathi</div>
		<div class="pagesathi-editor-loader__status" role="status">
			<span class="pagesathi-editor-loader__spinner" aria-hidden="true"></span>
			<?php echo esc_html__( 'Loading editor…', 'pagesathi' ); ?>
		</div>
	</div>
</div>

<h1 class="pagesathi-screen-only"><?php printf(
	/* translators: %s: Page title. */
	esc_html__( 'Edit "%s" with PageSathi', 'pagesathi' ),
	esc_html( get_the_title() )
); ?></h1>

<div id="pagesathi-editor-wrapper-v2"></div>

<div id="pagesathi-editor-wrapper">
	<aside id="pagesathi-panel" class="pagesathi-panel" aria-labelledby="pagesathi-panel-header-title"></aside>
	<main id="pagesathi-preview" aria-label="<?php echo esc_attr__( 'Preview', 'pagesathi' ); ?>">
		<div id="pagesathi-responsive-bar"></div>
		<div id="pagesathi-preview-responsive-wrapper" class="pagesathi-device-desktop pagesathi-device-rotate-portrait">
			<div id="pagesathi-preview-loading">
				<i class="eicon-loading eicon-animation-spin" aria-hidden="true"></i>
			</div>
			<?php if ( $pagesathi_notice ) {
				$pagesathi_notice->render();
			} // IFrame will be created here by the Javascript later. ?>
		</div>
	</main>
	<aside id="pagesathi-navigator" aria-labelledby="pagesathi-navigator__header__title"></aside>
</div>
