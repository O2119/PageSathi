<?php

namespace PageSathi\Modules\Checklist\Steps;

use PageSathi\Core\DocumentTypes\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Add_Logo extends Step_Base {
	const STEP_ID = 'add_logo';

	const SITE_IDENTITY_TAB = 'settings-site-identity';

	public function get_id(): string {
		return self::STEP_ID;
	}

	public function is_absolute_completed(): bool {
		return $this->wordpress_adapter->has_custom_logo();
	}

	public function get_title(): string {
		return esc_html__( 'Add your logo', 'pagesathi' );
	}

	public function get_description(): string {
		return __( 'Let\'s start by adding your logo and filling in the site identity settings. This will establish your initial presence and also improve SEO.', 'pagesathi' );
	}

	public function get_cta_text(): string {
		return esc_html__( 'Go to Site Identity', 'pagesathi' );
	}

	public function get_cta_url(): string {
		return Page::get_site_settings_url_config( self::SITE_IDENTITY_TAB )['url'];
	}

	public function get_is_completion_immutable(): bool {
		return false;
	}

	public function get_image_src(): string {
		return PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg';
	}

}
