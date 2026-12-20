<?php

namespace PageSathi\Modules\EditorOne\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep the owned Home entry closed if a shared SDK supplies either settings actor. */
class Home_Settings_Boundary {
	private const HOME_HOOK = 'toplevel_page_pagesathi-home';
	private const SDK_PAGE_CLASS = 'ElementorOne\\Admin\\Components\\Page';
	private static bool $registered = false;

	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		add_action( 'admin_menu', [ self::class, 'guard_home_menu' ], PHP_INT_MAX );
		add_action( 'admin_enqueue_scripts', [ self::class, 'guard_home_assets' ], PHP_INT_MAX );
	}

	public static function is_isolated(): bool {
		if ( ! class_exists( '\PageSathi\Plugin', false ) || ! defined( 'PAGESATHI_PATH' ) ) {
			return false;
		}

		$classes = [
			'ElementorOne\\Admin\\Components\\Fields' => 'src/Admin/Components/Fields.php',
			'ElementorOne\\Admin\\Controllers\\Settings' => 'src/Admin/Controllers/Settings.php',
		];
		foreach ( $classes as $class => $relative_file ) {
			if ( ! class_exists( $class, false ) ) {
				return false;
			}
			$expected_file = realpath( PAGESATHI_PATH . 'vendor/elementor/wp-one-package/' . $relative_file );
			$actual_file = ( new \ReflectionClass( $class ) )->getFileName();
			if ( false === $expected_file || false === $actual_file || realpath( $actual_file ) !== $expected_file ) {
				return false;
			}
		}

		if ( ! is_callable( [ 'ElementorOne\\Admin\\Components\\Fields', 'get_setting_storage_name' ] ) ) {
			return false;
		}

		try {
			return 'pagesathi_one_welcome_screen_completed' === \ElementorOne\Admin\Components\Fields::get_setting_storage_name( 'welcome_screen_completed' );
		} catch ( \Throwable $error ) {
			return false;
		}
	}

	public static function guard_home_menu(): void {
		global $_registered_pages;
		if ( ! current_user_can( 'manage_options' ) || empty( $_registered_pages[ self::HOME_HOOK ] ) || self::is_isolated() ) {
			return;
		}
		self::close_home_callbacks();
	}

	public static function guard_home_assets( string $hook ): void {
		if ( self::HOME_HOOK !== $hook || ! current_user_can( 'manage_options' ) || self::is_isolated() ) {
			return;
		}
		self::close_home_callbacks();
		wp_dequeue_script( 'pagesathi-one-admin' );
		wp_dequeue_script( 'elementor-one-admin' );
	}

	private static function close_home_callbacks(): void {
		global $wp_filter;
		if ( empty( $wp_filter[ self::HOME_HOOK ]->callbacks ) ) {
			return;
		}
		$removed = false;
		foreach ( $wp_filter[ self::HOME_HOOK ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$callback = $entry['function'];
				if ( ! is_array( $callback ) || ! is_object( $callback[0] ) || self::SDK_PAGE_CLASS !== get_class( $callback[0] ) || 'render_app' !== $callback[1] ) {
					continue;
				}
				remove_action( self::HOME_HOOK, $callback, $priority );
				remove_action( 'in_admin_header', [ $callback[0], 'render_top_bar' ], 1 );
				$removed = true;
			}
		}
		if ( $removed ) {
			add_action( self::HOME_HOOK, [ self::class, 'render_unavailable' ] );
		}
	}

	public static function render_unavailable(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		printf(
			'<div class="wrap"><h1>%1$s</h1><div class="notice notice-warning"><p>%2$s</p></div></div>',
			esc_html__( 'PageSathi Home', 'pagesathi' ),
			esc_html__( 'PageSathi Home is unavailable because its settings could not be kept separate.', 'pagesathi' )
		);
	}
}
