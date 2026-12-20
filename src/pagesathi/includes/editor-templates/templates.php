<?php
namespace PageSathi;

use PageSathi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
?>
<script type="text/template" id="tmpl-pagesathi-template-library-header-actions">
	<?php if ( User::is_current_user_can_upload_json() ) { ?>
		<button type="button" id="pagesathi-template-library-header-import" class="pagesathi-templates-modal__header__item" aria-label="<?php echo esc_attr__( 'Import Template', 'pagesathi' ); ?>">
			<i class="eicon-upload-circle-o" aria-hidden="true"></i>
			<span class="pagesathi-screen-only"><?php echo esc_html__( 'Import Template', 'pagesathi' ); ?></span>
		</button>
	<?php } ?>
	<button type="button" id="pagesathi-template-library-header-sync" class="pagesathi-templates-modal__header__item" aria-label="<?php echo esc_attr__( 'Sync Library', 'pagesathi' ); ?>">
		<i class="eicon-sync" aria-hidden="true"></i>
		<span class="pagesathi-screen-only"><?php echo esc_html__( 'Sync Library', 'pagesathi' ); ?></span>
	</button>
	<button type="button" id="pagesathi-template-library-header-save" class="pagesathi-templates-modal__header__item" aria-label="<?php echo esc_attr__( 'Save', 'pagesathi' ); ?>">
		<i class="eicon-save-o" aria-hidden="true"></i>
		<span class="pagesathi-screen-only"><?php echo esc_html__( 'Save', 'pagesathi' ); ?></span>
	</button>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-header-menu">
	<# jQuery.each( tabs, ( tab, args ) => { #>
		<button
			role="tab"
			id="tab-{{{ tab }}}"
			aria-controls="pagesathi-template-library-templates-container"
			aria-selected="false"
			tabindex="-1"
			class="pagesathi-component-tab pagesathi-template-library-menu-item"
			data-tab="{{{ tab }}}"
		>
			{{{ args.title }}}
		</button>
	<# } ); #>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-header-preview">
	<div id="pagesathi-template-library-header-preview-insert-wrapper" class="pagesathi-templates-modal__header__item">
		{{{ pagesathi.templates.layout.getTemplateActionButton( obj ) }}}
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-header-back">
	<button type="button" class="pagesathi-template-library-header-back-button" aria-label="<?php echo esc_attr__( 'Back to Library', 'pagesathi' ); ?>">
		<i class="eicon-chevron-left" aria-hidden="true"></i>
		<span><?php echo esc_html__( 'Back to Library', 'pagesathi' ); ?></span>
	</button>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-loading">
	<div class="pagesathi-loader-wrapper pagesathi-library-loader">
		<img src="<?php echo esc_url( PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg' ); ?>" width="60" height="60" alt="">
		<div class="pagesathi-editor-loader__status" role="status">
			<span class="pagesathi-editor-loader__spinner" aria-hidden="true"></span>
			<?php echo esc_html__( 'Loading library…', 'pagesathi' ); ?>
		</div>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-templates">
	<#
		var activeSource = pagesathi.templates.getFilter('source');
		/**
		* Filter template source.
		*
		* @param bool   isRemote     - If `true` the source is a remote source.
		* @param string activeSource - The current template source.
		*/
		const isRemote = pagesathi.hooks.applyFilters( 'templates/source/is-remote', activeSource === 'remote', activeSource );
	#>
	<div id="pagesathi-template-library-toolbar">
		<# if ( isRemote ) {
			var activeType = pagesathi.templates.getFilter('type');
			#>
			<div id="pagesathi-template-library-filter-toolbar-remote" class="pagesathi-template-library-filter-toolbar">
				<# if ( 'page' === activeType ) { #>
					<div id="pagesathi-template-library-order">
						<input type="radio" id="pagesathi-template-library-order-new" class="pagesathi-template-library-order-input" name="pagesathi-template-library-order" value="date">
						<label for="pagesathi-template-library-order-new" class="pagesathi-template-library-order-label"><?php echo esc_html__( 'New', 'pagesathi' ); ?></label>
						<input type="radio" id="pagesathi-template-library-order-trend" class="pagesathi-template-library-order-input" name="pagesathi-template-library-order" value="trendIndex">
						<label for="pagesathi-template-library-order-trend" class="pagesathi-template-library-order-label"><?php echo esc_html__( 'Trend', 'pagesathi' ); ?></label>
						<input type="radio" id="pagesathi-template-library-order-popular" class="pagesathi-template-library-order-input" name="pagesathi-template-library-order" value="popularityIndex">
						<label for="pagesathi-template-library-order-popular" class="pagesathi-template-library-order-label"><?php echo esc_html__( 'Popular', 'pagesathi' ); ?></label>
					</div>
				<# } else if ( 'lb' !== activeType ) {
					var config = pagesathi.templates.getConfig( activeType );
					if ( config.categories ) { #>
						<div id="pagesathi-template-library-filter">
							<select id="pagesathi-template-library-filter-subtype" class="pagesathi-template-library-filter-select" data-pagesathi-filter="subtype">
								<option></option>
								<# config.categories.forEach( function( category ) {
									var selected = category === pagesathi.templates.getFilter( 'subtype' ) ? ' selected' : '';
									#>
									<option value="{{ category }}"{{{ selected }}}>{{{ category }}}</option>
								<# } ); #>
							</select>
						</div>
					<# }
				} #>
				<div id="pagesathi-template-library-my-favorites">
					<# var checked = pagesathi.templates.getFilter( 'favorite' ) ? ' checked' : ''; #>
					<input id="pagesathi-template-library-filter-my-favorites" type="checkbox"{{{ checked }}}>
					<label id="pagesathi-template-library-filter-my-favorites-label" for="pagesathi-template-library-filter-my-favorites">
						<i class="eicon" aria-hidden="true"></i>
						<?php echo esc_html__( 'My Favorites', 'pagesathi' ); ?>
					</label>
				</div>
			</div>
		<# } else { #>
			<div id="pagesathi-template-library-filter-toolbar-local" class="pagesathi-template-library-filter-toolbar">
				<div id="pagesathi-template-library-filter">
					<div class="pagesathi-template-library-filter-select-source" role="radiogroup" aria-label="<?php echo esc_attr__( 'Template source', 'pagesathi' ); ?>">
						<div class="source-option<# if ( activeSource === 'local' ) { #> selected<# } #>" data-source="local" role="radio" aria-checked="<# if ( activeSource === 'local' ) { #>true<# } else { #>false<# } #>" tabindex="<# if ( activeSource === 'local' ) { #>0<# } else { #>-1<# } #>">
							<i class="eicon-header" aria-hidden="true"></i>
							<?php echo esc_html__( 'Site templates', 'pagesathi' ); ?>
						</div>
						
					</div>
				</div>
			</div>
			<span class="source-option-badge site-badge variant-b-only" style="display: none;">
				<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false" aria-hidden="true">
					<path d="M7.33301 9.5C8.17286 9.5 8.9784 9.83387 9.57227 10.4277C10.1661 11.0216 10.5 11.8271 10.5 12.667V14C10.5 14.2761 10.2761 14.5 10 14.5H2C1.72386 14.5 1.5 14.2761 1.5 14V12.667C1.5 11.8271 1.83387 11.0216 2.42773 10.4277C3.0216 9.83387 3.82714 9.5 4.66699 9.5H7.33301ZM11.833 9.5C12.6729 9.5 13.4784 9.83387 14.0723 10.4277C14.6661 11.0216 15 11.8271 15 12.667V14C15 14.2761 14.7761 14.5 14.5 14.5H11.5C11.7761 14.5 12 14.2761 12 14V12.667C12 11.8271 11.6661 11.0216 11.0723 10.4277C10.5178 9.87327 9.77915 9.54493 9 9.50391C9.05536 9.50099 9.11128 9.5 9.16699 9.5H11.833ZM6 1.5C6.83985 1.5 7.64539 1.83387 8.23926 2.42773C8.83302 3.02158 9.16699 3.82722 9.16699 4.66699C9.16691 5.50673 8.83305 6.31246 8.23926 6.90625C7.64541 7.50001 6.83978 7.83301 6 7.83301C5.16022 7.83301 4.35459 7.50001 3.76074 6.90625C3.16695 6.31246 2.83309 5.50673 2.83301 4.66699C2.83301 3.82722 3.16698 3.02158 3.76074 2.42773C4.35461 1.83387 5.16015 1.5 6 1.5ZM11 1.5C12.6569 1.5 14 2.84315 14 4.5C14 6.15685 12.6569 7.5 11 7.5C10.4529 7.5 9.94164 7.35059 9.5 7.09473C10.3958 6.57577 11 5.60972 11 4.5C11 3.3901 10.396 2.42319 9.5 1.9043C9.94155 1.64858 10.453 1.5 11 1.5Z" fill="#B15211" />
				</svg>
				<?php echo esc_html__( 'Anyone on this site', 'pagesathi' ); ?>
			</span>
			
		<# } #>

		<div class="pagesathi-template-library-filter-toolbar-side-actions">

			<div id="pagesathi-template-library-filter-text-wrapper">
				<label for="pagesathi-template-library-filter-text" class="pagesathi-screen-only"><?php echo esc_html__( 'Search Templates:', 'pagesathi' ); ?></label>
				<input type="search" id="pagesathi-template-library-filter-text" placeholder="<?php echo esc_attr__( 'Search', 'pagesathi' ); ?>">
				<i class="eicon-search" aria-hidden="true"></i>
			</div>
		</div>
	</div>
	<div class="pagesathi-screen-only" aria-live="polite" id="pagesathi-template-library-sort-status" aria-atomic="true"></div>
	<div class="pagesathi-screen-only" aria-live="polite" id="pagesathi-template-library-load-status" aria-atomic="true"></div>
	<# if ( 'local' === activeSource || 'cloud' === activeSource ) { #>
		<div class="toolbar-container">
				<section class="bulk-selection-action-bar" role="region" aria-label="<?php echo esc_attr__( 'Bulk actions', 'pagesathi' ); ?>">
					<button type="button" class="clear-bulk-selections" aria-label="<?php echo esc_attr__( 'Deselect all and close bulk selection', 'pagesathi' ); ?>">
						<i class="eicon-editor-close" aria-hidden="true"></i>
					</button>
					<span class="selected-count" aria-live="polite"></span>

					<button type="button" class="bulk-delete" aria-label="<?php echo esc_attr__( 'Delete selected templates', 'pagesathi' ); ?>">
						<i class="eicon-library-delete" aria-hidden="true"></i>
					</button>
				</section>
			<div id="pagesathi-template-library-navigation-container"></div>

			<# if ( 'cloud' === activeSource ) { #>
				<div class="quota-progress-container" tabindex="0" role="group" aria-label="<?php echo esc_attr__( 'Cloud library usage', 'pagesathi' ); ?>">
					<span class="quota-progress-info">
						<?php echo esc_html__( 'Usage', 'pagesathi' ); ?>
					</span>
					<div class="progress-bar-container">
						<div class="quota-progress-bar quota-progress-bar-normal" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="<?php echo esc_attr__( 'Cloud library usage', 'pagesathi' ); ?>">
							<div class="quota-progress-bar-fill"></div>
						</div>
						<span class="quota-warning"></span>
					</div>
					<div class="quota-progress-bar-value"></div>
					<span class="pagesathi-screen-only" id="pagesathi-template-library-quota-status" role="status" aria-live="polite" aria-atomic="true"></span>
				</div>
			<# } #>
		</div>
		<div id="pagesathi-template-library-order-toolbar-local">
			<div class="pagesathi-template-library-local-column-1">
				<input type="checkbox" id="bulk-select-all">
				<input type="radio" id="pagesathi-template-library-order-local-title" class="pagesathi-template-library-order-input" name="pagesathi-template-library-order-local" value="title" data-default-ordering-direction="asc">
				<label for="pagesathi-template-library-order-local-title" class="pagesathi-template-library-order-label"><?php echo esc_html__( 'Name', 'pagesathi' ); ?></label>
			</div>
			<div class="pagesathi-template-library-local-column-2">
				<input type="radio" id="pagesathi-template-library-order-local-type" class="pagesathi-template-library-order-input" name="pagesathi-template-library-order-local" value="type" data-default-ordering-direction="asc">
				<label for="pagesathi-template-library-order-local-type" class="pagesathi-template-library-order-label"><?php echo esc_html__( 'Type', 'pagesathi' ); ?></label>
			</div>
			<div class="pagesathi-template-library-local-column-3">
				<# if ( 'cloud' !== activeSource ) { #>
					<input type="radio" id="pagesathi-template-library-order-local-author" class="pagesathi-template-library-order-input" name="pagesathi-template-library-order-local" value="author" data-default-ordering-direction="asc">
				<# } #>
				<label for="pagesathi-template-library-order-local-author" class="pagesathi-template-library-order-label"><?php echo esc_html__( 'Created By', 'pagesathi' ); ?></label>
			</div>
			<div class="pagesathi-template-library-local-column-4">
				<input type="radio" id="pagesathi-template-library-order-local-date" class="pagesathi-template-library-order-input" name="pagesathi-template-library-order-local" value="date">
				<label for="pagesathi-template-library-order-local-date" class="pagesathi-template-library-order-label"><?php echo esc_html__( 'Creation Date', 'pagesathi' ); ?></label>
			</div>
			<div class="pagesathi-template-library-local-column-5">
				<div class="pagesathi-template-library-order-label"><?php echo esc_html__( 'Actions', 'pagesathi' ); ?></div>
			</div>
		</div>
	<# } #>
	<div id="pagesathi-template-library-templates-container" role="tabpanel"></div>
	<# if ( isRemote ) { #>
		<div id="pagesathi-template-library-footer-banner">
			<img class="pagesathi-info-box-icon" src="<?php
				Utils::print_unescaped_internal_string( PAGESATHI_ASSETS_URL . 'images/information.svg' );
			?>" loading="lazy" alt="" />
			<div class="pagesathi-excerpt"><?php echo esc_html__( 'Stay tuned! More awesome templates coming real soon.', 'pagesathi' ); ?></div>
		</div>
	<# } #>
	<# if ( 'cloud' === activeSource ) { #>
		<div id="pagesathi-template-library-load-more-anchor" class="pagesathi-visibility-hidden"><i class="eicon-loading eicon-animation-spin"></i></div>
	<# } #>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-navigation-container">
	<button class="pagesathi-template-library-navigation-back-button pagesathi-button e-button">
		<i class="eicon-chevron-left"></i>
		<?php echo esc_html__( 'Back', 'pagesathi' ); ?>
	</button>
	<span class="pagesathi-template-library-current-folder-title"></span>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-template-remote">
	<div class="pagesathi-template-library-template-body">
		<?php // 'lp' stands for Landing Pages Library type. ?>
		<# if ( 'page' === type || 'lp' === type ) { #>
			<div class="pagesathi-template-library-template-screenshot" style="background-image: url({{ thumbnail }});" role="img" aria-label="<?php echo esc_attr__( 'Preview of template', 'pagesathi' ); ?> {{{ title }}}"></div>
		<# } else { #>
			<img src="{{ thumbnail }}" loading="lazy" alt="<?php echo esc_attr__( 'Preview of template', 'pagesathi' ); ?> {{{ title }}}">
		<# } #>
		<div class="pagesathi-template-library-template-preview">
			<i class="eicon-zoom-in-bold" aria-hidden="true"></i>
		</div>
	</div>
	<div class="pagesathi-template-library-template-footer">
		{{{ pagesathi.templates.layout.getTemplateActionButton( obj ) }}}
		<div class="pagesathi-template-library-template-name">{{{ title }}} - {{{ type }}}</div>
		<div class="pagesathi-template-library-favorite">
			<input id="pagesathi-template-library-template-{{ template_id }}-favorite-input" class="pagesathi-template-library-template-favorite-input" type="checkbox"{{ favorite ? " checked" : "" }}>
			<label for="pagesathi-template-library-template-{{ template_id }}-favorite-input" class="pagesathi-template-library-template-favorite-label">
				<i class="eicon-heart-o" aria-hidden="true"></i>
				<span class="pagesathi-screen-only"><?php echo esc_html__( 'Favorite', 'pagesathi' ); ?></span>
			</label>
		</div>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-template-local">
	<#
		const activeSource = pagesathi.templates.getFilter('source');
		const view = pagesathi.templates.getFilter('view') ?? pagesathi.templates.getViewSelection() ?? 'list';

		if ( ( 'cloud' === activeSource && view === 'list' ) || 'local' === activeSource ) {
	#>
		<div class="pagesathi-template-library-template-name pagesathi-template-library-local-column-1">
			<input type="checkbox" class="bulk-selection-item-checkbox" data-template_id="{{ template_id }}" data-type="{{ type }}" data-status="{{ status }}" aria-label="<?php echo esc_attr__( 'Select template', 'pagesathi' ); ?> {{{ title }}}" aria-checked="false">
			<# if ( 'cloud' === activeSource ) {
				const sourceIcon = typeof subType !== 'undefined' && 'FOLDER' === subType
					? '<i class="eicon-library-folder" aria-hidden="true"></i>'
					: 'locked' === status
						? '<i class="eicon-lock-outline" aria-hidden="true" title="<?php esc_attr_e( 'Upgrade to get more storage space or delete old templates to make room.', 'pagesathi' ); ?>"></i>'
						: '<i class="eicon-global-colors" aria-hidden="true"></i>';

					print( sourceIcon );
			} #>
			<span>{{ title }}</span>
		</div>
		<div class="pagesathi-template-library-template-meta pagesathi-template-library-template-type pagesathi-template-library-local-column-2">{{{ pagesathi.translate( type ) }}}</div>
		<div class="pagesathi-template-library-template-meta pagesathi-template-library-template-author pagesathi-template-library-local-column-3">{{{ author }}}</div>
		<div class="pagesathi-template-library-template-meta pagesathi-template-library-template-date pagesathi-template-library-local-column-4">{{{ human_date }}}</div>
		<div class="pagesathi-template-library-template-controls pagesathi-template-library-local-column-5">
		<#
			const previewClass = typeof subType !== 'undefined' && 'FOLDER' !== subType
				? 'pagesathi-hidden'
				: '';
		#>
		<button type="button" class="pagesathi-template-library-template-preview pagesathi-button e-btn-txt {{{previewClass}}}">
		<#
			const actionText = typeof subType === 'undefined' || 'FOLDER' !== subType
				? '<?php echo esc_html__( 'Preview', 'pagesathi' ); ?>'
				: '<?php echo esc_html__( 'Open', 'pagesathi' ); ?>';
		#>
			<i class="eicon-preview-medium" aria-hidden="true"></i>
			<span class="pagesathi-template-library-template-control-title">{{{ actionText }}}</span>
		</button>
		<# if ( typeof subType === 'undefined' || 'FOLDER' !== subType ) { #>
		<button class="pagesathi-template-library-template-action pagesathi-template-library-template-insert pagesathi-button e-primary e-btn-txt">
			<i class="eicon-library-download" aria-hidden="true"></i>
			<span class="pagesathi-button-title"><?php echo esc_html__( 'Insert', 'pagesathi' ); ?></span>
		</button>
		<# } #>
		<button type="button" class="pagesathi-template-library-template-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="<?php echo esc_attr__( 'More actions for template', 'pagesathi' ); ?> {{{ title }}}">
			<i class="eicon-ellipsis-h" aria-hidden="true"></i>
			<span class="pagesathi-screen-only"><?php echo esc_html__( 'More actions', 'pagesathi' ); ?></span>
		</button>
		<ul class="pagesathi-template-library-template-more" role="menu" aria-label="<?php echo esc_attr__( 'More actions for template', 'pagesathi' ); ?> {{{ title }}}">

			<li role="menuitem">
				<a href="{{ export_link }}" class="pagesathi-template-library-template-export">
					<i class="eicon-library-download" aria-hidden="true"></i>
					<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Export', 'pagesathi' ); ?></span>
				</a>
			</li>
			<li role="menuitem">
				<button type="button" class="pagesathi-template-library-template-rename">
					<i class="eicon-library-edit" aria-hidden="true"></i>
					<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Rename', 'pagesathi' ); ?></span>
				</button>
			</li>
			<li role="menuitem">
				<button type="button" class="pagesathi-template-library-template-delete">
					<i class="eicon-library-delete" aria-hidden="true"></i>
					<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Delete', 'pagesathi' ); ?></span>
				</button>
			</li>
		</ul>
	</div>
	<# } else {
		if ( typeof subType !== 'undefined' && 'FOLDER' === subType ) {
	#>
		<div class="pagesathi-template-library-template-type-icon">
			<i class="eicon-library-folder-view" aria-hidden="true"></i>
			<span class="pagesathi-screen-only"><?php echo esc_html__( 'Folder', 'pagesathi' ); ?></span>
		</div>
		<div class="pagesathi-template-library-template-name">
			<span>{{ title }}</span>
		</div>
		<button type="button" class="pagesathi-template-library-template-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="<?php echo esc_attr__( 'More actions for template', 'pagesathi' ); ?> {{{ title }}}">
			<i class="eicon-ellipsis-v" aria-hidden="true"></i>
			<span class="pagesathi-screen-only"><?php echo esc_html__( 'More actions', 'pagesathi' ); ?></span>
		</button>
		<ul class="pagesathi-template-library-template-more" role="menu" aria-label="<?php echo esc_attr__( 'More actions for template', 'pagesathi' ); ?> {{{ title }}}" style="display: none;">
			<li role="menuitem">
				<a href="{{ export_link }}" class="pagesathi-template-library-template-export">
					<i class="eicon-library-download" aria-hidden="true"></i>
					<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Export', 'pagesathi' ); ?></span>
				</a>
			</li>
			<li role="menuitem">
				<button type="button" class="pagesathi-template-library-template-rename">
					<i class="eicon-library-edit" aria-hidden="true"></i>
					<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Rename', 'pagesathi' ); ?></span>
				</button>
			</li>
			<li role="menuitem">
				<button type="button" class="pagesathi-template-library-template-delete">
					<i class="eicon-library-delete" aria-hidden="true"></i>
					<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Delete', 'pagesathi' ); ?></span>
				</button>
			</li>
		</ul>
		<# } else { #>
			<#
				const imageSource = preview_url || '<?php echo esc_html( PAGESATHI_ASSETS_URL . 'images/placeholder-cloud-grid.png' ); ?>';
				const hasPreview = preview_url;
				const altText = hasPreview
					? '<?php echo esc_attr__( 'Preview of template', 'pagesathi' ); ?> {{{ title }}}'
					: '<?php echo esc_attr__( 'No preview available for template', 'pagesathi' ); ?> {{{ title }}}';
			#>
			<div class="pagesathi-template-library-template-thumbnail">
				<img src="{{{ imageSource }}}" alt="{{{ altText }}}"/>
				<div class="pagesathi-template-library-template-preview"></div>
			</div>
			<div class="pagesathi-template-library-card-footer">
				<div class="pagesathi-template-library-template-name">
					<# if ( 'locked' === status ) { #>
						<i class="eicon-lock-outline" aria-hidden="true" title="<?php esc_attr_e( 'Upgrade to get more storage space or delete old templates to make room.', 'pagesathi' ); ?>"></i>
					<# } #>
					<span>{{ title }}</span>
				</div>
				<div class="pagesathi-template-library-template-card-footer-overlay">
					<button class="pagesathi-template-library-template-action pagesathi-template-library-template-insert pagesathi-button e-primary">
						<i class="eicon-library-download" aria-hidden="true"></i>
						<span class="pagesathi-button-title"><?php echo esc_html__( 'Insert', 'pagesathi' ); ?></span>
					</button>
					<div class="pagesathi-template-library-template-card-footer-overlay-info">
						<div class="pagesathi-template-library-template-meta">{{{ author }}}</div>
						<div class="pagesathi-template-library-template-meta">{{{ human_date }}}</div>
					</div>
				</div>
				<button type="button" class="pagesathi-template-library-template-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="<?php echo esc_attr__( 'More actions for template', 'pagesathi' ); ?> {{{ title }}}">
					<i class="eicon-ellipsis-v" aria-hidden="true"></i>
					<span class="pagesathi-screen-only"><?php echo esc_html__( 'More actions', 'pagesathi' ); ?></span>
				</button>
				<ul class="pagesathi-template-library-template-more" role="menu" aria-label="<?php echo esc_attr__( 'More actions for template', 'pagesathi' ); ?> {{{ title }}}" style="display: none;">

					<li role="menuitem">
						<a href="{{ export_link }}" class="pagesathi-template-library-template-export">
							<i class="eicon-library-download" aria-hidden="true"></i>
							<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Export', 'pagesathi' ); ?></span>
						</a>
					</li>
					<li role="menuitem">
						<button type="button" class="pagesathi-template-library-template-rename">
							<i class="eicon-library-edit" aria-hidden="true"></i>
							<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Rename', 'pagesathi' ); ?></span>
						</button>
					</li>
					<li role="menuitem">
						<button type="button" class="pagesathi-template-library-template-delete">
							<i class="eicon-library-delete" aria-hidden="true"></i>
							<span class="pagesathi-template-library-template-control-title"><?php echo esc_html__( 'Delete', 'pagesathi' ); ?></span>
						</button>
					</li>
				</ul>
			</div>
	<# } } #>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-insert-button">
	<a class="pagesathi-template-library-template-action pagesathi-template-library-template-insert pagesathi-button e-primary" role="button" tabindex="0">
		<i class="eicon-library-download" aria-hidden="true"></i>
		<span class="pagesathi-button-title"><?php echo esc_html__( 'Insert', 'pagesathi' ); ?></span>
	</a>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-apply-ai-button">
	<a class="pagesathi-template-library-template-action pagesathi-template-library-template-apply-ai pagesathi-button e-primary">
		<i class="eicon-file-download" aria-hidden="true"></i>
		<span class="pagesathi-button-title"><?php echo esc_html__( 'Apply', 'pagesathi' ); ?></span>
	</a>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-insert-and-ai-variations-buttons">
	<a class="pagesathi-template-library-template-action pagesathi-template-library-template-insert pagesathi-button e-primary" role="button" tabindex="0">
		<i class="eicon-library-download" aria-hidden="true"></i>
		<span class="pagesathi-button-title"><?php echo esc_html__( 'Insert', 'pagesathi' ); ?></span>
	</a>
	<a class="pagesathi-template-library-template-action pagesathi-template-library-template-generate-variation pagesathi-button e-btn-txt e-btn-txt-border" role="button" tabindex="0">
		<i class="eicon-ai" aria-hidden="true"></i>
		<span class="pagesathi-button-title"><?php echo esc_html__( 'Generate Variations', 'pagesathi' ); ?></span>
	</a>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-upgrade-plan-button">
	<a
		class="pagesathi-template-library-template-action pagesathi-button go-pro"
		href="{{{ promotionLink }}}"
		target="_blank"
	>
		<span class="pagesathi-button-title">{{{ promotionText }}}</span>
	</a>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-save-template">
	<div class="pagesathi-template-library-blank-icon">
		<#
			const templateIcon = typeof icon === 'undefined' ? '<i class="eicon-library-upload" aria-hidden="true"></i>' : icon;
			print( templateIcon );
		#>
		<span class="pagesathi-screen-only"><?php echo esc_html__( 'Save', 'pagesathi' ); ?></span>
	</div>
	<div class="pagesathi-template-library-blank-title">{{{ title }}}</div>
	<div class="pagesathi-template-library-blank-message">{{{ description }}}</div>
	<form id="pagesathi-template-library-save-template-form">
		<input type="hidden" name="post_id" value="<?php echo esc_attr( get_the_ID() ); ?>">
		<input id="pagesathi-template-library-save-template-name" name="title" placeholder="<?php echo esc_attr__( 'Enter Template Name', 'pagesathi' ); ?>" required>
		<button id="pagesathi-template-library-save-template-submit" class="pagesathi-button e-primary">
			<span class="pagesathi-state-icon">
				<i class="eicon-loading eicon-animation-spin" aria-hidden="true"></i>
			</span>
			<?php echo esc_html__( 'Save', 'pagesathi' ); ?>
		</button>
	</form>
	<div class="pagesathi-template-library-blank-footer">
		<?php echo esc_html__( 'Learn more about the', 'pagesathi' ); ?>
		<a class="pagesathi-template-library-blank-footer-link" href="<?php echo esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ); ?>" target="_blank"><?php echo esc_html__( 'Template Library', 'pagesathi' ); ?></a>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-save-template-variant-b">
	<div class="pagesathi-template-library-blank-icon">
		<#
			const templateIcon = typeof icon === 'undefined' ? '<i class="eicon-library-upload" aria-hidden="true"></i>' : icon;
			print( templateIcon );
		#>
		<span class="pagesathi-screen-only"><?php echo esc_html__( 'Save', 'pagesathi' ); ?></span>
	</div>
	<div class="pagesathi-template-library-blank-title">{{{ title }}}</div>
	<div class="pagesathi-template-library-blank-message">{{{ description }}}</div>
	<form id="pagesathi-template-library-save-template-form">
		<input type="hidden" name="post_id" value="<?php echo esc_attr( get_the_ID() ); ?>">
		<input id="pagesathi-template-library-save-template-name" name="title" placeholder="<?php echo esc_attr__( 'Enter Template Name', 'pagesathi' ); ?>" required>
		<button id="pagesathi-template-library-save-template-submit" class="pagesathi-button e-primary">
			<span class="pagesathi-state-icon">
				<i class="eicon-loading eicon-animation-spin" aria-hidden="true"></i>
			</span>
			<?php echo esc_html__( 'Save', 'pagesathi' ); ?>
		</button>
	</form>
	<div class="pagesathi-template-library-blank-footer">
		<?php echo esc_html__( 'Learn more about the', 'pagesathi' ); ?>
		<a class="pagesathi-template-library-blank-footer-link" href="<?php echo esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ); ?>" target="_blank"><?php echo esc_html__( 'Template Library', 'pagesathi' ); ?></a>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-import">
	<form id="pagesathi-template-library-import-form">
		<div class="pagesathi-template-library-blank-icon">
			<i class="eicon-library-upload" aria-hidden="true"></i>
		</div>
		<div class="pagesathi-template-library-blank-title"><?php echo esc_html__( 'Import Template to Your Library', 'pagesathi' ); ?></div>
		<div class="pagesathi-template-library-blank-message"><?php echo esc_html__( 'Drag & drop your .JSON or .zip template file', 'pagesathi' ); ?></div>
		<div id="pagesathi-template-library-import-form-or"><?php echo esc_html__( 'or', 'pagesathi' ); ?></div>
		<label for="pagesathi-template-library-import-form-input" id="pagesathi-template-library-import-form-label" class="pagesathi-button e-primary"><?php echo esc_html__( 'Select File', 'pagesathi' ); ?></label>
		<input id="pagesathi-template-library-import-form-input" type="file" name="file" accept=".json,.zip" required/>
		<div class="pagesathi-template-library-blank-footer">
			<?php echo esc_html__( 'Learn more about the', 'pagesathi' ); ?>
			<a class="pagesathi-template-library-blank-footer-link" href="<?php echo esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ); ?>" target="_blank"><?php echo esc_html__( 'Template Library', 'pagesathi' ); ?></a>
		</div>
	</form>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-templates-empty">
	<div class="pagesathi-template-library-blank-icon"></div>
	<div class="pagesathi-template-library-blank-title"></div>
	<div class="pagesathi-template-library-blank-message"></div>

	<div class="pagesathi-template-library-cloud-empty__button"></div>

	<div class="pagesathi-template-library-blank-footer">
		<?php echo esc_html__( 'Learn more about the', 'pagesathi' ); ?>
		<a class="pagesathi-template-library-blank-footer-link" href="<?php echo esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ); ?>" target="_blank"><?php echo esc_html__( 'Template Library', 'pagesathi' ); ?></a>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-template-library-preview">
	<iframe></iframe>
</script>

<?php $pagesathi_library_actor = Plugin::$instance->common->get_component( 'connect' )->get_app( 'library' ); ?>
<?php if ( $pagesathi_library_actor ) : ?>
<script type="text/template" id="tmpl-pagesathi-template-library-connect">
	<div id="pagesathi-template-library-connect-logo" class="e-logo-wrapper">
		<i class="pagesathi-brand-icon" aria-hidden="true"></i>
	</div>
	<div class="pagesathi-template-library-blank-title">
		{{{ title }}}
	</div>
	<div class="pagesathi-template-library-blank-message">
		{{{ message }}}
	</div>
		<?php
		$pagesathi_url = $pagesathi_library_actor->get_admin_url( 'authorize', [
			'utm_source' => 'template-library',
			'utm_medium' => 'wp-dash',
			'utm_campaign' => 'library-connect',
			'utm_content' => '%%template_type%%', // will be replaced in the frontend
		] );
		?>
	<a id="pagesathi-template-library-connect__button" class="pagesathi-button e-primary" href="<?php echo esc_url( $pagesathi_url ); ?>">
		{{{ button }}}
	</a>
	<?php
	$pagesathi_base_images_url = $this->get_assets_base_url() . '/assets/images/library-connect/';

	$pagesathi_images = [ 'left-1', 'left-2', 'right-1', 'right-2' ];

	foreach ( $pagesathi_images as $pagesathi_image ) : ?>
		<img id="pagesathi-template-library-connect__background-image-<?php Utils::print_unescaped_internal_string( $pagesathi_image ); ?>" class="pagesathi-template-library-connect__background-image" src="<?php Utils::print_unescaped_internal_string( $pagesathi_base_images_url . $pagesathi_image ); ?>.png" draggable="false" loading="lazy" />
	<?php endforeach; ?>
</script>

<?php endif; ?>

<script type="text/template" id="tmpl-pagesathi-template-library-connect-states">
	<#
		const activeSource = pagesathi.templates.getFilter( 'source' );
	#>
	<div id="pagesathi-template-library-filter-toolbar-local" class="pagesathi-template-library-filter-toolbar" style="padding-block-end:80px;">
		<div id="pagesathi-template-library-filter">
			<div class="pagesathi-template-library-filter-select-source" role="radiogroup" aria-label="<?php echo esc_attr__( 'Template source', 'pagesathi' ); ?>">
				<div class="source-option<# if ( activeSource === 'local' ) { #> selected<# } #>" data-source="local" role="radio" aria-checked="<# if ( activeSource === 'local' ) { #>true<# } else { #>false<# } #>" tabindex="<# if ( activeSource === 'local' ) { #>0<# } else { #>-1<# } #>">
					<i class="eicon-header" aria-hidden="true"></i>
					<?php echo esc_html__( 'Site templates', 'pagesathi' ); ?>
				</div>
				
			</div>
		</div>
		<div class="pagesathi-template-library-connect-states-badge">
			
		</div>
	</div>
	<div class="pagesathi-template-library-blank-icon"></div>
	<div class="pagesathi-template-library-blank-title"></div>
	<div class="pagesathi-template-library-blank-message"></div>

	<div class="pagesathi-template-library-cloud-empty__button"></div>
</script>

<script type="text/template" id="tmpl-pagesathi-global-styles-dialog">
	<div class="pagesathi-global-styles-dialog">
		<div class="pagesathi-global-styles-dialog__header">
			<h2><?php echo esc_html__( 'Choose how to apply styles', 'pagesathi' ); ?></h2>
			<p><?php echo esc_html__( 'This affects page settings, classes, and variables.', 'pagesathi' ); ?></p>
		</div>
		<div class="pagesathi-global-styles-dialog__options">
			<label class="pagesathi-global-styles-dialog__radio-card">
				<input type="radio" name="pagesathi-global-styles-mode" id="pagesathi-global-styles-match" value="match_site" checked>
				<div class="pagesathi-global-styles-dialog__radio-card-content">
					<div class="pagesathi-global-styles-dialog__radio-label"><?php echo esc_html__( 'Use this site’s style', 'pagesathi' ); ?></div>
					<div class="pagesathi-global-styles-dialog__radio-description">
						<?php echo esc_html__( 'Apply your site styles to the imported template.', 'pagesathi' ); ?>
					</div>
				</div>
			</label>
			<label class="pagesathi-global-styles-dialog__radio-card pagesathi-global-styles-dialog__radio-card--keep">
				<input type="radio" name="pagesathi-global-styles-mode" id="pagesathi-global-styles-keep" value="keep">
				<div class="pagesathi-global-styles-dialog__radio-card-content">
					<div class="pagesathi-global-styles-dialog__radio-label"><?php echo esc_html__( 'Keep the template styles', 'pagesathi' ); ?></div>
					<div class="pagesathi-global-styles-dialog__radio-description">
						<?php echo esc_html__( 'The template will keep its original design.', 'pagesathi' ); ?>
					</div>
				</div>
			</label>
			<div class="pagesathi-global-styles-dialog__checkbox-container" style="display: none;">
				<label class="pagesathi-global-styles-dialog__checkbox-option">
					<input type="checkbox" id="pagesathi-global-styles-create" checked>
					<span class="pagesathi-global-styles-dialog__checkbox-label">
						<?php echo esc_html__( 'Add the template’s classes and variables to my site.', 'pagesathi' ); ?>
						<a href="<?php echo esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Learn more', 'pagesathi' ); ?></a>
					</span>
				</label>
			</div>
		</div>
		<div class="pagesathi-global-styles-dialog__footer">
			<button type="button" class="pagesathi-global-styles-dialog__button-cancel" id="pagesathi-global-styles-cancel"><?php echo esc_html__( 'Cancel', 'pagesathi' ); ?></button>
			<button type="button" class="pagesathi-global-styles-dialog__button-insert" id="pagesathi-global-styles-insert"><?php echo esc_html__( 'Insert', 'pagesathi' ); ?></button>
		</div>
	</div>
</script>
