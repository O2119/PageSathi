<?php
namespace PageSathi\App;

use PageSathi\App\AdminMenuItems\Theme_Builder_Menu_Item;
use PageSathi\Core\Admin\Menu\Admin_Menu_Manager;
use PageSathi\Core\Experiments\Manager as ExperimentsManager;
use PageSathi\Modules\WebCli\Module as WebCLIModule;
use PageSathi\Core\Base\App as BaseApp;
use PageSathi\Core\Settings\Manager as SettingsManager;
use PageSathi\Plugin;
use PageSathi\TemplateLibrary\Source_Local;
use PageSathi\User;
use PageSathi\Utils;
use PageSathi\Modules\Promotions\Theme_Builder_Promotion;
use PageSathi\Core\Utils\Assets_Config_Provider;
use PageSathi\Core\Utils\Collection;
use PageSathi\Core\Utils\Assets_Translation_Loader;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\App\AdminMenuItems\Editor_One_Theme_Builder_Menu;

use PageSathi\App\Modules\ImportExport\Module as ImportExportModule;
use PageSathi\App\Modules\ImportExportCustomization\Module as ImportExportCustomizationModule;
use PageSathi\App\Modules\SiteEditor\Module as SiteEditorModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class App extends BaseApp {

	const PAGE_ID = 'pagesathi-app';

	/**
	 * Get module name.
	 *
	 * Retrieve the module name.
	 *
	 * @since 3.0.0
	 * @access public
	 *
	 * @return string Module name.
	 */
	public function get_name() {
		return 'app';
	}

	public function get_base_url() {
		return admin_url( 'admin.php?page=' . self::PAGE_ID . '&ver=' . PAGESATHI_VERSION );
	}

	private function register_editor_one_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Theme_Builder_Menu() );
	}

	public function fix_submenu( $menu ) {
		global $submenu;

		if ( is_multisite() && is_network_admin() ) {
			return $menu;
		}

		// Non admin role / custom wp menu.
		if ( empty( $submenu[ Source_Local::ADMIN_MENU_SLUG ] ) ) {
			return $menu;
		}

		// Hack to add a link to sub menu.
		foreach ( $submenu[ Source_Local::ADMIN_MENU_SLUG ] as &$item ) {
			if ( self::PAGE_ID === $item[2] ) {
				$item[2] = $this->get_settings( 'menu_url' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				$item[4] = 'pagesathi-app-link'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}

		return $menu;
	}

	public function is_current() {
		return ( ! empty( $_GET['page'] ) && self::PAGE_ID === $_GET['page'] );
	}

	public function admin_init() {
		do_action( 'pagesathi/app/init', $this );

		// Add the introduction and user settings only when it is needed (when loading the app and not in the editor or admin pages)
		$this->set_settings( 'user', [
			'introduction' => (object) User::get_introduction_meta(),
			'is_administrator' => current_user_can( 'manage_options' ),
			'restrictions' => Plugin::$instance->role_manager->get_user_restrictions_array(),
		] );

		$this->enqueue_assets();

		remove_action( 'wp_print_styles', 'print_emoji_styles' );

		// Setup default heartbeat options
		// TODO: Enable heartbeat.
		add_filter( 'heartbeat_settings', function( $settings ) {
			$settings['interval'] = 15;
			return $settings;
		} );

		$this->render();
		die;
	}

	protected function get_init_settings() {
		$referer = wp_get_referer();

		return [
			'menu_url' => $this->get_base_url() . '#site-editor/promotion',
			'assets_url' => PAGESATHI_ASSETS_URL,
			'help_center_url' => function_exists( 'pagesathi_help_center_url' ) ? pagesathi_help_center_url() : '',
			'pages_url' => admin_url( 'edit.php?post_type=page' ),
			'return_url' => $referer ? $referer : admin_url(),
			'hasPro' => Utils::has_pro(),
			'admin_url' => admin_url(),
			'login_url' => wp_login_url(),
			'base_url' => $this->get_base_url(),
			'home_url' => home_url(),
			'promotion' => Theme_Builder_Promotion::get_app_promotion_settings_for_config(),
		];
	}

	private function render() {
		require __DIR__ . '/view.php';
	}

	/**
	 * Get PageSathi editor theme color preference.
	 *
	 * Retrieve the user theme color preference as defined by editor preferences manager.
	 *
	 * @since 3.0.0
	 * @access private
	 *
	 * @return string Preferred editor theme.
	 */
	private function get_pagesathi_ui_theme_preference() {
		$editor_preferences = SettingsManager::get_settings_managers( 'editorPreferences' );

		return $editor_preferences->get_model()->get_settings( 'ui_theme' );
	}

	/**
	 * Enqueue dark theme detection script.
	 *
	 * Enqueues an inline script that detects user-agent settings for dark mode and adds a complimentary class to the body tag.
	 *
	 * @since 3.0.0
	 * @access private
	 */
	private function enqueue_dark_theme_detection_script() {
		if ( 'auto' === $this->get_pagesathi_ui_theme_preference() ) {
			wp_add_inline_script( 'pagesathi-app',
				'if ( window.matchMedia && window.matchMedia( `(prefers-color-scheme: dark)` ).matches )
							{ document.body.classList.add( `eps-theme-dark` ); }' );
		}
	}

	private function register_packages() {
		$assets_config_provider = ( new Assets_Config_Provider() )
			->set_path_resolver( function ( $name ) {
				return PAGESATHI_ASSETS_PATH . "js/packages/{$name}/{$name}.asset.php";
			} );

		Collection::make( [ 'ui', 'icons', 'store', 'query', 'utils', 'events', 'onboarding', 'schema' ] )
			->each( function( $package ) use ( $assets_config_provider ) {
				$suffix = Utils::is_script_debug() ? '' : '.min';
				$config = $assets_config_provider->load( $package )->get( $package );

				if ( ! $config ) {
					return;
				}

				wp_register_script(
					$config['handle'],
					PAGESATHI_ASSETS_URL . "js/packages/{$package}/{$package}{$suffix}.js",
					$config['deps'],
					PAGESATHI_VERSION,
					true
				);
			} );
	}

	private function enqueue_assets() {
		Plugin::$instance->init_common();

		$this->register_packages();

		/** @var WebCLIModule $web_cli */
		$web_cli = Plugin::$instance->modules_manager->get_modules( 'web-cli' );
		$web_cli->register_scripts();

		Plugin::$instance->common->register_scripts();

		wp_register_style(
			'select2',
			$this->get_css_assets_url( 'e-select2', 'assets/lib/e-select2/css/' ),
			[],
			'4.0.6-rc.1'
		);

		Plugin::$instance->common->register_styles();

		wp_register_style(
			'select2',
			PAGESATHI_ASSETS_URL . 'lib/e-select2/css/e-select2.css',
			[],
			'4.0.6-rc.1'
		);

		wp_enqueue_style(
			'pagesathi-app',
			$this->get_css_assets_url( 'app', null, 'default', true ),
			[
				'select2',
				'pagesathi-icons',
				'pagesathi-common',
				'select2',
			],
			PAGESATHI_VERSION
		);

		wp_enqueue_script(
			'pagesathi-app-packages',
			$this->get_js_assets_url( 'app-packages' ),
			[
				'wp-i18n',
				'react',
			],
			PAGESATHI_VERSION . '-pagesathi-startup.1',
			true
		);

		wp_register_script(
			'select2',
			$this->get_js_assets_url( 'e-select2.full', 'assets/lib/e-select2/js/' ),
			[
				'jquery',
			],
			'4.0.6-rc.1',
			true
		);

		wp_enqueue_script(
			'pagesathi-app',
			$this->get_js_assets_url( 'app' ),
			[
				'wp-url',
				'wp-i18n',
				'pagesathi-v2-ui',
				'pagesathi-v2-icons',
				'pagesathi-v2-onboarding',
				'react',
				'react-dom',
				'select2',
			],
			PAGESATHI_VERSION,
			true
		);

		$this->enqueue_dark_theme_detection_script();

		Assets_Translation_Loader::for_handles( [ 'pagesathi-app-packages', 'pagesathi-app' ], 'pagesathi' );

		$this->print_config( 'pagesathi-app' );
	}

	public function enqueue_app_loader() {
		wp_enqueue_script(
			'pagesathi-app-loader',
			$this->get_js_assets_url( 'app-loader' ),
			[
				'pagesathi-common',
			],
			PAGESATHI_VERSION,
			true
		);

		$this->print_config( 'pagesathi-app-loader' );
	}

	private function register_import_export_customization_experiment() {
		Plugin::$instance->experiments->add_feature( [
			'name' => 'import-export-customization',
			'title' => esc_html__( 'Import/Export Customization', 'pagesathi' ),
			'description' => esc_html__( 'Enhanced import/export for website templates. Selectively include site content, templates, and settings with advanced granular control.', 'pagesathi' ),
			'release_status' => ExperimentsManager::RELEASE_STATUS_BETA,
			'default' => ExperimentsManager::STATE_ACTIVE,
			'hidden' => true,
			'mutable' => false,
		] );
	}

	public function __construct() {
		$this->register_import_export_customization_experiment();

		$this->add_component( 'site-editor', new SiteEditorModule() );

		if ( current_user_can( 'manage_options' ) || Utils::is_wp_cli() ) {
			$this->add_component( 'import-export', new ImportExportModule() );

			if ( Plugin::$instance->experiments->is_feature_active( 'import-export-customization' ) ) {
				$this->add_component( 'import-export-customization', new ImportExportCustomizationModule() );
			}

		}

		// Local templates/import-export remain; external catalog and setup apps are retired.

		add_action( 'pagesathi/editor-one/menu/register', function ( Menu_Data_Provider $menu_data_provider ) {
			$this->register_editor_one_menu( $menu_data_provider );
		} );

		// Happens after WP plugin page validation.
		add_filter( 'add_menu_classes', [ $this, 'fix_submenu' ] );

		if ( $this->is_current() ) {
			add_action( 'admin_init', [ $this, 'admin_init' ], 0 );
		} else {
			add_action( 'pagesathi/common/after_register_scripts', [ $this, 'enqueue_app_loader' ] );
		}
	}
}
