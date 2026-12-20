<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

?>
<script type="text/template" id="tmpl-pagesathi-panel-revisions">
	<div class="pagesathi-panel-box">
		<div class="pagesathi-panel-revisions-buttons">
			<button class="pagesathi-button e-btn-txt e-revision-discard" disabled>
				<?php echo esc_html__( 'Discard', 'pagesathi' ); ?>
			</button>
			<button class="pagesathi-button e-revision-save" disabled>
				<?php echo esc_html__( 'Apply', 'pagesathi' ); ?>
			</button>
		</div>
	</div>

	<div class="pagesathi-panel-box">
		<div id="pagesathi-revisions-list" class="pagesathi-panel-box-content"></div>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-revisions-no-revisions">
	<#
	var no_revisions_1 = '<?php echo esc_html__( 'Revision history lets you save your previous versions of your work, and restore them any time.', 'pagesathi' ); ?>',
		no_revisions_2 = '<?php echo esc_html__( 'Start designing your page and you will be able to see the entire revision history here.', 'pagesathi' ); ?>',
		revisions_disabled_1 = '<?php echo esc_html__( 'It looks like the post revision feature is unavailable in your website.', 'pagesathi' ); ?>',
		revisions_disabled_2 = '<?php printf(
			/* translators: %1$s Link open tag, %2$s: Link close tag. */
			esc_html__( 'Learn more about %1$sWordPress revisions%2$s', 'pagesathi' ),
			'<a target="_blank" href="' . esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ) . '">',
			'</a>'
		); ?>';
	#>
	<img class="pagesathi-info-box-icon" src="<?php
	// PHPCS - Safe PageSathi SVG
	echo PAGESATHI_ASSETS_URL . 'images/information.svg' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" loading="lazy" alt="<?php echo esc_attr__( 'Information', 'pagesathi' ); ?>" />
	<div class="pagesathi-info-box-title"><?php echo esc_html__( 'No Revisions Saved Yet', 'pagesathi' ); ?></div>
	<div class="pagesathi-info-box-message">{{{ pagesathi.config.document.revisions.enabled ? no_revisions_1 : revisions_disabled_1 }}}</div>
	<div class="pagesathi-info-box-message">{{{ pagesathi.config.document.revisions.enabled ? no_revisions_2 : revisions_disabled_2 }}}</div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-revisions-loading">
	<i class="eicon-loading eicon-animation-spin" aria-hidden="true"></i>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-revisions-revision-item">
	<button class="pagesathi-revision-item__wrapper {{ type }}">
		<div class="pagesathi-revision-item__gravatar">{{{ gravatar }}}</div>
		<div class="pagesathi-revision-item__details">
			<div class="pagesathi-revision-date" title="{{{ new Date( timestamp * 1000 ) }}}">{{{ date }}}</div>
			<div class="pagesathi-revision-meta">
				<span>{{{ typeLabel }}}</span>
				<?php echo esc_html__( 'By', 'pagesathi' ); ?> {{{ author }}}
				<span>(#{{{ id }}})</span>&nbsp;
			</div>
		</div>
		<div class="pagesathi-revision-item__tools">
			<i class="pagesathi-revision-item__tools-spinner eicon-loading eicon-animation-spin" aria-hidden="true"></i>

			<# if ( 'current' === type ) { #>
				<i class="pagesathi-revision-item__tools-current eicon-check" aria-hidden="true"></i>
				<span class="pagesathi-screen-only"><?php echo esc_html__( 'Published', 'pagesathi' ); ?></span>
			<# } #>

<!--			<# if ( 'revision' === type ) { #>-->
<!--				<i class="eicon-undo" aria-hidden="true"></i>-->
<!--				<span class="pagesathi-screen-only">--><?php // echo esc_html__( 'Restore', 'pagesathi' ); ?><!--</span>-->
<!--			<# } #>-->

		</div>
	</button>
</script>
