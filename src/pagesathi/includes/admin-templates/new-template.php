<?php
namespace PageSathi;

use PageSathi\Core\Base\Document;
use PageSathi\TemplateLibrary\Forms\New_Template_Form;
use PageSathi\TemplateLibrary\Source_Local;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
$pagesathi_new_template_control_form = new New_Template_Form( [ 'id' => 'form' ] );
$pagesathi_document_types = Plugin::$instance->documents->get_document_types();

$pagesathi_types = [];
$pagesathi_lock_configs = [];

$pagesathi_selected = get_query_var( Source_Local::TAXONOMY_TYPE_SLUG );

foreach ( $pagesathi_document_types as $pagesathi_document_type ) {
	if ( $pagesathi_document_type::get_property( 'show_in_library' ) ) {
		/**
		 * @var Document $pagesathi_instance
		 */
		$pagesathi_instance = new $pagesathi_document_type();
		$pagesathi_lock_behavior = $pagesathi_document_type::get_lock_behavior_v2();

		$pagesathi_types[ $pagesathi_instance->get_name() ] = $pagesathi_document_type::get_title();
		$pagesathi_lock_configs[ $pagesathi_instance->get_name() ] = empty( $pagesathi_lock_behavior )
			? (object) []
			: $pagesathi_lock_behavior->get_config();
	}
}

/**
 * Create new template library dialog types.
 *
 * Filters the dialog types when printing new template dialog.
 *
 * @since 2.0.0
 *
 * @param array    $types          Types data.
 * @param Document $document_types Document types.
 */
$pagesathi_types = apply_filters( 'pagesathi/template-library/create_new_dialog_types', $pagesathi_types, $pagesathi_document_types );
ksort( $pagesathi_types );

?>
<script type="text/template" id="tmpl-pagesathi-new-template">
	<div id="pagesathi-new-template__description">
		<div id="pagesathi-new-template__description__title"><?php
			printf(
				/* translators: %1$s Span open tag, %2$s: Span close tag. */
				esc_html__( 'Templates Help You %1$sWork Efficiently%2$s', 'pagesathi' ),
				'<span>',
				'</span>'
			);
			?></div>
		<div id="pagesathi-new-template__description__content"><?php echo esc_html__( 'Use templates to create the different pieces of your site, and reuse them with one click whenever needed.', 'pagesathi' ); ?></div>
	</div>
	<form id="pagesathi-new-template__form" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
		<input type="hidden" name="post_type" value="<?php echo esc_attr( Source_Local::CPT ); ?>">
		<input type="hidden" name="action" value="pagesathi_new_post">
		<?php // PHPCS - a nonce doesn't have to be escaped. ?>
		<input type="hidden" name="_wpnonce" value="<?php echo wp_create_nonce( 'pagesathi_action_new_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
		<div id="pagesathi-new-template__form__title"><?php echo esc_html__( 'Choose Template Type', 'pagesathi' ); ?></div>
		<div id="pagesathi-new-template__form__template-type__wrapper" class="pagesathi-form-field">
			<label for="pagesathi-new-template__form__template-type" class="pagesathi-form-field__label"><?php echo esc_html__( 'Select the type of template you want to work on', 'pagesathi' ); ?></label>
			<div class="pagesathi-form-field__select__wrapper">
				<?php // Badge will be filled from js. ?>
				<span id="pagesathi-new-template__form__template-type-badge" class="e-hidden">
					<i id="pagesathi-new-template__form__template-type-badge__icon"></i>
					<span id="pagesathi-new-template__form__template-type-badge__text"></span>
				</span>

				<select id="pagesathi-new-template__form__template-type" class="pagesathi-form-field__select" name="template_type" required>
					<option value=""><?php echo esc_html__( 'Select', 'pagesathi' ); ?>...</option>
					<?php
					foreach ( $pagesathi_types as $pagesathi_value => $pagesathi_type_title ) {
						printf(
							'<option value="%1$s" data-lock=\'%2$s\' %3$s>%4$s</option>',
							esc_attr( $pagesathi_value ),
							esc_attr( wp_json_encode( $pagesathi_lock_configs[ $pagesathi_value ] ?? (object) [] ) ),
							selected( $pagesathi_selected, $pagesathi_value, false ),
							esc_html( $pagesathi_type_title )
						);
					}
					?>
				</select>
			</div>
		</div>
		<?php
		/**
		 * Template library dialog fields.
		 *
		 * Fires after PageSathi template library dialog fields are displayed.
		 *
		 * @since 2.0.0
		 */
		do_action( 'pagesathi/template-library/create_new_dialog_fields', $pagesathi_new_template_control_form );

		$pagesathi_additional_controls = $pagesathi_new_template_control_form->get_controls();
		if ( $pagesathi_additional_controls ) {
			wp_add_inline_script( 'pagesathi-admin', 'const pagesathi_new_template_form_controls = ' . wp_json_encode( $pagesathi_additional_controls ) . ';' );
			$pagesathi_new_template_control_form->render();
		}
		?>

		<div id="pagesathi-new-template__form__post-title__wrapper" class="pagesathi-form-field">
			<label for="pagesathi-new-template__form__post-title" class="pagesathi-form-field__label">
				<?php echo esc_html__( 'Name your template', 'pagesathi' ); ?>
			</label>
			<div class="pagesathi-form-field__text__wrapper">
				<input type="text" placeholder="<?php echo esc_attr__( 'Enter template name (optional)', 'pagesathi' ); ?>" id="pagesathi-new-template__form__post-title" class="pagesathi-form-field__text" name="post_data[post_title]">
			</div>
		</div>
		<button id="pagesathi-new-template__form__submit" class="pagesathi-button e-primary"><?php echo esc_html__( 'Create Template', 'pagesathi' ); ?></button>
		<a id="pagesathi-new-template__form__lock_button" class="pagesathi-button e-accent e-hidden" target="_blank"><?php // Will be filled from js. ?></a>
	</form>
</script>
