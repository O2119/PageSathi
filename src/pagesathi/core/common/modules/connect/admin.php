<?php
namespace PageSathi\Core\Common\Modules\Connect;

use PageSathi\Core\Admin\Menu\Admin_Menu_Manager;
use PageSathi\Plugin;
use PageSathi\Settings;
use PageSathi\Utils;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Core\Common\Modules\Connect\AdminMenuItems\Editor_One_Connect_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Admin {

	const PAGE_ID = 'pagesathi-connect';

	public static $url = '';

	private function validate_redirect_to( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return '';
		}

		$raw = esc_url_raw( $raw );

		$validated = wp_validate_redirect( $raw, '' );
		if ( ! $validated ) {
			return '';
		}

		$admin_host = wp_parse_url( admin_url(), PHP_URL_HOST );
		$dest_host  = wp_parse_url( $validated, PHP_URL_HOST );
		if ( $dest_host && $admin_host && ! hash_equals( $admin_host, $dest_host ) ) {
			return '';
		}

		return $validated;
	}

	public function register_editor_one_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Connect_Menu() );
	}

	/**
	 * @since 2.3.0
	 * @access public
	 */
	public function on_load_page() {
		if ( ! $this->user_has_enough_permissions() ) {
			wp_die( 'You do not have sufficient permissions to access this page.', 'You do not have sufficient permissions to access this page.', [
				'back_link' => true,
			] );
		}

		if ( isset( $_GET['action'], $_GET['app'] ) ) {
			$app_slug = \PageSathi_View_Query::token( 'app' );
			$action = \PageSathi_View_Query::token( 'action' );
			if ( ! $app_slug || ! $action || ! is_string( $_GET['nonce'] ?? null )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), $app_slug . $action ) ) {
				wp_die( 'Invalid Nonce', 'Invalid Nonce', [ 'back_link' => true ] );
			}

			$manager = Plugin::$instance->common->get_component( 'connect' );
			$app = $manager->get_app( $app_slug );
			if ( ! $app ) {
				wp_die( 'Unknown app: ' . esc_html( $app_slug ) );
			}
			$destination = $this->validate_redirect_to( Utils::get_super_global_value( $_GET, 'redirect_to' ) );
			if ( $destination ) {
				self::$url = $destination;
			}

			$method = 'action_' . $action;

			if ( method_exists( $app, $method ) ) {
				call_user_func( [ $app, $method ] );
			}
		}
	}

	private function user_has_enough_permissions() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		if ( 'library' === \PageSathi_View_Query::token( 'app' ) ) {
			return current_user_can( 'edit_posts' );
		}

		return false;
	}

	/**
	 * @since 2.3.0
	 * @access public
	 */
	public function __construct() {
		self::$url = admin_url( 'admin.php?page=' . self::PAGE_ID );

		add_action( 'pagesathi/editor-one/menu/register', [ $this, 'register_editor_one_menu' ] );

		add_action( 'pagesathi/editor-one/menu/after_register_hidden_submenus', function ( array $hooks ) {
			if ( ! empty( $hooks[ static::PAGE_ID ] ) ) {
				add_action( 'load-' . $hooks[ static::PAGE_ID ], [ $this, 'on_load_page' ] );
			}
		} );
	}
}
