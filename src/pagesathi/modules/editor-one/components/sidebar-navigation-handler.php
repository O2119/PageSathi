<?php

namespace PageSathi\Modules\EditorOne\Components;

use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Modules\EditorOne\Classes\Active_Menu_Resolver;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Modules\EditorOne\Classes\Url_Matcher;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sidebar_Navigation_Handler {

	private const PROMOTION_URL = 'https://go.elementor.com/go-pro-upgrade-wp-editor-inner-menu/';

	private Menu_Data_Provider $menu_data_provider;

	private Active_Menu_Resolver $active_menu_resolver;

	public function __construct() {
		$this->menu_data_provider = Menu_Data_Provider::instance();
		$this->active_menu_resolver = new Active_Menu_Resolver( new Url_Matcher() );
		$this->register_actions();
	}

	private function register_actions(): void {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_sidebar_assets' ] );
		add_action( 'in_admin_header', [ $this, 'render_sidebar_container' ] );
		add_filter( 'admin_body_class', [ $this, 'add_body_class' ] );
	}

	public function add_body_class( string $classes ): string {
		if ( ! $this->menu_data_provider->is_editor_one_admin_page() ) {
			return $classes;
		}

		$classes .= ' e-has-sidebar-navigation e-has-pagesathi-home-menu';

		return $classes;
	}

	public function enqueue_sidebar_assets(): void {
		if ( ! $this->menu_data_provider->is_editor_one_admin_page() ) {
			return;
		}

		$min_suffix = Utils::is_script_debug() ? '' : '.min';

		wp_enqueue_style(
			'pagesathi-sidebar-navigation',
			PAGESATHI_ASSETS_URL . 'css/modules/editor-one/sidebar-navigation' . $min_suffix . '.css',
			[],
			PAGESATHI_VERSION
		);

		wp_enqueue_script(
			'editor-one-sidebar-navigation',
			PAGESATHI_ASSETS_URL . 'js/editor-one-sidebar-navigation' . $min_suffix . '.js',
			[
				'react',
				'react-dom',
				'pagesathi-common',
				'pagesathi-v2-ui',
				'pagesathi-v2-icons',
			],
			PAGESATHI_VERSION,
			true
		);

		wp_localize_script(
			'editor-one-sidebar-navigation',
			'editorOneSidebarConfig',
			$this->get_sidebar_config()
		);

		wp_set_script_translations( 'editor-one-sidebar-navigation', 'pagesathi' );
	}

	public function render_sidebar_container(): void {
		if ( ! $this->menu_data_provider->is_editor_one_admin_page() ) {
			return;
		}

		echo '<div id="editor-one-sidebar-navigation"></div>';
	}

	private function get_sidebar_config(): array {
		$flyout_data = $this->menu_data_provider->get_third_level_data(
			Menu_Data_Provider::THIRD_LEVEL_EDITOR_FLYOUT
		);
		$level4_groups = $this->menu_data_provider->get_level4_flyout_data();
		$promotion = $this->get_promotion_data();
		$active_state = $this->get_active_menu_state( $flyout_data['items'], $level4_groups );

		$config = [
			'menuItems' => $flyout_data['items'],
			'level4Groups' => $level4_groups,
			'activeMenuSlug' => $active_state['menu_slug'],
			'activeChildSlug' => $active_state['child_slug'],
			'siteTitle' => esc_html__( 'Editor', 'pagesathi' ),
			'hasPro' => Utils::has_pro(),
			'upgradeUrl' => $promotion['url'],
			'upgradeText' => $promotion['text'],
			'isMinimal' => false,
		];

		/**
		 * Filters the Editor One sidebar configuration passed to the sidebar app.
		 *
		 * @param array $config Sidebar config. Set `isMinimal` to render only the menu items.
		 */
		return apply_filters( 'pagesathi/editor-one/sidebar/config', $config );
	}

	private function get_promotion_data(): array {
		if ( class_exists( '\AppSathi_PageSathi_Activation', false ) ) {
			return \PageSathi\Core\Utils\Promotions\Local_License_Action::get();
		}

		return Filtered_Promotions_Manager::get_filtered_promotion_data(
			[
				'text' => esc_html__( 'Upgrade plan', 'pagesathi' ),
				'url' => self::PROMOTION_URL,
			],
			'pagesathi/sidebar/promotion',
			'url'
		);
	}

	private function get_active_menu_state( array $menu_items, array $level4_groups ): array {
		$current_page = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ?? '';
		$current_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );

		return $this->active_menu_resolver->resolve( $menu_items, $level4_groups, $current_page, $current_uri );
	}
}
