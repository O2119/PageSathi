<?php
namespace PageSathi\Modules\AdminBar;

use PageSathi\Core\Base\Document;
use PageSathi\Core\Base\App as BaseApp;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseApp {
	/**
	 * @var Document[]
	 */
	private $documents = [];

	/**
	 * @return bool
	 */
	public static function is_active() {
		return is_admin_bar_showing();
	}

	/**
	 * @return string
	 */
	public function get_name() {
		return 'admin-bar';
	}

	/**
	 * Collect the documents that was rendered in the current page.
	 *
	 * @param Document $document
	 * @param $is_excerpt
	 */
	public function add_document_to_admin_bar( Document $document, $is_excerpt ) {
		if (
			$is_excerpt ||
			! $document::get_property( 'show_on_admin_bar' ) ||
			! $document->is_editable_by_current_user()
		) {
			return;
		}

		$this->documents[ $document->get_main_id() ] = $document;
	}

	/**
	 * Scripts for module.
	 */
	public function enqueue_scripts() {
		if ( empty( $this->documents ) ) {
			return;
		}

		// Should load 'pagesathi-admin-bar' before 'admin-bar'
		wp_dequeue_script( 'admin-bar' );

		wp_enqueue_script(
			'pagesathi-admin-bar',
			$this->get_js_assets_url( 'pagesathi-admin-bar' ),
			[ 'pagesathi-frontend-modules' ],
			PAGESATHI_VERSION,
			true
		);

		// This is a core script of WordPress, it is not required to pass the 'ver' argument.
		// We should add dependencies to make sure that 'pagesathi-admin-bar' is loaded before 'admin-bar'.
		wp_enqueue_script(
			'admin-bar',
			null,
			[ 'pagesathi-admin-bar' ],
			false, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
			true
		);

		$this->print_config( 'pagesathi-admin-bar' );
	}

	/**
	 * Creates admin bar menu items config.
	 *
	 * @return array
	 */
	public function get_init_settings() {
		$settings = [];

		if ( ! empty( $this->documents ) ) {
			$settings['pagesathi_edit_page'] = $this->get_edit_button_config();
		}

		/**
		 * Admin bar settings in the frontend.
		 *
		 * Register admin_bar config to parse later in the frontend and add to the admin bar with JS.
		 *
		 * @since 3.0.0
		 *
		 * @param array $settings the admin_bar config
		 */
		$settings = apply_filters( 'pagesathi/frontend/admin_bar/settings', $settings );

		return $settings;
	}

	/**
	 * Creates the config for 'Edit with PageSathi' menu item.
	 *
	 * @return array
	 */
	private function get_edit_button_config() {
		$queried_object_id = get_queried_object_id();
		$href = null;

		if ( is_singular() && isset( $this->documents[ $queried_object_id ] ) ) {
			$href = $this->documents[ $queried_object_id ]->get_edit_url();

			unset( $this->documents[ $queried_object_id ] );
		}

		return [
			'id' => 'pagesathi_edit_page',
			'title' => esc_html__( 'Edit with PageSathi', 'pagesathi' ),
			'href' => $href,
			'children' => array_map( function ( $document ) {
				return [
					'id' => "pagesathi_edit_doc_{$document->get_main_id()}",
					'title' => $document->get_post()->post_title,
					'sub_title' => $document::get_title(),
					'href' => $document->get_edit_url(),
				];
			}, $this->documents ),
		];
	}

	public function add_clear_cache_in_admin_bar( $admin_bar_config ): array {
		if ( current_user_can( 'manage_options' ) ) {
			$clear_cache_url = add_query_arg(
				[
					'_wpnonce' => wp_create_nonce( 'pagesathi_site_clear_cache' ),
				],
				admin_url( 'admin-post.php?action=pagesathi_site_clear_cache' ),
			);

			$admin_bar_config['pagesathi_edit_page']['children'][] = [
				'id' => 'pagesathi_site_clear_cache',
				'title' => esc_html__( 'Clear Files & Data', 'pagesathi' ),
				'sub_title' => esc_html__( 'Site', 'pagesathi' ),
				'href' => $clear_cache_url,
			];
		}

		return $admin_bar_config;
	}

	/**
	 * Module constructor.
	 */
	public function __construct() {
		add_action( 'pagesathi/frontend/before_get_builder_content', [ $this, 'add_document_to_admin_bar' ], 10, 2 );
		add_action( 'wp_footer', [ $this, 'enqueue_scripts' ], 11 /* after third party scripts */ );

		add_filter( 'pagesathi/frontend/admin_bar/settings', [ $this, 'add_clear_cache_in_admin_bar' ], 500 );
	}
}
