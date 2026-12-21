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

	private const PROMOTION_URL = PAGESATHI_PLANS_URL;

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

		$classes .= ' ps-has-sidebar-navigation e-has-pagesathi-home-menu';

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

		wp_add_inline_style( 'pagesathi-sidebar-navigation', <<<'CSS'
#editor-one-sidebar-navigation .ps-nav{box-sizing:border-box;height:100%;background:linear-gradient(175deg,#f7faff 0,#fff 250px);border-inline-end:1px solid #dce5ee;color:#142f4b;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
#editor-one-sidebar-navigation .ps-nav-head{padding:0 16px;height:70px;min-height:70px;box-sizing:border-box;margin:0;border-bottom:1px solid #e3eaf2}
#editor-one-sidebar-navigation .ps-nav-head .MuiTypography-root{font-size:17px;letter-spacing:-.35px;color:#102943;font-weight:700}
#editor-one-sidebar-navigation .ps-nav-mark{background:#ffeadb;border:0;color:#a53f06;width:34px;height:34px;border-radius:10px;display:grid;place-items:center}
#editor-one-sidebar-navigation .ps-nav-mark svg{color:inherit;width:22px;height:22px}
#editor-one-sidebar-navigation .ps-find{background:white;border:1px solid #d8e1ec;border-radius:10px;width:34px;height:34px;color:#34516c}
#editor-one-sidebar-navigation .ps-fold{width:24px;height:24px;color:#274762;border:1px solid #c9d7e5;background:white;box-shadow:0 2px 5px #10294315}
#editor-one-sidebar-navigation :is(.ps-fold,.ps-find):hover{color:white;background:#143453}
#editor-one-sidebar-navigation .ps-nav-scroll{padding:12px 12px 20px;scrollbar-width:thin;scrollbar-color:#c4d2df transparent;overscroll-behavior:contain}
#editor-one-sidebar-navigation .ps-nav-scroll ul{padding:0;margin:0}
#editor-one-sidebar-navigation .ps-nav-scroll li{padding:0;margin:0;min-height:0}
#editor-one-sidebar-navigation .ps-nav-row{min-height:42px;padding:6px 11px;margin:2px 0;gap:10px;border-radius:10px;color:#233e59;transition:background .15s,color .15s}
#editor-one-sidebar-navigation .ps-nav .MuiListItemText-root{margin:0}
#editor-one-sidebar-navigation .ps-nav .MuiListItemText-primary{font:inherit;color:inherit;line-height:1.4}
#editor-one-sidebar-navigation .ps-nav-row{font-size:14px;font-weight:600}
#editor-one-sidebar-navigation .ps-nav-row .MuiListItemIcon-root{min-width:20px;margin:0;color:#496682}
#editor-one-sidebar-navigation .ps-nav-row .MuiListItemIcon-root svg{width:20px;height:20px}
#editor-one-sidebar-navigation .ps-nav-row[aria-expanded=true]{color:#102943;background:#eff4fa}
#editor-one-sidebar-navigation .ps-nav-row[aria-expanded=true] .MuiListItemIcon-root{color:#ae430a}
#editor-one-sidebar-navigation .ps-nav .MuiCollapse-root ul{margin:3px 0 6px;margin-inline-start:20px;padding-inline-start:12px;border-inline-start:1px solid #ccd9e6}
#editor-one-sidebar-navigation .ps-nav-child{position:relative;overflow:visible;padding:6px 10px;min-height:34px;font-size:13.5px;font-weight:500;border-radius:8px;color:#395570;margin:1px 0}
#editor-one-sidebar-navigation .ps-nav-child:before{content:"";position:absolute;inset-inline-start:-15px;width:5px;height:5px;border-radius:50%;background:#aabbcc;box-shadow:0 0 0 3px white}
#editor-one-sidebar-navigation .ps-nav :is(.ps-nav-row,.ps-nav-child):hover{color:#102943;background:#e4eef8}
#editor-one-sidebar-navigation .ps-nav .Mui-selected:is(.ps-nav-row,.ps-nav-child){color:white;background:#132f4c;box-shadow:0 3px 6px #10294315;font-weight:600}
#editor-one-sidebar-navigation .ps-nav .Mui-selected .MuiListItemIcon-root{color:#ff995e}
#editor-one-sidebar-navigation .ps-nav-child.Mui-selected:before{background:#ef671f;width:7px;height:7px;inset-inline-start:-16px}
#editor-one-sidebar-navigation .ps-nav :focus-visible{outline:2px solid #1764aa;outline-offset:1px}
#editor-one-sidebar-navigation .ps-upgrade{background:#ff843c;color:#14283b;border:0;border-radius:10px;min-height:38px;font-weight:650;text-transform:none}
#editor-one-sidebar-navigation .ps-upgrade:hover{background:#ff9b60}
#editor-one-sidebar-navigation.e-sidebar-collapsed .ps-nav-head{padding:0;justify-content:center}
#editor-one-sidebar-navigation.e-sidebar-collapsed .ps-nav-scroll{padding-inline:8px}
@media(max-width:782px){
#editor-one-sidebar-navigation.ps-nav-open{inset-inline-start:0;--editor-one-sidebar-navigation-width:min(300px,88vw)}
#editor-one-sidebar-navigation .ps-fold{display:none}
#editor-one-sidebar-navigation .ps-nav-row{min-height:46px}
#editor-one-sidebar-navigation .ps-nav-child{min-height:42px;font-size:14px}
#editor-one-sidebar-navigation .ps-nav-head{height:60px;min-height:60px}
}
#editor-one-sidebar-navigation .ps-nav .MuiListItemText-root{color:inherit;font:inherit}
#editor-one-sidebar-navigation .ps-nav .MuiListItemText-root .MuiTypography-root{color:inherit!important;font:inherit;line-height:1.4}
#editor-one-sidebar-navigation .ps-nav .ps-nav-child.Mui-selected .MuiListItemText-root,
#editor-one-sidebar-navigation .ps-nav .ps-nav-row.Mui-selected .MuiListItemText-root{color:#fff}
#editor-one-sidebar-navigation .ps-nav .ps-fold{inset-inline-end:-12px;inset-inline-start:auto}
#editor-one-sidebar-navigation .ps-nav-mark svg path{stroke:#963907}
#editor-one-sidebar-navigation .ps-nav .ps-nav-child{min-height:35px}
@media(max-width:782px){#editor-one-sidebar-navigation .ps-nav .ps-nav-child{min-height:42px}}
CSS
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
