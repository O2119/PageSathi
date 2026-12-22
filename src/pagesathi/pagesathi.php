<?php
/**
 * Plugin Name: PageSathi
 * Description: Create responsive pages and bilingual local business cards with opening hours, phone and WhatsApp links.
 * Modified distribution of the original Elementor software. See license.txt for terms.
 * Modified by AppSathi on 2026-12-20. See readme.txt for redistribution and source information.
 * Plugin URI: https://appsathi.com/wordpress-page-builder/
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Version: 4.5.21
 * Author: AppSathi
 * Author URI: https://appsathi.com/
 * Requires PHP: 7.4
 * Requires at least: 6.8
 * Text Domain: pagesathi
 *
 * @package PageSathi
 * @category Core
 *
 * Elementor is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 *
 * Elementor is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'PAGESATHI_PLANS_URL', 'https://appsathi.com/plans/' );
require_once __DIR__ . '/directory-home.php';
require_once __DIR__ . '/directory-files.php';
require_once __DIR__ . '/local-card.php';
define( 'PAGESATHI_VERSION', '4.5.21' );
define( 'PAGESATHI_MINIMUM_WP_VERSION', '6.8' );

define( 'PAGESATHI__FILE__', __FILE__ );
define( 'PAGESATHI_PLUGIN_BASE', plugin_basename( PAGESATHI__FILE__ ) );
define( 'PAGESATHI_PATH', plugin_dir_path( PAGESATHI__FILE__ ) );

if ( defined( 'PAGESATHI_TESTS' ) && PAGESATHI_TESTS ) {
	define( 'PAGESATHI_URL', 'file://' . PAGESATHI_PATH );
} else {
	define( 'PAGESATHI_URL', plugins_url( '/', PAGESATHI__FILE__ ) );
}

define( 'PAGESATHI_MODULES_PATH', plugin_dir_path( PAGESATHI__FILE__ ) . '/modules' );
define( 'PAGESATHI_ASSETS_PATH', PAGESATHI_PATH . 'assets/' );
define( 'PAGESATHI_ASSETS_URL', PAGESATHI_URL . 'assets/' );

require_once PAGESATHI_PATH . 'includes/pagesathi-branding.php';
require_once PAGESATHI_PATH . 'includes/pagesathi-unified-elements.php';

if ( ! defined( 'PAGESATHI_EDITOR_EVENTS_MIXPANEL_TOKEN' ) ) {
	define( 'PAGESATHI_EDITOR_EVENTS_MIXPANEL_TOKEN', '' );
}

$pagesathi_deprecation_func_file = PAGESATHI_PATH . 'vendor_prefixed/twig/symfony/deprecation-contracts/function.php';
if ( file_exists( $pagesathi_deprecation_func_file ) ) {
	require_once $pagesathi_deprecation_func_file;
	if ( ! function_exists( 'trigger_deprecation' ) ) {
		function trigger_deprecation( string $package, string $version, string $message, ...$args ): void {
			\PageSathiDeps\trigger_deprecation( $package, $version, $message, ...$args );
		}
	}
}

if ( ! version_compare( PHP_VERSION, '7.4', '>=' ) ) {
	add_action( 'admin_notices', 'pagesathi_fail_php_version' );
} elseif ( ! version_compare( get_bloginfo( 'version' ), PAGESATHI_MINIMUM_WP_VERSION, '>=' ) ) {
	add_action( 'admin_notices', 'pagesathi_fail_wp_version' );
} else {
	require PAGESATHI_PATH . 'safe-migration.php';
	require PAGESATHI_PATH . 'includes/plugin.php';
	require_once PAGESATHI_PATH . 'includes/pagesathi-mcp.php';
}

/**
 * PageSathi admin notice for minimum PHP version.
 *
 * Warning when the site doesn't have the minimum required PHP version.
 *
 * @since 1.0.0
 *
 * @return void
 */
function pagesathi_fail_php_version() {
	$html_message = sprintf(
		'<div class="error"><h3>%1$s</h3><p>%2$s <a href="' . esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ) . '" target="_blank">%3$s</a></p></div>',
		esc_html__( 'PageSathi isn’t running because PHP is outdated.', 'pagesathi' ),
		sprintf(
			/* translators: %s: PHP version. */
			esc_html__( 'Update to version %s and get back to creating!', 'pagesathi' ),
			'7.4'
		),
		esc_html__( 'Show me how', 'pagesathi' )
	);

	echo wp_kses_post( $html_message );
}

/**
 * PageSathi admin notice for minimum WordPress version.
 *
 * Warning when the site doesn't have the minimum required WordPress version.
 *
 * @since 1.5.0
 *
 * @return void
 */
function pagesathi_fail_wp_version() {
	$html_message = sprintf(
		'<div class="error"><h3>%1$s</h3><p>%2$s <a href="' . esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ) . '" target="_blank">%3$s</a></p></div>',
		esc_html__( 'PageSathi isn’t running because WordPress is outdated.', 'pagesathi' ),
		sprintf(
			/* translators: %s: WordPress version. */
			esc_html__( 'Update to version %s and get back to creating!', 'pagesathi' ),
			PAGESATHI_MINIMUM_WP_VERSION
		),
		esc_html__( 'Show me how', 'pagesathi' )
	);

	echo wp_kses_post( $html_message );
}
