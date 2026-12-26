<?php
namespace PageSathi\App\Modules\Onboarding;

use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Core\Common\Modules\Ajax\Module as Ajax;
use PageSathi\Core\Common\Modules\Connect\Apps\Library;
use PageSathi\Core\Files\Uploads_Manager;
use PageSathi\Includes\EditorAssetsAPI;
use PageSathi\Plugin;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Onboarding Module
 *
 * Responsible for initializing PageSathi App functionality
 *
 * @since 3.6.0
 */
class Module extends BaseModule {

	const VERSION = '1.0.0';
	const ONBOARDING_OPTION = 'pagesathi_onboarded';
	private const LEGACY_ONBOARDING_OPTION = 'elementor_onboarded';

	const EXPERIMENT_EMPHASIZE_CONNECT_BENEFITS = 'emphasizeConnectBenefits101';
	const EXPERIMENT_OFFER_THEME_CHOICES_HELLO_BIZ = 'offerThemeChoicesHelloBiz201';
	const EXPERIMENT_EMPHASIZE_THEME_VALUE_AUDIENCE_202 = 'emphasizeThemeValueAudience202';
	const EXPERIMENT_UPDATE_COPY_VISUALS = 'updateCopyVisuals401';
	const EXPERIMENT_REDUCE_HIERARCHY_BLANK_OPTION = 'reduceHierarchyBlankOption402';

	private ?API $editor_assets_api = null;

	public static function get_onboarding_status() {
		$missing = new \stdClass();
		$value = get_option( self::ONBOARDING_OPTION, $missing );

		if ( $missing === $value ) {
			return \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state()
				? get_option( self::LEGACY_ONBOARDING_OPTION )
				: false;
		}

		return $value;
	}

	/**
	 * Get name.
	 *
	 * @since 3.6.0
	 * @access public
	 *
	 * @return string
	 */
	public function get_name() {
		return 'onboarding';
	}

	private function is_experiment_enabled( string $experiment_key ) {
		$editor_assets_api = $this->get_editor_assets_api();

		if ( null === $editor_assets_api ) {
			return false;
		}

		return $editor_assets_api->is_experiment_enabled( $experiment_key );
	}

	private function is_hello_theme_activated(): bool {
		$current_theme = get_option( 'template' );
		$hello_theme_variants = [ 'hello-elementor', 'hello-biz', 'hello-commerce', 'hello-theme' ];

		return in_array( $current_theme, $hello_theme_variants, true );
	}

	private function get_editor_assets_api(): ?API {
		if ( null !== $this->editor_assets_api ) {
			return $this->editor_assets_api;
		}

		$editor_assets_api_instance = new EditorAssetsAPI( $this->get_editor_assets_api_config() );
		$this->editor_assets_api = new API( $editor_assets_api_instance );

		return $this->editor_assets_api;
	}

	private function get_editor_assets_api_config(): array {
		return [
			EditorAssetsAPI::ASSETS_DATA_URL => 'https://assets.elementor.com/ab-testing/v1/ab-testing.json',
			EditorAssetsAPI::ASSETS_DATA_TRANSIENT_KEY => '_pagesathi_ab_testing_data',
			EditorAssetsAPI::ASSETS_DATA_KEY => 'ab-testing',
		];
	}

	/**
	 * Set Onboarding Settings
	 *
	 * Creates an array of module settings that is localized into the JS App config.
	 *
	 * @since 3.6.0
	 */
	private function set_onboarding_settings() {
		if ( ! Plugin::$instance->common ) {
			return;
		}

		// Get the published pages and posts
		$pages_and_posts = new \WP_Query( [
			'post_type' => [ 'page', 'post' ],
			'post_status' => 'publish',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'no_found_rows' => true,
		] );

		$custom_site_logo_id = get_theme_mod( 'custom_logo' );
		$custom_logo_src = wp_get_attachment_image_src( $custom_site_logo_id, 'full' );
		$site_name = get_option( 'blogname', '' );

		$hello_theme = wp_get_theme( 'hello-elementor' );
		$hello_theme_errors = is_object( $hello_theme->errors() ) ? $hello_theme->errors()->errors : [];

		/** @var Library $library */
		$library = Plugin::$instance->common->get_component( 'connect' )->get_app( 'library' );
		$is_editor_one_active = Plugin::$instance->experiments->is_feature_active( 'e_editor_one' );

		Plugin::$instance->app->set_settings( 'onboarding', [
			'eventPlacement' => 'Onboarding wizard',
			'onboardingAlreadyRan' => self::get_onboarding_status(),
			'onboardingVersion' => self::VERSION,
			'isLibraryConnected' => $library->is_connected(),
			// Used to check if the Hello Elementor theme is installed but not activated.
			'helloInstalled' => empty( $hello_theme_errors['theme_not_found'] ),
			'helloActivated' => $this->is_hello_theme_activated(),
			// The "Use Hello theme on my site" checkbox should be checked by default only if this condition is met.
			'helloOptOut' => count( $pages_and_posts->posts ) < 5,
			'siteName' => esc_html( $site_name ),
			'isUnfilteredFilesEnabled' => Uploads_Manager::are_unfiltered_uploads_enabled(),
			'isEditorOneActive' => $is_editor_one_active,
			'urls' => [
				'kitLibrary' => Plugin::$instance->app->get_base_url() . '&source=onboarding#/kit-library?order[direction]=desc&order[by]=featuredIndex',
				'sitePlanner' => add_query_arg( [
					'type' => 'editor',
					'siteUrl' => esc_url( home_url() ),
					'siteName' => esc_html( $site_name ),
					'siteDescription' => esc_html( get_bloginfo( 'description' ) ),
					'siteLanguage' => get_locale(),
				], 'https://planner.elementor.com/onboarding.html' ),
				'createNewPage' => Plugin::$instance->documents->get_create_new_post_url(),
				'connect' => $library->get_admin_url( 'authorize', [
					'utm_source' => 'onboarding-wizard',
					'utm_campaign' => 'connect-account',
					'utm_medium' => 'wp-dash',
					'utm_term' => self::VERSION,
					'source' => 'generic',
				] ),
				'upgrade' => PAGESATHI_PLANS_URL,
				'signUp' => $library->get_admin_url( 'authorize', [
					'utm_source' => 'onboarding-wizard',
					'utm_campaign' => 'connect-account',
					'utm_medium' => 'wp-dash',
					'utm_term' => self::VERSION,
					'source' => 'generic',
					'screen_hint' => 'signup',
				] ),
			],
			'siteLogo' => [
				'id' => $custom_site_logo_id,
				'url' => $custom_logo_src ? $custom_logo_src[0] : '',
			],
			'utms' => [
				'connectTopBar' => '&utm_content=top-bar',
				'connectCta' => '&utm_content=cta-button',
				'connectCtaLink' => '&utm_content=cta-link',
			],
			'nonce' => wp_create_nonce( 'onboarding' ),
			'experiment' => true,
			'isExperiment101Enabled' => $this->is_experiment_enabled( self::EXPERIMENT_EMPHASIZE_CONNECT_BENEFITS ),
			'isExperiment201Enabled' => $this->is_experiment_enabled( self::EXPERIMENT_OFFER_THEME_CHOICES_HELLO_BIZ ),
			'isExperiment202Enabled' => $this->is_experiment_enabled( self::EXPERIMENT_EMPHASIZE_THEME_VALUE_AUDIENCE_202 ),
			'isExperiment401Enabled' => $this->is_experiment_enabled( self::EXPERIMENT_UPDATE_COPY_VISUALS ),
			'isExperiment402Enabled' => $this->is_experiment_enabled( self::EXPERIMENT_REDUCE_HIERARCHY_BLANK_OPTION ),
			'accountScreen' => Account_Screen_Assets::get_editor_config(),
			'experimentNames' => [
				'101' => self::EXPERIMENT_EMPHASIZE_CONNECT_BENEFITS,
				'201' => self::EXPERIMENT_OFFER_THEME_CHOICES_HELLO_BIZ,
				'202' => self::EXPERIMENT_EMPHASIZE_THEME_VALUE_AUDIENCE_202,
				'401' => self::EXPERIMENT_UPDATE_COPY_VISUALS,
				'402' => self::EXPERIMENT_REDUCE_HIERARCHY_BLANK_OPTION,
			],
			'pageSubheading' => $is_editor_one_active ? __( 'Choose the capabilities you need to bring your vision to life', 'pagesathi' ) : __( 'Which Elementor Pro features do you need to bring your creative vision to life?', 'pagesathi' ),
			'pageHeading' => $is_editor_one_active ? __( ' Elevate your website with additional features.', 'pagesathi' ) : __( 'Elevate your website with additional Pro features.', 'pagesathi' ),
		] );
	}

	/**
	 * Get Permission Error Response
	 *
	 * Returns the response that is returned when the user's capabilities are not sufficient for performing an action.
	 *
	 * @since 3.6.4
	 *
	 * @return array
	 */
	private function get_permission_error_response() {
		return [
			'status' => 'error',
			'payload' => [
				'error_message' => esc_html__( 'You do not have permission to perform this action.', 'pagesathi' ),
			],
		];
	}

	/**
	 * Maybe Update Site Logo
	 *
	 * If a new name is provided, it will be updated as the Site Name.
	 *
	 * @since 3.6.0
	 *
	 * @return array
	 */
	private function maybe_update_site_name( array $data ) {
		$problem_error = [
			'status' => 'error',
			'payload' => [
				'error_message' => esc_html__( 'There was a problem setting your site name.', 'pagesathi' ),
			],
		];

		if ( ! is_string( $data['siteName'] ?? null ) || '' === trim( $data['siteName'] ) ) {
			return $problem_error;
		}

		/**
		 * Onboarding Site Name
		 *
		 * Filters the new site name passed by the user to update in PageSathi's onboarding process.
		 * PageSathi runs `esc_html()` on the Site Name passed by the user for security reasons. If a user wants to
		 * include special characters in their site name, they can use this filter to override it.
		 *
		 * @since 3.6.0
		 *
		 * @param string Escaped new site name
		 */
		$new_site_name = apply_filters( 'pagesathi/onboarding/site-name', $data['siteName'] );

		// The site name is sanitized in `update_options()`
		update_option( 'blogname', $new_site_name );

		return [
			'status' => 'success',
			'payload' => [
				'siteNameUpdated' => true,
			],
		];
	}

	/**
	 * Maybe Update Site Logo
	 *
	 * If an image attachment ID is provided, it will be updated as the Site Logo Theme Mod.
	 *
	 * @since 3.6.0
	 *
	 * @return array
	 */
	private function maybe_update_site_logo( array $data ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return $this->get_permission_error_response();
		}

		$data_error = [
			'status' => 'error',
			'payload' => [
				'error_message' => esc_html__( 'There was a problem setting your site logo.', 'pagesathi' ),
			],
		];

		// If there is no attachment ID passed or it is not a valid ID, exit here.
		$id = $data['attachmentId'] ?? null;
		if ( ! is_int( $id ) && ! is_string( $id ) ) {
			return $data_error;
		}

		$absint_attachment_id = filter_var( $id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );

		if ( false === $absint_attachment_id || ! wp_attachment_is_image( $absint_attachment_id ) || ! current_user_can( 'edit_post', $absint_attachment_id ) ) {
			return $data_error;
		}

		$attachment_url = wp_get_attachment_url( $absint_attachment_id );

		// Check if the attachment exists. If it does not, exit here.
		if ( ! $attachment_url ) {
			return $data_error;
		}

		set_theme_mod( 'custom_logo', $absint_attachment_id );

		return [
			'status' => 'success',
			'payload' => [
				'siteLogoUpdated' => true,
			],
		];
	}

	/**
	 * Maybe Upload Logo Image
	 *
	 * If an image file upload is provided, and it passes validation, it will be uploaded to the site's Media Library.
	 *
	 * @since 3.6.0
	 *
	 * @return array
	 */
	private function maybe_upload_logo_image( array $file ) {
		$error_message = esc_html__( 'There was a problem uploading your file.', 'pagesathi' );

		if ( ! current_user_can( 'upload_files' ) ) {
			return $this->get_permission_error_response();
		}

		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $file['name'] ?? null )
			|| ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] )
			|| ! is_int( $file['size'] ?? null ) || $file['size'] <= 0 || $file['size'] > wp_max_upload_size() ) {
			return [
				'status' => 'error',
				'payload' => [
					'error_message' => $error_message,
				],
			];
		}

		$file['name'] = sanitize_file_name( $file['name'] );
		$is_svg = 'svg' === strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( $is_svg ) {
			if ( ! Uploads_Manager::are_unfiltered_uploads_enabled() ) {
				wp_send_json_error( 'To upload SVG files, you must allow uploading unfiltered files.' );
			}
			$file['type'] = 'image/svg+xml';
			Plugin::$instance->uploads_manager->set_pagesathi_upload_state( true );
		} else {
			$type = wp_check_filetype( $file['name'] );
			if ( ! $type['type'] || 0 !== strpos( $type['type'], 'image/' ) || wp_get_image_mime( $file['tmp_name'] ) !== $type['type'] ) {
				return [
					'status' => 'error',
					'payload' => [ 'error_message' => $error_message ],
				];
			}
			$file['type'] = $type['type'];
		}

		try {
			// Import_Images applies the SVG sanitizer when this upload type is enabled.
			$image_attachment = Plugin::$instance->templates_manager->get_import_images_instance()->import( $file );
		} finally {
			if ( $is_svg ) {
				Plugin::$instance->uploads_manager->set_pagesathi_upload_state( false );
			}
		}

		if ( $image_attachment && ! is_wp_error( $image_attachment ) ) {
			$result = [
				'status' => 'success',
				'payload' => [
					'imageAttachment' => $image_attachment,
				],
			];
		} else {
			$result = [
				'status' => 'error',
				'payload' => [
					'error_message' => $error_message,
				],
			];
		}

		return $result;
	}

	/**
	 * Activate Hello Theme
	 *
	 * @since 3.6.0
	 *
	 * @return array
	 */
	private function maybe_activate_hello_theme() {
		if ( ! current_user_can( 'switch_themes' ) ) {
			return $this->get_permission_error_response();
		}

		$theme_slug = 'hello-elementor';

		switch_theme( $theme_slug );

		return [
			'status' => 'success',
			'payload' => [
				'helloThemeActivated' => true,
			],
		];
	}

	private function maybe_update_onboarding_db_option() {
		$db_option = self::get_onboarding_status();

		if ( ! $db_option ) {
			update_option( self::ONBOARDING_OPTION, true );
		}

		return [
			'status' => 'success',
			'payload' => 'onboarding DB',
		];
	}

	/**
	 * Maybe Handle Ajax
	 *
	 * This method checks if there are any AJAX actions being
	 *
	 * @since 3.6.0
	 */
	private function maybe_handle_ajax() {
		if ( ! wp_doing_ajax() || ! is_string( $_POST['action'] ?? null ) || ! is_string( $_POST['_nonce'] ?? null )
			|| ! current_user_can( 'manage_options' )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nonce'] ) ), Ajax::NONCE_KEY ) ) {
			return;
		}

		$action = Utils::get_super_global_value( $_POST, 'action' );
		if ( ! in_array( $action, [ 'pagesathi_update_site_name', 'pagesathi_update_site_logo', 'pagesathi_upload_site_logo',
			'pagesathi_activate_hello_theme', 'pagesathi_update_onboarding_option', 'pagesathi_save_onboarding_features' ], true ) ) {
			return;
		}

		$raw = is_string( $_POST['data'] ?? null ) ? Utils::get_super_global_value( $_POST, 'data' ) : '';
		$data = json_decode( $raw, true );
		$data = is_array( $data ) ? $data : [];
		$result = [];
		switch ( $action ) {
			case 'pagesathi_update_site_name':
				// If no value is passed for any reason, no need to update the site name.
				$result = $this->maybe_update_site_name( $data );
				break;
			case 'pagesathi_update_site_logo':
				$result = $this->maybe_update_site_logo( $data );
				break;
			case 'pagesathi_upload_site_logo':
				$file = [];
				if ( is_string( $_FILES['fileToUpload']['name'] ?? null ) ) {
					$file = Utils::get_super_global_value( $_FILES, 'fileToUpload' );
				}
				$result = $this->maybe_upload_logo_image( $file );
				break;
			case 'pagesathi_activate_hello_theme':
				$result = $this->maybe_activate_hello_theme();
				break;
			case 'pagesathi_update_onboarding_option':
				$result = $this->maybe_update_onboarding_db_option();
				break;
			case 'pagesathi_save_onboarding_features':
				if ( empty( $data['features'] ) || ! is_array( $data['features'] ) ) {
					wp_send_json_error( [ 'error_message' => esc_html__( 'Invalid feature selection.', 'pagesathi' ) ] );
				}
				$result = $this->get_component( 'features_usage' )->save_onboarding_features( $raw );
		}

		if ( ! empty( $result ) ) {
			if ( 'success' === $result['status'] ) {
				wp_send_json_success( $result['payload'] );
			} else {
				wp_send_json_error( $result['payload'] );
			}
		}
	}

	public function __construct() {
		$this->add_component( 'features_usage', new Features_Usage() );

		add_action( 'pagesathi/init', function() {
			// Only load when viewing the onboarding app.
			if ( Plugin::$instance->app->is_current() ) {
				$this->set_onboarding_settings();
				// Needed for installing the Hello Elementor theme.
				wp_enqueue_script( 'updates' );
				// Needed for uploading Logo from WP Media Library.
				wp_enqueue_media();
			}
		}, 12 );

		// Needed for uploading Logo from WP Media Library. The 'admin_menu' hook is used because it runs before
		// 'admin_init', and the App triggers printing footer scripts on 'admin_init' at priority 0.
		add_action( 'admin_menu', function () {
			add_action( 'wp_print_footer_scripts', function () {
				if ( function_exists( 'wp_print_media_templates' ) ) {
					wp_print_media_templates();
				}
			} );
		} );

		add_action( 'admin_init', function() {
			$this->maybe_handle_ajax();
		} );

		$this->get_component( 'features_usage' )->register();
	}
}
