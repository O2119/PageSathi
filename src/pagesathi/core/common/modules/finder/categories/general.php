<?php
namespace PageSathi\Core\Common\Modules\Finder\Categories;

use PageSathi\Core\Common\Modules\Finder\Base_Category;
use PageSathi\Core\RoleManager\Role_Manager;
use PageSathi\Plugin;
use PageSathi\TemplateLibrary\Source_Local;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * General Category
 *
 * Provides general items related to PageSathi Admin.
 */
class General extends Base_Category {

	/**
	 * Get title.
	 *
	 * @since 2.3.0
	 * @access public
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'General', 'pagesathi' );
	}

	public function get_id() {
		return 'general';
	}

	/**
	 * Get category items.
	 *
	 * @since 2.3.0
	 * @access public
	 *
	 * @param array $options
	 *
	 * @return array
	 */
	public function get_category_items( array $options = [] ) {
		return [
			'saved-templates' => [
				'title' => esc_html__( 'Saved Templates', 'pagesathi' ),
				'icon' => 'library-save',
				'url' => Source_Local::get_admin_url(),
				'keywords' => [ 'template', 'section', 'page', 'library' ],
			],
			'system-info' => [
				'title' => esc_html__( 'System Info', 'pagesathi' ),
				'icon' => 'info-circle-o',
				'url' => admin_url( 'admin.php?page=pagesathi-system-info' ),
				'keywords' => [ 'system', 'info', 'environment', 'pagesathi' ],
			],
			'role-manager' => [
				'title' => esc_html__( 'Role Manager', 'pagesathi' ),
				'icon' => 'person',
				'url' => Role_Manager::get_url(),
				'keywords' => [ 'role', 'manager', 'user', 'pagesathi' ],
			],
			'knowledge-base' => [
				'title' => esc_html__( 'Knowledge Base', 'pagesathi' ),
				'url' => (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )),
				'keywords' => [ 'help', 'knowledge', 'docs', 'pagesathi' ],
			],
			'theme-builder' => [
				'title' => esc_html__( 'Theme Builder', 'pagesathi' ),
				'icon' => 'library-save',
				'url' => Plugin::$instance->app->get_settings( 'menu_url' ),
				'keywords' => [ 'template', 'header', 'footer', 'single', 'archive', 'search', '404', 'library' ],
			],
			'kit-library' => [
				'title' => esc_html__( 'Website Templates', 'pagesathi' ),
				'icon' => 'kit-parts',
				'url' => Plugin::$instance->app->get_base_url() . '&source=finder#/kit-library',
				'keywords' => [ 'Website Templates', 'kit library', 'kit', 'library', 'site parts', 'parts', 'assets', 'templates' ],
			],
		];
	}
}
