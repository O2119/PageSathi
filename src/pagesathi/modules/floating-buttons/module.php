<?php

namespace PageSathi\Modules\FloatingButtons;

use PageSathi\Controls_Manager;
use PageSathi\Core\Base\Document;
use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Core\Documents_Manager;
use PageSathi\Modules\FloatingButtons\Base\Widget_Floating_Bars_Base;
use PageSathi\Modules\FloatingButtons\Base\Widget_Contact_Button_Base;
use PageSathi\Modules\FloatingButtons\Classes\Action\Action_Handler;
use PageSathi\Modules\FloatingButtons\Control\Hover_Animation_Floating_Buttons;
use PageSathi\Modules\FloatingButtons\Documents\Floating_Buttons;
use PageSathi\Plugin;
use PageSathi\TemplateLibrary\Source_Local;
use PageSathi\Utils as PageSathiUtils;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Modules\FloatingButtons\AdminMenuItems\Editor_One_Floating_Elements_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {

	const FLOATING_ELEMENTS_TYPE_META_KEY = '_pagesathi_floating_elements_type';
	const LEGACY_FLOATING_ELEMENTS_TYPE_META_KEY = '_elementor_floating_elements_type';
	const ROUTER_OPTION_KEY = 'pagesathi_floating_buttons_router_version';
	private const LEGACY_ROUTER_OPTION_KEY = 'elementor_floating_buttons_router_version';
	const META_CLICK_TRACKING = '_pagesathi_click_tracking';
	private const LEGACY_META_CLICK_TRACKING = '_elementor_click_tracking';
	const CLICK_TRACKING_NONCE = 'elementor-conversion-center-click';
	const FLOATING_BUTTONS_DOCUMENT_TYPE = 'floating-buttons';
	const CPT_FLOATING_BUTTONS = 'e-floating-buttons';
	const ADMIN_PAGE_SLUG_CONTACT = 'edit.php?post_type=e-floating-buttons';
	const WIDGET_HAS_CUSTOM_BREAKPOINTS = true;

	private $has_contact_pages = null;
	private $trashed_contact_pages;

	public static function is_active(): bool {
		return Plugin::$instance->experiments->is_feature_active( 'container' );
	}

	public static function get_floating_elements_types() {
		return [
			'floating-buttons' => esc_html__( 'Floating Buttons', 'pagesathi' ),
			'floating-bars' => esc_html__( 'Floating Bars', 'pagesathi' ),
		];
	}

	public function get_name(): string {
		return 'floating-buttons';
	}

	public function get_widgets(): array {

		return [
			'Contact_Buttons',
			'Floating_Bars_Var_1',
		];
	}

	private function register_editor_one_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Floating_Elements_Menu() );
	}

	// Both builders register this list. Only change navigation, never the shared post type.
	public function select_floating_navigation( $screen ): void {
		if ( 'edit-e-floating-buttons' !== $screen->id ) {
			return;
		}

		$elementor = 'elementor' === ( $_GET['ps_builder'] ?? '' );
		$filter = $elementor ? 'pagesathi/editor-one/menu/pagesathi_post_types' : 'elementor/editor-one/menu/elementor_post_types';
		add_filter( $filter, static function ( array $types ): array {
			unset( $types[ self::CPT_FLOATING_BUTTONS ] );
			return $types;
		}, PHP_INT_MAX );

		add_filter( 'parent_file', static function () use ( $elementor ) {
			return $elementor ? 'elementor-home' : 'pagesathi-home';
		}, PHP_INT_MAX );
		add_filter( 'submenu_file', static function () use ( $elementor ) {
			return $elementor ? 'elementor-editor' : 'pagesathi-editor';
		}, PHP_INT_MAX );

		if ( $elementor ) {
			add_action( 'restrict_manage_posts', static function ( $type, $which ) {
				if ( self::CPT_FLOATING_BUTTONS === $type && 'top' === $which ) {
					echo '<input type="hidden" name="ps_builder" value="elementor">';
				}
			}, 10, 2 );
			add_filter( 'views_edit-e-floating-buttons', static function ( $views ) {
				foreach ( $views as &$view ) {
					$view = str_replace( 'post_type=e-floating-buttons', 'post_type=e-floating-buttons&amp;ps_builder=elementor', $view );
				}
				return $views;
			} );
		}
	}

	public function mark_elementor_floating_links(): void {
		// Elementor mounts its menu asynchronously. Preserve the default PageSathi URL.
		wp_print_inline_script_tag( <<<'JS'
(() => {
	const roots = document.querySelectorAll('#toplevel_page_elementor-home, .e-has-sidebar-navigation #editor-one-sidebar-navigation');
	for (const root of roots) {
		const markLinks = () => {
			for (const link of root.querySelectorAll('a[href*="post_type=e-floating-buttons"]')) {
				const url = new URL(link.href);
				if (url.origin !== location.origin || !url.pathname.endsWith('/edit.php') ||
					url.searchParams.get('post_type') !== 'e-floating-buttons' ||
					url.searchParams.has('action') || url.searchParams.has('ps_builder')) continue;
				url.searchParams.set('ps_builder', 'elementor');
				link.href = url.href;
			}
		};
		markLinks();
		new MutationObserver(markLinks).observe(root, {childList: true, subtree: true});
	}
})();
JS
		);
	}

	public function __construct() {
		parent::__construct();

		if ( Floating_Buttons::is_creating_floating_buttons_page() || Floating_Buttons::is_editing_existing_floating_buttons_page() ) {
			Controls_Manager::add_tab(
				Widget_Contact_Button_Base::TAB_ADVANCED,
				esc_html__( 'Advanced', 'pagesathi' )
			);

			Controls_Manager::add_tab(
				Widget_Floating_Bars_Base::TAB_ADVANCED,
				esc_html__( 'Advanced', 'pagesathi' )
			);
		}

		$this->register_contact_pages_cpt();

		if ( is_admin() && defined( 'ELEMENTOR_VERSION' ) ) {
			add_action( 'current_screen', [ $this, 'select_floating_navigation' ], -100 );
			add_action( 'admin_footer', [ $this, 'mark_elementor_floating_links' ] );
		}

		add_action( 'pagesathi/documents/register', function ( Documents_Manager $documents_manager ) {
			$documents_manager->register_document_type(
				static::FLOATING_BUTTONS_DOCUMENT_TYPE,
				Floating_Buttons::get_class_full_name()
			);
		} );

		add_action( 'current_screen', function() {
			$screen = get_current_screen();
			if ( $screen && 'edit-e-floating-buttons' === $screen->id ) {
				$this->flush_permalinks_on_pagesathi_version_change();
			}
		});

		add_filter( 'pagesathi/editor-one/menu/pagesathi_post_types', function ( array $pagesathi_post_types ): array {
			$pagesathi_post_types[ static::CPT_FLOATING_BUTTONS ] = [
				'menu_slug' => 'pagesathi-editor-templates',
				'child_slug' => 'edit.php?post_type=e-floating-buttons',
			];
			return $pagesathi_post_types;
		} );

		add_action( 'wp_ajax_pagesathi_send_clicks', [ $this, 'handle_click_tracking' ] );
		add_action( 'wp_ajax_nopriv_pagesathi_send_clicks', [ $this, 'handle_click_tracking' ] );

		add_action( 'pagesathi/frontend/after_register_styles', [ $this, 'register_styles' ] );

		add_action( 'pagesathi/controls/register', function ( Controls_Manager $controls_manager ) {
			$controls_manager->register( new Hover_Animation_Floating_Buttons() );
		});

		add_filter( 'pagesathi/widget/common/register_css_attributes_control', function ( $common_controls ) {
			if ( Floating_Buttons::is_creating_floating_buttons_page() || Floating_Buttons::is_editing_existing_floating_buttons_page() ) {
				return false;
			}

			return $common_controls;
		} );

		add_filter( 'pagesathi/settings/controls/checkbox_list_cpt/post_type_objects', function ( $post_types ) {
			unset( $post_types[ static::CPT_FLOATING_BUTTONS ] );

			return $post_types;
		} );

		add_filter(
			'pagesathi/template_library/sources/local/is_valid_template_type',
			function ( $is_valid_template_type, $cpt ) {

				if ( in_array( static::CPT_FLOATING_BUTTONS, $cpt, true ) ) {
					return true;
				}

				return $is_valid_template_type;
			},
			10,
			2
		);

		if ( ! PageSathiUtils::has_pro() ) {
			add_action( 'wp_footer', function () {
				$this->render_floating_buttons();
			} );
		}

		add_action( 'pagesathi/admin-top-bar/is-active', function ( $is_top_bar_active, $current_screen ) {

			if ( strpos( $current_screen->id ?? '', static::CPT_FLOATING_BUTTONS ) !== false ) {
				return true;
			}

			return $is_top_bar_active;
		}, 10, 2 );

		add_action( 'pagesathi/editor-one/menu/register', function ( Menu_Data_Provider $menu_data_provider ) {
			$this->register_editor_one_menu( $menu_data_provider );
		} );

		add_action( 'pagesathi/admin/localize_settings', function ( array $settings ) {
			return $this->admin_localize_settings( $settings );
		} );

		add_action( 'pagesathi/editor/localize_settings', function ( $data ) {
			return $this->editor_localize_settings( $data );
		} );

		add_filter( 'pagesathi/template_library/sources/local/register_taxonomy_cpts', function ( array $cpts ) {
			$cpts[] = static::CPT_FLOATING_BUTTONS;

			return $cpts;
		} );

		add_action( 'admin_init', function () {
			$action = sanitize_text_field( filter_input( INPUT_GET, 'action' ) );

			if ( $action ) {
				$menu_args = $this->get_contact_menu_args();
				$action_handler = new Action_Handler( $action, $menu_args );
				$action_handler->process_action();
			}
		} );

		add_action( 'manage_' . static::CPT_FLOATING_BUTTONS . '_posts_columns', function( $posts_columns ) {
			$source_local = Plugin::$instance->templates_manager->get_source( 'local' );
			unset( $posts_columns['date'] );
			unset( $posts_columns['comments'] );
			$posts_columns['click_tracking'] = esc_html__( 'Click Tracking', 'pagesathi' );

			if ( ! PageSathiUtils::has_pro() ) {
				$posts_columns['instances'] = esc_html__( 'Instances', 'pagesathi' );
			}

			return $source_local->admin_columns_headers( $posts_columns );
		} );

		add_action(
			'manage_' . static::CPT_FLOATING_BUTTONS . '_posts_custom_column',
			[ $this, 'set_admin_columns_content' ],
			10,
			2
		);

		add_action( 'admin_bar_menu', function ( $admin_bar ) {

			$this->override_admin_bar_add_contact( $admin_bar );
		}, 100 );
	}

	public function is_preview_for_document( $post_id ) {
		$preview_id = PageSathiUtils::get_super_global_value( $_GET, 'preview_id' );
		$preview = PageSathiUtils::get_super_global_value( $_GET, 'preview' );

		return 'true' === $preview && (int) $post_id === (int) $preview_id;
	}

	private function get_tracked_clicks( int $post_id ): int {
		$clicks = get_post_meta( $post_id, static::META_CLICK_TRACKING, true );
		if ( ! metadata_exists( 'post', $post_id, static::META_CLICK_TRACKING ) && \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state() ) {
			$clicks = get_post_meta( $post_id, self::LEGACY_META_CLICK_TRACKING, true );
		}
		return (int) $clicks;
	}

	public function handle_click_tracking() {
		$data = filter_input_array( INPUT_POST, [
			'clicks' => [
				'filter' => FILTER_VALIDATE_INT,
				'flags' => FILTER_REQUIRE_ARRAY,
			],
			'_nonce' => FILTER_UNSAFE_RAW,
		] );

		if ( ! wp_verify_nonce( $data['_nonce'], static::CLICK_TRACKING_NONCE ) ) {
			wp_send_json_error( [ 'message' => 'Invalid nonce' ] );
		}

		if ( ! check_ajax_referer( static::CLICK_TRACKING_NONCE, '_nonce', false ) ) {
			wp_send_json_error( [ 'message' => 'Invalid referrer' ] );
		}

		$posts_to_update = [];

		foreach ( $data['clicks'] as $post_id ) {
			if ( ! isset( $posts_to_update[ $post_id ] ) ) {
				$starting_clicks = $this->get_tracked_clicks( $post_id );
				$posts_to_update[ $post_id ] = $starting_clicks ? $starting_clicks : 0;
			}
			++$posts_to_update[ $post_id ];
		}

		foreach ( $posts_to_update as $post_id => $clicks ) {
			if ( self::CPT_FLOATING_BUTTONS !== get_post_type( $post_id ) ) {
				continue;
			}

			if ( 'publish' !== get_post_status( $post_id ) ) {
				continue;
			}

			update_post_meta( $post_id, static::META_CLICK_TRACKING, $clicks );
		}

		wp_send_json_success();
	}

	public function set_admin_columns_content( $column_name, $post_id ) {
		$document = Plugin::$instance->documents->get( $post_id );

		if ( method_exists( $document, 'admin_columns_content' ) ) {
			$document->admin_columns_content( $column_name );
		}

		switch ( $column_name ) {
			case 'click_tracking':
				$click_tracking = $this->get_tracked_clicks( $post_id );
				echo esc_html( $click_tracking );
				break;
			case 'instances':
				if ( PageSathiUtils::has_pro() ) {
					break;
				}
				$instances = get_post_meta( $post_id, '_pagesathi_conditions', true );
				if ( $instances ) {
					echo esc_html__( 'Entire Site', 'pagesathi' );
				}
				break;
			default:
				break;
		}
	}

	public static function read_floating_element_type( int $post_id ): string {
		$type = get_post_meta( $post_id, self::FLOATING_ELEMENTS_TYPE_META_KEY, true );
		if ( ! metadata_exists( 'post', $post_id, self::FLOATING_ELEMENTS_TYPE_META_KEY ) && \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state() ) {
			$type = get_post_meta( $post_id, self::LEGACY_FLOATING_ELEMENTS_TYPE_META_KEY, true );
		}
		return is_string( $type ) ? $type : '';
	}

	public function flush_permalinks_on_pagesathi_version_change() {
		$missing = new \stdClass();
		$version = get_option( static::ROUTER_OPTION_KEY, $missing );
		if ( $missing === $version ) {
			$version = false;
			if ( \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state() ) {
				$legacy_version = get_option( self::LEGACY_ROUTER_OPTION_KEY, $missing );
				if ( $missing !== $legacy_version ) {
					add_option( static::ROUTER_OPTION_KEY, $legacy_version );
					$version = get_option( static::ROUTER_OPTION_KEY, $legacy_version );
				}
			}
		}

		if ( PAGESATHI_VERSION !== $version ) {
			flush_rewrite_rules();
			update_option( static::ROUTER_OPTION_KEY, PAGESATHI_VERSION );
		}
	}

	private function get_trashed_contact_posts(): array {
		if ( $this->trashed_contact_pages ) {
			return $this->trashed_contact_pages;
		}

		$this->trashed_contact_pages = $this->get_trashed_posts(
			static::CPT_FLOATING_BUTTONS,
			static::FLOATING_BUTTONS_DOCUMENT_TYPE
		);

		return $this->trashed_contact_pages;
	}

	private function get_trashed_posts( string $cpt, string $document_type ) {
		$query = new \WP_Query( [
			'no_found_rows' => true,
			'post_type' => $cpt,
			'post_status' => 'trash',
			'posts_per_page' => 1,
			'meta_key' => \PageSathi\Core\Base\Document::TYPE_META_KEY,
			'meta_value' => $document_type,
		] );

		return $query->posts;
	}

	private function get_add_new_contact_page_url() {
		if ( PageSathiUtils::has_pro() ) {
			return Plugin::$instance->documents->get_create_new_post_url(
				static::CPT_FLOATING_BUTTONS,
				static::FLOATING_BUTTONS_DOCUMENT_TYPE
			);
		}

		return Plugin::$instance->documents->get_create_new_post_url(
			static::CPT_FLOATING_BUTTONS,
			static::FLOATING_BUTTONS_DOCUMENT_TYPE
		) . '#library';
	}

	public function print_empty_contact_pages_page() {
		$template_sources = Plugin::$instance->templates_manager->get_registered_sources();
		$source_local = $template_sources['local'];
		$trashed_posts = $this->get_trashed_contact_posts();

		?>
		<div class="e-landing-pages-empty">
			<?php
			/** @var Source_Local $source_local */
			$source_local->print_blank_state_template(
				esc_html__( 'Floating Element', 'pagesathi' ),
				$this->get_add_new_contact_page_url(),
				nl2br( esc_html__( 'Add a Floating element so your users can easily get in touch!', 'pagesathi' ) )
			);

			if ( ! empty( $trashed_posts ) ) : ?>
				<div class="e-trashed-items">
					<?php
					printf(
						/* translators: %1$s Link open tag, %2$s: Link close tag. */
						esc_html__( 'Or view %1$sTrashed Items%2$s', 'pagesathi' ),
						'<a href="' . esc_url( admin_url( 'edit.php?post_status=trash&post_type=' . self::CPT_FLOATING_BUTTONS ) ) . '">',
						'</a>'
					);
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function admin_localize_settings( $settings ) {
		$contact_menu_slug = $this->get_contact_menu_args()['menu_slug'];

		if ( static::CPT_FLOATING_BUTTONS === $contact_menu_slug ) {
			$contact_menu_slug = 'admin.php?page=' . $contact_menu_slug;
		}

		$additional_settings = [
			'urls' => [
				'addNewLinkUrlContact' => $this->get_add_new_contact_page_url(),
				'viewContactPageUrl' => $contact_menu_slug,
			],
			'contactPages' => [
				'hasPages' => $this->has_contact_pages(),
			],
		];

		return array_replace_recursive( $settings, $additional_settings );
	}

	private function register_contact_pages_cpt() {
		$this->register_post_type(
			Floating_Buttons::get_labels(),
			static::CPT_FLOATING_BUTTONS
		);
	}

	private function register_post_type( array $labels, string $cpt ) {
		$args = [
			'labels' => $labels,
			'public' => true,
			'show_in_menu' => Source_Local::ADMIN_MENU_SLUG . '&tabs_group=library',
			'show_in_nav_menus' => false,
			'capabilities' => [
				'edit_post' => 'manage_options',
				'read_post' => 'manage_options',
				'delete_post' => 'manage_options',
				'edit_posts' => 'manage_options',
				'edit_others_posts' => 'manage_options',
				'publish_posts' => 'manage_options',
				'read_private_posts' => 'manage_options',
				'create_posts' => 'manage_options',
			],
			'taxonomies' => [ Source_Local::TAXONOMY_TYPE_SLUG ],
			'show_in_rest' => true,
			'supports' => [
				'title',
				'editor',
				'comments',
				'revisions',
				'trackbacks',
				'author',
				'excerpt',
				'page-attributes',
				'thumbnail',
				'custom-fields',
				'post-formats',
				'pagesathi',
			],
		];

		register_post_type( $cpt, $args );
	}

	private function has_contact_pages(): bool {
		if ( null !== $this->has_contact_pages ) {
			return $this->has_contact_pages;
		}

		$this->has_contact_pages = $this->has_pages(
			static::CPT_FLOATING_BUTTONS,
			static::FLOATING_BUTTONS_DOCUMENT_TYPE
		);

		return $this->has_contact_pages;
	}

	private function has_pages( string $cpt, string $document_type ): bool {
		$posts_query = new \WP_Query( [
			'no_found_rows' => true,
			'post_type' => $cpt,
			'post_status' => 'any',
			'posts_per_page' => 1,
			'meta_key' => \PageSathi\Core\Base\Document::TYPE_META_KEY,
			'meta_value' => $document_type,
		] );

		return $posts_query->post_count > 0;
	}

	private function get_contact_menu_args(): array {
		if ( $this->has_contact_pages() ) {
			$menu_slug = static::ADMIN_PAGE_SLUG_CONTACT;
			$function = null;
		} else {
			$menu_slug = static::CPT_FLOATING_BUTTONS;
			$function = [ $this, 'print_empty_contact_pages_page' ];
		}

		return [
			'menu_slug' => $menu_slug,
			'function' => $function,
		];
	}

	public function override_admin_bar_add_contact( $admin_bar ): void {
		$new_contact_page_node = $admin_bar->get_node( 'new-e-floating-buttons' );

		if ( $new_contact_page_node ) {
			$new_contact_page_node->href = $this->get_add_new_contact_page_url();

			$admin_bar->add_node( $new_contact_page_node );
		}
	}

	private function editor_localize_settings( $data ) {
		$data['admin_floating_button_admin_url'] = admin_url( $this->get_contact_menu_args()['menu_slug'] );
		return $data;
	}

	private function render_floating_buttons(): void {
		if ( Plugin::$instance->preview->is_preview_mode() ) {
			$post_id = PageSathiUtils::get_super_global_value( $_GET, 'pagesathi-preview' );
			$document = Plugin::$instance->documents->get( $post_id );

			if (
				$document instanceof Document &&
				$document->get_name() === static::FLOATING_BUTTONS_DOCUMENT_TYPE
			) {
				return;
			}
		}

		$query = new \WP_Query( [
			'post_type' => static::CPT_FLOATING_BUTTONS,
			'posts_per_page' => - 1,
			'post_status' => 'publish',
			'fields' => 'ids',
			'meta_key' => '_pagesathi_conditions',
			'meta_compare' => 'EXISTS',
		] );

		if ( ! $query->have_posts() ) {
			return;
		}

		foreach ( $query->posts as $post_id ) {
			$conditions = get_post_meta( $post_id, '_pagesathi_conditions', true );

			if ( ! $conditions ) {
				continue;
			}

			if (
				in_array( 'include/general', $conditions ) &&
				! $this->is_preview_for_document( $post_id ) &&
				get_the_ID() !== $post_id
			) {
				$document = Plugin::$instance->documents->get( $post_id );
				$document->print_content();
			}
		}
	}

	/**
	 * Register styles.
	 *
	 * At build time, PageSathi compiles `/modules/floating-buttons/assets/scss/widgets/*.scss`
	 * to `/assets/css/widget-*.min.css`.
	 *
	 * @return void
	 */
	public function register_styles() {
		$direction_suffix = is_rtl() ? '-rtl' : '';
		$widget_styles = $this->get_widgets_style_list();
		$has_custom_breakpoints = Plugin::$instance->breakpoints->has_custom_breakpoints();

		foreach ( $widget_styles as $widget_style_name => $widget_has_responsive_style ) {
			$should_load_responsive_css = $widget_has_responsive_style ? $has_custom_breakpoints : false;

			wp_register_style(
				$widget_style_name,
				$this->get_frontend_file_url( "{$widget_style_name}{$direction_suffix}.min.css", $should_load_responsive_css ),
				[ 'pagesathi-frontend', 'pagesathi-icons' ],
				$should_load_responsive_css ? null : PAGESATHI_VERSION
			);
		}
	}

	private function get_widgets_style_list(): array {
		return [
			'widget-floating-buttons' => self::WIDGET_HAS_CUSTOM_BREAKPOINTS, // TODO: Remove in v3.27.0 [ED-15717]
			'widget-floating-bars-base' => self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-floating-bars-var-2' => ! self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-floating-bars-var-3' => self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-base' => self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-var-1' => ! self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-var-3' => ! self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-var-4' => ! self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-var-6' => ! self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-var-7' => self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-var-8' => ! self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-var-9' => self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
			'widget-contact-buttons-var-10' => self::WIDGET_HAS_CUSTOM_BREAKPOINTS,
		];
	}
}
