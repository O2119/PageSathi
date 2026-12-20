<?php
namespace PageSathi;

use PageSathi\Modules\FloatingButtons\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

?>
<script type="text/template" id="tmpl-pagesathi-new-floating-elements">
	<div id="pagesathi-new-floating-elements__description">
		<div id="pagesathi-new-floating-elements__description__title"><?php
			printf(
				/* translators: %1$s Span open tag, %2$s: Span close tag. */
				esc_html__( 'Floating Elements Help You %1$sWork Efficiently%2$s', 'pagesathi' ),
				'<span>',
				'</span>'
			);
			?></div>
		<div id="pagesathi-new-floating-elements__description__content"><?php echo esc_html__( 'Use floating elements to engage your visitors and increase conversions.', 'pagesathi' ); ?></div>
	</div>
	<form id="pagesathi-new-floating-elements__form" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
		<input type="hidden" name="post_type" value="<?php echo esc_attr( Module::CPT_FLOATING_BUTTONS ); ?>">
		<input type="hidden" name="template_type" value="<?php echo esc_attr( Module::FLOATING_BUTTONS_DOCUMENT_TYPE ); ?>">
		<input type="hidden" name="action" value="pagesathi_new_post">
		<?php // PHPCS - a nonce doesn't have to be escaped. ?>
		<input type="hidden" name="_wpnonce" value="<?php echo wp_create_nonce( 'pagesathi_action_new_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
		<div id="pagesathi-new-template__form___pagesathi_source__wrapper" class="pagesathi-form-field">
			<label for="pagesathi-new-template__form___pagesathi_source" class="pagesathi-form-field__label">
				<?php echo esc_html__( 'Choose Floating Element', 'pagesathi' ); ?>
			</label>
			<div class="pagesathi-form-field__select__wrapper">
				<select id="pagesathi-new-template__form___pagesathi_source" class="pagesathi-form-field__select" name="meta[<?php echo esc_attr( Module::FLOATING_ELEMENTS_TYPE_META_KEY ); ?>]">
					<?php foreach ( Module::get_floating_elements_types() as $pagesathi_key => $pagesathi_value ) : ?>
						<option value="<?php echo esc_attr( $pagesathi_key ); ?>"><?php echo esc_html( $pagesathi_value ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>

		<div id="pagesathi-new-floating-elements__form__post-title__wrapper" class="pagesathi-form-field">
			<label for="pagesathi-new-floating-elements__form__post-title" class="pagesathi-form-field__label">
				<?php echo esc_html__( 'Name your template', 'pagesathi' ); ?>
			</label>
			<div class="pagesathi-form-field__text__wrapper">
				<input type="text" placeholder="<?php echo esc_attr__( 'Enter template name (optional)', 'pagesathi' ); ?>" id="pagesathi-new-floating-elements__form__post-title" class="pagesathi-form-field__text" name="post_data[post_title]">
			</div>
		</div>
		<button id="pagesathi-new-floating-elements__form__submit" class="pagesathi-button e-primary"><?php echo esc_html__( 'Create Floating Element', 'pagesathi' ); ?></button>
	</form>
</script>
