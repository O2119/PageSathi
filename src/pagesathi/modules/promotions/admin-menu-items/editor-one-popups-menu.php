<?php

namespace PageSathi\Modules\Promotions\AdminMenuItems;

use PageSathi\Core\Admin\EditorOneMenu\Interfaces\Menu_Item_Interface;
use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Modules\EditorOne\Classes\Menu_Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Editor_One_Popups_Menu extends Base_Promotion_Item implements Menu_Item_Interface {

	private array $promotion_data;

	public function __construct() {
		$this->promotion_data = [
			'title' => esc_html__( 'Get Popup Builder', 'pagesathi' ),
			'content' => esc_html__(
				'The Popup Builder lets you take advantage of PageSathi features to build custom popups. Check your PageSathi plan for Popup Builder availability.',
				'pagesathi'
			),
			'action_button' => [
				'text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
				'url' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
			],
		];

		$this->promotion_data = Filtered_Promotions_Manager::get_filtered_promotion_data( $this->promotion_data, 'pagesathi/templates/popup', 'action_button', 'url' );
	}

	public function get_position(): int {
		return 50;
	}

	public function get_slug(): string {
		return 'popup_templates';
	}

	public function get_parent_slug(): string {
		return Menu_Config::PAGESATHI_MENU_SLUG;
	}

	public function get_label(): string {
		return esc_html__( 'Popups', 'pagesathi' );
	}

	public function get_group_id(): string {
		return Menu_Config::TEMPLATES_GROUP_ID;
	}

	public function get_name(): string {
		return 'popups';
	}

	public function get_page_title() {
		return esc_html__( 'Popups', 'pagesathi' );
	}

	public function get_promotion_title() {
		return $this->promotion_data['title'];
	}

	public function get_promotion_description() {
		return $this->promotion_data['content'];
	}

	public function get_cta_url() {
		return $this->promotion_data['action_button']['url'];
	}

	public function get_cta_text() {
		return $this->promotion_data['action_button']['text'];
	}
}
