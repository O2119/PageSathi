<?php
namespace PageSathi;

use PageSathi\Core\Files\Fonts\Google_Font;
use PageSathi\Modules\Promotions\Module as Promotions_Module;
use PageSathi\TemplateLibrary\Source_Local;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Includes\Settings\AdminMenuItems\Editor_One_Home_Menu;
use PageSathi\Includes\Settings\AdminMenuItems\Editor_One_Settings_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi "Settings" page in WordPress Dashboard.
 *
 * PageSathi settings page handler class responsible for creating and displaying
 * PageSathi "Settings" page in WordPress dashboard.
 *
 * @since 1.0.0
 */
class Settings extends Settings_Page {

	public const CSS_PRINT_METHOD_OPTION = 'pagesathi_css_print_method';

	private static function get_owned_setting_with_legacy_default( $current_key, $legacy_key, $default ) {
		$missing = new \stdClass();
		$value = get_option( $current_key, $missing );
		if ( $missing !== $value ) {
			return $value;
		}

		return \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state()
			? get_option( $legacy_key, $default )
			: $default;
	}

	public static function get_css_print_method(): string {
		$value = self::get_owned_setting_with_legacy_default( self::CSS_PRINT_METHOD_OPTION, 'elementor_css_print_method', 'external' );

		return 'internal' === $value ? 'internal' : 'external';
	}

	/**
	 * Settings page ID for PageSathi settings.
	 */
	const PAGE_ID = 'pagesathi-dashboard';

	/**
	 * Upgrade menu priority.
	 */
	const MENU_PRIORITY_GO_PRO = 502;

	/**
	 * Settings page field for update time.
	 */
	const UPDATE_TIME_FIELD = '_pagesathi_settings_update_time';

	/**
	 * Settings page general tab slug.
	 */
	const TAB_GENERAL = 'general';

	/**
	 * Settings page integrations tab slug.
	 */
	const TAB_INTEGRATIONS = 'integrations';

	/**
	 * Settings page advanced tab slug.
	 */
	const TAB_ADVANCED = 'advanced';

	/**
	 * Settings page performance tab slug.
	 */
	const TAB_PERFORMANCE = 'performance';

	const ADMIN_MENU_PRIORITY = 10;

	const MENU_CAPABILITY_EDIT_POSTS = 'edit_posts';

	/**
	 * Register admin menu.
	 *
	 * Add new PageSathi Settings admin menu.
	 *
	 * Fired by `admin_menu` action.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function register_admin_menu() {
		if ( ! current_user_can( self::MENU_CAPABILITY_EDIT_POSTS ) ) {
			return;
		}

		add_menu_page(
			esc_html__( 'PageSathi', 'pagesathi' ),
			esc_html__( 'PageSathi', 'pagesathi' ),
			self::MENU_CAPABILITY_EDIT_POSTS,
			self::PAGE_ID,
			[ $this, 'display_home_screen' ],
			'',
			'58.5'
		);
	}

	public function display_home_screen() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$pages = current_user_can( 'edit_pages' ) && in_array( 'page', (array) Plugin::get_enabled_post_types(), true );
		$admin = current_user_can( 'manage_options' );
		$recent = $pages ? get_posts( [
			'post_type' => 'page',
			'post_status' => [ 'publish', 'draft', 'private', 'pending', 'future' ],
			'numberposts' => 15,
			'orderby' => 'modified',
			'order' => 'DESC',
			'perm' => 'editable',
			'meta_key' => '_pagesathi_edit_mode',
			'meta_value' => 'builder',
		] ) : [];
		?>
		<hr class="wp-header-end">
		<div class="wrap ps-start">
			<style>
			.ps-start{max-width:1120px;margin:24px 18px 80px 0;color:#162d48}
			.ps-start .ps-welcome{background:linear-gradient(110deg,#132843,#203f64);color:#fff;padding:clamp(20px,3vw,38px);border-radius:16px}
			.ps-start .ps-welcome h1{color:#fff;font-size:clamp(25px,2.6vw,34px);font-weight:650;line-height:1.25;padding:0;margin:8px 0}
			.ps-start .ps-welcome small{letter-spacing:1.6px;color:#ffbe8e;font-weight:700;font-size:12px}
			.ps-start .ps-welcome>p{font-size:15px;color:#e0eaf6;margin:0 0 20px}
			.ps-start .ps-links{display:flex;gap:10px;flex-wrap:wrap}
			.ps-start .ps-links a{padding:12px 17px;font-weight:600;border:1px solid #8fa7c4;border-radius:8px;color:#fff}
			.ps-start .ps-links a:first-child{background:#ff944e;color:#142941;border-color:#ff944e}
			.ps-start a{text-decoration:none;line-height:1.5;font-size:14px}
			.ps-start a:hover{text-decoration:underline}
			.ps-start a:focus-visible{outline:3px solid #3185d0;outline-offset:3px}
			.ps-start .ps-panels{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(220px,1fr);gap:16px;margin-top:16px}
			.ps-start .ps-panels section{background:#fff;border:1px solid #d7e1ed;border-radius:14px;padding:20px;overflow-wrap:anywhere}
			.ps-start .ps-panels h2{margin:0 0 12px;font-size:18px;line-height:1.4;color:#162d48}
			.ps-start .ps-panels a{display:flex;align-items:center;gap:10px;padding:13px 0;border-top:1px solid #e6ecf3;font-weight:600;color:#154c83}
			.ps-start .ps-panels span{margin-inline-start:auto;color:#51657b;font-size:12px;font-weight:400}
			.ps-start .ps-panels p{font-size:14px;line-height:1.65;color:#475c75}
			@media(max-width:960px){.ps-start .ps-panels{grid-template-columns:1fr}.ps-start{margin-inline-end:10px}}
			</style>
			<section class="ps-welcome">
				<small>PAGESATHI</small>
				<h1><?php esc_html_e( 'Quick start', 'pagesathi' ); ?></h1>
				<p><?php echo $pages ? esc_html__( 'Start a new page or continue editing a PageSathi design.', 'pagesathi' ) : esc_html__( 'Choose what to edit in PageSathi.', 'pagesathi' ); ?></p>
				<div class="ps-links">
					<?php if ( $pages && current_user_can( get_post_type_object( 'page' )->cap->create_posts ) ) : ?>
						<a href="<?php echo esc_url( Plugin::$instance->documents->get_create_new_post_url( 'page' ) ); ?>"><?php esc_html_e( 'Create new page', 'pagesathi' ); ?></a>
					<?php endif; ?>
					<?php if ( current_user_can( 'edit_pages' ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'All pages', 'pagesathi' ); ?></a>
					<?php endif; ?>
					<?php if ( $admin ) : ?>
						<a href="<?php echo esc_url( self::get_url() ); ?>"><?php esc_html_e( 'Editor settings', 'pagesathi' ); ?></a>
					<?php endif; ?>
				</div>
			</section>
			<div class="ps-panels">
				<section>
					<h2><?php esc_html_e( 'Recent pages', 'pagesathi' ); ?></h2>
					<?php
					$count = 0;
					foreach ( $recent as $item ) :
						if ( ! current_user_can( 'edit_post', $item->ID ) || get_post_meta( $item->ID, '_pagesathi_switch_source', true ) ) {
							continue;
						}
						$url = add_query_arg( [ 'post' => $item->ID, 'action' => 'pagesathi' ], admin_url( 'post.php' ) );
						?>
						<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( get_the_title( $item ) ?: __( 'Untitled page', 'pagesathi' ) ); ?><span><?php echo esc_html( get_the_modified_date( 'M j, Y', $item ) ); ?></span></a>
						<?php
						if ( ++$count >= 5 ) {
							break;
						}
					endforeach;
					if ( ! $count ) :
						?>
						<p><?php echo $pages ? esc_html__( 'Pages you edit with PageSathi will appear here.', 'pagesathi' ) : esc_html__( 'Editing pages requires access to Pages and support for Pages in General settings.', 'pagesathi' ); ?></p>
					<?php endif; ?>
				</section>
				<section>
					<h2><?php esc_html_e( 'Shortcuts', 'pagesathi' ); ?></h2>
					<?php if ( post_type_exists( 'pagesathi_library' ) && current_user_can( get_post_type_object( 'pagesathi_library' )->cap->edit_posts ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=pagesathi_library&tabs_group=library' ) ); ?>"><?php esc_html_e( 'Saved templates', 'pagesathi' ); ?><span aria-hidden="true">→</span></a>
					<?php endif; ?>
					<?php if ( $admin && current_user_can( 'unfiltered_html' ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=pagesathi-migration-center' ) ); ?>"><?php esc_html_e( 'Migration Center', 'pagesathi' ); ?><span aria-hidden="true">→</span></a>
					<?php endif; ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=pagesathi-home' ) ); ?>"><?php esc_html_e( 'PageSathi dashboard', 'pagesathi' ); ?><span aria-hidden="true">→</span></a>
				</section>
			</div>
		</div>
		<?php
	}

	private function register_editor_one_settings_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Settings_Menu() );
	}

	private function register_editor_one_home_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Home_Menu() );
	}

	/**
	 * On admin init.
	 *
	 * Preform actions on WordPress admin initialization.
	 *
	 * Fired by `admin_init` action.
	 *
	 * @since 2.0.0
	 * @access public
	 */
	public function on_admin_init() {
		$this->maybe_remove_all_admin_notices();
	}

	/**
	 * Update CSS print method.
	 *
	 * Clear post CSS cache.
	 *
	 * Fired by `add_option_pagesathi_css_print_method` and
	 * `update_option_pagesathi_css_print_method` actions.
	 *
	 * @since 1.7.5
	 * @access public
	 * @deprecated 3.0.0 Use `Plugin::$instance->files_manager->clear_cache()` method instead.
	 */
	public function update_css_print_method() {
		Plugin::$instance->files_manager->clear_cache();
	}

	/**
	 * Create tabs.
	 *
	 * Return the settings page tabs, sections and fields.
	 *
	 * @since 1.5.0
	 * @access protected
	 *
	 * @return array An array with the settings page tabs, sections and fields.
	 */
	protected function create_tabs() {
		$validations_class_name = __NAMESPACE__ . '\Settings_Validations';

		return [
			self::TAB_GENERAL => [
				'label' => esc_html__( 'General', 'pagesathi' ),
				'sections' => [
					'general' => [
						'label' => esc_html__( 'General', 'pagesathi' ),
						'callback' => function() {
							printf(
								'<p>%s</p>',
								esc_html__( 'Choose which content you can edit with PageSathi and whether to inherit your theme’s colors and fonts.', 'pagesathi' )
							);
						},
						'fields' => [
							self::UPDATE_TIME_FIELD => [
								'full_field_id' => self::UPDATE_TIME_FIELD,
								'field_args' => [
									'type' => 'hidden',
								],
								'setting_args' => [ $validations_class_name, 'current_time' ],
							],
							'cpt_support' => [
								'full_field_id' => Plugin::OPTION_CPT_SUPPORT,
								'label' => esc_html__( 'Post Types', 'pagesathi' ),
								'field_args' => [
									'type' => 'checkbox_list_cpt',
									'std' => Plugin::get_enabled_post_types(),
									'exclude' => [ 'attachment', Source_Local::CPT ],
								],
								'setting_args' => [ $validations_class_name, 'checkbox_list' ],
							],
							'disable_color_schemes' => [
								'full_field_id' => \PageSathi\Core\Kits\Manager::OPTION_DISABLE_COLORS,
								'label' => esc_html__( 'Disable Default Colors', 'pagesathi' ),
								'field_args' => [
									'type' => 'checkbox',
									'value' => 'yes',
									'std' => self::get_owned_setting_with_legacy_default( \PageSathi\Core\Kits\Manager::OPTION_DISABLE_COLORS, 'elementor_disable_color_schemes', '' ),
									'sub_desc' => esc_html__( 'Checking this box will disable PageSathi\'s Default Colors, and make PageSathi inherit the colors from your theme.', 'pagesathi' ),
								],
							],
							'disable_typography_schemes' => [
								'full_field_id' => \PageSathi\Core\Kits\Manager::OPTION_DISABLE_TYPOGRAPHY,
								'label' => esc_html__( 'Disable Default Fonts', 'pagesathi' ),
								'field_args' => [
									'type' => 'checkbox',
									'value' => 'yes',
									'std' => self::get_owned_setting_with_legacy_default( \PageSathi\Core\Kits\Manager::OPTION_DISABLE_TYPOGRAPHY, 'elementor_disable_typography_schemes', '' ),
									'sub_desc' => esc_html__( 'Checking this box will disable PageSathi\'s Default Fonts, and make PageSathi inherit the fonts from your theme.', 'pagesathi' ),
								],
							],
						],
					],
				],
			],
			self::TAB_INTEGRATIONS => [
				'label' => esc_html__( 'Integrations', 'pagesathi' ),
				'sections' => [
					'google_maps' => [
						'label' => esc_html__( 'Google Maps Embed API', 'pagesathi' ),
						'callback' => function() {
							printf(
								/* translators: 1: Link open tag, 2: Link close tag */
								esc_html__( 'Google Maps Embed API is a free service by Google that allows embedding Google Maps in your site. For more details, visit Google Maps\' %1$sUsing API Keys%2$s page.', 'pagesathi' ),
								'<a target="_blank" href="https://developers.google.com/maps/documentation/embed/get-api-key">',
								'</a>'
							);
						},
						'fields' => [
							'google_maps_api_key' => [
								'full_field_id' => 'pagesathi_google_maps_api_key',
								'setting_args' => [ 'sanitize_callback' => 'sanitize_text_field' ],
								'label' => esc_html__( 'API Key', 'pagesathi' ),
								'field_args' => [
									'type' => 'password',
									'attributes' => [ 'autocomplete' => 'off', 'spellcheck' => 'false' ],
								],
							],
						],
					],
				],
			],
			self::TAB_ADVANCED => [
				'label' => esc_html__( 'Advanced', 'pagesathi' ),
				'sections' => [
					'advanced' => [
						'label' => esc_html__( 'Advanced', 'pagesathi' ),
						'callback' => function() {
							printf(
								'<p>%s</p>',
								esc_html__( 'Personalize the way PageSathi works on your website by choosing the advanced features and how they operate.', 'pagesathi' )
							);
						},
						'fields' => [
							'editor_break_lines' => [
								'full_field_id' => Utils::EDITOR_BREAK_LINES_OPTION_KEY,
								'label' => esc_html__( 'Switch Editor Loader Method', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => Utils::get_editor_break_lines_option(),
									'options' => [
										'' => esc_html__( 'Disable', 'pagesathi' ),
										'1' => esc_html__( 'Enable', 'pagesathi' ),
									],
									'desc' => esc_html__( 'For troubleshooting server configuration conflicts.', 'pagesathi' ),
								],
							],
							'unfiltered_files_upload' => [
								'full_field_id' => \PageSathi\Core\Files\Uploads_Manager::UNFILTERED_FILE_UPLOADS_KEY,
								'label' => esc_html__( 'Enable Unfiltered File Uploads', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => \PageSathi\Core\Files\Uploads_Manager::get_unfiltered_upload_setting(),
									'options' => [
										'' => esc_html__( 'Disable', 'pagesathi' ),
										'1' => esc_html__( 'Enable', 'pagesathi' ),
									],
									'desc' => esc_html__( 'Please note! Allowing uploads of any files (SVG & JSON included) is a potential security risk.', 'pagesathi' ) . '<br>' . esc_html__( 'PageSathi will try to sanitize the unfiltered files, removing potential malicious code and scripts.', 'pagesathi' ) . '<br>' . esc_html__( 'We recommend you only enable this feature if you understand the security risks involved.', 'pagesathi' ),
								],
							],
							'google_font' => [
								'full_field_id' => Fonts::GOOGLE_FONT_OPTION,
								'label' => esc_html__( 'Google Fonts', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => Fonts::is_google_fonts_enabled() ? '1' : '0',
									'options' => [
										'1' => esc_html__( 'Enable', 'pagesathi' ),
										'0' => esc_html__( 'Disable', 'pagesathi' ),
									],
									'desc' => sprintf(
										/* translators: 1: Link opening tag, 2: Link closing tag */
										esc_html__( 'Disable this option if you want to prevent Google Fonts from being loaded. This setting is recommended when loading fonts from a different source (plugin, theme or %1$scustom fonts%2$s).', 'pagesathi' ),
										'<a href="' . admin_url( 'admin.php?page=pagesathi-custom-fonts' ) . '">',
										'</a>'
									),
								],
							],
							'font_display' => [
								'full_field_id' => Fonts::FONT_DISPLAY_OPTION,
								'label' => esc_html__( 'Google Fonts Load', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => Fonts::get_font_display_setting(),
									'options' => [
										'auto' => esc_html__( 'Default', 'pagesathi' ),
										'block' => esc_html__( 'Blocking', 'pagesathi' ),
										'swap' => esc_html__( 'Swap', 'pagesathi' ),
										'fallback' => esc_html__( 'Fallback', 'pagesathi' ),
										'optional' => esc_html__( 'Optional', 'pagesathi' ),
									],
									'desc' => esc_html__( 'Font-display property defines how font files are loaded and displayed by the browser.', 'pagesathi' ) . '<br>' . esc_html__( 'Set the way Google Fonts are being loaded by selecting the font-display property (Recommended: Swap).', 'pagesathi' ),
								],
							],
						],
					],
				],
			],
			self::TAB_PERFORMANCE => [
				'label' => esc_html__( 'Performance', 'pagesathi' ),
				'sections' => [
					'performance' => [
						'label' => esc_html__( 'Performance', 'pagesathi' ),
						'callback' => function() {
							printf(
								'<p>%s</p>',
								esc_html__( 'Improve loading times on your site by selecting the optimization tools that best fit your requirements.', 'pagesathi' )
							);
						},
						'fields' => [
							'css_print_method' => [
								'full_field_id' => self::CSS_PRINT_METHOD_OPTION,
								'label' => esc_html__( 'CSS Print Method', 'pagesathi' ),
								'field_args' => [
									'class' => self::CSS_PRINT_METHOD_OPTION,
									'type' => 'select',
									'std' => self::get_css_print_method(),
									'options' => [
										'external' => esc_html__( 'External File', 'pagesathi' ),
										'internal' => esc_html__( 'Internal Embedding', 'pagesathi' ),
									],
									'desc' => sprintf(
										/* translators: %s: <head> tag. */
										esc_html__( 'Internal Embedding places all CSS in the %s which works great for troubleshooting, while External File uses external CSS file for better performance (recommended).', 'pagesathi' ),
										'<code>&lt;head&gt;</code>',
									),
								],
							],
							'optimized_image_loading' => [
								'full_field_id' => \PageSathi\Modules\ImageLoadingOptimization\Module::OPTION,
								'label' => esc_html__( 'Optimized Image Loading', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => \PageSathi\Modules\ImageLoadingOptimization\Module::is_optimized_image_loading_enabled() ? '1' : '0',
									'options' => [
										'1' => esc_html__( 'Enable', 'pagesathi' ),
										'0' => esc_html__( 'Disable', 'pagesathi' ),
									],
									'desc' => sprintf(
										/* translators: 1: fetchpriority attribute, 2: lazy loading attribute. */
										esc_html__( 'Improve performance by applying %1$s on LCP image and %2$s on images below the fold.', 'pagesathi' ),
										'<code>fetchpriority="high"</code>',
										'<code>loading="lazy"</code>'
									),
								],
							],
							'optimized_gutenberg_loading' => [
								'full_field_id' => \PageSathi\Modules\Gutenberg\Module::OPTIMIZED_LOADING_OPTION,
								'label' => esc_html__( 'Optimized Gutenberg Loading', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => \PageSathi\Modules\Gutenberg\Module::is_optimized_gutenberg_loading_enabled() ? '1' : '0',
									'options' => [
										'1' => esc_html__( 'Enable', 'pagesathi' ),
										'0' => esc_html__( 'Disable', 'pagesathi' ),
									],
									'desc' => esc_html__( 'Reduce unnecessary render-blocking loads by dequeuing unused Gutenberg block editor scripts and styles.', 'pagesathi' ),
								],
							],
							'lazy_load_background_images' => [
								'full_field_id' => \PageSathi\Modules\LazyLoad\Module::OPTION,
								'label' => esc_html__( 'Lazy Load Background Images', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => '1',
									'options' => [
										'1' => esc_html__( 'Enable', 'pagesathi' ),
										'0' => esc_html__( 'Disable', 'pagesathi' ),
									],
									'desc' => esc_html__( 'Improve initial page load performance by lazy loading all background images except the first one.', 'pagesathi' ),
								],
							],
							'local_google_fonts' => [
								'full_field_id' => Google_Font::ENABLED_OPTION,
								'label' => esc_html__( 'Load Google Fonts Locally', 'pagesathi' ),
								'field_args' => [
									'type' => 'select',
									'std' => Google_Font::local_fonts_enabled() ? '1' : '0',
									'options' => [
										'1' => esc_html__( 'Enable', 'pagesathi' ),
										'0' => esc_html__( 'Disable', 'pagesathi' ),
									],
									'desc' => esc_html__( 'Download Google Fonts to this server and serve them locally. The first request may take longer.', 'pagesathi' ),
								],
							],
						],
					],
				],
			],
		];
	}

	/**
	 * Get settings page title.
	 *
	 * Retrieve the title for the settings page.
	 *
	 * @since 1.5.0
	 * @access protected
	 *
	 * @return string Settings page title.
	 */
	protected function get_page_title() {
		return esc_html__( 'PageSathi', 'pagesathi' );
	}

	/**
	 * @since 2.2.0
	 * @access private
	 */
	private function maybe_remove_all_admin_notices() {
		$pagesathi_pages = [
			'pagesathi-system-info',
			'e-form-submissions',
			'pagesathi-custom-fonts',
			'pagesathi-custom-icons',
			'pagesathi-license',
			'pagesathi-custom-code',
			'popup_templates',
			'pagesathi-apps',
			'pagesathi-agents-ready',
			'pagesathi-agent-access',
		];

		if ( empty( $_GET['page'] ) || ! in_array( $_GET['page'], $pagesathi_pages, true ) ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
	}

	public function add_generator_tag_settings( $settings ) {
		$css_print_method = self::get_css_print_method();
		$settings[] = 'css_print_method-' . $css_print_method;

		$google_font = Fonts::is_google_fonts_enabled() ? 'enabled' : 'disabled';
		$settings[] = 'google_font-' . $google_font;

		$font_display = Fonts::get_font_display_setting();
		$settings[] = 'font_display-' . $font_display;

		return $settings;
	}

	/**
	 * Settings page constructor.
	 *
	 * Initializing PageSathi "Settings" page.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function __construct() {
		parent::__construct();

		add_filter( 'default_option_pagesathi_google_maps_api_key', static function ( $default ) {
			return \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state()
				? get_option( 'elementor_google_maps_api_key', $default )
				: $default;
		} );
		add_action( 'admin_init', [ $this, 'on_admin_init' ] );
		add_filter( 'pagesathi/generator_tag/settings', [ $this, 'add_generator_tag_settings' ] );

		add_action( 'admin_menu', [ $this, 'register_admin_menu' ], 20 );

		add_action( 'pagesathi/editor-one/menu/register', function ( Menu_Data_Provider $menu_data_provider ) {
			$this->register_editor_one_settings_menu( $menu_data_provider );
			$this->register_editor_one_home_menu( $menu_data_provider );
		} );

		$clear_cache_callback = [ Plugin::$instance->files_manager, 'clear_cache' ];

		// Clear CSS Meta after change css related methods.
		$css_settings = [
			\PageSathi\Core\Kits\Manager::OPTION_DISABLE_COLORS,
			\PageSathi\Core\Kits\Manager::OPTION_DISABLE_TYPOGRAPHY,
			self::CSS_PRINT_METHOD_OPTION,
			Google_Font::ENABLED_OPTION,
		];

		foreach ( $css_settings as $option_name ) {
			add_action( "add_option_{$option_name}", $clear_cache_callback );
			add_action( "update_option_{$option_name}", $clear_cache_callback );
		}

		add_action( 'add_option_' . Google_Font::ENABLED_OPTION, [ Google_Font::class, 'clear_cache' ] );
		add_action( 'update_option_' . Google_Font::ENABLED_OPTION, [ Google_Font::class, 'clear_cache' ] );
		add_action( 'add_option_' . Fonts::FONT_DISPLAY_OPTION, [ Google_Font::class, 'clear_cache' ] );
		add_action( 'update_option_' . Fonts::FONT_DISPLAY_OPTION, [ Google_Font::class, 'clear_cache' ] );
	}
}
