<?php

namespace PageSathi\Modules\Promotions\AdminMenuItems;

use PageSathi\Core\Admin\EditorOneMenu\Interfaces\Menu_Item_Interface;
use PageSathi\Modules\EditorOne\Classes\Menu_Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Editor_One_Icons_Menu extends Base_Promotion_Template implements Menu_Item_Interface {

	public function get_position(): int {
		return 20;
	}

	public function get_slug(): string {
		return 'pagesathi-custom-icons';
	}

	public function get_parent_slug(): string {
		return Menu_Config::PAGESATHI_MENU_SLUG;
	}

	public function get_label(): string {
		return esc_html__( 'Icons', 'pagesathi' );
	}

	public function get_group_id(): string {
		return Menu_Config::CUSTOM_ELEMENTS_GROUP_ID;
	}

	public function get_name() {
		return 'custom_icons';
	}

	public function get_page_title() {
		return esc_html__( 'Custom Icons', 'pagesathi' );
	}

	protected function get_promotion_title(): string {
		return sprintf(
			/* translators: %s: `<br>` tag. */
			esc_html__( 'Enjoy creative freedom %s with Custom Icons', 'pagesathi' ),
			'<br />'
		);
	}

	protected function get_content_lines(): array {
		return [
			sprintf(
				/* translators: %s: `<br>` tag. */
				esc_html__( 'Expand your icon library beyond FontAwesome and add icon %s libraries of your choice', 'pagesathi' ),
				'<br />'
			),
			esc_html__( 'Add any icon, anywhere on your website', 'pagesathi' ),
		];
	}

	protected function get_cta_url(): string {
		return ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) );
	}

	protected function get_video_url(): string {
		return 'https://www.youtube-nocookie.com/embed/PsowinxDWfM?si=SV9Z3TLz3_XEy5C6';
	}
}
