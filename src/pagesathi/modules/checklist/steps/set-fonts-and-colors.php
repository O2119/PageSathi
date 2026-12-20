<?php

namespace PageSathi\Modules\Checklist\Steps;

use PageSathi\Core\DocumentTypes\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Set_Fonts_And_Colors extends Step_Base {
	const STEP_ID = 'set_fonts_and_colors';

	public function get_id(): string {
		return self::STEP_ID;
	}

	public function is_absolute_completed(): bool {
		$settings = $this->pagesathi_adapter->get_kit_settings();
		$custom_color = $settings['custom_colors'] ?? '';
		$custom_fonts = $settings['custom_typography'] ?? '';

		return ! empty( $custom_color ) && ! empty( $custom_fonts );
	}

	public function get_title(): string {
		return __( 'Set up your Global Fonts & Colors', 'pagesathi' );
	}

	public function get_description(): string {
		return esc_html__( 'Global colors and fonts ensure a cohesive look across your site. Start by defining one color and one font.', 'pagesathi' );
	}

	public function get_cta_text(): string {
		return esc_html__( 'Go to Site Identity', 'pagesathi' );
	}

	public function get_cta_url(): string {
		$settings = $this->pagesathi_adapter->get_kit_settings();

		$tab = ! $settings['custom_colors'] ? 'global-typography' : 'global-colors';

		return Page::get_site_settings_url_config( $tab )['url'];
	}

	public function get_is_completion_immutable(): bool {
		return false;
	}

	public function get_image_src(): string {
		return PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg';
	}

}
