<?php
namespace PageSathi;

use PageSathi\Core\Admin\Menu\Admin_Menu_Manager;
use PageSathi\Core\Kits\Manager;
use PageSathi\Includes\Settings\AdminMenuItems\Tools_Menu_Item;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Includes\Settings\AdminMenuItems\Editor_One_Tools_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi "Tools" page in WordPress Dashboard.
 *
 * PageSathi settings page handler class responsible for creating and displaying
 * PageSathi "Tools" page in WordPress dashboard.
 *
 * @since 1.0.0
 */
class Tools extends Settings_Page {

	const CAPABILITY = 'manage_options';

	/**
	 * Settings page ID for PageSathi tools.
	 */
	const PAGE_ID = 'pagesathi-tools';

	/**
	 * Clear cache.
	 *
	 * Delete post meta containing the post CSS file data. And delete the actual
	 * CSS files from the upload directory.
	 *
	 * Fired by `wp_ajax_pagesathi_clear_cache` action.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function ajax_pagesathi_clear_cache() {
		check_ajax_referer( 'pagesathi_clear_cache', '_nonce' );

		if ( ! current_user_can( static::CAPABILITY ) ) {
			wp_send_json_error( 'Permission denied' );
		}

		Plugin::$instance->files_manager->clear_cache();

		wp_send_json_success();
	}

	public function admin_post_pagesathi_site_clear_cache() {
		check_admin_referer( 'pagesathi_site_clear_cache' );

		if ( ! current_user_can( static::CAPABILITY ) ) {
			wp_die( 'Permission denied', '', [ 'response' => 403 ] );
		}

		Plugin::$instance->files_manager->clear_cache();

		$http_referer = wp_get_raw_referer();
		if ( empty( $http_referer ) ) {
			$http_referer = admin_url( 'admin.php?page=' . static::PAGE_ID );
		}

		wp_safe_redirect( $http_referer );
		die;
	}

	/**
	 * Recreate kit.
	 *
	 * Recreate default kit (only when default kit does not exist).
	 *
	 * Fired by `wp_ajax_pagesathi_recreate_kit` action.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function ajax_pagesathi_recreate_kit() {
		check_ajax_referer( 'pagesathi_recreate_kit', '_nonce' );

		if ( ! current_user_can( static::CAPABILITY ) ) {
			wp_send_json_error( 'Permission denied' );
		}

		$kit = Plugin::$instance->kits_manager->get_active_kit();

		if ( $kit->get_id() ) {
			wp_send_json_error( [ 'message' => esc_html__( 'There\'s already an active kit.', 'pagesathi' ) ], 400 );
		}

		$created_default_kit = Plugin::$instance->kits_manager->create_default();

		if ( ! $created_default_kit ) {
			wp_send_json_error( [ 'message' => esc_html__( 'An error occurred while trying to create a kit.', 'pagesathi' ) ], 500 );
		}

		update_option( Manager::OPTION_ACTIVE, $created_default_kit );

		wp_send_json_success( esc_html__( 'New kit have been created successfully', 'pagesathi' ) );
	}

	/**
	 * Replace URLs.
	 *
	 * Sends an ajax request to replace old URLs to new URLs. This method also
	 * updates all the PageSathi data.
	 *
	 * Fired by `wp_ajax_pagesathi_replace_url` action.
	 *
	 * @since 1.1.0
	 * @access public
	 */
	public function ajax_pagesathi_replace_url() {
		check_ajax_referer( 'pagesathi_replace_url', '_nonce' );

		if ( ! current_user_can( static::CAPABILITY ) ) {
			wp_send_json_error( 'Permission denied' );
		}

		$from = Utils::get_super_global_value( $_POST, 'from' ) ?? '';
		$to = Utils::get_super_global_value( $_POST, 'to' ) ?? '';

		try {
			$results = Utils::replace_urls( $from, $to );
			wp_send_json_success( $results );
		} catch ( \Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}
	}

	/**
	 * PageSathi version rollback.
	 *
	 * Rollback to previous PageSathi version.
	 *
	 * Fired by `admin_post_pagesathi_rollback` action.
	 *
	 * @since 1.5.0
	 * @access public
	 */
	public function post_pagesathi_rollback() {
		check_admin_referer( 'pagesathi_rollback' );

		if ( ! static::can_user_rollback_versions() ) {
			wp_die( esc_html__( 'Not allowed to rollback versions', 'pagesathi' ) );
		}

		$rollback_versions = $this->get_rollback_versions();
		$version = Utils::get_super_global_value( $_GET, 'version' );

		if ( empty( $version ) || ! in_array( $version, $rollback_versions, true ) ) {
			wp_die( esc_html__( 'An error occurred, the selected version is invalid. Try selecting different version.', 'pagesathi' ) );
		}

		/**
		 * Filter to allow override the rollback process.
		 * Should return an instance of `Rollback` class.
		 *
		 * @since 3.16.0
		 *
		 * @param Rollback|null $rollback The rollback instance.
		 * @param string        $version  The version to roll back to.
		 */
		$rollback = apply_filters( 'pagesathi/settings/rollback', null, $version );

		if ( ! ( $rollback instanceof Rollback ) ) {
			wp_die( esc_html__( 'No PageSathi rollback package is available for this version.', 'pagesathi' ) );
		}

		$rollback->run();

		wp_die(
			'', esc_html__( 'Rollback to Previous Version', 'pagesathi' ), [
				'response' => 200,
			]
		);
	}

	/**
	 * Tools page constructor.
	 *
	 * Initializing PageSathi "Tools" page.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function __construct() {
		parent::__construct();

		add_action( 'pagesathi/editor-one/menu/register', function ( Menu_Data_Provider $menu_data_provider ) {
			$this->register_editor_one_menu( $menu_data_provider );
		} );

		add_action( 'wp_ajax_pagesathi_clear_cache', [ $this, 'ajax_pagesathi_clear_cache' ] );
		add_action( 'admin_post_pagesathi_site_clear_cache', [ $this, 'admin_post_pagesathi_site_clear_cache' ] );
		add_action( 'wp_ajax_pagesathi_replace_url', [ $this, 'ajax_pagesathi_replace_url' ] );
		add_action( 'wp_ajax_pagesathi_recreate_kit', [ $this, 'ajax_pagesathi_recreate_kit' ] );

		add_action( 'admin_post_pagesathi_rollback', [ $this, 'post_pagesathi_rollback' ] );
	}

	private function register_editor_one_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Tools_Menu() );
	}

	public function get_warning_span( string $text ): string {
		$color = 'var(--e-one-palette-error-main)';
		return sprintf( '<span style="color: %s;">%s</span>', esc_attr( $color ), esc_html( $text ) );
	}

	private function get_rollback_versions() {
		$rollback_versions = get_transient( 'pagesathi_rollback_versions_' . PAGESATHI_VERSION );

		if ( false === $rollback_versions ) {
			$max_versions = 30;

			$versions = apply_filters( 'pagesathi/settings/rollback/versions', [] );



			$rollback_versions = [];

			$current_index = 0;
			foreach ( $versions as $version ) {
				if ( $max_versions <= $current_index ) {
					break;
				}

				$lowercase_version = strtolower( $version );
				$is_valid_rollback_version = ! preg_match( '/(trunk|beta|rc|dev)/i', $lowercase_version );

				/**
				 * Is rollback version is valid.
				 *
				 * Filters the check whether the rollback version is valid.
				 *
				 * @param bool $is_valid_rollback_version Whether the rollback version is valid.
				 */
				$is_valid_rollback_version = apply_filters(
					'pagesathi/settings/tools/rollback/is_valid_rollback_version',
					$is_valid_rollback_version,
					$lowercase_version
				);

				if ( ! $is_valid_rollback_version ) {
					continue;
				}

				if ( version_compare( $version, PAGESATHI_VERSION, '>=' ) ) {
					continue;
				}

				++$current_index;
				$rollback_versions[] = $version;
			}

			set_transient( 'pagesathi_rollback_versions_' . PAGESATHI_VERSION, $rollback_versions, WEEK_IN_SECONDS );
		}

		return $rollback_versions;
	}

	/**
	 * Create tabs.
	 *
	 * Return the tools page tabs, sections and fields.
	 *
	 * @since 1.5.0
	 * @access protected
	 *
	 * @return array An array with the page tabs, sections and fields.
	 */
	protected function create_tabs() {
		$rollback_html = '<select class="pagesathi-rollback-select">';

		foreach ( $this->get_rollback_versions() as $version ) {
			$rollback_html .= "<option value='{$version}'>$version</option>";
		}
		$rollback_html .= '</select>';

		$tabs = [
			'general' => [
				'label' => esc_html__( 'General', 'pagesathi' ),
				'sections' => [
					'tools' => [
						'fields' => [
							'clear_cache' => [
								'label' => esc_html__( 'PageSathi Cache', 'pagesathi' ),
								'field_args' => [
									'type' => 'raw_html',
									'html' => sprintf( '<button data-nonce="%s" data-id="pagesathi-tools-general-button-clear-files-data" class="button pagesathi-button-spinner" id="pagesathi-clear-cache-button">%s</button>', wp_create_nonce( 'pagesathi_clear_cache' ), esc_html__( 'Clear Files & Data', 'pagesathi' ) ),
									'desc' => esc_html__( "Clear outdated CSS files and cached data in the database (rendered HTML, JS/CSS assets, etc.). We'll regenerate those files the next time someone visits any page on your website.", 'pagesathi' ),
								],
							],
							'reset_api_data' => [
								'label' => esc_html__( 'Sync Library', 'pagesathi' ),
								'field_args' => [
									'type' => 'raw_html',
									'html' => sprintf( '<button data-nonce="%s" data-id="pagesathi-tools-general-button-sync-library" class="button pagesathi-button-spinner" id="pagesathi-library-sync-button">%s</button>', wp_create_nonce( 'pagesathi_reset_library' ), esc_html__( 'Sync Library', 'pagesathi' ) ),
									'desc' => esc_html__( 'The template library updates daily. You can also manually update it by clicking on the sync button.', 'pagesathi' ),
								],
							],
						],
					],
				],
			],
			'replace_url' => [
				'label' => esc_html__( 'Replace URL', 'pagesathi' ),
				'sections' => [
					'replace_url' => [
						'callback' => function() {
							echo '<h2>' . esc_html__( 'Replace URL', 'pagesathi' ) . '</h2>';
							printf(
								'<p><strong>%1$s</strong> %2$s</p>',
								esc_html__( 'Important:', 'pagesathi' ),
								sprintf(
									/* translators: 1: Link open tag, 2: Link close tag. */
									esc_html__( 'It is strongly recommended to %1$sbackup the database%2$s before using replacing URLs.', 'pagesathi' ),
									'<a href="' . esc_url( (function_exists( 'pagesathi_help_center_url' ) ? \pagesathi_help_center_url() : admin_url( 'site-health.php' )) ) . '" target="_blank">',
									'</a>'
								)
							);
						},
						'fields' => [
							'replace_url' => [
								'label' => esc_html__( 'Update Site Address (URL)', 'pagesathi' ),
								'field_args' => [
									'type' => 'raw_html',
									'html' => sprintf( '<input type="text" name="from" placeholder="https://old.example.com" class="large-text"><input type="text" name="to" placeholder="https://new.example.com" class="large-text"><button data-nonce="%s" data-id="pagesathi-tools-replace_url-button-replace-url" class="button pagesathi-button-spinner" id="pagesathi-replace-url-button">%s</button>', wp_create_nonce( 'pagesathi_replace_url' ), esc_html__( 'Replace URL', 'pagesathi' ) ),
									'desc' => esc_html__( 'Enter your old and new URLs for your WordPress installation, to update all PageSathi data (Relevant for domain transfers or move to \'HTTPS\').', 'pagesathi' ),
								],
							],
						],
					],
				],
			],
			'versions' => [
				'show_if' => static::can_user_rollback_versions() && ! empty( $this->get_rollback_versions() ),
				'label' => esc_html__( 'Version Control', 'pagesathi' ),
				'sections' => [
					'rollback' => [
						'label' => esc_html__( 'Rollback to Previous Version', 'pagesathi' ),
						'callback' => function() {
							$intro_text = sprintf(
								/* translators: %s: PageSathi version. */
								esc_html__( 'Experiencing an issue with PageSathi version %s? Rollback to a previous version before the issue appeared.', 'pagesathi' ),
								PAGESATHI_VERSION
							);
							$intro_text = '<p>' . $intro_text . '</p>';

							Utils::print_unescaped_internal_string( $intro_text );
						},
						'fields' => [
							'rollback' => [
								'label' => esc_html__( 'Rollback Version', 'pagesathi' ),
								'field_args' => [
									'type' => 'raw_html',
									'html' => sprintf(
										$rollback_html . '<button data-placeholder-text="%1$s v{VERSION}" data-placeholder-url="%2$s" class="button pagesathi-button-spinner pagesathi-rollback-button">%1$s</button>',
										esc_html__( 'Reinstall', 'pagesathi' ),
										wp_nonce_url( admin_url( 'admin-post.php?action=pagesathi_rollback&version=VERSION' ), 'pagesathi_rollback' )
									),
									'desc' => $this->get_warning_span( esc_html__( 'Warning: Please back up your database before making the rollback.', 'pagesathi' ) ),
								],
							],
						],
					],
					'beta' => [
						'show_if' => $this->display_beta_tester(),
						'label' => esc_html__( 'Become a Beta Tester', 'pagesathi' ),
						'callback' => function() {
							echo '<p>' .
								esc_html__( 'Turn-on Beta Tester, to get notified when a new beta version of Elementor or Elementor Pro is available. The Beta version will not install automatically. You always have the option to ignore it.', 'pagesathi' ) .
								'</p>';
							echo '<p>' . sprintf(
								/* translators: 1: Link open tag, 2: Link close tag. */
								esc_html__( '%1$sClick here%2$s %3$sto join our first-to-know email updates.%4$s', 'pagesathi' ),
								'<a id="beta-tester-first-to-know" class="pagesathi-become-a-beta-tester" href="#">',
								'</a>',
								'<span class="pagesathi-become-a-beta-tester">',
								'</span>',
							) . '</p>';
						},
						'fields' => [
							'beta' => [
								'full_field_id' => 'elementor_beta',
								'label' => esc_html__( 'Beta Tester', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => 'no',
									'options' => [
										'no' => esc_html__( 'Disable', 'pagesathi' ),
										'yes' => esc_html__( 'Enable', 'pagesathi' ),
									],
									'desc' => $this->get_warning_span( esc_html__( 'Please Note: We do not recommend updating to a beta version on production sites.', 'pagesathi' ) ),
								],
							],
						],
					],
				],
			],
		];

		if ( ! Plugin::$instance->kits_manager->get_active_kit()->get_id() ) {
			$tabs['general']['sections']['tools']['fields']['recreate_kit'] = [
				'label' => esc_html__( 'Recreate Kit', 'pagesathi' ),
				'field_args' => [
					'type' => 'raw_html',
					'html' => sprintf( '<button data-nonce="%s" class="button pagesathi-button-spinner" id="pagesathi-recreate-kit-button">%s</button>', wp_create_nonce( 'pagesathi_recreate_kit' ), esc_html__( 'Recreate Kit', 'pagesathi' ) ),
					'desc' => esc_html__( 'It seems like your site doesn\'t have any active Kit. The active Kit includes all of your Site Settings. By recreating your Kit you will able to start edit your Site Settings again.', 'pagesathi' ),
				],
			];
		}
		return $tabs;
	}

	/**
	 * Get tools page title.
	 *
	 * Retrieve the title for the tools page.
	 *
	 * @since 1.5.0
	 * @access protected
	 *
	 * @return string Tools page title.
	 */
	protected function get_page_title() {
		return esc_html__( 'Tools', 'pagesathi' );
	}

	/**
	 * Check if the current user can access the version control tab and rollback versions.
	 *
	 * @return bool
	 */
	public static function can_user_rollback_versions() {
		return false;
	}

	/**
	 * Check if the beta tester should be displayed.
	 *
	 * @since 3.19.0
	 *
	 * @return bool
	 */
	public function display_beta_tester(): bool {
		$display_beta_tester = false;
		/**
		 * Filter to allow override the display of the beta tester.
		 *
		 * @param bool $display_beta_tester Whether to display the beta tester.
		 *
		 * @since 3.19.0
		 *
		 * return bool
		 */
		return apply_filters( 'pagesathi/admin/show_beta_tester', $display_beta_tester );
	}
}
