<?php
namespace PageSathi\Core\Common;

use PageSathi\Core\Base\App as BaseApp;
use PageSathi\Core\Common\Modules\Ajax\Module as Ajax;
use PageSathi\Core\Common\Modules\Finder\Module as Finder;
use PageSathi\Core\Common\Modules\Connect\Module as Connect;
use PageSathi\Core\Common\Modules\EventTracker\Module as Event_Tracker;
use PageSathi\Core\Common\Modules\EventsManager\Module as Events_Manager;
use PageSathi\Core\Files\Uploads_Manager;
use PageSathi\Icons_Manager;
use PageSathi\Plugin;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * App
 *
 * PageSathi's common app that groups shared functionality, components and configuration
 *
 * @since 2.3.0
 */
class App extends BaseApp {

	private $templates = [];

	/**
	 * App constructor.
	 *
	 * @since 2.3.0
	 * @access public
	 */
	public function __construct() {
		$this->add_default_templates();

		add_action( 'pagesathi/editor/before_enqueue_scripts', [ $this, 'register_scripts' ], 9 );
		add_action( 'admin_enqueue_scripts', [ $this, 'register_scripts' ], 9 );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_scripts' ], 9 );

		add_action( 'pagesathi/editor/before_enqueue_styles', [ $this, 'register_styles' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'register_styles' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_styles' ], 9 );

		add_action( 'pagesathi/editor/footer', [ $this, 'print_templates' ] );
		add_action( 'admin_footer', [ $this, 'print_templates' ] );
		add_action( 'wp_footer', [ $this, 'print_templates' ] );
	}

	/**
	 * Init components
	 *
	 * Initializing common components.
	 *
	 * @since 2.3.0
	 * @access public
	 */
	public function init_components() {
		$this->add_component( 'ajax', new Ajax() );

		if ( current_user_can( 'manage_options' ) ) {
			if ( ! is_customize_preview() ) {
				$this->add_component( 'finder', new Finder() );
			}
		}

		$this->add_component( 'connect', new Connect() );

		$this->add_component( 'event-tracker', new Event_Tracker() );

		Plugin::$instance->experiments->add_feature( Events_Manager::get_experimental_data() );

		if ( Plugin::$instance->experiments->is_feature_active( Events_Manager::EXPERIMENT_NAME ) ) {
			$this->add_component( 'events-manager', new Events_Manager() );
		}
	}

	/**
	 * Get name.
	 *
	 * Retrieve the app name.
	 *
	 * @since 2.3.0
	 * @access public
	 *
	 * @return string Common app name.
	 */
	public function get_name() {
		return 'common';
	}

	/**
	 * Register scripts.
	 *
	 * Register common scripts.
	 *
	 * @since 2.3.0
	 * @access public
	 */
	public function register_scripts() {
		wp_register_script(
			'pagesathi-vendors-redux',
			$this->get_js_assets_url( 'vendors-redux' ),
			[
				'react',
				'react-dom',
			],
			PAGESATHI_VERSION,
			true
		);

		wp_register_script(
			'pagesathi-common-modules',
			$this->get_js_assets_url( 'common-modules' ),
			[
				'pagesathi-vendors-redux',
			],
			PAGESATHI_VERSION,
			true
		);

		wp_register_script(
			'backbone-marionette',
			$this->get_js_assets_url( 'backbone.marionette', 'assets/lib/backbone/' ),
			[
				'backbone',
			],
			'2.4.5.e1',
			true
		);

		wp_register_script(
			'backbone-radio',
			$this->get_js_assets_url( 'backbone.radio', 'assets/lib/backbone/' ),
			[
				'backbone',
			],
			'1.0.4',
			true
		);

		wp_register_script(
			'pagesathi-dialog',
			$this->get_js_assets_url( 'dialog', 'assets/lib/dialog/' ),
			[
				'jquery-ui-position',
			],
			'4.9.0',
			true
		);

		wp_enqueue_script(
			'pagesathi-common',
			$this->get_js_assets_url( 'common' ),
			[
				'jquery',
				'jquery-ui-draggable',
				'backbone-marionette',
				'backbone-radio',
				'pagesathi-common-modules',
				'pagesathi-web-cli',
				'pagesathi-dialog',
				'wp-api-request',
				'pagesathi-dev-tools',
			],
			PAGESATHI_VERSION,
			true
		);

		wp_set_script_translations( 'pagesathi-common', 'pagesathi' );

		$this->print_config( 'pagesathi-common' );

		// Used for external plugins.
		do_action( 'pagesathi/common/after_register_scripts', $this );
	}

	/**
	 * Register styles.
	 *
	 * Register common styles.
	 *
	 * @since 2.3.0
	 * @access public
	 */
	public function register_styles() {
		wp_register_style(
			'pagesathi-icons',
			$this->get_css_assets_url( 'pagesathi-icons', 'assets/lib/lucide/' ),
			[],
			Icons_Manager::PAGESATHI_ICONS_VERSION
		);

		wp_enqueue_style(
			'pagesathi-common',
			$this->get_css_assets_url( 'common', null, 'default', true ),
			[
				'pagesathi-icons',
			],
			PAGESATHI_VERSION
		);

		wp_enqueue_style(
			'e-theme-ui-light',
			$this->get_css_assets_url( 'theme-light' ),
			[],
			PAGESATHI_VERSION
		);
	}

	/**
	 * Add template.
	 *
	 * @since 2.3.0
	 * @access public
	 *
	 * @param string $template Can be either a link to template file or template
	 *                         HTML content.
	 * @param string $type     Optional. Whether to handle the template as path
	 *                         or text. Default is `path`.
	 */
	public function add_template( $template, $type = 'path' ) {
		if ( 'path' === $type ) {
			ob_start();

			include $template;

			$template = ob_get_clean();
		}

		$this->templates[] = $template;
	}

	/**
	 * Print Templates
	 *
	 * Prints all registered templates.
	 *
	 * @since 2.3.0
	 * @access public
	 */
	public function print_templates() {
		foreach ( $this->templates as $template ) {
			echo $template; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	private function get_pagesathi_license_management_settings(): array {
		$can_manage = current_user_can( 'manage_options' );
		$settings = [ 'canManage' => $can_manage, 'url' => '' ];
		if ( ! $can_manage || ! class_exists( '\PageSathiPro\License\Admin', false ) || ! class_exists( '\AppSathi_PageSathi_Activation', false ) ) {
			return $settings;
		}
		$suffix = '_page_' . \PageSathiPro\License\Admin::PAGE_ID;
		foreach ( ( $GLOBALS['_registered_pages'] ?? [] ) as $hook => $registered ) {
			if ( $registered && is_string( $hook ) && substr( $hook, -strlen( $suffix ) ) === $suffix && false !== has_action( $hook ) ) {
				$settings['url'] = \PageSathiPro\License\Admin::get_url();
				break;
			}
		}
		return $settings;
	}

	/**
	 * Get init settings.
	 *
	 * Define the default/initial settings of the common app.
	 *
	 * @since 2.3.0
	 * @access protected
	 *
	 * @return array
	 */
	protected function get_init_settings() {
		$active_experimental_features = Plugin::$instance->experiments->get_active_features();
		$all_experimental_features = Plugin::$instance->experiments->get_features();

		$active_experimental_features = array_fill_keys( array_keys( $active_experimental_features ), true );
		$all_experimental_features = array_map(
			function( $feature ) {
				return Plugin::$instance->experiments->is_feature_active( $feature['name'] );
			},
			$all_experimental_features
		);

		$config = [
			'version' => PAGESATHI_VERSION,
			'isRTL' => is_rtl(),
			'isDebug' => ( defined( 'WP_DEBUG' ) && WP_DEBUG ),
			'isPageSathiDebug' => Utils::is_pagesathi_debug(),
			'activeModules' => array_keys( $this->get_components() ),
			'experimentalFeatures' => $active_experimental_features,
			'allExperimentalFeatures' => $all_experimental_features,
			'licenseManagement' => $this->get_pagesathi_license_management_settings(),
			'urls' => [
				'assets' => PAGESATHI_ASSETS_URL,
				'editorPromoImage' => PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg',
				'rest' => get_rest_url(),
				'helpCenter' => function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'admin.php?page=pagesathi-help-center' ),
			],
			'filesUpload' => [
				'unfilteredFiles' => Uploads_Manager::are_unfiltered_uploads_enabled(),
			],
			'editor_events' => Events_Manager::get_editor_events_config(),
			'allowedHTMLWrapperTags' => Utils::get_allowed_html_wrapper_tags(),
		];

		/**
		 * Localize common settings.
		 *
		 * Filters the editor localized settings.
		 *
		 * @since 1.0.0
		 *
		 * @param array $config  Common configuration.
		 */
		return apply_filters( 'pagesathi/common/localize_settings', $config );
	}

	/**
	 * Add default templates.
	 *
	 * Register common app default templates.
	 *
	 * @since 2.3.0
	 * @access private
	 */
	private function add_default_templates() {
		$default_templates = [
			'includes/editor-templates/library-layout.php',
		];

		foreach ( $default_templates as $template ) {
			$this->add_template( PAGESATHI_PATH . $template );
		}
	}
}
