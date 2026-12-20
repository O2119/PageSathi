<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
?>
<script type="text/template" id="tmpl-pagesathi-templates-modal__header">
	<div class="pagesathi-templates-modal__header__logo-area"></div>
	<div class="pagesathi-templates-modal__header__menu-area"></div>
	<div class="pagesathi-templates-modal__header__items-area">
		<# if ( closeType ) { #>
			<button type="button" class="pagesathi-templates-modal__header__close pagesathi-templates-modal__header__close--{{{ closeType }}} pagesathi-templates-modal__header__item" aria-label="<?php echo esc_attr__( 'Close', 'pagesathi' ); ?>">
				<# if ( 'skip' === closeType ) { #>
				<span><?php echo esc_html__( 'Skip', 'pagesathi' ); ?></span>
				<# } #>
				<i class="eicon-close" aria-hidden="true"></i>
				<span class="pagesathi-screen-only">{{{ $e.components?.get( 'document/elements' )?.utils?.getTitleForLibraryClose() }}}</span>
			</button>
		<# } #>
		<div id="pagesathi-template-library-header-tools"></div>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-templates-modal__header__logo">
	<span class="pagesathi-templates-modal__header__logo__icon-wrapper">
		<img src="<?php echo esc_url( PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg' ); ?>" width="30" height="30" alt="">
	</span>
	<span class="pagesathi-templates-modal__header__logo__title">{{{ title }}}</span>
</script>
