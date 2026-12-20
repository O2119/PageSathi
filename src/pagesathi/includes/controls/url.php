<?php
namespace PageSathi;

use PageSathi\Modules\DynamicTags\Module as TagsModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi URL control.
 *
 * A base control for creating url control. Displays a URL input with the
 * ability to set the target of the link to `_blank` to open in a new tab.
 *
 * @since 1.0.0
 */
class Control_URL extends Control_Base_Multiple {

	/**
	 * Get url control type.
	 *
	 * Retrieve the control type, in this case `url`.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string Control type.
	 */
	public function get_type() {
		return 'url';
	}

	/**
	 * Get url control default values.
	 *
	 * Retrieve the default value of the url control. Used to return the default
	 * values while initializing the url control.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return array Control default value.
	 */
	public function get_default_value() {
		return [
			'url' => '',
			'is_external' => '',
			'nofollow' => '',
			'custom_attributes' => '',
		];
	}

	/**
	 * Get url control default settings.
	 *
	 * Retrieve the default settings of the url control. Used to return the default
	 * settings while initializing the url control.
	 *
	 * @since 1.0.0
	 * @access protected
	 *
	 * @return array Control default settings.
	 */
	protected function get_default_settings() {
		return [
			'label_block' => true,
			'placeholder' => esc_html__( 'Type or paste your URL', 'pagesathi' ),
			'autocomplete' => true,
			'options' => [ 'is_external', 'nofollow', 'custom_attributes' ],
			'dynamic' => [
				'categories' => [ TagsModule::URL_CATEGORY ],
				'property' => 'url',
			],
			'custom_attributes_description' => sprintf(
				'%1$s <a target="_blank" href="' . esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ) . '">%2$s</a>',
				esc_html__( 'Set custom attributes for the link element. Separate attribute keys from values using the | (pipe) character. Separate key-value pairs with a comma.', 'pagesathi' ),
				esc_html__( 'Learn more', 'pagesathi' )
			),
		];
	}

	/**
	 * Render url control output in the editor.
	 *
	 * Used to generate the control HTML in the editor using Underscore JS
	 * template. The variables for the class are available using `data` JS
	 * object.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function content_template() {
		?>
		<div class="pagesathi-control-field pagesathi-control-url-external-{{{ ( data.options.length || data.show_external ) ? 'show' : 'hide' }}}">
			<label for="<?php $this->print_control_uid(); ?>" class="pagesathi-control-title">{{{ data.label }}}</label>
			<div class="pagesathi-control-input-wrapper pagesathi-control-dynamic-switcher-wrapper">
				<i class="pagesathi-control-url-autocomplete-spinner eicon-loading eicon-animation-spin" aria-hidden="true"></i>
				<input id="<?php $this->print_control_uid(); ?>" class="pagesathi-control-tag-area pagesathi-input" data-setting="url" placeholder="{{ view.getControlPlaceholder() }}" />
				<?php // PHPCS - Nonces don't require escaping. ?>
				<input id="_ajax_linking_nonce" type="hidden" value="<?php echo wp_create_nonce( 'internal-linking' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" />
				<# if ( !! data.options ) { #>
				<button class="pagesathi-control-url-more tooltip-target pagesathi-control-unit-1" data-tooltip="<?php echo esc_attr__( 'Link Options', 'pagesathi' ); ?>" aria-label="<?php echo esc_attr__( 'Link Options', 'pagesathi' ); ?>">
					<i class="eicon-cog" aria-hidden="true"></i>
				</button>
				<# } #>
			</div>
			<# if ( !! data.options ) { #>
			<div class="pagesathi-control-url-more-options">
				<div class="pagesathi-control-url-option">
					<input id="<?php $this->print_control_uid( 'is_external' ); ?>" type="checkbox" class="pagesathi-control-url-option-input" data-setting="is_external">
					<label for="<?php $this->print_control_uid( 'is_external' ); ?>"><?php echo esc_html__( 'Open in new window', 'pagesathi' ); ?></label>
				</div>
				<div class="pagesathi-control-url-option">
					<input id="<?php $this->print_control_uid( 'nofollow' ); ?>" type="checkbox" class="pagesathi-control-url-option-input" data-setting="nofollow">
					<label for="<?php $this->print_control_uid( 'nofollow' ); ?>"><?php echo esc_html__( 'Add nofollow', 'pagesathi' ); ?></label>
				</div>
				<div class="pagesathi-control-url__custom-attributes pagesathi-control-direction-ltr">
					<label for="<?php $this->print_control_uid( 'custom_attributes' ); ?>" class="pagesathi-control-url__custom-attributes-label"><?php echo esc_html__( 'Custom Attributes', 'pagesathi' ); ?></label>
					<input type="text" id="<?php $this->print_control_uid( 'custom_attributes' ); ?>" class="pagesathi-control-unit-5" placeholder="key|value" data-setting="custom_attributes">
				</div>
				<# if ( ( data.options && -1 !== data.options.indexOf( 'custom_attributes' ) ) && data.custom_attributes_description ) { #>
				<div class="pagesathi-control-field-description">{{{ data.custom_attributes_description }}}</div>
				<# } #>
			</div>
			<# } #>
		</div>
		<# if ( data.description ) { #>
		<div class="pagesathi-control-field-description">{{{ data.description }}}</div>
		<# } #>
		<?php
	}
}
