<?php

namespace PageSathi\Modules\WcProductEditor;

use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Plugin;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {

	public function __construct() {
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_assets' ] );
	}

	public static function is_active() {
		return self::is_new_woocommerce_product_editor_page();
	}

	public function enqueue_assets() {
		$suffix = Utils::is_script_debug() ? '' : '.min';

		wp_enqueue_script(
			'e-wc-product-editor',
			PAGESATHI_ASSETS_URL . 'js/e-wc-product-editor' . $suffix . '.js',
			[ 'wp-components', 'wp-core-data', 'wc-admin-layout', 'wp-plugins' ],
			PAGESATHI_VERSION,
			true
		);

		$pagesathi_settings = [
			'editLink' => admin_url( 'post.php' ),
			'iconUrl' => PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg',
		];
		Utils::print_js_config( 'e-wc-product-editor', 'PageSathiWCProductEditorSettings', $pagesathi_settings );
	}

	public function get_name() {
		return 'wc-product-editor';
	}

	public static function is_new_woocommerce_product_editor_page() {
		$page = \PageSathi_View_Query::token( 'page' );
		$path = is_string( $_GET['path'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : null;

		if ( ! isset( $page ) || 'wc-admin' !== $page || ! isset( $path ) ) {
			return false;
		}

		$path_pieces = explode( '/', $path );
		$route       = $path_pieces[1] ?? '';

		return 'product' === $route || 'add-product' === $route;
	}
}
