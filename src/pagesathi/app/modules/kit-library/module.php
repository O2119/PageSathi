<?php
namespace PageSathi\App\Modules\KitLibrary;

use PageSathi\App\Modules\KitLibrary\Data\Repository;
use PageSathi\Plugin;
use PageSathi\TemplateLibrary\Source_Local;
use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\App\Modules\KitLibrary\Connect\Kit_Library;
use PageSathi\Core\Common\Modules\Connect\Module as ConnectModule;
use PageSathi\App\Modules\KitLibrary\Data\Kits\Controller as Kits_Controller;
use PageSathi\App\Modules\KitLibrary\Data\Taxonomies\Controller as Taxonomies_Controller;
use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Utils as PageSathiUtils;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\App\Modules\KitLibrary\AdminMenuItems\Editor_One_Website_Templates_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {
	/**
	 * Get name.
	 *
	 * @access public
	 *
	 * @return string
	 */
	public function get_name() {
		return 'kit-library';
	}

	private function register_editor_one_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Website_Templates_Menu() );
	}

	private function set_kit_library_settings() {
		if ( ! Plugin::$instance->common ) {
			return;
		}

		/** @var ConnectModule $connect */
		$connect = Plugin::$instance->common->get_component( 'connect' );

		/** @var Kit_Library $kit_library */
		$kit_library = $connect->get_app( 'kit-library' );

		Plugin::$instance->app->set_settings( 'kit-library', [
			'has_access_to_module' => current_user_can( 'manage_options' ),
			'subscription_plans' => $this->apply_filter_subscription_plans( $connect->get_subscription_plans( 'kit-library' ) ),
			'is_pro' => false,
			'is_library_connected' => $kit_library->is_connected(),
			'library_connect_url'  => $kit_library->get_admin_url( 'authorize', [
				'utm_source' => 'kit-library',
				'utm_medium' => 'wp-dash',
				'utm_campaign' => 'library-connect',
				'utm_term' => '%%page%%', // Will be replaced in the frontend.
			] ),
			'access_level' => ConnectModule::ACCESS_LEVEL_CORE,
			'access_tier' => ConnectModule::ACCESS_TIER_FREE,
			'plan_type' => ConnectModule::ACCESS_TIER_FREE,
			'app_url' => Plugin::$instance->app->get_base_url() . '#/' . $this->get_name(),
			'urls' => [
				'createNewPage' => Plugin::$instance->documents->get_create_new_post_url(),
			],
		] );
	}

	private function apply_filter_subscription_plans( array $subscription_plans ): array {
		foreach ( $subscription_plans as $key => $plan ) {
			if ( null === $plan['promotion_url'] ) {
				continue;
			}

			$subscription_plans[ $key ] = Filtered_Promotions_Manager::get_filtered_promotion_data(
				$plan,
				'pagesathi/kit_library/' . $key . '/promotion',
				'promotion_url'
			);
		}

		return $subscription_plans;
	}

	/**
	 * Module constructor.
	 */
	public function __construct() {
		Plugin::$instance->data_manager_v2->register_controller( new Kits_Controller() );
		Plugin::$instance->data_manager_v2->register_controller( new Taxonomies_Controller() );

		$this->register_actions();

		do_action( 'pagesathi/kit_library/registered', $this );
	}

	public function register_actions() {
		// Assigning this action here since the repository is being loaded by demand.
		add_action( 'pagesathi/experiments/feature-state-change/container', [ Repository::class, 'clear_cache' ], 10, 0 );

		add_action( 'pagesathi/editor-one/menu/register', function ( Menu_Data_Provider $menu_data_provider ) {
			$this->register_editor_one_menu( $menu_data_provider );
		} );

		add_filter( 'pagesathi/editor-one/menu/protected_templates_submenu_slugs', function ( array $protected_slugs ): array {
			$protected_slugs[] = Source_Local::ADMIN_CATEGORY_MENU_SLUG;
			return $protected_slugs;
		} );

		add_action( 'pagesathi/connect/apps/register', function ( ConnectModule $connect_module ) {
			$connect_module->register_app( 'kit-library', Kit_Library::get_class_name() );
		} );

		add_action( 'pagesathi/init', function () {
			$this->set_kit_library_settings();
		}, 12 /** After the initiation of the connect kit library */ );

		add_action( 'template_redirect', [ $this, 'handle_kit_screenshot_generation' ] );
	}

	public function handle_kit_screenshot_generation() {
		$is_kit_preview = PageSathiUtils::get_super_global_value( $_GET, 'kit_thumbnail' );
		$nonce = PageSathiUtils::get_super_global_value( $_GET, 'nonce' );

		if ( $is_kit_preview ) {
			if ( ! wp_verify_nonce( $nonce, 'kit_thumbnail' ) ) {
				wp_die( esc_html__( 'Not Authorized', 'pagesathi' ), esc_html__( 'Error', 'pagesathi' ), 403 );
			}

			$suffix = ( PageSathiUtils::is_script_debug() || PageSathiUtils::is_pagesathi_tests() ) ? '' : '.min';

			show_admin_bar( false );

			wp_enqueue_script(
				'dom-to-image',
				PAGESATHI_ASSETS_URL . "/lib/dom-to-image/js/dom-to-image{$suffix}.js",
				[],
				'2.6.0',
				true
			);

			wp_enqueue_script(
				'html2canvas',
				PAGESATHI_ASSETS_URL . "/lib/html2canvas/js/html2canvas{$suffix}.js",
				[],
				'1.4.1',
				true
			);

			wp_enqueue_script(
				'cloud-library-screenshot',
				PAGESATHI_ASSETS_URL . "/js/cloud-library-screenshot{$suffix}.js",
				[ 'dom-to-image', 'html2canvas', 'pagesathi-common', 'pagesathi-common-modules' ],
				PAGESATHI_VERSION,
				true
			);

			$config = [
				'home_url' => home_url(),
				'kit_id' => uniqid(),
				'selector' => 'body',
			];

			wp_add_inline_script( 'cloud-library-screenshot', 'var PageSathiScreenshotConfig = ' . wp_json_encode( $config ) . ';' );
		}
	}
}
