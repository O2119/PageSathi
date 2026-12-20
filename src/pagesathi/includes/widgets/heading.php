<?php
namespace PageSathi;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use PageSathi\Core\Kits\Documents\Tabs\Global_Colors;
use PageSathi\Core\Kits\Documents\Tabs\Global_Typography;
use PageSathi\Modules\ContentSanitizer\Interfaces\Sanitizable;
use PageSathi\Core\Utils\Hints;
use PageSathi\Core\Admin\Admin_Notices;
use PageSathi\Modules\Promotions\Controls\Promotion_Control;

/**
 * PageSathi heading widget.
 *
 * PageSathi widget that displays an eye-catching headlines.
 *
 * @since 1.0.0
 */
class Widget_Heading extends Widget_Base implements Sanitizable {

	/**
	 * Get widget name.
	 *
	 * Retrieve heading widget name.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string Widget name.
	 */
	public function get_name() {
		return 'heading';
	}

	/**
	 * Get widget title.
	 *
	 * Retrieve heading widget title.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string Widget title.
	 */
	public function get_title() {
		return esc_html__( 'Heading', 'pagesathi' );
	}

	/**
	 * Get widget icon.
	 *
	 * Retrieve heading widget icon.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string Widget icon.
	 */
	public function get_icon() {
		return 'eicon-t-letter';
	}

	/**
	 * Get widget categories.
	 *
	 * Retrieve the list of categories the heading widget belongs to.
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

	/**
	 * Get widget keywords.
	 *
	 * Retrieve the list of keywords the widget belongs to.
	 *
	 * @since 2.1.0
	 * @access public
	 *
	 * @return array Widget keywords.
	 */
	public function get_keywords() {
		return [ 'heading', 'title', 'text' ];
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	/**
	 * Get style dependencies.
	 *
	 * Retrieve the list of style dependencies the widget requires.
	 *
	 * @since 3.24.0
	 * @access public
	 *
	 * @return array Widget style dependencies.
	 */
	public function get_style_depends(): array {
		return [ 'widget-heading' ];
	}

	public function has_widget_inner_wrapper(): bool {
		return ! Plugin::$instance->experiments->is_feature_active( 'e_optimized_markup' );
	}

	/**
	 * Remove data attributes from the html.
	 *
	 * @param string $content Heading title.
	 * @return string
	 */
	public function sanitize( $content ): string {
		$allowed_tags = wp_kses_allowed_html( 'post' );
		$allowed_tags_for_heading = [];
		$non_allowed_tags = [ 'img' ];

		foreach ( $allowed_tags as $tag => $attributes ) {
			if ( in_array( $tag, $non_allowed_tags, true ) ) {
				continue;
			}

			$filtered_attributes = array_filter( $attributes, function( $attribute ) {
				return ! substr( $attribute, 0, 5 ) === 'data-';
			}, ARRAY_FILTER_USE_KEY );

			$allowed_tags_for_heading[ $tag ] = $filtered_attributes;
		}

		return wp_kses( $content, $allowed_tags_for_heading );
	}

	/**
	 * Get widget upsale data.
	 *
	 * Retrieve the widget promotion data.
	 *
	 * @since 3.18.0
	 * @access protected
	 *
	 * @return array Widget promotion data.
	 */
	protected function get_upsale_data() {
		return [
			'condition' => ! Utils::has_pro(),
			'image' => esc_url( PAGESATHI_ASSETS_URL . 'images/go-pro.svg' ),
			'image_alt' => esc_attr__( 'Upgrade', 'pagesathi' ),
			'description' => esc_html__( 'Create captivating headings that rotate with the Animated Headline Widget.', 'pagesathi' ),
			'upgrade_url' => esc_url( 'https://go.elementor.com/go-pro-heading-widget/' ),
			'upgrade_text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
		];
	}

	/**
	 * Register heading widget controls.
	 *
	 * Adds different input fields to allow the user to change and customize the widget settings.
	 *
	 * @since 3.1.0
	 * @access protected
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_title',
			[
				'label' => esc_html__( 'Heading', 'pagesathi' ),
			]
		);

		$this->add_control(
			'title',
			[
				'label' => esc_html__( 'Title', 'pagesathi' ),
				'type' => Controls_Manager::TEXTAREA,
				'ai' => [
					'type' => 'text',
				],
				'dynamic' => [
					'active' => true,
				],
				'placeholder' => esc_html__( 'Enter your title', 'pagesathi' ),
				'default' => esc_html__( 'Add Your Heading Text Here', 'pagesathi' ),
			]
		);

		$this->add_control(
			'link',
			[
				'label' => esc_html__( 'Link', 'pagesathi' ),
				'type' => Controls_Manager::URL,
				'dynamic' => [
					'active' => true,
				],
				'default' => [
					'url' => '',
				],
			]
		);

		$this->add_control(
			'size',
			[
				'label' => esc_html__( 'Size', 'pagesathi' ),
				'type' => Controls_Manager::SELECT,
				'options' => [
					'default' => esc_html__( 'Default', 'pagesathi' ),
					'small' => esc_html__( 'Small', 'pagesathi' ),
					'medium' => esc_html__( 'Medium', 'pagesathi' ),
					'large' => esc_html__( 'Large', 'pagesathi' ),
					'xl' => esc_html__( 'XL', 'pagesathi' ),
					'xxl' => esc_html__( 'XXL', 'pagesathi' ),
				],
				'default' => 'default',
				'condition' => [
					'size!' => 'default', // a workaround to hide the control, unless it's in use (not default).
				],
			]
		);

		$this->add_control(
			'header_size',
			[
				'label' => esc_html__( 'HTML Tag', 'pagesathi' ),
				'type' => Controls_Manager::SELECT,
				'options' => [
					'h1' => 'H1',
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
					'h5' => 'H5',
					'h6' => 'H6',
					'div' => 'div',
					'span' => 'span',
					'p' => 'p',
				],
				'default' => 'h2',
			]
		);

		$this->maybe_add_ally_heading_hint();

		$this->end_controls_section();

		$this->start_controls_section(
			'section_title_style',
			[
				'label' => esc_html__( 'Heading', 'pagesathi' ),
				'tab' => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_responsive_control(
			'align',
			[
				'label' => esc_html__( 'Alignment', 'pagesathi' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'start' => [
						'title' => esc_html__( 'Start', 'pagesathi' ),
						'icon' => 'eicon-text-align-left',
					],
					'center' => [
						'title' => esc_html__( 'Center', 'pagesathi' ),
						'icon' => 'eicon-text-align-center',
					],
					'end' => [
						'title' => esc_html__( 'End', 'pagesathi' ),
						'icon' => 'eicon-text-align-right',
					],
					'justify' => [
						'title' => esc_html__( 'Justified', 'pagesathi' ),
						'icon' => 'eicon-text-align-justify',
					],
				],
				'classes' => 'pagesathi-control-start-end',
				'selectors_dictionary' => [
					'left' => is_rtl() ? 'end' : 'start',
					'right' => is_rtl() ? 'start' : 'end',
				],
				'default' => '',
				'selectors' => [
					'{{WRAPPER}}' => 'text-align: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' => 'typography',
				'global' => [
					'default' => Global_Typography::TYPOGRAPHY_PRIMARY,
				],
				'selector' => '{{WRAPPER}} .pagesathi-heading-title',
			]
		);

		$this->add_group_control(
			Group_Control_Text_Stroke::get_type(),
			[
				'name' => 'text_stroke',
				'selector' => '{{WRAPPER}} .pagesathi-heading-title',
			]
		);

		$this->add_group_control(
			Group_Control_Text_Shadow::get_type(),
			[
				'name' => 'text_shadow',
				'selector' => '{{WRAPPER}} .pagesathi-heading-title',
			]
		);

		$this->add_control(
			'blend_mode',
			[
				'label' => esc_html__( 'Blend Mode', 'pagesathi' ),
				'type' => Controls_Manager::SELECT,
				'options' => [
					'' => esc_html__( 'Normal', 'pagesathi' ),
					'multiply' => esc_html__( 'Multiply', 'pagesathi' ),
					'screen' => esc_html__( 'Screen', 'pagesathi' ),
					'overlay' => esc_html__( 'Overlay', 'pagesathi' ),
					'darken' => esc_html__( 'Darken', 'pagesathi' ),
					'lighten' => esc_html__( 'Lighten', 'pagesathi' ),
					'color-dodge' => esc_html__( 'Color Dodge', 'pagesathi' ),
					'saturation' => esc_html__( 'Saturation', 'pagesathi' ),
					'color' => esc_html__( 'Color', 'pagesathi' ),
					'difference' => esc_html__( 'Difference', 'pagesathi' ),
					'exclusion' => esc_html__( 'Exclusion', 'pagesathi' ),
					'hue' => esc_html__( 'Hue', 'pagesathi' ),
					'luminosity' => esc_html__( 'Luminosity', 'pagesathi' ),
				],
				'selectors' => [
					'{{WRAPPER}} .pagesathi-heading-title' => 'mix-blend-mode: {{VALUE}}',
				],
			]
		);

		$this->add_control(
			'separator',
			[
				'type' => Controls_Manager::DIVIDER,
			]
		);

		$this->start_controls_tabs( 'title_colors' );

		$this->start_controls_tab(
			'title_colors_normal',
			[
				'label' => esc_html__( 'Normal', 'pagesathi' ),
			]
		);

		$this->add_control(
			'title_color',
			[
				'label' => esc_html__( 'Text Color', 'pagesathi' ),
				'type' => Controls_Manager::COLOR,
				'global' => [
					'default' => Global_Colors::COLOR_PRIMARY,
				],
				'selectors' => [
					'{{WRAPPER}} .pagesathi-heading-title' => 'color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'title_colors_hover',
			[
				'label' => esc_html__( 'Hover', 'pagesathi' ),
			]
		);

		$this->add_control(
			'title_hover_color',
			[
				'label' => esc_html__( 'Link Color', 'pagesathi' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .pagesathi-heading-title a:hover, {{WRAPPER}} .pagesathi-heading-title a:focus' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'title_hover_color_transition_duration',
			[
				'label' => esc_html__( 'Transition Duration', 'pagesathi' ),
				'type' => Controls_Manager::SLIDER,
				'size_units' => [ 's', 'ms', 'custom' ],
				'default' => [
					'unit' => 's',
				],
				'selectors' => [
					'{{WRAPPER}} .pagesathi-heading-title a' => 'transition-duration: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();
	}

	/**
	 * Render heading widget output on the frontend.
	 *
	 * Written in PHP and used to generate the final HTML.
	 *
	 * @since 1.0.0
	 * @access protected
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();

		if ( '' === $settings['title'] ) {
			return;
		}

		$this->add_render_attribute( 'title', 'class', 'pagesathi-heading-title' );

		if ( ! empty( $settings['size'] ) ) {
			$this->add_render_attribute( 'title', 'class', 'pagesathi-size-' . $settings['size'] );
		} else {
			$this->add_render_attribute( 'title', 'class', 'pagesathi-size-default' );
		}

		$this->add_inline_editing_attributes( 'title' );

		$title = wp_kses_post( $settings['title'] );

		if ( ! empty( $settings['link']['url'] ) ) {
			$this->add_link_attributes( 'url', $settings['link'] );

			$title = sprintf( '<a %1$s>%2$s</a>', $this->get_render_attribute_string( 'url' ), $title );
		}

		$title_html = sprintf( '<%1$s %2$s>%3$s</%1$s>', Utils::validate_html_tag( $settings['header_size'] ), $this->get_render_attribute_string( 'title' ), $title );

		// PHPCS - the variable $title_html holds safe data.
		echo $title_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public function render_markdown(): string {
		$settings = $this->get_settings_for_display();

		if ( '' === $settings['title'] ) {
			return '';
		}

		$tag = $settings['header_size'] ?? 'h2';
		$level_map = [
			'h1' => 1,
			'h2' => 2,
			'h3' => 3,
			'h4' => 4,
			'h5' => 5,
			'h6' => 6,
		];
		$level = $level_map[ $tag ] ?? 2;
		$title = Utils::html_to_plain_text( $settings['title'] );

		$md = str_repeat( '#', $level ) . ' ' . $title;

		if ( ! empty( $settings['link']['url'] ) ) {
			$md = str_repeat( '#', $level ) . ' [' . $title . '](' . esc_url( $settings['link']['url'] ) . ')';
		}

		return $md;
	}

	public function maybe_add_ally_heading_hint() {
		$notice_id = 'ally_heading_notice';
		$plugin_slug = 'pojo-accessibility';

		if ( ! Hints::should_display_hint( $notice_id ) ) {
			return;
		}

		$one_subscription = Hints::is_plugin_connected_to_one_subscription();
		$is_installed = Hints::is_plugin_installed( $plugin_slug );
		$is_active = Hints::is_plugin_active( $plugin_slug );

		if ( $is_active ) {
			return;
		}

		if ( $one_subscription ) {
			if ( ! $is_installed ) {
				$notice_content = esc_html__( 'Want to ensure this heading is accessible? Your ONE subscription includes Ally. Install it and scan your page.', 'pagesathi' );
				$button_text = esc_html__( 'Install now', 'pagesathi' );
				$button_url = Hints::get_plugin_install_url( $plugin_slug );
				$campaign_data = [
					'name' => 'pagesathi_ea11y_campaign',
					'campaign' => 'acc-scanner-plg-heading-one-install',
					'source' => 'editor-heading-widget-one-install',
					'medium' => 'editor-one',
				];
			} elseif ( ! $is_active ) {
				$notice_content = esc_html__( 'Keep your content accessible. Activate Ally, included in ONE, to scan this page.', 'pagesathi' );
				$button_text = esc_html__( 'Activate now', 'pagesathi' );
				$button_url = Hints::get_plugin_activate_url( $plugin_slug );
				$campaign_data = [
					'name' => 'pagesathi_ea11y_campaign',
					'campaign' => 'acc-scanner-plg-heading-one-activate',
					'source' => 'editor-heading-widget-one-non-activate',
					'medium' => 'editor-one',
				];
			}
		} else {
			$notice_content = esc_html__( 'Make sure your page is structured with accessibility in mind. Ally helps detect and fix common issues across your site.', 'pagesathi' );
			if ( ! $is_installed ) {
				$button_text = esc_html__( 'Install now', 'pagesathi' );
				$button_url = Hints::get_plugin_install_url( $plugin_slug );
			} elseif ( ! $is_active ) {
				$button_text = esc_html__( 'Activate now', 'pagesathi' );
				$button_url = Hints::get_plugin_activate_url( $plugin_slug );
			}
			$campaign_data = [
				'name' => 'pagesathi_ea11y_campaign',
				'campaign' => 'acc-scanner-plg-heading',
				'source' => 'editor-heading-widget',
				'medium' => 'editor',
			];
		}

		$notice_heading = esc_html__( 'Accessible structure matters', 'pagesathi' );

		$this->add_control(
			$notice_id,
			[
				'type' => Controls_Manager::RAW_HTML,
				'raw' => Hints::get_notice_template( [
					'display' => ! Hints::is_dismissed( $notice_id ),
					'heading' => $notice_heading,
					'type' => 'info',
					'content' => $notice_content,
					'icon' => true,
					'dismissible' => $notice_id,
					'button_text' => $button_text,
					'button_event' => $notice_id,
					'button_data' => [
						'action_url' => Admin_Notices::add_plg_campaign_data( $button_url, $campaign_data ),
					],
				], true ),
			]
		);
	}

	/**
	 * Render heading widget output in the editor.
	 *
	 * Written as a Backbone JavaScript template and used to generate the live preview.
	 *
	 * @since 2.9.0
	 * @access protected
	 */
	protected function content_template() {
		?>
		<#
		let title = pagesathi.helpers.sanitize( settings.title, { ALLOW_DATA_ATTR: false } );

		if ( '' !== settings.link?.url ) {
			title = '<a href="' + pagesathi.helpers.sanitizeUrl( settings.link?.url ) + '">' + title + '</a>';
		}

		view.addRenderAttribute( 'title', 'class', 'pagesathi-heading-title' );

		if ( '' !== settings.size ) {
			view.addRenderAttribute( 'title', 'class', [ 'pagesathi-size-' + settings.size ] );
		} else {
			view.addRenderAttribute( 'title', 'class', [ 'pagesathi-size-default' ] );
		}

		view.addInlineEditingAttributes( 'title' );

		var headerSizeTag = pagesathi.helpers.validateHTMLTag( settings.header_size ),
			title_html = '<' + headerSizeTag  + ' ' + view.getRenderAttributeString( 'title' ) + '>' + title + '</' + headerSizeTag + '>';

		print( title_html );
		#>
		<?php
	}
}
