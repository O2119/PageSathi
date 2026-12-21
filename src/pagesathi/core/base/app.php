<?php

namespace PageSathi\Core\Base;

use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Base App
 *
 * Base app utility class that provides shared functionality of apps.
 *
 * @since 2.3.0
 */
abstract class App extends Module {

	/**
	 * Print config.
	 *
	 * Used to print the app and its components settings as a JavaScript object.
	 *
	 * @param string $handle Optional
	 *
	 * @since 2.3.0
	 * @since 2.6.0 added the `$handle` parameter
	 * @access protected
	 */
	final protected function print_config( $handle = null ) {
		$name = $this->get_name();

		$js_var = 'pagesathi' . str_replace( ' ', '', ucwords( str_replace( '-', ' ', $name ) ) ) . 'Config';

		$config = $this->get_settings() + $this->get_components_config();

		if ( ! $handle ) {
			$handle = 'pagesathi-' . $name;
		}

		$canonical_ui = 'app' === $name && function_exists( 'pagesathi_public_app_ui_config' );
		if ( $canonical_ui ) {
			pagesathi_enqueue_admin_slug_links();
			$scripts = wp_scripts();
			// Elementor coexists without the legacy URL rewriter. Keep the app loader available.
			$canonical_ui = isset( $scripts->registered[ $handle ], $scripts->registered['pagesathi-admin-slugs'] );
			if ( $canonical_ui ) {
				$scripts->registered[ $handle ]->deps[] = 'pagesathi-admin-slugs';
				$scripts->registered[ $handle ]->deps = array_values( array_unique( $scripts->registered[ $handle ]->deps ) );
				$config = pagesathi_public_app_ui_config( $config );
			}
		}

		Utils::print_js_config( $handle, $js_var, $config );
		if ( $canonical_ui ) {
			wp_add_inline_script( $handle, 'window.pagesathiResolveUiDataAliases(' . $js_var . ');', 'before' );
		}
	}

	/**
	 * Get components config.
	 *
	 * Retrieves the app components settings.
	 *
	 * @since 2.3.0
	 * @access private
	 *
	 * @return array
	 */
	private function get_components_config() {
		$settings = [];

		foreach ( $this->get_components() as $id => $instance ) {
			$settings[ $id ] = $instance->get_settings();
		}

		return $settings;
	}
}
