<?php
namespace PageSathi;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

function echo_select_your_structure_title() {
	echo esc_html__( 'Select your structure', 'pagesathi' );
}
?>
<script type="text/template" id="tmpl-pagesathi-empty-preview">
	<div class="pagesathi-first-add">
		<div class="pagesathi-icon eicon-plus"></div>
	</div>
</script>

<script type="text/template" id="tmpl-pagesathi-add-section">
	<# if ( $e.components.get( 'document/elements' ).utils.allowAddingWidgets() ) { #>
	<div class="pagesathi-add-section-inner">
		<button type="button" class="pagesathi-add-section-close" data-tooltip="<?php echo esc_attr__( 'Close', 'pagesathi' ); ?>" aria-label="<?php echo esc_attr__( 'Close', 'pagesathi' ); ?>">
			<i class="eicon-close" aria-hidden="true"></i>
		</button>
		<?php
		$pagesathi_experiments_manager = Plugin::$instance->experiments;
		if ( $pagesathi_experiments_manager->is_feature_active( 'container' ) ) { ?>
			<button type="button" class="pagesathi-add-section-back" data-tooltip="<?php echo esc_attr__( 'Back', 'pagesathi' ); ?>" aria-label="<?php echo esc_attr__( 'Back', 'pagesathi' ); ?>">
				<i class="eicon-chevron-left" aria-hidden="true"></i>
			</button>
		<?php } ?>
		<div class="e-view pagesathi-add-new-section">
			<?php
				$pagesathi_add_container_title = esc_html__( 'Add New Container', 'pagesathi' );
				$pagesathi_add_section_title = esc_html__( 'Add New Section', 'pagesathi' );

				$pagesathi_button_title = ( $pagesathi_experiments_manager->is_feature_active( 'container' ) ) ? $pagesathi_add_container_title : $pagesathi_add_section_title;
			?>
			<button type="button" class="pagesathi-add-section-area-button pagesathi-add-section-button" data-tooltip="<?php echo esc_attr( $pagesathi_button_title ); ?>" aria-label="<?php echo esc_attr( $pagesathi_button_title ); ?>">
				<i class="eicon-plus" aria-hidden="true"></i>
			</button>
			<# if ( 'loop-item' !== pagesathi.documents.getCurrent()?.config?.type || pagesathiCommon.config.experimentalFeatures[ 'container' ] ) {
				const additionalClass = 'loop-item' === pagesathi.documents.getCurrent()?.config?.type && pagesathi.documents.getCurrent()?.config?.settings?.settings?.source?.includes( 'taxonomy' )
					? 'pagesathi-edit-hidden'
					: ''; #>
				<button type="button" class="{{ additionalClass }} pagesathi-add-section-area-button pagesathi-add-template-button" data-tooltip="<?php echo esc_attr__( 'Add Template', 'pagesathi' ); ?>" aria-label="<?php echo esc_attr__( 'Add Template', 'pagesathi' ); ?>">
					<i class="eicon-folder" aria-hidden="true"></i>
				</button>
			<# } #>
			<?php if ( current_user_can( 'manage_options' ) && 'header' !== get_post_meta( \PageSathi\Plugin::$instance->editor->get_post_id(), '_pagesathi_template_type', true ) ) : ?>
				<button type="button" class="pagesathi-add-section-area-button pagesathi-openai-trigger" aria-label="Build with PageSathi AI" data-tooltip="Build with PageSathi AI">
					<i class="eicon-ai" aria-hidden="true"></i>
				</button>
			<?php endif; ?>
			<div class="pagesathi-add-section-drag-title"><?php echo esc_html__( 'Drag widget here', 'pagesathi' ); ?></div>
		</div>
		<div class="e-view e-con-shared-styles e-con-select-type">
			<div class="e-con-select-type__title"><?php echo esc_html__( 'Which layout would you like to use?', 'pagesathi' ); ?></div>
			<div class="e-con-select-type__icons">
				<button type="button" class="e-con-select-type__icons__icon flex-preset-button">
					<svg width="85" height="85" viewBox="0 0 85 85" fill="none" xmlns="http://www.w3.org/2000/svg">
						<rect width="41.698" height="84.9997" fill="#D5DADE"/>
						<rect x="43.3018" width="41.698" height="41.6498" fill="#D5DADE"/>
						<rect x="43.3018" y="43.3506" width="41.698" height="41.6498" fill="#D5DADE"/>
					</svg>
					<div class="e-con-select-type__icons__icon__subtitle"><?php echo esc_html__( 'Flexbox', 'pagesathi' ); ?></div>
				</button>
				<button type="button" class="e-con-select-type__icons__icon grid-preset-button">
					<svg width="85" height="85" viewBox="0 0 85 85" fill="none" xmlns="http://www.w3.org/2000/svg">
						<rect x="0.5" y="0.5" width="83.9997" height="84" stroke="#9DA5AE" stroke-dasharray="2 2"/>
						<path d="M42.501 0.484375V84.6259" stroke="#9DA5AE" stroke-dasharray="1 1"/>
						<path d="M84.623 42.501L-0.00038953 42.501" stroke="#9DA5AE" stroke-dasharray="1 1"/>
					</svg>
					<div class="e-con-select-type__icons__icon__subtitle"><?php echo esc_html__( 'Grid', 'pagesathi' ); ?></div>
				</button>
			</div>
		</div>
		<div class="e-view pagesathi-select-preset">
			<div class="pagesathi-select-preset-title"><?php echo_select_your_structure_title(); ?></div>
			<div class="pagesathi-select-preset-list">
				<#
					const structures = [ 10, 20, 30, 40, 21, 22, 31, 32, 33, 50, 34, 60 ];

					structures.forEach( ( structure ) => {
						const preset = pagesathi.presetsFactory.getPresetByStructure( structure ); #>

						<button type="button" class="pagesathi-preset" data-structure="{{ structure }}">
							{{{ pagesathi.presetsFactory.getPresetSVG( preset.preset ).outerHTML }}}
						</button>
				<# } ); #>
			</div>
		</div>
		<div class="e-view e-con-select-preset e-con-select-preset-flex">
			<div class="e-con-select-preset__title"><?php echo_select_your_structure_title(); ?></div>
			<div class="e-con-select-preset__list">
				<#
					pagesathi.presetsFactory.getContainerPresets().forEach( ( preset ) => {
					#>
					<button type="button" class="e-con-preset" data-preset="{{ preset }}">
						{{{ pagesathi.presetsFactory.generateContainerPreset( preset ) }}}
					</button>
					<#
				} );
				#>
			</div>
		</div>
		<div class="e-view e-con-shared-styles e-con-select-preset-grid">
			<div class="e-con-select-preset__title"><?php echo_select_your_structure_title(); ?></div>
			<div class="e-con-select-preset__list">
				<#
					pagesathi.presetsFactory.getContainerGridPresets().forEach( ( preset ) => {
				#>
					<button type="button" class="e-con-preset" data-structure="{{ preset }}">
						{{{ pagesathi.presetsFactory.generateContainerGridPreset( preset ) }}}
					</button>
				<#
					} );
				#>
			</div>
		</div>
	</div>
	<# } #>
</script>

<script type="text/template" id="tmpl-pagesathi-tag-controls-stack-empty">
	<?php echo esc_html__( 'This tag has no settings.', 'pagesathi' ); ?>
</script>
