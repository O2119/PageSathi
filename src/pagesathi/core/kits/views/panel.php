<?php defined( 'ABSPATH' ) || exit; ?>
<script type="text/template" id="tmpl-pagesathi-kit-panel">
	<main id="pagesathi-kit__panel-content__wrapper" class="pagesathi-panel-content-wrapper"></main>
</script>

<script type="text/template" id="tmpl-pagesathi-kit-panel-content">
	<div id="pagesathi-kit-panel-content-controls"></div>
	<#
	const tabConfig = $e.components.get( 'panel/global' ).getActiveTabConfig();
	if ( tabConfig.helpUrl ) { #>
	<div id="pagesathi-panel__editor__help">
		<a id="pagesathi-panel__editor__help__link" href="{{ tabConfig.helpUrl }}" target="_blank">
			<?php echo esc_html__( 'Need Help', 'pagesathi' ); ?>
			<i class="eicon-help-o"></i>
		</a>
	</div>
	<#
	}

	if ( tabConfig.additionalContent ) {
		#> {{{ tabConfig.additionalContent }}} <#
	}
	#>
</script>

<script type="text/template" id="tmpl-pagesathi-global-style-repeater-row">
	<# let removeClass = 'remove',
			removeIcon = 'eicon-trash-o';

	if ( ! itemActions.remove ) {
		removeClass += '--disabled';

		removeIcon = 'eicon-disable-trash-o'
	}
	#>
	<# if ( itemActions.sort ) { #>
	<button class="pagesathi-repeater-row-tool pagesathi-repeater-row-tools pagesathi-repeater-tool-sort" aria-label="<?php echo esc_attr__( 'Reorder', 'pagesathi' ); ?>">
		<i class="eicon-cursor-move" aria-hidden="true"></i>
	</button>
	<# } #>
	<button class="pagesathi-repeater-row-tool pagesathi-repeater-tool-{{{ removeClass }}}" aria-label="<?php echo esc_attr__( 'Remove', 'pagesathi' ); ?>">
		<i class="{{{ removeIcon }}}" aria-hidden="true"></i>
		<# if ( itemActions.remove ) { #>
		<# } #>
	</button>
	<div class="pagesathi-repeater-row-controls"></div>
</script>
