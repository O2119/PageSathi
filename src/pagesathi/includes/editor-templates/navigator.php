<?php
namespace PageSathi;

use PageSathi\Utils;
use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$pagesathi_has_pro = Utils::has_pro();
$pagesathi_elements_list_class = '';

if ( class_exists( '\AppSathi_PageSathi_Activation', false ) ) {
	$action = \PageSathi\Core\Utils\Promotions\Local_License_Action::get();
	$pagesathi_promotion_data = '' !== $action['url'] ? [ 'text' => esc_html__( 'Review your local PageSathi Pro license', 'pagesathi' ), 'url_label' => $action['text'], 'url' => $action['url'] ] : [];
	$pagesathi_elements_list_class = $pagesathi_promotion_data ? 'pagesathi-navigator-list__promotion' : '';
} elseif ( ! $pagesathi_has_pro ) {
	$pagesathi_promotion_data = [
		'text' => esc_html__( 'Access all Pro widgets', 'pagesathi' ),
		'url_label' => esc_html__( 'Upgrade Now', 'pagesathi' ),
		'url' => 'https://go.elementor.com/go-pro-structure-panel/',
	];

	$pagesathi_promotion_data = Filtered_Promotions_Manager::get_filtered_promotion_data(
		$pagesathi_promotion_data,
		'pagesathi/navigator/custom_promotion',
		'url'
	);
	$pagesathi_elements_list_class = 'pagesathi-navigator-list__promotion';
}

?>
<script type="text/template" id="tmpl-pagesathi-navigator">
	<div id="pagesathi-navigator__header">
		<button id="pagesathi-navigator__toggle-all" data-pagesathi-action="expand" aria-label="<?php echo esc_attr__( 'Expand all elements', 'pagesathi' ); ?>">
			<i class="eicon-expand" aria-hidden="true"></i>
		</button>
		<h2 id="pagesathi-navigator__header__title"><?php echo esc_html__( 'Structure', 'pagesathi' ); ?></h2>
		<button id="pagesathi-navigator__close" aria-label="<?php echo esc_attr__( 'Close structure', 'pagesathi' ); ?>">
			<i class="eicon-close" aria-hidden="true"></i>
		</button>
	</div>
	<div id="pagesathi-navigator__elements"
		<?php if ( ! empty( $pagesathi_elements_list_class ) ) : ?>
			class="<?php echo esc_attr( $pagesathi_elements_list_class ); ?>"
	<?php endif; ?>
	>
	</div>
	<div id="pagesathi-navigator__footer">
		<?php if ( ! $pagesathi_has_pro && ! empty( $pagesathi_promotion_data ) ) : ?>
			<div id="pagesathi-navigator__footer__promotion">
				<div class="pagesathi-navigator__promotion-text">
					<?php echo esc_attr( $pagesathi_promotion_data['text'] ); ?>.
					<a href="<?php echo esc_url( $pagesathi_promotion_data['url'] ); ?>" target="_blank" class="e-link-promotion"><?php echo esc_attr( $pagesathi_promotion_data['url_label'] ); ?></a>
				</div>
			</div>
		<?php endif; ?>

		<div id="pagesathi-navigator__footer__resize-bar">
			<i class="eicon-ellipsis-h" aria-hidden="true"></i>
			<span class="pagesathi-screen-only"><?php echo esc_html__( 'Resize structure', 'pagesathi' ); ?></span>
		</div>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-navigator__elements">
	<# if ( obj.elType ) { #>
		<div class="pagesathi-navigator__item" data-locked="{{ obj.isLocked ? 'true' : 'false' }}" tabindex="0">
			<div class="pagesathi-navigator__element__list-toggle">
				<i class="eicon-sort-down" aria-hidden="true"></i>
				<span class="pagesathi-screen-only"><?php echo esc_html__( 'Show/hide inner elements', 'pagesathi' ); ?></span>
			</div>
			<#
			if ( icon ) { #>
				<div class="pagesathi-navigator__element__element-type">
					<i class="{{{ icon }}}" aria-hidden="true"></i>
				</div>
			<# } #>
			<div class="pagesathi-navigator__element__title">
				<span class="pagesathi-navigator__element__title__text">{{{ title }}}</span>
			</div>
			<div class="pagesathi-navigator__element__toggle">
				<i class="eicon-preview-medium" aria-hidden="true"></i>
				<span class="pagesathi-screen-only"><?php echo esc_html__( 'Show/hide Element', 'pagesathi' ); ?></span>
			</div>
			<div class="pagesathi-navigator__element__indicators"></div>
		</div>
	<# } #>
	<div class="pagesathi-navigator__elements"></div>
</script>

<script type="text/template" id="tmpl-pagesathi-navigator__elements--empty">
	<div class="pagesathi-empty-view__title"><?php echo esc_html__( 'Empty', 'pagesathi' ); ?></div>
</script>

<script type="text/template" id="tmpl-pagesathi-navigator__root--empty">
	<img class="pagesathi-info-box-icon" src="<?php echo PAGESATHI_ASSETS_URL . 'images/information.svg'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" loading="lazy" alt="" />
	<div class="pagesathi-info-box-title"><?php echo esc_html__( 'Easy Navigation is Here!', 'pagesathi' ); ?></div>
	<div class="pagesathi-info-box-message"><?php echo esc_html__( 'Once you fill your page with content, this window will give you an overview display of all the page elements. This way, you can easily move around any section, column, or widget.', 'pagesathi' ); ?></div>
</script>
