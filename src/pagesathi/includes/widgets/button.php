<?php
namespace PageSathi;

use PageSathi\Includes\Widgets\Traits\Button_Trait;
use PageSathi\Modules\Promotions\Controls\Promotion_Control;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi button widget.
 *
 * PageSathi widget that displays a button with the ability to control every
 * aspect of the button design.
 *
 * @since 1.0.0
 */
class Widget_Button extends Widget_Base {

	use Button_Trait;

	/**
	 * Get widget name.
	 *
	 * Retrieve button widget name.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string Widget name.
	 */
	public function get_name() {
		return 'button';
	}

	/**
	 * Get widget title.
	 *
	 * Retrieve button widget title.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string Widget title.
	 */
	public function get_title() {
		return esc_html__( 'Button', 'pagesathi' );
	}

	/**
	 * Get widget icon.
	 *
	 * Retrieve button widget icon.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string Widget icon.
	 */
	public function get_icon() {
		return 'eicon-button';
	}

	/**
	 * Get widget categories.
	 *
	 * Retrieve the list of categories the button widget belongs to.
	 *
	 * Used to determine where to display the widget in the editor.
	 *
	 * @since 2.0.0
	 * @access public
	 *
	 * @return array Widget categories.
	 */
	public function get_categories() {
		return [ 'basic' ];
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	public function has_widget_inner_wrapper(): bool {
		return ! Plugin::$instance->experiments->is_feature_active( 'e_optimized_markup' );
	}

	/**
	 * Get widget upsale data.
	 *
	 * Retrieve the widget promotion data.
	 *
	 * @since 3.19.0
	 * @access protected
	 *
	 * @return array Widget promotion data.
	 */
	protected function get_upsale_data() {
		return [
			'condition' => ! Utils::has_pro(),
			'image' => esc_url( PAGESATHI_ASSETS_URL . 'images/go-pro.svg' ),
			'image_alt' => esc_attr__( 'Upgrade', 'pagesathi' ),
			'title' => esc_html__( 'Convert visitors into customers', 'pagesathi' ),
			'description' => esc_html__( 'Get the Call to Action widget and grow your toolbox with Elementor Pro.', 'pagesathi' ),
			'upgrade_url' => esc_url( 'https://go.elementor.com/go-pro-button-widget/' ),
			'upgrade_text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
		];
	}

	protected function register_controls() {
		$this->start_controls_section(
			'section_button',
			[
				'label' => esc_html__( 'Button', 'pagesathi' ),
			]
		);

		$this->register_button_content_controls();

		$this->add_control(
			'ps_button_tag',
			[
				'label' => esc_html__( 'HTML Tag', 'pagesathi' ),
				'type' => Controls_Manager::SELECT,
				'options' => [
					'auto' => esc_html__( 'Auto', 'pagesathi' ),
					'a' => 'a',
					'button' => 'button',
				],
				'default' => 'a', // Preserve existing native Button behavior.
				'description' => esc_html__( 'Auto uses a button without a URL and a link when a URL is set.', 'pagesathi' ),
			]
		);

		$this->add_control(
			'ps_button_tag_url_warning',
			[
				'type' => Controls_Manager::ALERT,
				'alert_type' => 'warning',
				'heading' => esc_html__( 'A URL needs a link', 'pagesathi' ),
				'content' => esc_html__( 'Button does not support URL actions here. This item renders as a link while a URL is set. Choose Auto or a, or clear the URL to use button.', 'pagesathi' ),
				'condition' => [
					'ps_button_tag' => 'button',
					'link[url]!' => '',
				],
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			[
				'label' => esc_html__( 'Button', 'pagesathi' ),
				'tab' => Controls_Manager::TAB_STYLE,
			]
		);

		$this->register_button_style_controls();

		$this->end_controls_section();
	}

	/**
	 * Render button widget output on the frontend.
	 *
	 * Written in PHP and used to generate the final HTML.
	 *
	 * @since 1.0.0
	 * @access protected
	 */
	protected function render() {
		$this->render_button();
	}

	public function render_markdown(): string {
		$settings = $this->get_settings_for_display();

		$text = Utils::html_to_plain_text( $settings['text'] ?? '' );

		if ( empty( $text ) ) {
			return '';
		}

		if ( ! empty( $settings['link']['url'] ) ) {
			return '[' . $text . '](' . esc_url( $settings['link']['url'] ) . ')';
		}

		return '**' . $text . '**';
	}
}
