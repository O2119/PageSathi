<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

?>
<script type="text/template" id="tmpl-pagesathi-panel-history-page">
	<div id="pagesathi-panel-elements-navigation" class="pagesathi-panel-navigation">
		<button class="pagesathi-component-tab pagesathi-panel-navigation-tab" data-tab="actions"><?php echo esc_html__( 'Actions', 'pagesathi' ); ?></button>
		<button class="pagesathi-component-tab pagesathi-panel-navigation-tab" data-tab="revisions"><?php echo esc_html__( 'Revisions', 'pagesathi' ); ?></button>
	</div>
	<div id="pagesathi-panel-history-content"></div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-history-tab">
	<div id="pagesathi-history-list"></div>
	<div class="pagesathi-history-revisions-message"><?php echo esc_html__( 'Switch to Revisions tab for older versions', 'pagesathi' ); ?></div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-history-no-items">
	<img class="pagesathi-info-box-icon" src="<?php
		// PHPCS - Safe PageSathi SVG
		echo PAGESATHI_ASSETS_URL . 'images/information.svg'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" loading="lazy" alt="<?php echo esc_attr__( 'Information', 'pagesathi' ); ?>" />
	<div class="pagesathi-info-box-title"><?php echo esc_html__( 'No History Yet', 'pagesathi' ); ?></div>
	<div class="pagesathi-info-box-message"><?php echo esc_html__( 'Once you start working, you\'ll be able to redo / undo any action you make in the editor.', 'pagesathi' ); ?></div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-history-item">
	<div class="pagesathi-history-item__details">
		<span class="pagesathi-history-item__title">{{{ title }}}</span>
		<span class="pagesathi-history-item__subtitle">{{{ subTitle }}}</span>
		<span class="pagesathi-history-item__action">{{{ action }}}</span>
	</div>
	<div class="pagesathi-history-item__icon">
		<span class="eicon" aria-hidden="true"></span>
	</div>
</script>
