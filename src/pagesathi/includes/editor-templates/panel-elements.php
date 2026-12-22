<?php
namespace PageSathi;

use PageSathi\Core\Utils\Hints;
use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;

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

<?php if ( pagesathi_offer_pro() ) : ?>
<style>
.ps-pro-widgets{margin:6px 12px 10px;font-size:13px;line-height:1.5}
.ps-pro-widgets summary{cursor:pointer;padding:9px 6px;font-weight:600;display:list-item}
.ps-pro-widgets summary span{background:#ffe3ca;color:#673104;border-radius:5px;padding:2px 6px;margin-inline-start:5px;font-size:11px}
.ps-pro-widgets>div{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px}
.ps-pro-widgets a{display:flex;align-items:center;justify-content:center;gap:6px;text-decoration:none;color:inherit;padding:12px 3px;border:1px solid #8996a4;border-radius:6px}
.ps-pro-widgets a:hover,.ps-pro-widgets a:focus-visible{outline:2px solid #ed7421}
.ps-pro-widgets a.ps-widget-buy{background:#ff9448;color:#14243c;font-weight:700;border:0;margin-top:8px}
</style>
<?php endif; ?>
<script type="text/template" id="tmpl-pagesathi-panel-categories">
	<?php if ( pagesathi_offer_pro() ) : ?>
	<details class="ps-pro-widgets">
		<summary><?php esc_html_e( 'Pro widgets', 'pagesathi' ); ?> <span>PRO</span></summary>
		<div>
		<?php foreach ( [ __( 'Form', 'pagesathi' ), __( 'Posts', 'pagesathi' ), __( 'Slides', 'pagesathi' ), __( 'Nav Menu', 'pagesathi' ) ] as $pagesathi_plan_label ) : ?>
			<a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( PAGESATHI_PLANS_URL ); ?>" aria-label="<?php echo esc_attr( $pagesathi_plan_label . ' — PageSathi Pro' ); ?>">
				<svg width="14" height="16" viewBox="0 0 16 18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2" y="8" width="12" height="9" rx="2"/><path d="M4 8V5a4 4 0 0 1 8 0v3m-4 3v3"/></svg>
				<?php echo esc_html( $pagesathi_plan_label ); ?>
			</a>
		<?php endforeach; ?>
		</div>
		<a class="ps-widget-buy" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( PAGESATHI_PLANS_URL ); ?>"><?php esc_html_e( 'Upgrade to Pro', 'pagesathi' ); ?> ↗</a>
	</details>
	<?php endif; ?>
	<div id="pagesathi-panel-categories"></div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-element-sticky-promotion"></script>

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
		<a class="pagesathi-button go-pro" target="_blank" href="<?php echo esc_url( pagesathi_upgrade_url() ); ?>"><?php echo esc_html__( 'Upgrade Now', 'pagesathi' ); ?></a>
		<?php endif; ?>
	</div>
</script>
