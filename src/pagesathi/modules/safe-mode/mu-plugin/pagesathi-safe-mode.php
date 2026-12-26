<?php
/**
 * Plugin Name: PageSathi Safe Mode
 * Description: Safe Mode allows you to troubleshoot issues by only loading the editor, without loading the theme or any other plugin.
 * Plugin URI: https://appsathi.com
 * Author: AppSathi
 * Version: 1.0.0
 * Author URI: https://appsathi.com
 *
 * Text Domain: pagesathi
 *
 * @package PageSathi
 * @category Safe Mode
 *
 * Original upstream Plugin URI: https://elementor.com/?utm_source=safe-mode&utm_campaign=plugin-uri&utm_medium=wp-dash
 * Original upstream Author: Elementor.com
 * Original upstream Author URI: https://elementor.com/?utm_source=safe-mode&utm_campaign=author-uri&utm_medium=wp-dash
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

class PageSathi_Safe_Mode {

	const OPTION_ENABLED = 'pagesathi_safe_mode';
	const OPTION_TOKEN = self::OPTION_ENABLED . '_token';

	public function is_enabled() {
		return get_option( self::OPTION_ENABLED );
	}

	public function is_valid_token() {
		$token = filter_var( wp_unslash( $_COOKIE[ self::OPTION_TOKEN ] ?? null ), FILTER_VALIDATE_REGEXP, [
			'options' => [ 'regexp' => '/\A[a-f0-9]{64}\z/' ],
		] );
		if ( false === $token ) {
			return false;
		}
		$record = get_option( self::OPTION_TOKEN );
		return is_array( $record ) && is_int( $record['expires'] ?? null )
			&& $record['expires'] > time() && is_string( $record['digest'] ?? null )
			&& hash_equals( $record['digest'], hash( 'sha256', $token ) );
	}

	public function is_requested() {
		return 'safe' === filter_var( wp_unslash( $_REQUEST['pagesathi-mode'] ?? null ), FILTER_VALIDATE_REGEXP, [ 'options' => [ 'regexp' => '/\Asafe\z/' ] ] );
	}

	/** Read only the two editor routing fields. The constructor checks the safe-mode token first. */
	private function editor_route( string $field ): string {
		$selectors = array_intersect_key( $_GET, [ 'action' => true, 'pagesathi-preview' => true ] );
		$value = $selectors[ $field ] ?? null;
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return '';
		}
		$value = wp_unslash( (string) $value );
		return preg_match( '/\A(?:pagesathi|[1-9][0-9]*)\z/', $value ) ? $value : '';
	}

	public function is_editor() {
		return is_admin() && 'pagesathi' === $this->editor_route( 'action' );
	}

	public function is_editor_preview() {
		$value = $this->editor_route( 'pagesathi-preview' );
		return false !== filter_var( $value, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
	}

	public function is_editor_ajax() {
		// PHPCS - There is already nonce verification in the Ajax Manager
		return is_admin() && isset( $_POST['action'] ) && 'pagesathi_ajax' === $_POST['action']; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	public function add_hooks() {
		add_filter( 'pre_option_active_plugins', function () {
			return get_option( 'pagesathi_safe_mode_allowed_plugins', [] );
		} );

		add_filter( 'pre_option_stylesheet', function () {
			return 'pagesathi-safe';
		} );

		add_filter( 'pre_option_template', function () {
			return 'pagesathi-safe';
		} );

		add_action( 'pagesathi/init', function () {
			do_action( 'pagesathi/safe_mode/init' );
		} );
	}

	/**
	 * Plugin row meta.
	 *
	 * Adds row meta links to the plugin list table
	 *
	 * Fired by `plugin_row_meta` filter.
	 *
	 * @access public
	 *
	 * @param array  $plugin_meta An array of the plugin's metadata, including
	 *                            the version, author, author URI, and plugin URI.
	 * @param string $plugin_file Path to the plugin file, relative to the plugins
	 *                            directory.
	 *
	 * @return array An array of plugin row meta links.
	 */
	public function plugin_row_meta( $plugin_meta, $plugin_file, $plugin_data, $status ) {
		if ( basename( __FILE__ ) === $plugin_file ) {
			$help_url = function_exists( 'pagesathi_help_center_url' ) ? pagesathi_help_center_url() : '';
			$help_url = $help_url ?: admin_url( 'site-health.php' );
			$row_meta = [
				'docs' => '<a href="' . esc_url( $help_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn More', 'pagesathi' ) . '</a>',
			];

			$plugin_meta = array_merge( $plugin_meta, $row_meta );
		}

		return $plugin_meta;
	}

	public function __construct() {
		add_filter( 'plugin_row_meta', [ $this, 'plugin_row_meta' ], 10, 4 );

		$enabled_type = $this->is_enabled();

		if ( ! $enabled_type || ! $this->is_valid_token() ) {
			return;
		}

		if ( ! $this->is_requested() && 'global' !== $enabled_type ) {
			return;
		}

		if ( ! $this->is_editor() && ! $this->is_editor_preview() && ! $this->is_editor_ajax() ) {
			return;
		}

		$this->add_hooks();
	}
}

new PageSathi_Safe_Mode();
