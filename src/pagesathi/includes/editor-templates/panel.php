<?php
namespace PageSathi;

use PageSathi\Modules\Promotions\Sticky_Panel_Promotion;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$pagesathi_show_editing_panel_sticky_promotion = ! Utils::has_pro();
$pagesathi_editing_panel_sticky_promotion = $pagesathi_show_editing_panel_sticky_promotion ? Sticky_Panel_Promotion::get_promotion_for_editor() : [];
?>
<script type="text/template" id="tmpl-pagesathi-panel">
	<div id="pagesathi-panel-state-loading">
		<i class="eicon-loading eicon-animation-spin"></i>
	</div>
	<header id="pagesathi-panel-header-wrapper"></header>
	<main id="pagesathi-panel-content-wrapper"></main>
	<footer id="pagesathi-panel-footer" class="pagesathi-panel-footer-back-compat-wrapper" hidden></footer>
	<div id="pagesathi-mode-switcher"></div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-footer-back-compat">
	<button type="button" class="pagesathi-panel-footer-back-compat-preview" tabindex="-1" hidden></button>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-menu">
	<div id="pagesathi-panel-page-menu-content"></div>
	<# if ( pagesathi.config.document.panel.needHelpUrl ) { #>
	<div id="pagesathi-panel__editor__help">
		<a id="pagesathi-panel__editor__help__link" href="{{{ pagesathi.config.document.panel.needHelpUrl }}}" target="_blank">
			<?php echo esc_html__( 'Need Help', 'pagesathi' ); ?>
			<i class="eicon-help-o" aria-hidden="true"></i>
		</a>
	</div>
	<# } #>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-menu-group">
	<div class="pagesathi-panel-menu-group-title">{{{ title }}}</div>
	<div class="pagesathi-panel-menu-items"></div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-menu-item">
	<div class="pagesathi-panel-menu-item-icon">
		<i class="{{ icon }}"></i>
	</div>
	<# if ( 'undefined' === typeof type || 'link' !== type ) { #>
		<div class="pagesathi-panel-menu-item-title">{{{ title }}}</div>
	<# } else {
		let target = ( 'undefined' !== typeof newTab && newTab ) ? '_blank' : '_self';
	#>
		<a href="{{ link }}" target="{{ target }}"><div class="pagesathi-panel-menu-item-title">{{{ title }}}</div></a>
	<# } #>
</script>

<script type="text/template" id="tmpl-pagesathi-exit-dialog">
	<div><?php echo esc_html__( 'Now you can choose where you want to go on the site from the following options', 'pagesathi' ); ?></div>
	<div>
		<?php printf(
			/* translators: 1: Opening HTML <a> tag, 2: closing HTML <a> tag. */
			esc_html__( 'Any time you can change the settings in %1$sUser Preferences%2$s', 'pagesathi' ),
			'<a id="user-preferences">',
			'</a>'
		); ?>
	</div>
	<select id="exit-to-preferences"></select> <!--  Adding options by JS  -->
</script>

<script type="text/template" id="tmpl-pagesathi-panel-header">
	<button id="pagesathi-panel-header-menu-button" class="pagesathi-header-button" aria-label="<?php echo esc_attr__( 'Menu', 'pagesathi' ); ?>">
		<i class="pagesathi-icon eicon-menu-bar tooltip-target" aria-hidden="true" data-tooltip="<?php echo esc_attr__( 'Menu', 'pagesathi' ); ?>"></i>
	</button>
	<h2 id="pagesathi-panel-header-title"></h2>
	<# const extraClass = $e.components.get( 'document/elements' ).utils.allowAddingWidgets() ? '' : 'pagesathi-visibility-hidden'; #>
	<button id="pagesathi-panel-header-add-button" class="pagesathi-header-button {{{ extraClass }}}" aria-label="<?php echo esc_attr__( 'Widgets Panel', 'pagesathi' ); ?>">
		<i class="pagesathi-icon eicon-apps tooltip-target" aria-hidden="true" data-tooltip="<?php echo esc_attr__( 'Widgets Panel', 'pagesathi' ); ?>"></i>
	</button>
</script>

<script type="text/template" id="tmpl-pagesathi-mode-switcher-content">
	<label for="pagesathi-mode-switcher-preview-input" id="pagesathi-mode-switcher-preview" title="<?php echo esc_attr__( 'Hide Panel', 'pagesathi' ); ?>">
		<i class="eicon eicon-angle-left" aria-hidden="true" tabindex="0"></i>
		<span class="pagesathi-screen-only"><?php echo esc_html__( 'Hide Panel', 'pagesathi' ); ?></span>
	</label>
	<input id="pagesathi-mode-switcher-preview-input" type="checkbox">
</script>

<script type="text/template" id="tmpl-editor-content">
	<# _.each( elementData.psInspector?.legacyTabs || [], function( tabSlug ) { $e.bc.ensureTab( 'panel/editor', tabSlug ); } ); #>
	<div class="pagesathi-panel-navigation">
		<# _.each( elementData.tabs_controls, function( tabTitle, tabSlug ) {
			if ( 'content' !== tabSlug && ! pagesathi.userCan( 'design' ) ) {
				return;
			}
			$e.bc.ensureTab( 'panel/editor', tabSlug );
			#>
			<button class="pagesathi-component-tab pagesathi-panel-navigation-tab pagesathi-tab-control-{{ tabSlug }}" data-tab="{{ tabSlug }}">
				<span>{{{ tabTitle }}}</span>
			</button>
		<# } ); #>
	</div>
	<# if ( elementData.reload_preview ) { #>
		<div class="pagesathi-update-preview">
			<div class="pagesathi-update-preview-title"><?php echo esc_html__( 'Update changes to page', 'pagesathi' ); ?></div>
			<div class="pagesathi-update-preview-button-wrapper">
				<button class="pagesathi-update-preview-button pagesathi-button"><?php echo esc_html__( 'Apply', 'pagesathi' ); ?></button>
			</div>
		</div>
	<# } #>
	<div id="pagesathi-controls"></div>
	<# if ( elementData.help_url ) { #>
		<div id="pagesathi-panel__editor__help">
			<a id="pagesathi-panel__editor__help__link" href="{{ elementData.help_url }}" target="_blank">
				<?php echo esc_html__( 'Need Help', 'pagesathi' ); ?>
				<i class="eicon-help-o" aria-hidden="true"></i>
			</a>
		</div>
	<# } #>

	<# if ( elementData.upsale_data && elementData.upsale_data.condition ) { #>
	<div class="pagesathi-info-box pagesathi-info-box--upsale">
		<# if ( elementData.upsale_data.image ) { #>
		<img class="pagesathi-info-box-icon" src="{{ elementData.upsale_data.image }}" loading="lazy" alt="{{ elementData.upsale_data.image_alt }}" />
		<# } #>
		<# if ( elementData.upsale_data.title ) { #>
		<div class="pagesathi-info-box-title">{{{ elementData.upsale_data.title }}}</div>
		<# } #>
		<# if ( elementData.upsale_data.description ) { #>
		<div class="pagesathi-info-box-message">{{{ elementData.upsale_data.description }}}</div>
		<# } #>
		<# if ( elementData.upsale_data.upgrade_url && elementData.upsale_data.upgrade_text ) { #>
		<a class="pagesathi-button go-pro" href="{{ elementData.upsale_data.upgrade_url }}" target="_blank">{{{ elementData.upsale_data.upgrade_text }}}</a>
		<# } #>
	</div>
	<# } #>
	<?php if ( $pagesathi_show_editing_panel_sticky_promotion ) : ?>
	<div class="pagesathi-panel-editor-sticky-promotion">
		<div class="pagesathi-get-pro-sticky-message">
			<?php echo esc_html( $pagesathi_editing_panel_sticky_promotion['message'] ); ?>
			<a target="_blank" href="<?php echo esc_url( $pagesathi_editing_panel_sticky_promotion['url'] ); ?>"><?php echo esc_html( $pagesathi_editing_panel_sticky_promotion['button_text'] ); ?></a>
		</div>
	</div>
	<?php endif; ?>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-schemes-disabled">
	<img class="pagesathi-info-box-icon" src="<?php Utils::print_unescaped_internal_string( PAGESATHI_ASSETS_URL . 'images/information.svg' ); ?>" loading="lazy" alt="<?php echo esc_attr__( 'PageSathi', 'pagesathi' ); ?>" />
	<div class="pagesathi-info-box-title">{{{ '<?php echo esc_html__( '%s are disabled', 'pagesathi' ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment ?>'.replace( '%s', disabledTitle ) }}}</div>
	<div class="pagesathi-info-box-message"><?php
		printf(
			/* translators: %1$s Link open tag, %2$s: Link close tag. */
			esc_html__( 'You can enable it from the %1$sPageSathi settings page%2$s.', 'pagesathi' ),
			'<a href="' . esc_url( Settings::get_settings_tab_url( Settings::TAB_GENERAL ) ) . '" target="_blank">',
			'</a>'
		);
		?></div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-scheme-color-item">
	<div class="pagesathi-panel-scheme-color-picker-placeholder"></div>
	<div class="pagesathi-panel-scheme-color-title">{{{ title }}}</div>
</script>

<script type="text/template" id="tmpl-pagesathi-panel-scheme-typography-item">
	<div class="pagesathi-panel-heading">
		<div class="pagesathi-panel-heading-toggle">
			<i class="eicon-caret-right" aria-hidden="true"></i>
		</div>
		<div class="pagesathi-panel-heading-title">{{{ title }}}</div>
	</div>
	<div class="pagesathi-panel-scheme-typography-items pagesathi-panel-box-content">
		<?php
		$pagesathi_scheme_fields_keys = Group_Control_Typography::get_scheme_fields_keys();

		$pagesathi_typography_group = Plugin::$instance->controls_manager->get_control_groups( 'typography' );
		$pagesathi_typography_fields = $pagesathi_typography_group->get_fields();

		$pagesathi_scheme_fields = array_intersect_key( $pagesathi_typography_fields, array_flip( $pagesathi_scheme_fields_keys ) );

		foreach ( $pagesathi_scheme_fields as $pagesathi_option_name => $pagesathi_option ) :
			?>
			<div class="pagesathi-panel-scheme-typography-item pagesathi-control pagesathi-control-type-select">
				<div class="pagesathi-panel-scheme-item-title pagesathi-control-title"><?php echo esc_html( $pagesathi_option['label'] ); ?></div>
				<div class="pagesathi-panel-scheme-typography-item-value pagesathi-control-input-wrapper">
					<?php if ( 'select' === $pagesathi_option['type'] ) : ?>
						<select name="<?php echo esc_attr( $pagesathi_option_name ); ?>" class="pagesathi-panel-scheme-typography-item-field">
							<?php foreach ( $pagesathi_option['options'] as $pagesathi_field_key => $pagesathi_field_value ) : ?>
								<option value="<?php echo esc_attr( $pagesathi_field_key ); ?>"><?php echo esc_html( $pagesathi_field_value ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php elseif ( 'font' === $pagesathi_option['type'] ) : ?>
						<select name="<?php echo esc_attr( $pagesathi_option_name ); ?>" class="pagesathi-panel-scheme-typography-item-field">
							<option value=""><?php echo esc_html__( 'Default', 'pagesathi' ); ?></option>
							<?php foreach ( Fonts::get_font_groups() as $pagesathi_group_type => $pagesathi_group_label ) : ?>
								<optgroup label="<?php echo esc_attr( $pagesathi_group_label ); ?>">
									<?php foreach ( Fonts::get_fonts_by_groups( [ $pagesathi_group_type ] ) as $pagesathi_font_title => $pagesathi_font_type ) : ?>
										<option value="<?php echo esc_attr( $pagesathi_font_title ); ?>"><?php echo esc_html( $pagesathi_font_title ); ?></option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
					<?php elseif ( 'text' === $pagesathi_option['type'] ) : ?>
						<input name="<?php echo esc_attr( $pagesathi_option_name ); ?>" class="pagesathi-panel-scheme-typography-item-field" />
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-control-responsive-switchers">
	<div class="pagesathi-control-responsive-switchers">
		<div class="pagesathi-control-responsive-switchers__holder">
		<#
			const activeBreakpoints = pagesathi.config.responsive.activeBreakpoints,
				devicesForDisplay = pagesathi.breakpoints.getActiveBreakpointsList( { largeToSmall: true, withDesktop: true } );

			var devices = responsive.devices || devicesForDisplay;

			_.each( devices, function( device ) {
				// The 'Desktop' label is made accessible via the global config because it needs to be translated.
				var deviceLabel = 'desktop' === device ? '<?php esc_html_e( 'Desktop', 'pagesathi' ); ?>' : activeBreakpoints[ device ].label,
					tooltipDir = "<?php echo is_rtl() ? 'e' : 'w'; ?>";
			#>
				<button class="pagesathi-responsive-switcher tooltip-target pagesathi-responsive-switcher-{{ device }}" data-device="{{ device }}" data-tooltip="{{ deviceLabel }}" data-tooltip-pos="{{ tooltipDir }}" aria-label="{{ deviceLabel }}">
					<i class="{{ pagesathi.config.responsive.icons_map[ device ] }}" aria-hidden="true"></i>
				</button>
			<# } );
		#>
		</div>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-control-dynamic-switcher">
	<button class="pagesathi-control-dynamic-switcher pagesathi-control-unit-1" data-tooltip="<?php echo esc_attr__( 'Dynamic Tags', 'pagesathi' ); ?>" aria-label="<?php echo esc_attr__( 'Dynamic Tags', 'pagesathi' ); ?>">
		<i class="eicon-database" aria-hidden="true"></i>
	</button>
</script>

<script type="text/template" id="tmpl-pagesathi-control-element-color-picker">
	<button class="pagesathi-control-element-color-picker e-control-tool" data-tooltip="<?php echo esc_attr__( 'Color Sampler', 'pagesathi' ); ?>" aria-label="<?php echo esc_attr__( 'Color Sampler', 'pagesathi' ); ?>">
		<i class="eicon-eyedropper" aria-hidden="true"></i>
	</button>
</script>

<script type="text/template" id="tmpl-pagesathi-control-dynamic-cover">
	<div class="pagesathi-dynamic-cover__settings">
		<i class="eicon-{{ hasSettings ? 'wrench' : 'database' }}"></i>
	</div>
	<div class="pagesathi-dynamic-cover__title" title="{{{ title + ' ' + content }}}">{{{ title + ' ' + content }}}</div>
	<# if ( isRemovable ) { #>
		<div class="pagesathi-dynamic-cover__remove">
			<i class="eicon-close-circle"></i>
		</div>
	<# } #>
</script>

<script type="text/template" id="tmpl-pagesathi-dynamic-tags-promo">
	<div class="pagesathi-tags-list__teaser">
		<div class="pagesathi-tags-list__group-title pagesathi-tags-list__teaser-title">
			<i class="eicon-info-circle"></i><?php echo esc_html__( 'PageSathi Dynamic Content', 'pagesathi' ); ?>
		</div>
		<div class="pagesathi-tags-list__teaser-text">
			<?php echo esc_html__( 'You’re missing out!', 'pagesathi' ); ?><br />
			<?php echo esc_html__( 'Get more dynamic capabilities by incorporating dozens of PageSathi\'s native dynamic tags.', 'pagesathi' ); ?>
			<a href="{{{ promotionUrl }}}" class="pagesathi-tags-list__teaser-link" target="_blank">
				<?php echo esc_html__( 'Upgrade', 'pagesathi' ); ?>
			</a>
		</div>
	</div>
</script>
