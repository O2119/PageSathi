<?php

namespace PageSathi\Core\Admin\EditorOneMenu;

use PageSathi\Core\Admin\EditorOneMenu\Menu\Editor_One_Custom_Elements_Menu;
use PageSathi\Core\Admin\EditorOneMenu\Interfaces\Menu_Item_Interface;
use PageSathi\Modules\EditorOne\Classes\Legacy_Submenu_Interceptor;
use PageSathi\Modules\EditorOne\Classes\Menu_Config;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Modules\EditorOne\Classes\Slug_Normalizer;
use PageSathi\Plugin;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PageSathi_One_Menu_Manager {

	private Menu_Data_Provider $menu_data_provider;

	private bool $is_pro_module_enabled = false;

	private Legacy_Submenu_Interceptor $legacy_submenu_interceptor;

	public function __construct() {
		$this->menu_data_provider = Menu_Data_Provider::instance();
		$this->legacy_submenu_interceptor = new Legacy_Submenu_Interceptor(
			$this->menu_data_provider,
			new Slug_Normalizer()
		);
		$this->register_actions();
	}

	private function register_actions(): void {
		add_action( 'init', [ $this, 'check_if_pro_module_is_enabled' ] );
		add_action( 'admin_menu', [ $this, 'register_group_screens' ], 11000 );
		add_action( 'admin_menu', [ $this, 'register_pagesathi_home_submenus' ], 9 );

		add_action( 'admin_menu', function () {
			do_action( 'pagesathi/editor-one/menu/register', $this->menu_data_provider );
		} );

		add_action( 'admin_menu', [ $this, 'register_pro_submenus' ], 100 );

		add_action( 'admin_menu', [ $this, 'intercept_legacy_submenus' ], 10003 );
		add_action( 'admin_menu', [ $this, 'register_flyout_items_as_hidden_submenus' ], 10004 );
		add_action( 'admin_menu', [ $this, 'remove_all_submenus_for_edit_posts_users' ], 10005 );
		add_action( 'admin_menu', [ $this, 'override_dashboard_for_users_who_can_edit_posts' ], 1006 );
		add_filter( 'add_menu_classes', [ $this, 'fix_theme_builder_submenu_url' ] );
		add_action( 'admin_head', [ $this, 'hide_flyout_items_from_wp_menu' ] );
		add_action( 'admin_head', [ $this, 'hide_legacy_templates_menu' ] );
		add_action( 'admin_head', [ $this, 'hide_legacy_pagesathi_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_menu_assets' ] );
	}

	public function check_if_pro_module_is_enabled(): void {
		$this->is_pro_module_enabled = apply_filters( 'pagesathi/modules/editor-one/is_pro_module_enabled', false );

		if ( ! $this->is_pro_module_enabled && Utils::has_pro() ) {
			$this->menu_data_provider->register_menu( new Editor_One_Custom_Elements_Menu() );
		}
	}

	// Menu groups normally expand in JavaScript. Provide a screen for direct links too.
	public function register_group_screens(): void {
		global $_registered_pages;
		$groups = [
			'pagesathi-templates' => [ __( 'Templates', 'pagesathi' ), Menu_Config::TEMPLATES_GROUP_ID ],
			'pagesathi-system' => [ __( 'System', 'pagesathi' ), Menu_Config::SYSTEM_GROUP_ID ],
			'pagesathi-custom-elements' => [ __( 'Custom Elements', 'pagesathi' ), Menu_Config::CUSTOM_ELEMENTS_GROUP_ID ],
			'pagesathi-site-editor' => [ __( 'Theme Builder', 'pagesathi' ), '' ],
		];
		foreach ( $groups as $slug => [ $title, $group ] ) {
			$hook = get_plugin_page_hookname( $slug, Menu_Config::PAGESATHI_HOME_MENU_SLUG );
			if ( empty( $_registered_pages[ $hook ] ) || ( $group && has_action( $hook ) ) ) {
				continue;
			}
			add_action( $hook, function () use ( $title, $group ) {
				$links = $group ? ( $this->menu_data_provider->get_level4_flyout_data()[ $group ]['items'] ?? [] ) : [
					[ 'label' => __( 'Open Theme Builder', 'pagesathi' ), 'url' => $this->get_theme_builder_url() ],
				];
				echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1><div class="card"><ul>';
				if ( ! $links ) {
					$links[] = [ 'label' => __( 'PageSathi Editor', 'pagesathi' ), 'url' => admin_url( 'admin.php?page=pagesathi-editor' ) ];
				}
				foreach ( $links as $link ) {
					printf( '<li><a href="%s">%s</a></li>', esc_url( $link['url'] ), esc_html( wp_strip_all_tags( $link['label'] ) ) );
				}
				echo '</ul></div></div>';
			} );
		}
	}

	public function register_pagesathi_home_submenus(): void {
		add_submenu_page(
			Menu_Config::PAGESATHI_HOME_MENU_SLUG,
			esc_html__( 'Editor', 'pagesathi' ),
			esc_html__( 'Editor', 'pagesathi' ),
			Menu_Config::CAPABILITY_EDIT_POSTS,
			Menu_Config::EDITOR_MENU_SLUG,
			[ $this, 'render_editor_page' ],
			20
		);

		do_action( 'pagesathi/editor-one/menu/register_submenus' );
	}

	/**
	 * TODO: This can be removed in v4.1.0 [ED-22806]
	 */
	public function register_pro_submenus(): void {
		if ( $this->is_pro_module_enabled ) {
			return;
		}

		$has_active_pro = Utils::has_pro() &&
			class_exists( '\PageSathiPro\License\API' ) &&
			\PageSathiPro\License\API::is_license_active();

		$is_free = ! Utils::has_pro();

		if ( ! $is_free && ! $has_active_pro ) {
			return;
		}

		add_submenu_page(
			Menu_Config::PAGESATHI_HOME_MENU_SLUG,
			esc_html__( 'Theme Builder', 'pagesathi' ),
			esc_html__( 'Theme Builder', 'pagesathi' ),
			Menu_Config::CAPABILITY_EDIT_POSTS,
			'pagesathi-site-editor',
			'',
			70
		);

		if ( $has_active_pro ) {
			add_submenu_page(
				Menu_Config::PAGESATHI_HOME_MENU_SLUG,
				esc_html__( 'Submissions', 'pagesathi' ),
				esc_html__( 'Submissions', 'pagesathi' ),
				'edit_posts',
				'e-form-submissions',
				'',
				80
			);
		}
	}

	public function remove_all_submenus_for_edit_posts_users(): void {
		$user_capabilities = Menu_Data_Provider::get_current_user_capabilities();

		if ( ! $user_capabilities['is_edit_posts_user'] ) {
			return;
		}

		global $submenu;

		if ( empty( $submenu[ Menu_Config::PAGESATHI_MENU_SLUG ] ) ) {
			return;
		}

		$submenu_items = $submenu[ Menu_Config::PAGESATHI_MENU_SLUG ];

		foreach ( $submenu_items as $index => $submenu_item ) {
			if ( 0 === $index ) {
				continue;
			}

			$submenu_slug = $submenu_item[2] ?? '';
			if ( ! empty( $submenu_slug ) ) {
				remove_submenu_page( Menu_Config::PAGESATHI_MENU_SLUG, $submenu_slug );
			}
		}
	}

	public function render_editor_page(): void {
		Plugin::instance()->settings->display_home_screen();
	}

	public function override_dashboard_for_users_who_can_edit_posts(): void {
		$user_capabilities = Menu_Data_Provider::get_current_user_capabilities();

		if ( ! $user_capabilities['is_edit_posts_user'] ) {
			return;
		}

		$page = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ?? '';
		if ( ! in_array( $page, [ Menu_Config::PAGESATHI_MENU_SLUG, Menu_Config::EDITOR_MENU_SLUG ], true ) ) {
			return;
		}

		$templates_url = admin_url( 'edit.php?post_type=pagesathi_library&tabs_group=library' );
		wp_safe_redirect( $templates_url );
		exit;
	}

	public function fix_theme_builder_submenu_url( $menu ) {
		if ( 'pagesathi-site-editor' === ( $GLOBALS['plugin_page'] ?? '' ) ) {
			return $menu;
		}
		global $submenu;

		$menu_slugs = [ Menu_Config::PAGESATHI_HOME_MENU_SLUG ];

		foreach ( $menu_slugs as $menu_slug ) {
			if ( empty( $submenu[ $menu_slug ] ) ) {
				continue;
			}

			foreach ( $submenu[ $menu_slug ] as &$item ) {
				if ( 'pagesathi-site-editor' === $item[2] ) {
					$item[2] = $this->get_theme_builder_url(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					break;
				}
			}
		}

		return $menu;
	}

	private function get_theme_builder_url(): string {
		return $this->menu_data_provider->get_theme_builder_url();
	}

	public function hide_legacy_templates_menu(): void {
		?>
		<style type="text/css">
			#menu-posts-pagesathi_library {
				display: none !important;
			}
		</style>
		<?php
	}

	public function hide_legacy_pagesathi_menu(): void {
		$this->remove_pagesathi_separator();
		?>
		<style type="text/css">
			#toplevel_page_pagesathi-dashboard {
				display: none !important;
			}
		</style>
		<?php
	}

	private function remove_pagesathi_separator(): void {
		global $menu;

		foreach ( $menu as $key => $item ) {
			if ( isset( $item[2] ) && in_array( $item[2], ( \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state() ? [ 'separator-pagesathi', 'separator-elementor' ] : [ 'separator-pagesathi' ] ), true ) ) {
				unset( $menu[ $key ] );
				break;
			}
		}
	}

	public function register_flyout_items_as_hidden_submenus(): void {
		$hooks = [];

		$this->iterate_all_flyout_items( function( string $item_slug, Menu_Item_Interface $item ) use ( &$hooks ) {
			$hook = $this->register_hidden_submenu( $item_slug, $item );

			if ( $hook ) {
				$hooks[ $item_slug ] = $hook;
			}
		} );

		do_action( 'pagesathi/editor-one/menu/after_register_hidden_submenus', $hooks );
	}

	private function register_hidden_submenu( string $item_slug, Menu_Item_Interface $item ) {
		$original_parent = $this->get_original_parent_slug( $item );
		$parent_slug = $this->resolve_hidden_submenu_parent( $original_parent );
		$has_page = method_exists( $item, 'render' );
		$page_title = $has_page ? $item->get_page_title() : '';
		$callback = $has_page ? [ $item, 'render' ] : '';
		$capability = $item->get_capability();
		$position = $item->get_position();

		$menu_label = method_exists( $item, 'get_wp_menu_label' ) ? $item->get_wp_menu_label() : $item->get_label();

		return add_submenu_page(
			$parent_slug,
			$page_title,
			$menu_label,
			$capability,
			$item_slug,
			$callback,
			$position
		);
	}

	private function resolve_hidden_submenu_parent( ?string $parent_slug ): string {
		$default_parent_slug = Menu_Config::PAGESATHI_HOME_MENU_SLUG;
		if ( empty( $parent_slug ) ) {
			return $default_parent_slug;
		}

		$pagesathi_parent_slugs = [
			Menu_Config::EDITOR_GROUP_ID => true,
			Menu_Config::EDITOR_MENU_SLUG => true,
			Menu_Config::TEMPLATES_GROUP_ID => true,
			Menu_Config::LEGACY_TEMPLATES_SLUG => true,
			Menu_Config::SETTINGS_GROUP_ID => true,
			Menu_Config::CUSTOM_ELEMENTS_GROUP_ID => true,
			Menu_Config::SYSTEM_GROUP_ID => true,
		];

		if ( isset( $pagesathi_parent_slugs[ $parent_slug ] ) ) {
			return $default_parent_slug;
		}

		return $parent_slug;
	}

	private function iterate_all_flyout_items( callable $callback ): void {
		$level3_items = $this->menu_data_provider->get_level3_items();
		$level4_items = $this->menu_data_provider->get_level4_items();

		$all_items = array_merge_recursive( $level3_items, $level4_items );

		foreach ( $all_items as $group_items ) {
			foreach ( $group_items as $item_slug => $item ) {
				$callback( $item_slug, $item );
			}
		}
	}

	private function get_original_parent_slug( $item ): ?string {
		return $item->get_parent_slug();
	}

	public function hide_flyout_items_from_wp_menu(): void {
		$protected_wp_menu_slugs = [
			Menu_Config::EDITOR_MENU_SLUG,
			'pagesathi-site-editor',
			'e-form-submissions',
			'pagesathi-mcp',
			'pagesathi-agents-ready',
			'pagesathi-license',
			'pagesathi-connect-account',
		];

		$this->iterate_all_flyout_items( function( string $item_slug, Menu_Item_Interface $item ) use ( $protected_wp_menu_slugs ) {
			if ( in_array( $item_slug, $protected_wp_menu_slugs, true ) ) {
				return;
			}

			$original_parent = $this->get_original_parent_slug( $item );
			$parent_slug = $this->resolve_hidden_submenu_parent( $original_parent );
			remove_submenu_page( $parent_slug, $item_slug );
		} );
	}

	public function intercept_legacy_submenus(): void {
		$this->legacy_submenu_interceptor->intercept_all( $this->is_pro_module_enabled );
	}

	public function enqueue_admin_menu_assets(): void {

		$min_suffix = Utils::is_script_debug() ? '' : '.min';

		wp_enqueue_style(
			'pagesathi-admin-menu',
			PAGESATHI_ASSETS_URL . 'css/modules/editor-one/admin-menu' . $min_suffix . '.css',
			[],
			PAGESATHI_VERSION
		);

		$config = [
			'editorFlyout' => $this->menu_data_provider->get_third_level_data(
				Menu_Data_Provider::THIRD_LEVEL_FLYOUT_MENU
			),
		];

		wp_enqueue_script(
			'pagesathi-editor-one-menu',
			PAGESATHI_ASSETS_URL . 'js/editor-one-menu' . $min_suffix . '.js',
			[],
			PAGESATHI_VERSION,
			true
		);

		wp_localize_script(
			'pagesathi-editor-one-menu',
			'pageSathiMenuConfig',
			$config
		);
	}
}

