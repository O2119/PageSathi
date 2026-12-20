<?php

namespace PageSathi\Core\Common\Modules\Connect\AdminMenuItems;

use PageSathi\Core\Admin\Menu\Interfaces\Admin_Menu_Item_With_Page;
use PageSathi\Core\Common\Modules\Connect\Apps\Base_App;
use PageSathi\Core\Admin\EditorOneMenu\Interfaces\Menu_Item_Interface;
use PageSathi\Modules\EditorOne\Classes\Menu_Config;
use PageSathi\Plugin;
use PageSathi\Core\Common\Modules\Connect\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Editor_One_Connect_Menu implements Menu_Item_Interface, Admin_Menu_Item_With_Page {

	public function get_capability(): string {
		return 'edit_posts';
	}

	public function get_parent_slug(): string {
		return Menu_Config::PAGESATHI_MENU_SLUG;
	}

	public function is_visible(): bool {
		return false;
	}

	public function get_label(): string {
		return esc_html__( 'Connect', 'pagesathi' );
	}

	public function get_position(): int {
		return 999;
	}

	public function get_slug(): string {
		return Admin::PAGE_ID;
	}

	public function get_group_id(): string {
		return Menu_Config::SYSTEM_GROUP_ID;
	}

	public function get_page_title() {
		return esc_html__( 'Connect', 'pagesathi' );
	}

	public function render() {
		$apps = Plugin::$instance->common->get_component( 'connect' )->get_apps();
		?>
		<style>
			.pagesathi-connect-app-wrapper{
				margin-bottom: 50px;
				overflow: hidden;
			}
		</style>
		<div class="wrap">
			<?php

			/** @var Base_App $app */
			foreach ( $apps as $app ) {
				echo '<div class="pagesathi-connect-app-wrapper">';
				$app->render_admin_widget();
				echo '</div>';
			}

			?>
		</div><!-- /.wrap -->
		<?php
	}
}

