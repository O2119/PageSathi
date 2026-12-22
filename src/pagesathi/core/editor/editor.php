<?php
namespace PageSathi\Core\Editor;

use PageSathi\Core\Breakpoints\Manager as Breakpoints_Manager;
use PageSathi\Core\Common\Modules\Ajax\Module;
use PageSathi\Core\Debug\Loading_Inspection_Manager;
use PageSathi\Core\Editor\Loader\Editor_Loader;
use PageSathi\Core\Utils\Assets_Config_Provider;
use PageSathi\Core\Utils\Collection;
use PageSathi\Core\Settings\Manager as SettingsManager;
use PageSathi\Plugin;
use PageSathi\TemplateLibrary\Source_Local;
use PageSathi\Utils;
use PageSathi\Core\Editor\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi editor.
 *
 * PageSathi editor handler class is responsible for initializing the PageSathi
 * editor and registering its display actions.
 *
 * @since 1.0.0
 */
class Editor {

	/**
	 * User capability required to access PageSathi editor.
	 */
	const EDITING_CAPABILITY = 'edit_posts';

	private const EDITOR_REQUEST_ACTIONS = [ 'pagesathi', 'pagesathi_library_direct_actions' ];

	/**
	 * Post ID.
	 *
	 * Holds the ID of the current post being edited.
	 *
	 * @since 1.0.0
	 * @access private
	 *
	 * @var int Post ID.
	 */
	private $post_id;

	/**
	 * Whether the edit mode is active.
	 *
	 * Used to determine whether we are in edit mode.
	 *
	 * @since 1.0.0
	 * @access private
	 *
	 * @var bool Whether the edit mode is active.
	 */
	private $is_edit_mode;

	/**
	 * @var Notice_Bar
	 */
	public $notice_bar;

	/**
	 * @var Promotion
	 */
	public $promotion;

	/**
	 * @var Editor_Loader
	 */
	private $loader;

	/**
	 * Init.
	 *
	 * Initialize PageSathi editor. Registers all needed actions to run PageSathi,
	 * removes conflicting actions etc.
	 *
	 * Fired by `admin_action_pagesathi` action.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param bool $to_die Optional. Whether to die at the end. Default is `true`.
	 */
	public function init( $to_die = true ) {
		$requested_id = filter_var( wp_unslash( $_REQUEST['post'] ?? '' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		if ( false === $requested_id ) {
			return;
		}

		$this->set_post_id( $requested_id );

		if ( ! $this->is_edit_mode( $this->post_id ) ) {
			return;
		}

		$document = Plugin::$instance->documents->get( $this->post_id );
		if ( ! $document || ! $document->is_editable_by_current_user() ) {
			return;
		}
		$first_edit = ! $document->is_built_with_pagesathi();
		if ( $first_edit && ! wp_verify_nonce( \PageSathi_View_Query::token( 'pagesathi_start' ) ?? '', 'pagesathi_start_' . $document->get_main_id() ) ) {
			// An old bookmark may have no nonce. Do not adopt the post until the editor confirms.
			wp_die(
				esc_html__( 'Open this document with PageSathi for the first time?', 'pagesathi' ) .
				'<p><a class="button" href="' . esc_url( $document->get_edit_url() ) . '">' .
				esc_html__( 'Continue to PageSathi', 'pagesathi' ) . '</a></p>',
				esc_html__( 'Confirm editor', 'pagesathi' ),
				[ 'response' => 403, 'back_link' => true ]
			);
			return;
		}

		// BC: From 2.9.0, the editor shouldn't handle the global post / current document.
		// Use requested id and not the global in order to avoid conflicts with plugins that changes the global post.
		$GLOBALS['wp_query'] = new \WP_Query( [
			'p' => $this->post_id,
			'post_type' => get_post_type( $this->post_id ),
		] );

		Plugin::$instance->db->switch_to_post( $this->post_id );

		Plugin::$instance->documents->switch_to_document( $document );

		if ( $first_edit ) {
			$document->set_is_built_with_pagesathi( true );
		}

		// End BC.

		Loading_Inspection_Manager::instance()->register_inspections();

		// Send MIME Type header like WP admin-header.
		@header( 'Content-Type: ' . get_option( 'html_type' ) . '; charset=' . get_option( 'blog_charset' ) );

		self::send_document_isolation_policy_header();

		// Keep the editor media modal on the classic uploader on WP 7.2+.
		add_action( 'wp_enqueue_media', [ $this, 'dequeue_media_frame_upload_script' ] );

		add_filter( 'show_admin_bar', '__return_false' );

		// Remove all WordPress actions
		remove_all_actions( 'wp_head' );
		remove_all_actions( 'wp_print_styles' );
		remove_all_actions( 'wp_print_head_scripts' );
		remove_all_actions( 'wp_footer' );

		// Handle `wp_head`
		add_action( 'wp_head', 'wp_enqueue_scripts', 1 );
		add_action( 'wp_head', 'wp_print_styles', 8 );
		add_action( 'wp_head', 'wp_print_head_scripts', 9 );
		add_action( 'wp_head', 'wp_site_icon' );
		add_action( 'wp_head', [ $this, 'editor_head_trigger' ], 30 );

		// Handle `wp_footer`
		add_action( 'wp_footer', 'wp_print_footer_scripts', 20 );
		add_action( 'wp_footer', 'wp_auth_check_html', 30 );
		add_action( 'wp_footer', [ $this, 'wp_footer' ] );

		// Handle `wp_enqueue_scripts`
		remove_all_actions( 'wp_enqueue_scripts' );

		// Also remove all scripts hooked into after_wp_tiny_mce.
		remove_all_actions( 'after_wp_tiny_mce' );

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ], 999999 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_styles' ], 999999 );

		// Setup default heartbeat options
		add_filter( 'heartbeat_settings', function( $settings ) {
			$settings['interval'] = 15;
			return $settings;
		} );

		// Tell to WP Cache plugins do not cache this request.
		Utils::do_not_cache();

		do_action( 'pagesathi/editor/init' );

		$this->get_loader()->print_root_template();

		// From the action it's an empty string, from tests its `false`
		if ( false !== $to_die ) {
			die;
		}
	}

	/**
	 * Retrieve post ID.
	 *
	 * Get the ID of the current post.
	 *
	 * @since 1.8.0
	 * @access public
	 *
	 * @return int Post ID.
	 */
	public function get_post_id() {
		return $this->post_id;
	}

	/**
	 * Redirect to new URL.
	 *
	 * Handles a PageSathi edit shortcut from a frontend page.
	 *
	 * Fired by `template_redirect` action.
	 *
	 * @since 1.6.0
	 * @access public
	 */
	public function redirect_to_new_url() {
		if ( null === \PageSathi_View_Query::token( 'pagesathi-edit' ) ) {
			return;
		}

		$document = Plugin::$instance->documents->get( get_the_ID() );

		if ( ! $document ) {
			wp_die( esc_html__( 'Document not found.', 'pagesathi' ) );
		}

		if ( ! $document->is_editable_by_current_user() || ! $document->is_built_with_pagesathi() ) {
			return;
		}

		wp_safe_redirect( $document->get_edit_url() );
		die;
	}

	/**
	 * Whether the current request targets the PageSathi editor.
	 *
	 * Unlike `is_edit_mode()`, this is not affected by temporary `set_edit_mode()` overrides.
	 *
	 * @since 4.1.0
	 * @access public
	 *
	 * @return bool Whether the current request targets the PageSathi editor.
	 */
	public function is_editor_request() {
		$common = Plugin::$instance->common;

		if ( $common ) {
			/** @var Module ajax */
			$ajax_data = $common->get_component( 'ajax' )->get_current_action_data();

			if ( ! empty( $ajax_data ) && 'get_document_config' === $ajax_data['action'] ) {
				return true;
			}
		}

		if ( $this->is_editor_admin_screen() ) {
			return true;
		}

		return $this->is_editor_ajax_request();
	}

	private function is_editor_admin_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			return false;
		}

		return 'pagesathi' === \PageSathi_View_Query::token( 'action' ) && in_array( $screen->base, [ 'post', 'toplevel_page_pagesathi-dashboard' ], true );
	}

	private function is_editor_ajax_request(): bool {
		$actions = apply_filters( 'pagesathi/editor/ajax_actions', self::EDITOR_REQUEST_ACTIONS );

		return isset( $_REQUEST['action'] ) && in_array( $_REQUEST['action'], $actions, true );
	}

	/**
	 * Whether the edit mode is active.
	 *
	 * Used to determine whether we are in the edit mode.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param int $post_id Optional. Post ID. Default is `null`, the current
	 *                     post ID.
	 *
	 * @return bool Whether the edit mode is active.
	 */
	public function is_edit_mode( $post_id = null ) {
		if ( null !== $this->is_edit_mode ) {
			return $this->is_edit_mode;
		}

		if ( empty( $post_id ) ) {
			$post_id = $this->post_id;
		}

		$document = Plugin::$instance->documents->get( $post_id );

		if ( ! $document || ! $document->is_editable_by_current_user() ) {
			return false;
		}

		/** @var Module ajax */
		$ajax_data = Plugin::$instance->common->get_component( 'ajax' )->get_current_action_data();

		if ( ! empty( $ajax_data ) && 'get_document_config' === $ajax_data['action'] ) {
			return true;
		}

		// Ajax request as Editor mode
		$actions = self::EDITOR_REQUEST_ACTIONS;

		if ( isset( $_REQUEST['action'] ) && in_array( $_REQUEST['action'], $actions, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Lock post.
	 *
	 * Mark the post as currently being edited by the current user.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param int $post_id The ID of the post being edited.
	 */
	public function lock_post( $post_id ) {
		if ( ! function_exists( 'wp_set_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}

		wp_set_post_lock( $post_id );
	}

	/**
	 * Get locked user.
	 *
	 * Check what user is currently editing the post.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param int $post_id The ID of the post being edited.
	 *
	 * @return \WP_User|false User information or false if the post is not locked.
	 */
	public function get_locked_user( $post_id ) {
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}

		$locked_user = wp_check_post_lock( $post_id );
		if ( ! $locked_user ) {
			return false;
		}

		return get_user_by( 'id', $locked_user );
	}

	/**
	 * NOTICE: This method not in use, it's here for backward compatibility.
	 *
	 * Print Editor Template.
	 *
	 * Include the wrapper template of the editor.
	 *
	 * @since 2.2.0
	 * @access public
	 */
	public function print_editor_template() {
		include PAGESATHI_PATH . 'includes/editor-templates/editor-wrapper.php';
	}

	/**
	 * Enqueue scripts.
	 *
	 * Registers all the editor scripts and enqueues them.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function enqueue_scripts() {
		remove_action( 'wp_enqueue_scripts', [ $this, __FUNCTION__ ], 999999 );

		global $wp_styles, $wp_scripts;

		// Reset global variable
		$wp_styles = new \WP_Styles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_scripts = new \WP_Scripts(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->get_loader()->register_scripts();

		/**
		 * Before editor enqueue scripts.
		 *
		 * Fires before PageSathi editor scripts are enqueued.
		 *
		 * @since 1.0.0
		 */
		do_action( 'pagesathi/editor/before_enqueue_scripts' );
		do_action( 'pagesathi/editor/before_enqueue_scripts' );

		// Tweak for WP Admin menu icons
		wp_print_styles( 'editor-buttons' );

		$this->get_loader()->enqueue_scripts();

		Plugin::$instance->controls_manager->enqueue_control_scripts();

		/**
		 * After editor enqueue scripts.
		 *
		 * Fires after PageSathi editor scripts are enqueued.
		 *
		 * @since 1.0.0
		 */
		do_action( 'pagesathi/editor/after_enqueue_scripts' );
	}

	/**
	 * Enqueue styles.
	 *
	 * Registers all the editor styles and enqueues them.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function enqueue_styles() {
		/**
		 * Before editor enqueue styles.
		 *
		 * Fires before PageSathi editor styles are enqueued.
		 *
		 * @since 1.0.0
		 */
		do_action( 'pagesathi/editor/before_enqueue_styles' );

		$this->get_loader()->register_styles();
		$this->get_loader()->enqueue_styles();

		$this->enqueue_theme_ui_styles();

		$breakpoints = Plugin::$instance->breakpoints->get_breakpoints();

		// The two breakpoints under 'tablet' need to be checked for values.
		if ( $breakpoints[ Breakpoints_Manager::BREAKPOINT_KEY_MOBILE ]->is_custom() || $breakpoints[ Breakpoints_Manager::BREAKPOINT_KEY_MOBILE_EXTRA ]->is_enabled() ) {
			wp_add_inline_style(
				'pagesathi-editor',
				'.pagesathi-device-tablet #pagesathi-preview-responsive-wrapper { width: ' . Plugin::$instance->breakpoints->get_device_min_breakpoint( Breakpoints_Manager::BREAKPOINT_KEY_TABLET ) . 'px; }'
			);
		}

		/**
		 * After editor enqueue styles.
		 *
		 * Fires after PageSathi editor styles are enqueued.
		 *
		 * @since 1.0.0
		 */
		do_action( 'pagesathi/editor/after_enqueue_styles' );
	}

	private function enqueue_theme_ui_styles() {
		$ui_theme_selected = SettingsManager::get_settings_managers( 'editorPreferences' )->get_model()->get_settings( 'ui_theme' );

		$ui_themes = [
			'light',
			'dark',
		];

		if ( 'auto' === $ui_theme_selected || ! in_array( $ui_theme_selected, $ui_themes, true ) ) {
			$ui_light_theme_media_queries = '(prefers-color-scheme: light)';
			$ui_dark_theme_media_queries = '(prefers-color-scheme: dark)';
		} else {
			$ui_light_theme_media_queries = 'none';
			$ui_dark_theme_media_queries = 'none';

			if ( 'light' === $ui_theme_selected ) {
				$ui_light_theme_media_queries = 'all';
			} elseif ( 'dark' === $ui_theme_selected ) {
				$ui_dark_theme_media_queries = 'all';
			}
		}

		$this->enqueue_theme_ui( 'light', $ui_light_theme_media_queries );
		$this->enqueue_theme_ui( 'dark', $ui_dark_theme_media_queries );
	}

	private function enqueue_theme_ui( $ui_theme, $ui_theme_media_queries = 'all' ) {
		$suffix = Utils::is_script_debug() ? '' : '.min';

		wp_enqueue_style(
			'e-theme-ui-' . $ui_theme,
			PAGESATHI_ASSETS_URL . 'css/theme-' . $ui_theme . $suffix . '.css',
			[],
			PAGESATHI_VERSION,
			$ui_theme_media_queries
		);
	}

	/**
	 * Editor head trigger.
	 *
	 * Fires the 'pagesathi/editor/wp_head' action in the head tag in PageSathi
	 * editor.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function editor_head_trigger() {
		/**
		 * PageSathi editor head.
		 *
		 * Fires on PageSathi editor head tag.
		 *
		 * Used to prints scripts or any other data in the head tag.
		 *
		 * @since 1.0.0
		 */
		do_action( 'pagesathi/editor/wp_head' );
	}

	/**
	 * WP footer.
	 *
	 * Prints PageSathi editor with all the editor templates, and render controls,
	 * widgets and content elements.
	 *
	 * Fired by `wp_footer` action.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function wp_footer() {
		$plugin = Plugin::$instance;

		$plugin->controls_manager->render_controls();
		$plugin->widgets_manager->render_widgets_content();
		$plugin->elements_manager->render_elements_content();

		$plugin->dynamic_tags->print_templates();

		$this->get_loader()->register_additional_templates();

		/**
		 * PageSathi editor footer.
		 *
		 * Fires on PageSathi editor before closing the body tag.
		 *
		 * Used to prints scripts or any other HTML before closing the body tag.
		 *
		 * @since 1.0.0
		 */
		do_action( 'pagesathi/editor/footer' );
	}

	/**
	 * Set edit mode.
	 *
	 * Used to update the edit mode.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param bool $edit_mode Whether the edit mode is active.
	 */
	public function set_edit_mode( $edit_mode ) {
		$this->is_edit_mode = $edit_mode;
	}

	/**
	 * Editor constructor.
	 *
	 * Initializing PageSathi editor and redirect from old URL structure of
	 * PageSathi editor.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function __construct() {
		Plugin::$instance->data_manager_v2->register_controller( new Data\Globals\Controller() );

		$this->notice_bar = new Notice_Bar();
		$this->promotion = new Promotion();

		add_action( 'admin_action_pagesathi', [ $this, 'init' ] );
		add_action( 'template_redirect', [ $this, 'redirect_to_new_url' ] );

		// Handle autocomplete feature for URL control.
		add_filter( 'wp_link_query_args', [ $this, 'filter_wp_link_query_args' ] );
		add_filter( 'wp_link_query', [ $this, 'filter_wp_link_query' ] );

		add_filter( 'replace_editor', [ $this, 'filter_replace_editor' ], 10, 2 );
	}

	/**
	 * Whether the Document-Isolation-Policy header should be sent on the
	 * PageSathi editor screen and the editor preview iframe.
	 *
	 * DIP places the document in its own agent cluster, which is the prerequisite
	 * for cross-origin isolation features such as SharedArrayBuffer (required by
	 * WordPress core's client-side media processing introduced in WP 7.1).
	 *
	 * Both the editor parent document and the preview iframe must send the same
	 * DIP header so they join the same agent cluster and synchronous DOM access
	 * between them (e.g. `iframe.contentWindow.pagesathiFrontend`) keeps working.
	 *
	 * The header is only honored by browsers on a secure context (HTTPS or
	 * localhost) so the helper short-circuits on insecure origins to avoid
	 * sending a header that the browser will ignore.
	 *
	 * @since 4.1.0
	 *
	 * @return bool
	 */
	public static function should_use_document_isolation_policy() {
		if ( ! is_ssl() ) {
			$raw_host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
			$host = strtolower( (string) strtok( $raw_host, ':' ) );

			if ( 'localhost' !== $host && ! str_ends_with( $host, '.localhost' ) ) {
				return false;
			}
		}

		/**
		 * Filters whether PageSathi sends the Document-Isolation-Policy header
		 * on the editor screen and preview iframe.
		 *
		 * @since 4.1.0
		 *
		 * @param bool $enabled Whether DIP is enabled. Defaults to true on a secure context.
		 */
		return (bool) apply_filters( 'pagesathi/editor/use_document_isolation_policy', true );
	}

	/**
	 * Send the Document-Isolation-Policy header for the current response.
	 *
	 * Safe to call from both the PageSathi editor screen handler and the
	 * preview iframe handler. No-op when {@see self::should_use_document_isolation_policy()}
	 * returns false.
	 *
	 * @since 4.1.0
	 */
	public static function send_document_isolation_policy_header() {
		if ( ! self::should_use_document_isolation_policy() || headers_sent() ) {
			return;
		}

		header( 'Document-Isolation-Policy: isolate-and-credentialless' );
	}

	/**
	 * @since 4.5.0
	 */
	public function dequeue_media_frame_upload_script() {
		wp_dequeue_script( 'media-frame-upload' );
	}

	/**
	 * Signals to WordPress that PageSathi is replacing the block editor on its own editor page,
	 * so that block-editor-specific behaviour (e.g. WP 7.0 COOP/COEP isolation headers) is not
	 * applied when the PageSathi editor is active.
	 *
	 * @param bool     $replace Whether the editor is being replaced.
	 * @param \WP_Post $post    The post being edited.
	 *
	 * @return bool
	 */
	public function filter_replace_editor( $replace, $post ) {
		if ( isset( $_REQUEST['action'] ) && 'pagesathi' === $_REQUEST['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		return $replace;
	}

	/**
	 * @since 2.2.0
	 * @access public
	 */
	public function filter_wp_link_query_args( $query ) {
		$library_cpt_key = array_search( Source_Local::CPT, $query['post_type'], true );
		if ( false !== $library_cpt_key ) {
			unset( $query['post_type'][ $library_cpt_key ] );
		}

		return $query;
	}

	/**
	 * @since 2.2.0
	 * @access public
	 */
	public function filter_wp_link_query( $results ) {

		// PHPCS - The user data is not used.
		if ( isset( $_POST['editor'] ) && 'pagesathi' === $_POST['editor'] ) {  // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$post_type_object = get_post_type_object( 'post' );
			$post_label = $post_type_object->labels->singular_name;

			foreach ( $results as & $result ) {
				if ( 'post' === get_post_type( $result['ID'] ) ) {
					$result['info'] = $post_label;
				}
			}
		}

		return $results;
	}

	public function set_post_id( $post_id ) {
		$this->post_id = $post_id;
	}

	/**
	 * Get loader.
	 *
	 * @return Editor_Loader
	 */
	private function get_loader() {
		if ( ! $this->loader ) {
			$this->loader = new Editor_Loader(
				new Collection( [
					'assets_url' => PAGESATHI_ASSETS_URL,
					'min_suffix' => ( Utils::is_script_debug() || Utils::is_pagesathi_tests() ) ? '' : '.min',
					'direction_suffix' => is_rtl() ? '-rtl' : '',
				] ),
				( new Assets_Config_Provider() )->set_path_resolver(
					function ( $name ) {
						return PAGESATHI_ASSETS_PATH . "js/packages/{$name}/{$name}.asset.php";
					}
				)
			);

			$this->loader->init();
		}

		return $this->loader;
	}

	/**
	 * Get elements presets.
	 *
	 * @return array
	 */
	public function get_elements_presets() {
		$element_types = Plugin::$instance->elements_manager->get_element_types();
		$presets = [];

		foreach ( $element_types as $el_type => $element ) {
			$this->check_element_for_presets( $element, $el_type, $presets );
		}

		return $presets;
	}

	/**
	 * @return void
	 */
	private function check_element_for_presets( $element, $el_type, &$presets ) {
		$element_presets = $element->get_panel_presets();

		if ( empty( $element_presets ) ) {
			return;
		}

		foreach ( $element_presets as $key => $preset ) {
			$this->maybe_add_preset( $el_type, $preset, $key, $presets );
		}
	}

	/**
	 * @return void
	 */
	private function maybe_add_preset( $el_type, $preset, $key, &$presets ) {
		if ( $this->is_valid_preset( $el_type, $preset ) ) {
			$presets[ $key ] = $preset;
		}
	}

	/**
	 * @return boolean
	 */
	private function is_valid_preset( $el_type, $preset ) {
		return isset( $preset['replacements']['custom']['originalWidget'] )
			&& $el_type === $preset['replacements']['custom']['originalWidget'];
	}
}
