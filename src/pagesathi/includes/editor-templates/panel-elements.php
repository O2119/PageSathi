<?php
namespace PageSathi;

use PageSathi\Core\Utils\Hints;
use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Modules\Promotions\Sticky_Panel_Promotion;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
?>
<script type="text/template" id="tmpl-pagesathi-panel-elements">
	<# if ( $e.components.get( 'document/elements' ).utils.allowAddingWidgets()) { #>
	<div id="pagesathi-panel-elements-navigation" class="pagesathi-panel-navigation">
		<button class="pagesathi-component-tab pagesathi-panel-navigation-tab" data-tab="categories"><?php echo esc_html__( 'Elements', 'pagesathi' ); ?></button>
		<button class="pagesathi-component-tab pagesathi-panel-navigation-tab" data-tab="global"><?php echo esc_html__( 'Globals', 'pagesathi' ); ?></button>
	</div>
	<# } #>
	<div id="pagesathi-panel-elements-search-area"></div>
	<div id="pagesathi-panel-elements-notice-area"></div>
	<div id="pagesathi-panel-elements-wrapper"></div>
	<div id="pagesathi-panel-elements-widget-creation-area"></div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-categories">
	<div id="pagesathi-panel-categories"></div>
	<?php
	$pagesathi_has_pro = Utils::has_pro();
	$pagesathi_get_pro_details = apply_filters( 'pagesathi/editor/panel/get_pro_details', [
		'link' => 'https://go.elementor.com/pro-widgets/',
		'message' => __( 'Get more with Elementor Pro', 'pagesathi' ),
		'button_text' => __( 'Upgrade Now', 'pagesathi' ),
		'show_banner' => ! $pagesathi_has_pro,
	] );
	$pagesathi_promotion_data_sticky = ! $pagesathi_has_pro ? Sticky_Panel_Promotion::get_promotion_for_editor() : [];
	?>
	<?php if ( $pagesathi_get_pro_details['show_banner'] ) : ?>
	<div id="pagesathi-panel-get-pro-elements" class="pagesathi-info-box">
		<img class="pagesathi-info-box-icon" src="<?php echo PAGESATHI_ASSETS_URL . 'images/go-pro.svg'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" loading="lazy" alt="<?php echo esc_attr__( 'Upgrade', 'pagesathi' ); ?>" />
		<div class="pagesathi-info-box-message"><?php echo esc_html( $pagesathi_get_pro_details['message'] ); ?></div>
		<a class="pagesathi-button go-pro" target="_blank" href="<?php echo esc_url( $pagesathi_get_pro_details['link'] ); ?>"><?php echo esc_html( $pagesathi_get_pro_details['button_text'] ); ?></a>
	</div>
	<?php endif; ?>
	<?php if ( ! $pagesathi_has_pro ) : ?>
		<?php require __DIR__ . '/panel-elements-sticky-promotion.php'; ?>
	<?php endif; ?>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-element-sticky-promotion">
	<?php if ( ! $pagesathi_has_pro ) : ?>
		<?php require __DIR__ . '/panel-elements-sticky-promotion.php'; ?>
	<?php endif; ?>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-elements-category">
	<button class="pagesathi-panel-heading pagesathi-panel-category-title">
		<span class="pagesathi-panel-heading-toggle">
			<i class="eicon-caret-right" aria-hidden="true"></i>
		</span>
		<span class="pagesathi-panel-heading-title">{{{ title }}}</span>
		<?php do_action( 'pagesathi/editor/templates/panel/category' ); ?>
		<# if ( 'undefined' !== typeof promotion && promotion ) { #>
			<span class="pagesathi-panel-heading-promotion">
				<a href="{{{ promotion.url }}}" target="_blank">
					<i class="eicon-upgrade-crown-full"></i>{{{ promotion.text || <?php echo wp_json_encode( __( 'Upgrade', 'pagesathi' ) ); ?> }}}
				</a>
			</span>
		<# } #>
	</button>
	<div class="pagesathi-panel-category-items pagesathi-responsive-panel">
		<?php do_action( 'pagesathi/editor/templates/panel/category/content' ); ?>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-element-search">
	<label for="pagesathi-panel-elements-search-input" class="screen-reader-text"><?php echo esc_html__( 'Search Widget:', 'pagesathi' ); ?></label>
	<input type="search" id="pagesathi-panel-elements-search-input" placeholder="<?php esc_attr_e( 'Search Widget...', 'pagesathi' ); ?>" autocomplete="off"/>
	<i class="eicon-search-bold" aria-hidden="true"></i>
</script>

<script type="text/template" id="tmpl-pagesathi-element-library-element">
	<# const v4Categories = ['v4-elements', 'atomic-form']; #>
	<button class="pagesathi-element" data-library-element-type="{{ elType === 'widget' ? widgetType : elType }}">
	<# if ( obj.integration ) { #>
			<i class="eicon-plug"></i>
		<# } else if ( false === obj.editable ) { #>
			<i class="eicon-lock"></i>
		<# } else if ( obj.categories.some( category => v4Categories.includes( category ) ) ) { #>
			<# if ( obj.isNew ) { #>
				<span class="e-widget-new-badge" aria-label="<?php echo esc_attr__( 'New', 'pagesathi' ); ?>"><?php echo esc_html__( 'New', 'pagesathi' ); ?></span>
			<# } else { #>
				<i class="eicon-atomic"></i>
			<# } #>
		<# } #>
		<div class="icon">
			<i class="{{ icon }}" aria-hidden="true"></i>
		</div>
		<div class="title-wrapper">
			<div class="title">{{{ title }}}</div>
		</div>
	</button>
</script>

<?php
$pagesathi_widget_creation_cta_text = Hints::is_plugin_active( 'angie' )
	? __( 'Create custom widget', 'pagesathi' )
	: __( 'Try for free', 'pagesathi' );
?>
<script type="text/template" id="tmpl-pagesathi-panel-elements-widget-creation-empty-state">
	<div class="pagesathi-panel-elements-widget-creation__title"><?php echo esc_html__( 'No widget found for', 'pagesathi' ); ?> "{{{ searchTerm }}}"</div>
	<div class="pagesathi-panel-elements-widget-creation__message"><?php echo esc_html__( 'Build a custom widget with Angie by describing what you need.', 'pagesathi' ); ?></div>
	<?php if ( current_user_can( 'manage_options' ) ) : ?>
	<button type="button" class="pagesathi-panel-elements-widget-creation__cta"><?php echo esc_html( $pagesathi_widget_creation_cta_text ); ?></button>
	<?php endif; ?>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-elements-widget-creation-search-footer">
	<div class="pagesathi-panel-elements-widget-creation__title"><?php echo esc_html__( "Couldn't find what you're looking for?", 'pagesathi' ); ?></div>
	<div class="pagesathi-panel-elements-widget-creation__message"><?php echo esc_html__( 'Build a custom widget with Angie by describing what you need.', 'pagesathi' ); ?></div>
	<?php if ( current_user_can( 'manage_options' ) ) : ?>
	<button type="button" class="pagesathi-panel-elements-widget-creation__cta"><?php echo esc_html( $pagesathi_widget_creation_cta_text ); ?></button>
	<?php endif; ?>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-global">
	<div class="pagesathi-info-box">
		<img class="pagesathi-info-box-icon" src="<?php echo PAGESATHI_ASSETS_URL . 'images/information.svg'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" loading="lazy" alt="" />
		<div class="pagesathi-info-box-title"><?php echo esc_html__( 'Meet Our Global Widget', 'pagesathi' ); ?></div>
		<div class="pagesathi-info-box-message"><?php echo esc_html__( 'With this feature, you can save a widget as global, then add it to multiple areas. All areas will be editable from one single place.', 'pagesathi' ); ?></div>
		<?php if ( class_exists( '\AppSathi_PageSathi_Activation', false ) ) : ?>
		<?php $action = \PageSathi\Core\Utils\Promotions\Local_License_Action::get(); ?>
		<?php if ( '' !== $action['url'] ) : ?>
		<a class="pagesathi-button" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo wp_kses_post( $action['text'] ); ?></a>
		<?php endif; ?>
		<?php else : ?>
		<a class="pagesathi-button go-pro" target="_blank" href="https://go.elementor.com/pro-global/"><?php echo esc_html__( 'Upgrade Now', 'pagesathi' ); ?></a>
		<?php endif; ?>
	</div>
</script>
