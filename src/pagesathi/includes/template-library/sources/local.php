<?php
namespace PageSathi\TemplateLibrary;

use PageSathi\Core\Base\Document;
use PageSathi\Core\Editor\Editor;
use PageSathi\Core\Utils\Collection;
use PageSathi\DB;
use PageSathi\Core\Settings\Manager as SettingsManager;
use PageSathi\Includes\TemplateLibrary\Sources\AdminMenuItems\Add_New_Template_Menu_Item;
use PageSathi\Includes\TemplateLibrary\Sources\AdminMenuItems\Saved_Templates_Menu_Item;
use PageSathi\Includes\TemplateLibrary\Sources\AdminMenuItems\Templates_Categories_Menu_Item;
use PageSathi\Modules\Library\Documents\Library_Document;
use PageSathi\Plugin;
use PageSathi\Utils;
use PageSathi\User;
use PageSathi\Core\Isolation\Wordpress_Adapter;
use PageSathi\Core\Isolation\Wordpress_Adapter_Interface;
use PageSathi\Core\Isolation\PageSathi_Adapter_Interface;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Includes\TemplateLibrary\Sources\AdminMenuItems\Editor_One_Saved_Templates_Menu;
use PageSathi\Includes\TemplateLibrary\Sources\AdminMenuItems\Editor_One_Templates_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi template library local source.
 *
 * PageSathi template library local source handler class is responsible for
 * handling local PageSathi templates saved by the user locally on his site.
 *
 * @since 1.0.0
 */
class Source_Local extends Source_Base {

	/**
	 * PageSathi template-library post-type slug.
	 */
	const CPT = 'pagesathi_library';

	/**
	 * PageSathi template-library taxonomy slug.
	 */
	const TAXONOMY_TYPE_SLUG = 'pagesathi_library_type';

	/**
	 * PageSathi template-library category slug.
	 */
	const TAXONOMY_CATEGORY_SLUG = 'pagesathi_library_category';

	/**
	 * PageSathi template-library meta key.
	 *
	 * @deprecated 2.3.0 Use `PageSathi\Core\Base\Document::TYPE_META_KEY` const instead.
	 */
	const TYPE_META_KEY = Document::TYPE_META_KEY;

	/**
	 * PageSathi template-library temporary files folder.
	 */
	/**
	 * PageSathi template-library bulk export action name.
	 */
	const BULK_EXPORT_ACTION = 'pagesathi_export_multiple_templates';

	const ADMIN_MENU_SLUG = 'edit.php?post_type=' . self::CPT;
	const ADMIN_CATEGORY_MENU_SLUG = 'edit-tags.php?taxonomy=' . self::TAXONOMY_CATEGORY_SLUG . '&amp;post_type=' . self::CPT;

	public static function get_admin_type_url( string $type ): string {
		return add_query_arg( 'pagesathi_library_type', $type, admin_url( 'edit.php?post_type=pagesathi_library' ) );
	}

	const ADMIN_MENU_PRIORITY = 10;

	const ADMIN_SCREEN_ID = 'edit-pagesathi_library';

	/**
	 * Template types.
	 *
	 * Holds the list of supported template types that can be displayed.
	 *
	 * @access private
	 * @static
	 *
	 * @var array
	 */
	private static $template_types = [];

	/**
	 * Post type object.
	 *
	 * Holds the post type object of the current post.
	 *
	 * @access private
	 *
	 * @var \WP_Post_Type
	 */
	private $post_type_object;

	/**
	 * @var Wordpress_Adapter_Interface
	 */
	protected $wordpress_adapter = null;

	/**
	 * @var PageSathi_Adapter_Interface
	 */
	protected $pagesathi_adapter = null;

	/**
	 * @since 2.3.0
	 * @access public
	 * @static
	 * @return array
	 */
	public static function get_template_types() {
		return self::$template_types;
	}

	/**
	 * Get local template type.
	 *
	 * Retrieve the template type from the post meta.
	 *
	 * @since 1.0.0
	 * @access public
	 * @static
	 *
	 * @param int $template_id The template ID.
	 *
	 * @return mixed The value of meta data field.
	 */
	public static function get_template_type( $template_id ) {
		return get_post_meta( $template_id, Document::TYPE_META_KEY, true );
	}

	/**
	 * Is base templates screen.
	 *
	 * Whether the current screen base is edit and the post type is template.
	 *
	 * @since 1.0.0
	 * @access public
	 * @static
	 *
	 * @return bool True on base templates screen, False otherwise.
	 */
	public static function is_base_templates_screen() {
		global $current_screen;

		if ( ! $current_screen ) {
			return false;
		}

		return 'edit' === $current_screen->base && self::CPT === $current_screen->post_type;
	}

	/**
	 * Add template type.
	 *
	 * Register new template type to the list of supported local template types.
	 *
	 * @since 1.0.3
	 * @access public
	 * @static
	 *
	 * @param string $type Template type.
	 */
	public static function add_template_type( $type ) {
		self::$template_types[ $type ] = $type;
	}

	/**
	 * Remove template type.
	 *
	 * Remove existing template type from the list of supported local template
	 * types.
	 *
	 * @since 1.8.0
	 * @access public
	 * @static
	 *
	 * @param string $type Template type.
	 */
	public static function remove_template_type( $type ) {
		if ( isset( self::$template_types[ $type ] ) ) {
			unset( self::$template_types[ $type ] );
		}
	}

	public static function get_admin_url( $relative = false ) {
		$base_url = self::ADMIN_MENU_SLUG;
		if ( ! $relative ) {
			$base_url = admin_url( $base_url );
		}

		return add_query_arg( 'tabs_group', 'library', $base_url );
	}

	/**
	 * Get local template ID.
	 *
	 * Retrieve the local template ID.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string The local template ID.
	 */
	public function get_id() {
		return 'local';
	}

	/**
	 * Get local template title.
	 *
	 * Retrieve the local template title.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string The local template title.
	 */
	public function get_title() {
		return esc_html__( 'Local', 'pagesathi' );
	}

	/**
	 * Register local template data.
	 *
	 * Used to register custom template data like a post type, a taxonomy or any
	 * other data.
	 *
	 * The local template class registers a new `pagesathi_library` post type
	 * and an `pagesathi_library_type` taxonomy. They are used to store data for
	 * local templates saved by the user on his site.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function register_data() {
		$labels = [
			'name' => esc_html_x( 'My Templates', 'Template Library', 'pagesathi' ),
			'singular_name' => esc_html_x( 'Template', 'Template Library', 'pagesathi' ),
			'add_new' => esc_html__( 'Add New Template', 'pagesathi' ),
			'add_new_item' => esc_html__( 'Add New Template', 'pagesathi' ),
			'edit_item' => esc_html__( 'Edit Template', 'pagesathi' ),
			'new_item' => esc_html__( 'New Template', 'pagesathi' ),
			'all_items' => esc_html__( 'All Templates', 'pagesathi' ),
			'view_item' => esc_html__( 'View Template', 'pagesathi' ),
			'search_items' => esc_html__( 'Search Template', 'pagesathi' ),
			'not_found' => esc_html__( 'No Templates found', 'pagesathi' ),
			'not_found_in_trash' => esc_html__( 'No Templates found in Trash', 'pagesathi' ),
			'parent_item_colon' => esc_html__( 'Parent Template:', 'pagesathi' ),
			'menu_name' => esc_html_x( 'Templates', 'Template Library', 'pagesathi' ),
		];

		$args = [
			'labels' => $labels,
			'public' => true,
			'rewrite' => false,
			'menu_icon' => 'dashicons-admin-page',
			'show_ui' => true,
			'show_in_menu' => true,
			'show_in_nav_menus' => false,
			'exclude_from_search' => true,
			'capability_type' => 'post',
			'hierarchical' => false,
			'supports' => [ 'title', 'thumbnail', 'author', 'pagesathi', 'custom-fields' ],
			'show_in_rest' => true,
		];

		$this->avoid_rest_access_for_non_admins();

		/**
		 * Register template library post type args.
		 *
		 * Filters the post type arguments when registering pagesathi template library post type.
		 *
		 * @since 1.0.0
		 *
		 * @param array $args Arguments for registering a post type.
		 */
		$args = apply_filters( 'pagesathi/template_library/sources/local/register_post_type_args', $args );

		$this->post_type_object = register_post_type( self::CPT, $args );

		$args = [
			'hierarchical' => false,
			'show_ui' => false,
			'show_in_nav_menus' => false,
			'show_admin_column' => true,
			'query_var' => is_admin(),
			'rewrite' => false,
			'public' => false,
			'label' => esc_html_x( 'Type', 'Template Library', 'pagesathi' ),
		];

		/**
		 * Register template library taxonomy args.
		 *
		 * Filters the taxonomy arguments when registering pagesathi template library taxonomy.
		 *
		 * @since 1.0.0
		 *
		 * @param array $args Arguments for registering a taxonomy.
		 */
		$args = apply_filters( 'pagesathi/template_library/sources/local/register_taxonomy_args', $args );

		$cpts_to_associate = [ self::CPT ];

		/**
		 * Custom post types to associate.
		 *
		 * Filters the list of custom post types when registering pagesathi template library taxonomy.
		 *
		 * @since 1.0.0
		 *
		 * @param array $cpts_to_associate Custom post types. Default is `pagesathi_library` post type.
		 */
		$cpts_to_associate = apply_filters( 'pagesathi/template_library/sources/local/register_taxonomy_cpts', $cpts_to_associate );

		register_taxonomy( self::TAXONOMY_TYPE_SLUG, $cpts_to_associate, $args );

		/**
		 * Categories
		 */
		$args = [
			'hierarchical' => true,
			'show_ui' => true,
			'show_in_nav_menus' => false,
			'show_admin_column' => true,
			'query_var' => is_admin(),
			'rewrite' => false,
			'public' => false,
			'labels' => [
				'name' => esc_html_x( 'Categories', 'Template Library', 'pagesathi' ),
				'singular_name' => esc_html_x( 'Category', 'Template Library', 'pagesathi' ),
				'all_items' => esc_html_x( 'All Categories', 'Template Library', 'pagesathi' ),
			],
		];

		/**
		 * Register template library category args.
		 *
		 * Filters the category arguments when registering pagesathi template library category.
		 *
		 * @since 2.4.0
		 *
		 * @param array $args Arguments for registering a category.
		 */
		$args = apply_filters( 'pagesathi/template_library/sources/local/register_category_args', $args );

		register_taxonomy( self::TAXONOMY_CATEGORY_SLUG, self::CPT, $args );
	}


	private function register_editor_one_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Templates_Menu() );
		$menu_data_provider->register_menu( new Editor_One_Saved_Templates_Menu() );
	}

	public function admin_title( $admin_title, $title ) {
		$library_title = $this->get_library_title();

		if ( $library_title ) {
			$admin_title = str_replace( $title, $library_title, $admin_title );
		}

		return $admin_title;
	}

	public function replace_admin_heading() {
		if ( ! $this->is_current_screen() ) {
			return;
		}

		global $post_type_object;

		$library_title = $this->get_library_title();

		if ( $library_title ) {
			$post_type_object->labels->name = $library_title;
		}

		$labels = $this->get_current_template_labels();
		$template_singular = $labels['singular'];
		$template_plural = $labels['plural'];

		if ( ! $template_plural && $library_title ) {
			$template_plural = $library_title;
		}

		if ( $template_singular ) {
			$labels = $post_type_object->labels;
			$labels->name = $template_plural;
			$labels->singular_name = $template_singular;
			/* translators: %s: Template label (plural). */
			$labels->all_items = sprintf( esc_html__( 'All %s', 'pagesathi' ), $template_plural );
			/* translators: %s: Template label (singular). */
			$labels->add_new = sprintf( esc_html__( 'Add New %s', 'pagesathi' ), $template_singular );
			$labels->add_new_item = $labels->add_new;
			/* translators: %s: Template label (singular). */
			$labels->edit_item = sprintf( esc_html__( 'Edit %s', 'pagesathi' ), $template_singular );
			/* translators: %s: Template label (singular). */
			$labels->new_item = sprintf( esc_html__( 'New %s', 'pagesathi' ), $template_singular );
			/* translators: %s: Template label (singular). */
			$labels->view_item = sprintf( esc_html__( 'View %s', 'pagesathi' ), $template_singular );
			/* translators: %s: Template label (plural). */
			$labels->search_items = sprintf( esc_html__( 'Search %s', 'pagesathi' ), $template_plural );
			/* translators: %s: Template label (plural). */
			$labels->not_found = sprintf( esc_html__( 'No %s found', 'pagesathi' ), $template_plural );
			/* translators: %s: Template label (plural). */
			$labels->not_found_in_trash = sprintf( esc_html__( 'No %s found in Trash', 'pagesathi' ), $template_plural );
			/* translators: %s: Template label (singular). */
			$labels->parent_item_colon = sprintf( esc_html__( 'Parent %s:', 'pagesathi' ), $template_singular );
			$labels->menu_name = $template_plural;
			$post_type_object->labels = $labels;
		}
	}

	/**
	 * Get local templates.
	 *
	 * Retrieve local templates saved by the user on his site.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param array $args Optional. Filter templates based on a set of
	 *                    arguments. Default is an empty array.
	 *
	 * @return array Local templates.
	 */
	public function get_items( $args = [] ) {
		$template_types = array_values( self::$template_types );

		if ( ! empty( $args['type'] ) ) {
			$template_types = $args['type'];
			unset( $args['type'] );
		}

		$defaults = [
			'post_type' => self::CPT,
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'orderby' => 'title',
			'order' => 'ASC',
			'meta_query' => [
				[
					'key' => Document::TYPE_META_KEY,
					'value' => $template_types,
				],
			],
		];

		$query_args = wp_parse_args( $args, $defaults );

		// This source only lists its own post type.
		$query_args['post_type'] = self::CPT;

		$templates_query = new \WP_Query( $query_args );

		$templates = [];

		if ( $templates_query->have_posts() ) {
			foreach ( $templates_query->get_posts() as $post ) {
				if ( ! is_post_status_viewable( $post->post_status ) && ! current_user_can( 'read_post', $post->ID ) ) {
					continue;
				}

				$templates[] = $this->get_item( $post->ID );
			}
		}

		return $templates;
	}

	/**
	 * Save local template.
	 *
	 * Save new or update existing template on the database.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param array $template_data Local template data.
	 *
	 * @return \WP_Error|int The ID of the saved/updated template, `WP_Error` otherwise.
	 */
	public function save_item( $template_data ) {
		if ( ! current_user_can( $this->post_type_object->cap->edit_posts ) ) {
			return new \WP_Error( 'save_error', esc_html__( 'Access denied.', 'pagesathi' ) );
		}

		$defaults = [
			'title' => esc_html__( '(no title)', 'pagesathi' ),
			'page_settings' => [],
		];

		$template_data = wp_parse_args( $template_data, $defaults );
		$template_data['status'] = current_user_can( 'publish_posts' ) ? 'publish' : 'pending';

		// BC: Allow importing any template type when using CLI
		// to support users that rely on this mechanism.
		$should_check_template_type = ! $this->is_wp_cli();

		if (
				$should_check_template_type &&
				! $this->is_valid_template_type( $template_data['type'] )
		) {
			return new \WP_Error( 'invalid_template_type', esc_html__( 'Invalid template type.', 'pagesathi' ) );
		}

		$document = Plugin::$instance->documents->create(
			$template_data['type'],
			[
				'post_title' => $template_data['title'],
				'post_status' => $template_data['status'],
			]
		);

		if ( is_wp_error( $document ) ) {
			/**
			 * @var \WP_Error $document
			 */
			return $document;
		}

		if ( ! empty( $template_data['content'] ) ) {
			$template_data['content'] = $this->replace_elements_ids( $template_data['content'] );
		}

		$document->save( [
			'elements' => $template_data['content'],
			'settings' => $template_data['page_settings'],
		] );

		$template_id = $document->get_main_id();

		/**
		 * After template library save.
		 *
		 * Fires after PageSathi template library was saved.
		 *
		 * @since 1.0.1
		 *
		 * @param int   $template_id   The ID of the template.
		 * @param array $template_data The template data.
		 */
		do_action( 'pagesathi/template-library/after_save_template', $template_id, $template_data );

		/**
		 * After template library update.
		 *
		 * Fires after PageSathi template library was updated.
		 *
		 * @since 1.0.1
		 *
		 * @param int   $template_id   The ID of the template.
		 * @param array $template_data The template data.
		 */
		do_action( 'pagesathi/template-library/after_update_template', $template_id, $template_data );

		return $template_id;
	}

	protected function is_valid_template_type( $type ) {
		$document_class = Plugin::$instance->documents->get_document_type( $type, false );

		if ( ! $document_class ) {
			return false;
		}

		$cpt = $document_class::get_property( 'cpt' );

		if ( ! $cpt || ! is_array( $cpt ) || 1 !== count( $cpt ) ) {
			return false;
		}

		$is_valid_template_type = in_array( static::CPT, $cpt, true );

		return apply_filters(
			'pagesathi/template_library/sources/local/is_valid_template_type',
			$is_valid_template_type,
			$cpt,
		);
	}

	/** For testing purposes only, in order to be able to mock the `WP_CLI` constant. */
	protected function is_wp_cli() {
		return Utils::is_wp_cli();
	}

	/**
	 * Update local template.
	 *
	 * Update template on the database.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param array $new_data New template data.
	 *
	 * @return \WP_Error|true True if template updated, `WP_Error` otherwise.
	 */
	public function update_item( $new_data ) {
		if ( ! current_user_can( $this->post_type_object->cap->edit_post, $new_data['id'] ) ) {
			return new \WP_Error( 'save_error', esc_html__( 'Access denied.', 'pagesathi' ) );
		}

		$document = Plugin::$instance->documents->get( $new_data['id'] );

		if ( ! $document ) {
			return new \WP_Error( 'save_error', esc_html__( 'Template not exist.', 'pagesathi' ) );
		}

		$save_data = [];

		if ( isset( $new_data['title'] ) ) {
			$save_data['post_title'] = $new_data['title'];
		}

		if ( isset( $new_data['content'] ) ) {
			$save_data['elements'] = $new_data['content'];
		}

		$document->save( $save_data );

		/**
		 * After template library update.
		 *
		 * Fires after PageSathi template library was updated.
		 *
		 * @since 1.0.0
		 *
		 * @param int   $new_data_id The ID of the new template.
		 * @param array $new_data    The new template data.
		 */
		do_action( 'pagesathi/template-library/after_update_template', $new_data['id'], $new_data );

		return true;
	}

	/**
	 * Get local template.
	 *
	 * Retrieve a single local template saved by the user on his site.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param int $template_id The template ID.
	 *
	 * @return array Local template.
	 */
	public function get_item( $template_id ) {
		$post = get_post( $template_id );

		$user = get_user_by( 'id', $post->post_author );

		$page = SettingsManager::get_settings_managers( 'page' )->get_model( $template_id );

		$page_settings = $page->get_data( 'settings' );

		$date = strtotime( $post->post_date );

		$data = [
			'template_id' => $post->ID,
			'source' => $this->get_id(),
			'type' => self::get_template_type( $post->ID ),
			'title' => $post->post_title,
			'thumbnail' => get_the_post_thumbnail_url( $post ),
			'date' => $date,
			'human_date' => date_i18n( get_option( 'date_format' ), $date ),
			'human_modified_date' => date_i18n( get_option( 'date_format' ), strtotime( $post->post_modified ) ),
			'author' => $user->display_name,
			'status' => $post->post_status,
			'hasPageSettings' => ! empty( $page_settings ),
			'tags' => [],
			'export_link' => $this->get_export_link( $template_id ),
			'url' => add_query_arg( 'ps-library-frame', wp_create_nonce( 'ps-library-frame-' . $post->ID ), get_permalink( $post->ID ) ),
		];

		/**
		 * Get template library template.
		 *
		 * Filters the template data when retrieving a single template from the
		 * template library.
		 *
		 * @since 1.0.0
		 *
		 * @param array $data Template data.
		 */
		$data = apply_filters( 'pagesathi/template-library/get_template', $data );

		return $data;
	}

	/**
	 * Get template data.
	 *
	 * Retrieve the data of a single local template saved by the user on his site.
	 *
	 * @since 1.5.0
	 * @access public
	 *
	 * @param array $args Custom template arguments.
	 *
	 * @return array Local template data.
	 */
	public function get_data( array $args ) {
		$template_id = $args['template_id'];

		$document = Plugin::$instance->documents->get( $template_id );
		$content = [];

		if ( $document ) {
			// TODO: Validate the data (in JS too!).
			if ( ! empty( $args['display'] ) ) {
				$content = $document->get_elements_raw_data( null, true );
			} else {
				$content = $document->get_elements_data();
			}

			if ( ! empty( $content ) ) {
				$content = $this->replace_elements_ids( $content );

				/**
				 * Filters the template content data.
				 *
				 * This filter allows third-party plugins to modify template content
				 * when loaded via get_template_data(), making the behavior consistent
				 * with Frontend::get_builder_content().
				 *
				 * @since 3.34.0
				 *
				 * @param array $content     The template content data.
				 * @param int   $template_id The template ID.
				 */
				$content = apply_filters( 'pagesathi/frontend/builder_content_data', $content, $template_id );
			}
		}

		$data = [
			'content' => $content,
		];

		if ( ! empty( $args['with_page_settings'] ) ) {
			$page = SettingsManager::get_settings_managers( 'page' )->get_model( $args['template_id'] );

			$data['page_settings'] = $page->get_data( 'settings' );
		}

		if ( ! empty( $content ) ) {
			$this->attach_global_styles_to_data( $data, $content, $template_id );
		}

		return $data;
	}

	/**
	 * Delete local template.
	 *
	 * Delete template from the database.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param int $template_id The template ID.
	 *
	 * @return \WP_Post|\WP_Error|false|null Post data on success, false or null
	 *                                       or 'WP_Error' on failure.
	 */
	public function delete_template( $template_id ) {
		if ( ! current_user_can( $this->post_type_object->cap->delete_post, $template_id ) ) {
			return new \WP_Error( 'template_error', esc_html__( 'Access denied.', 'pagesathi' ) );
		}

		return wp_delete_post( $template_id, true );
	}

	public function bulk_delete_items( array $template_ids ) {
		foreach ( $template_ids as $template_id ) {
			if ( ! current_user_can( $this->post_type_object->cap->delete_post, $template_id ) ) {
				return new \WP_Error( 'template_error', esc_html__( 'Access denied.', 'pagesathi' ) );
			}
		}

		foreach ( $template_ids as $template_id ) {
			wp_delete_post( $template_id, true );
		}

		return true;
	}

	/**
	 * Export local template.
	 *
	 * Export template to a file.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param int $template_id The template ID.
	 *
	 * @return \WP_Error WordPress error if template export failed.
	 */
	public function export_template( $template_id ) {
		$permissions_error = $this->validate_template_export_permissions( $template_id );

		if ( is_wp_error( $permissions_error ) ) {
			return $permissions_error;
		}

		$file_data = $this->prepare_template_export( $template_id );

		if ( is_wp_error( $file_data ) ) {
			return $file_data;
		}

		$this->send_file_headers( $file_data['name'], strlen( $file_data['content'] ) );

		$this->serve_file( $file_data['content'] );

		die;
	}

	private function validate_template_export_permissions( $template_id ) {
		$post_id = intval( $template_id );
		if ( get_post_type( $post_id ) !== self::CPT ) {
			return new \WP_Error( 'template_error', esc_html__( 'Invalid template type or template does not exist.', 'pagesathi' ) );
		}

		$post_status = get_post_status( $post_id );
		if ( 'private' === $post_status && ! current_user_can( 'read_private_posts', $post_id ) ) {
			return new \WP_Error( 'template_error', esc_html__( 'You do not have permission to access this template.', 'pagesathi' ) );
		}

		if ( 'publish' !== $post_status && ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'template_error', esc_html__( 'You do not have permission to export this template.', 'pagesathi' ) );
		}

		return null;
	}

	/**
	 * Export multiple local templates.
	 *
	 * Export multiple template to a ZIP file.
	 *
	 * @since 1.6.0
	 * @access public
	 *
	 * @param array $template_ids An array of template IDs.
	 *
	 * @return \WP_Error WordPress error if export failed.
	 */
	public function export_multiple_templates( array $template_ids ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return new \WP_Error( 'zip_unavailable', __( 'ZIP export is unavailable.', 'pagesathi' ) );
		}

		$path = wp_tempnam( 'pagesathi-templates.zip' );
		$archive = new \ZipArchive();
		if ( ! $path || true !== $archive->open( $path, \ZipArchive::OVERWRITE ) ) {
			if ( $path ) {
				wp_delete_file( $path );
			}
			return new \WP_Error( 'file_error', __( 'Cannot create the export archive.', 'pagesathi' ) );
		}

		try {
			foreach ( array_unique( $template_ids ) as $template_id ) {
				$error = $this->validate_template_export_permissions( $template_id );
				if ( is_wp_error( $error ) ) {
					return $error;
				}
				$file = $this->prepare_template_export( $template_id );
				if ( is_wp_error( $file ) ) {
					continue;
				}
				if ( ! $archive->addFromString( $file['name'], $file['content'] ) ) {
					return new \WP_Error( 'file_error', __( 'Cannot add the template to the archive.', 'pagesathi' ) );
				}
			}
			if ( ! $archive->numFiles ) {
				return new \WP_Error( 'empty_files', __( 'There are no templates to export.', 'pagesathi' ) );
			}
			if ( ! $archive->close() ) {
				return new \WP_Error( 'file_error', __( 'Cannot finish the export archive.', 'pagesathi' ) );
			}
			$this->send_file_headers( 'pagesathi-templates-' . gmdate( 'Y-m-d' ) . '.zip', $this->filesize( $path ) );
			$this->serve_zip( $path );
		} finally {
			unset( $archive );
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}

		die;
	}

	/**
	 * Import local template.
	 *
	 * Import template from a file.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param string $name - The file name.
	 * @param string $path - The file path.
	 * @return \WP_Error|array An array of items on success, 'WP_Error' on failure.
	 */
	public function import_template( $name, $path, $import_mode = 'match_site' ) {
		if ( empty( $path ) ) {
			return new \WP_Error( 'file_error', 'Please upload a file to import' );
		}

		// Set the Request's state as a PageSathi upload request, in order to support unfiltered file uploads.
		Plugin::$instance->uploads_manager->set_pagesathi_upload_state( true );

		$items = [];

		// If the import file is a Zip file with potentially multiple JSON files
		if ( 'zip' === pathinfo( $name, PATHINFO_EXTENSION ) ) {
			$extracted_files = Plugin::$instance->uploads_manager->extract_and_validate_zip( $path, [ 'json' ] );

			if ( is_wp_error( $extracted_files ) ) {
				return $extracted_files;
			}

			foreach ( $extracted_files['files'] as $file_path ) {
				// Skip macOS metadata files and folders
				if ( false !== strpos( $file_path, '__MACOSX' ) || '.' === basename( $file_path )[0] ) {
					continue;
				}

				$import_result = $this->import_single_template( $file_path, $import_mode );

				if ( is_wp_error( $import_result ) ) {
					// Skip failed files
					continue;
				}

				$items[] = $import_result;
			}

			// Delete the temporary extraction directory, since it's now not necessary.
			Plugin::$instance->uploads_manager->remove_file_or_dir( $extracted_files['extraction_directory'] );
			if ( empty( $items ) ) {
				return new \WP_Error( 'file_error', esc_html__( 'No templates in this archive could be imported.', 'pagesathi' ) );
			}
		} else {
			// If the import file is a single JSON file
			$import_result = $this->import_single_template( $path, $import_mode );

			if ( is_wp_error( $import_result ) ) {
				return $import_result;
			}

			$items[] = $import_result;
		}

		return $items;
	}

	/**
	 * Post row actions.
	 *
	 * Add an export link to the template library action links table list.
	 *
	 * Fired by `post_row_actions` filter.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param array    $actions An array of row action links.
	 * @param \WP_Post $post    The post object.
	 *
	 * @return array An updated array of row action links.
	 */
	public function post_row_actions( $actions, \WP_Post $post ) {
		if ( self::CPT === $post->post_type ) {
			unset( $actions['view'], $actions['preview'] );
		}

		if ( self::is_base_templates_screen() ) {
			if ( $this->is_template_supports_export( $post->ID ) ) {
				$template_labels = $this->get_template_labels_by_type( self::get_template_type( $post->ID ) );
				$export_label = esc_html__( 'Export Template', 'pagesathi' );

				if ( $template_labels['singular'] ) {
					/* translators: %s: Template label (singular). */
					$export_label = sprintf( esc_html__( 'Export %s', 'pagesathi' ), $template_labels['singular'] );
				}

				$actions['export-template'] = sprintf( '<a href="%1$s">%2$s</a>', $this->get_export_link( $post->ID ), $export_label );
			}
		}

		return $actions;
	}

	/**
	 * Admin import template form.
	 *
	 * The import form displayed in "My Library" screen in WordPress dashboard.
	 *
	 * The form allows the user to import template in json/zip format to the site.
	 *
	 * Fired by `admin_footer` action.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function admin_import_template_form() {
		if ( ! self::is_base_templates_screen() || ! User::is_current_user_can_upload_json() ) {
			return;
		}

		/** @var \PageSathi\Core\Common\Modules\Ajax\Module $ajax */
		$ajax = Plugin::$instance->common->get_component( 'ajax' );
		$template_labels = $this->get_current_template_labels();
		$import_label = esc_html__( 'Import Templates', 'pagesathi' );
		$description = esc_html__( 'Choose a PageSathi template JSON file or a .zip archive of PageSathi templates, and add them to the list of templates available in your library.', 'pagesathi' );

		if ( $template_labels['plural'] ) {
			/* translators: %s: Template label (plural). */
			$import_label = sprintf( esc_html__( 'Import %s', 'pagesathi' ), $template_labels['plural'] );
		}

		if ( $template_labels['singular'] && $template_labels['plural'] ) {
			$description = sprintf(
				/* translators: 1: Template label (singular). 2: Template label (plural). */
				esc_html__( 'Choose a PageSathi %1$s JSON file or a .zip archive of PageSathi %2$s, and add them to the list of %2$s available in your library.', 'pagesathi' ),
				$template_labels['singular'],
				$template_labels['plural']
			);
		}
		?>
		<div id="pagesathi-hidden-area">
			<a id="pagesathi-import-template-trigger" class="page-title-action button button-secondary"><?php echo esc_html( $import_label ); ?></a>
			<div id="pagesathi-import-template-area">
				<div id="pagesathi-import-template-title"><?php echo esc_html( $description ); ?></div>
				<form id="pagesathi-import-template-form" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="pagesathi_library_direct_actions">
					<input type="hidden" name="library_action" value="direct_import_template">
					<input type="hidden" name="_nonce" value="<?php Utils::print_unescaped_internal_string( $ajax->create_nonce() ); ?>">
					<fieldset id="pagesathi-import-template-form-inputs">
						<input type="file" name="file" accept=".json,application/json,.zip,application/octet-stream,application/zip,application/x-zip,application/x-zip-compressed" required>
						<input id="e-import-template-action" type="submit" class="button" value="<?php echo esc_attr__( 'Import Now', 'pagesathi' ); ?>">
					</fieldset>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Block template frontend
	 *
	 * Don't display the single view of the template library post type in the
	 * frontend, for users that don't have the proper permissions.
	 *
	 * Fired by `template_redirect` action.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function block_template_frontend() {
		if ( ! is_singular( self::CPT ) ) {
			return;
		}

		$id = get_queried_object_id();
		if ( Plugin::$instance->preview && Plugin::$instance->preview->is_preview_mode( $id ) ) {
			return;
		}

		// The saved-template picker embeds a user-bound preview, not a standalone page.
		if ( isset( $_GET['ps-library-frame'] ) && is_string( $_GET['ps-library-frame'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ps-library-frame'] ) ), 'ps-library-frame-' . $id )
			&& current_user_can( Editor::EDITING_CAPABILITY ) && current_user_can( 'read_post', $id ) ) {
			nocache_headers();
			return;
		}

		nocache_headers();
		wp_die( esc_html__( 'This template preview has been retired. Use Canvas Preview in PageSathi.', 'pagesathi' ), '', [ 'response' => 410 ] );
	}

	public function redirect_categories_page_to_saved_templates_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$taxonomy = sanitize_key( wp_unslash( $_GET['taxonomy'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_type = sanitize_key( wp_unslash( $_GET['post_type'] ?? '' ) );
		$is_categories_page = 'edit-tags.php' === $GLOBALS['pagenow']
			&& self::TAXONOMY_CATEGORY_SLUG === $taxonomy
			&& self::CPT === $post_type;

		if ( $is_categories_page ) {
			wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::CPT . '&tabs_group=library' ) );
			die;
		}
	}

	/**
	 * Is template library supports export.
	 *
	 * Whether the template library supports export.
	 *
	 * Template saved by the user locally on his site, support export by default
	 * but this can be changed using a filter.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @param int $template_id The template ID.
	 *
	 * @return bool Whether the template library supports export.
	 */
	public function is_template_supports_export( $template_id ) {
		$export_support = true;

		/**
		 * Is template library supports export.
		 *
		 * Filters whether the template library supports export.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $export_support Whether the template library supports export.
		 *                             Default is true.
		 * @param int  $template_id    Post ID.
		 */
		$export_support = apply_filters( 'pagesathi/template_library/is_template_supports_export', $export_support, $template_id );

		return $export_support;
	}

	/**
	 * Remove PageSathi post state.
	 *
	 * Remove the 'pagesathi' post state from the display states of the post.
	 *
	 * Used to remove the 'pagesathi' post state from the template library items.
	 *
	 * Fired by `display_post_states` filter.
	 *
	 * @since 1.8.0
	 * @access public
	 *
	 * @param array    $post_states An array of post display states.
	 * @param \WP_Post $post        The current post object.
	 *
	 * @return array Updated array of post display states.
	 */
	public function remove_pagesathi_post_state_from_library( $post_states, $post ) {
		if ( self::CPT === $post->post_type && isset( $post_states['pagesathi'] ) ) {
			unset( $post_states['pagesathi'] );
		}
		return $post_states;
	}

	/**
	 * Get template export link.
	 *
	 * Retrieve the link used to export a single template based on the template
	 * ID.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @param int $template_id The template ID.
	 *
	 * @return string Template export URL.
	 */
	private function get_export_link( $template_id ) {
		// TODO: BC since 2.3.0 - Use `$ajax->create_nonce()`
		/** @var \PageSathi\Core\Common\Modules\Ajax\Module $ajax */
		// $ajax = Plugin::$instance->common->get_component( 'ajax' );

		return add_query_arg(
			[
				'action' => 'pagesathi_library_direct_actions',
				'library_action' => 'export_template',
				'source' => $this->get_id(),
				'_nonce' => wp_create_nonce( 'pagesathi_ajax' ),
				'template_id' => $template_id,
			],
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * On template save.
	 *
	 * Run this method when template is being saved.
	 *
	 * Fired by `save_post` action.
	 *
	 * @since 1.0.1
	 * @access public
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    The current post object.
	 */
	public function on_save_post( $post_id, \WP_Post $post ) {
		if ( self::CPT !== $post->post_type ) {
			return;
		}

		if ( self::get_template_type( $post_id ) ) { // It's already with a type
			return;
		}

		// Don't save type on import, the importer will do it.
		if ( did_action( 'import_start' ) ) {
			return;
		}

		$this->save_item_type( $post_id, 'page' );
	}

	/**
	 * Save item type.
	 *
	 * When saving/updating templates, this method is used to update the post
	 * meta data and the taxonomy.
	 *
	 * @since 1.0.1
	 * @access private
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    Item type.
	 */
	private function save_item_type( $post_id, $type ) {
		update_post_meta( $post_id, Document::TYPE_META_KEY, $type );

		wp_set_object_terms( $post_id, $type, self::TAXONOMY_TYPE_SLUG );
	}

	/**
	 * Bulk export action.
	 *
	 * Adds an 'Export' action to the Bulk Actions drop-down in the template
	 * library.
	 *
	 * Fired by the template-library bulk-actions filter.
	 *
	 * @since 1.6.0
	 * @access public
	 *
	 * @param array $actions An array of the available bulk actions.
	 *
	 * @return array An array of the available bulk actions.
	 */
	public function admin_add_bulk_export_action( $actions ) {
		$actions[ self::BULK_EXPORT_ACTION ] = esc_html__( 'Export', 'pagesathi' );

		return $actions;
	}

	/**
	 * Add bulk export action.
	 *
	 * Handles the template library bulk export action.
	 *
	 * Fired by the template-library bulk-action handler.
	 *
	 * @since 1.6.0
	 * @access public
	 *
	 * @param string $redirect_to The redirect URL.
	 * @param string $action      The action being taken.
	 * @param array  $post_ids    The items to take the action on.
	 *
	 * @return string The redirect URL, unchanged when the action is not handled here.
	 */
	public function admin_export_multiple_templates( $redirect_to, $action, $post_ids ) {
		if ( self::BULK_EXPORT_ACTION === $action ) {
			$result = $this->export_multiple_templates( $post_ids );

			// If you reach this line, the export failed
			// PHPCS - Not user input.
			wp_die( $result->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return $redirect_to;
	}

	/**
	 * Print admin tabs.
	 *
	 * Used to output the template library tabs with their labels.
	 *
	 * Fired by `views_edit-pagesathi_library` filter.
	 *
	 * @since 2.0.0
	 * @access public
	 *
	 * @param array $views An array of available list table views.
	 *
	 * @return array An updated array of available list table views.
	 */
	public function admin_print_tabs( $views ) {
		//phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is not required to retrieve the value.
		$current_type = Utils::get_super_global_value( $_REQUEST, self::TAXONOMY_TYPE_SLUG ) ?? '';
		$active_class = $current_type ? '' : ' nav-tab-active';
		$current_tabs_group = $this->get_current_tab_group();

		$url_args = [
			'post_type' => self::CPT,
			'tabs_group' => $current_tabs_group,
		];

		$baseurl = add_query_arg( $url_args, admin_url( 'edit.php' ) );

		$filter = [
			'admin_tab_group' => $current_tabs_group,
		];
		$operator = 'and';

		if ( empty( $current_tabs_group ) ) {
			// Don't include 'not-supported' or other templates that don't set their `admin_tab_group`.
			$operator = 'NOT';
		}

		$doc_types = Plugin::$instance->documents->get_document_types( $filter, $operator );

		if ( 1 >= count( $doc_types ) ) {
			return $views;
		}

		?>
		<div id="pagesathi-template-library-tabs-wrapper" class="nav-tab-wrapper">
			<a class="nav-tab<?php echo esc_attr( $active_class ); ?>" href="<?php echo esc_url( $baseurl ); ?>">
				<?php
				$all_title = $this->get_library_title();
				if ( ! $all_title ) {
					$all_title = esc_html__( 'All', 'pagesathi' );
				}
				Utils::print_unescaped_internal_string( $all_title ); ?>
			</a>
			<?php
			foreach ( $doc_types as $type => $class_name ) :
				$active_class = '';

				if ( $current_type === $type ) {
					$active_class = ' nav-tab-active';
				}

				$type_url = esc_url( add_query_arg( self::TAXONOMY_TYPE_SLUG, $type, $baseurl ) );
				$type_label = $this->get_template_label_by_type( $type );
				Utils::print_unescaped_internal_string( "<a class='nav-tab{$active_class}' href='{$type_url}'>{$type_label}</a>" );
			endforeach;
			?>
		</div>
		<?php
		return $views;
	}

	/**
	 * Maybe render blank state.
	 *
	 * When the template library has no saved templates, display a blank admin page offering
	 * to create the very first template.
	 *
	 * Fired by `manage_posts_extra_tablenav` action.
	 *
	 * @since 2.0.0
	 * @access public
	 *
	 * @param string $which The location of the extra table nav markup: 'top' or 'bottom'.
	 * @param array  $args
	 */
	public function maybe_render_blank_state( $which, array $args = [] ) {
		global $post_type;

		$args = wp_parse_args( $args, [
			'cpt' => self::CPT,
			'post_type' => get_query_var( self::TAXONOMY_TYPE_SLUG ),
		] );

		if ( $args['cpt'] !== $post_type || 'bottom' !== $which ) {
			return;
		}

		global $wp_list_table;

		$total_items = $wp_list_table->get_pagination_arg( 'total_items' );

		//phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is not required to retrieve the value.
		if ( ! empty( $total_items ) || ! empty( $_REQUEST['s'] ) ) {
			return;
		}

		$current_type = $args['post_type'];

		$document_types = Plugin::instance()->documents->get_document_types();

		if ( empty( $document_types[ $current_type ] ) ) {
			return;
		}

		// TODO: Better way to exclude widget type.
		if ( 'widget' === $current_type ) {
			return;
		}

		// TODO: This code maybe unreachable see if above `if ( empty( $document_types[ $current_type ] ) )`.
		if ( empty( $current_type ) ) {
			$counts = (array) wp_count_posts( self::CPT );
			unset( $counts['auto-draft'] );
			$count = array_sum( $counts );

			if ( 0 < $count ) {
				return;
			}

			$current_type = 'template';

			$args['additional_inline_style'] = '#pagesathi-template-library-tabs-wrapper {display: none;}';
		}

		$this->render_blank_state( $current_type, $args );
	}

	private function render_blank_state( $current_type, array $args = [] ) {
		$current_type_label = $this->get_template_label_by_type( $current_type );
		$type_labels = $this->get_template_labels_by_type( $current_type );
		$description = esc_html__( 'Add templates and reuse them across your website. Easily export and import them to any other project, for an optimized workflow.', 'pagesathi' );

		if ( $type_labels['plural'] ) {
			$description = sprintf(
				/* translators: %s: Template label (plural). */
				esc_html__( 'Add %s and reuse them across your website. Easily export and import them to any other project, for an optimized workflow.', 'pagesathi' ),
				$type_labels['plural']
			);
		}
		$inline_style = '#posts-filter .wp-list-table, #posts-filter .tablenav.top, .tablenav.bottom .actions, .wrap .subsubsub { display:none;}';

		$args = wp_parse_args( $args, [
			'additional_inline_style' => '',
			'href' => '',
			'description' => $description,
		] );
		$inline_style .= $args['additional_inline_style'];
		?>
		<style type="text/css"><?php Utils::print_unescaped_internal_string( $inline_style ); ?></style>
		<div class="pagesathi-template_library-blank_state">
			<?php $this->print_blank_state_template( $current_type_label, $args['href'], $args['description'] ); ?>
		</div>
		<?php
	}

	/**
	 * Print Blank State Template
	 *
	 * When the an entity (CPT, Taxonomy...etc) has no saved items, print a blank admin page offering
	 * to create the very first item.
	 *
	 * This method is public because it needs to be accessed from outside the Source_Local
	 *
	 * @since 3.1.0
	 * @access public
	 *
	 * @param string $current_type_label The Entity title.
	 * @param string $href The URL for the 'Add New' button.
	 * @param string $description The sub title describing the Entity (Post Type, Taxonomy, etc.).
	 */
	public function print_blank_state_template( $current_type_label, $href, $description ) {
		?>
			<div class="pagesathi-blank_state">
				<i class="eicon-folder"></i>
				<h3>
					<?php
					/* translators: %s: Template type label. */
					printf( esc_html__( 'Create Your First %s', 'pagesathi' ), esc_html( $current_type_label ) );
					?>
				</h3>
				<p><?php echo wp_kses_post( $description ); ?></p>
				<a id="pagesathi-template-library-add-new" class="pagesathi-button e-primary" href="<?php echo esc_url( $href ); ?>">
					<?php
					/* translators: %s: Template type label. */
					printf( esc_html__( 'Add New %s', 'pagesathi' ), esc_html( $current_type_label ) );
					?>
				</a>
			</div>
		<?php
	}

	/**
	 * Add filter by category.
	 *
	 * In the templates library, add a filter by PageSathi library category.
	 *
	 * @access public
	 *
	 * @param string $post_type The post type slug.
	 */
	public function add_filter_by_category( $post_type ) {
		if ( self::CPT !== $post_type ) {
			return;
		}

		$all_items = get_taxonomy( self::TAXONOMY_CATEGORY_SLUG )->labels->all_items;
		$dropdown_options = [
			'show_option_all' => $all_items,
			'show_option_none' => $all_items,
			'hide_empty' => 0,
			'hierarchical' => 1,
			'show_count' => 0,
			'orderby' => 'name',
			'value_field' => 'slug',
			'taxonomy' => self::TAXONOMY_CATEGORY_SLUG,
			'name' => self::TAXONOMY_CATEGORY_SLUG,
			//phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is not required to retrieve the value.
			'selected' => Utils::get_super_global_value( $_GET, self::TAXONOMY_CATEGORY_SLUG ) ?? '',
		];

		printf(
			'<label class="screen-reader-text" for="%1$s">%2$s</label>',
			esc_attr( self::TAXONOMY_CATEGORY_SLUG ),
			esc_html_x( 'Filter by category', 'Template Library', 'pagesathi' )
		);
		wp_dropdown_categories( $dropdown_options );
	}

	/**
	 * Import single template.
	 *
	 * Import template from a file to the database.
	 *
	 * @since 1.6.0
	 * @access private
	 *
	 * @param string $file_path File name.
	 *
	 * @return \WP_Error|int|array Local template array, or template ID, or
	 *                             `WP_Error`.
	 */
	private function import_single_template( $file_path, $import_mode = 'match_site' ) {
		$data = $this->prepare_import_template_data( $file_path, $import_mode );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( empty( $data ) ) {
			return new \WP_Error( 'file_error', 'Invalid File' );
		}

		$template_id = $this->save_item( [
			'content' => $data['content'],
			'title' => $data['title'],
			'type' => $data['type'],
			'page_settings' => $data['page_settings'],
		] );

		if ( is_wp_error( $template_id ) ) {
			return $template_id;
		}

		return $this->get_item( $template_id );
	}

	/**
	 * Prepare template to export.
	 *
	 * Retrieve the relevant template data and return them as an array.
	 *
	 * @since 1.6.0
	 * @access private
	 *
	 * @param int $template_id The template ID.
	 *
	 * @return \WP_Error|array Exported template data.
	 */
	private function prepare_template_export( $template_id ) {
		$document = Plugin::$instance->documents->get( $template_id );

		$template_data = $document->get_export_data();

		if ( empty( $template_data['content'] ) ) {
			return new \WP_Error( 'empty_template', 'The template is empty' );
		}

		$content = apply_filters(
			'pagesathi/template_library/sources/local/export/elements',
			$template_data['content']
		);

		$export_data = [
			'content' => $content,
			'page_settings' => $template_data['settings'],
			'version' => DB::DB_VERSION,
			'title' => $document->get_main_post()->post_title,
			'type' => self::get_template_type( $template_id ),
		];

		$this->attach_global_styles_to_data( $export_data, $content, $template_id );

		return [
			'name' => 'pagesathi-' . $template_id . '-' . gmdate( 'Y-m-d' ) . '.json',
			'content' => wp_json_encode( $export_data ),
		];
	}

	/**
	 * Get template label by type.
	 *
	 * Retrieve the template label for any given template type.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @param string $template_type Template type.
	 *
	 * @return string Template label.
	 */
	private function get_template_label_by_type( $template_type ) {
		$document_types = Plugin::instance()->documents->get_document_types();

		if ( isset( $document_types[ $template_type ] ) ) {
			$template_label = call_user_func( [ $document_types[ $template_type ], 'get_title' ] );
		} else {
			$template_label = ucwords( str_replace( [ '_', '-' ], ' ', $template_type ) );
		}

		/**
		 * Template label by template type.
		 *
		 * Filters the template label by template type in the template library .
		 *
		 * @since 2.0.0
		 *
		 * @param string $template_label Template label.
		 * @param string $template_type  Template type.
		 */
		$template_label = apply_filters( 'pagesathi/template-library/get_template_label_by_type', $template_label, $template_type );

		return $template_label;
	}

	private function get_template_labels_by_type( $template_type ) {
		$labels = [
			'singular' => '',
			'plural' => '',
		];

		if ( ! $template_type ) {
			return $labels;
		}

		$document_types = Plugin::instance()->documents->get_document_types();

		if ( isset( $document_types[ $template_type ] ) ) {
			$doc_type = $document_types[ $template_type ];
			$labels['singular'] = call_user_func( [ $doc_type, 'get_title' ] );
			$labels['plural'] = call_user_func( [ $doc_type, 'get_plural_title' ] );
		} else {
			$labels['singular'] = $this->get_template_label_by_type( $template_type );
		}

		if ( ! $labels['plural'] ) {
			$labels['plural'] = $labels['singular'];
		}

		return $labels;
	}

	private function get_current_template_labels() {
		$labels = [
			'singular' => '',
			'plural' => '',
		];

		$template_type = sanitize_key( \PageSathi_View_Query::token( self::TAXONOMY_TYPE_SLUG ) ?? '' );

		if ( $template_type ) {
			return $this->get_template_labels_by_type( $template_type );
		}

		$current_tabs_group = $this->get_current_tab_group();

		if ( $current_tabs_group ) {
			$doc_types = Plugin::$instance->documents->get_document_types( [
				'admin_tab_group' => $current_tabs_group,
			], 'and' );

			if ( 1 === count( $doc_types ) ) {
				$doc_type = reset( $doc_types );
				$labels['singular'] = call_user_func( [ $doc_type, 'get_title' ] );
				$labels['plural'] = call_user_func( [ $doc_type, 'get_plural_title' ] );
			}
		}

		if ( ! $labels['plural'] ) {
			$labels['plural'] = $labels['singular'];
		}

		return $labels;
	}

	/**
	 * Filter template types in admin query.
	 *
	 * Update the template types in the main admin query.
	 *
	 * Fired by `parse_query` action.
	 *
	 * @since 2.4.0
	 * @access public
	 *
	 * @param \WP_Query $query The `WP_Query` instance.
	 */
	public function admin_query_filter_types( \WP_Query $query ) {
		if ( ! $this->is_current_screen() || ! empty( $query->query_vars['meta_key'] ) ) {
			return;
		}

		$current_tabs_group = $this->get_current_tab_group();

		if ( isset( $query->query_vars[ self::TAXONOMY_CATEGORY_SLUG ] ) && '-1' === $query->query_vars[ self::TAXONOMY_CATEGORY_SLUG ] ) {
			unset( $query->query_vars[ self::TAXONOMY_CATEGORY_SLUG ] );
		}

		if ( empty( $current_tabs_group ) ) {
			return;
		}

		$doc_types = Plugin::$instance->documents->get_document_types( [
			'admin_tab_group' => $current_tabs_group,
		] );

		$query->query_vars['meta_key'] = Document::TYPE_META_KEY;
		$query->query_vars['meta_value'] = array_keys( $doc_types );
	}

	/**
	 * Add template library actions.
	 *
	 * Register filters and actions for the template library.
	 *
	 * @since 2.0.0
	 * @access private
	 */
	private function add_actions() {
		if ( is_admin() ) {
			add_action( 'admin_init', [ $this, 'redirect_categories_page_to_saved_templates_page' ] );

			add_action( 'pagesathi/editor-one/menu/register', function ( Menu_Data_Provider $menu_data_provider ) {
				$this->register_editor_one_menu( $menu_data_provider );
			} );

			add_action( 'pagesathi/editor-one/menu/excluded_level4_slugs', function ( array $excluded_slugs ): array {
				$excluded_slugs[] = 'edit.php?post_type=pagesathi_library#add_new';
				$excluded_slugs[] = self::ADMIN_CATEGORY_MENU_SLUG;
				return $excluded_slugs;
			} );

			add_filter( 'pagesathi/editor-one/menu/pagesathi_post_types', function ( array $pagesathi_post_types ): array {
				$pagesathi_post_types[ self::CPT ] = [];

				return $pagesathi_post_types;
			} );

			add_filter( 'pagesathi/editor-one/admin-edit-post-types', function ( array $post_types ): array {
				$post_types[] = self::CPT;

				return $post_types;
			} );

			add_filter( 'admin_title', [ $this, 'admin_title' ], 10, 2 );
			add_action( 'all_admin_notices', [ $this, 'replace_admin_heading' ] );
			add_filter( 'post_row_actions', [ $this, 'post_row_actions' ], 10, 2 );
			add_action( 'admin_footer', [ $this, 'admin_import_template_form' ] );
			add_action( 'save_post', [ $this, 'on_save_post' ], 10, 2 );
			add_filter( 'display_post_states', [ $this, 'remove_pagesathi_post_state_from_library' ], 11, 2 );

			add_action( 'parse_query', [ $this, 'admin_query_filter_types' ] );

			// Template filter by category.
			add_action( 'restrict_manage_posts', [ $this, 'add_filter_by_category' ] );

			// Template type column.
			add_action( 'manage_' . self::CPT . '_posts_columns', [ $this, 'admin_columns_headers' ] );
			add_action( 'manage_' . self::CPT . '_posts_custom_column', [ $this, 'admin_columns_content' ], 10, 2 );

			// Template library bulk actions.
			add_filter( 'bulk_actions-edit-' . self::CPT, [ $this, 'admin_add_bulk_export_action' ] );
			add_filter( 'handle_bulk_actions-edit-' . self::CPT, [ $this, 'admin_export_multiple_templates' ], 10, 3 );

			// Print template library tabs.
			add_filter( 'views_edit-' . self::CPT, [ $this, 'admin_print_tabs' ] );

			// Show blank state.
			add_action( 'manage_posts_extra_tablenav', [ $this, 'maybe_render_blank_state' ] );
		}

		add_action( 'pagesathi/document/after_save', [ $this, 'on_template_update' ], 10, 2 );

		add_action( 'template_redirect', [ $this, 'block_template_frontend' ], -1 );

		// Remove PageSathi library templates from the WordPress sitemap.
		add_filter(
			'wp_sitemaps_post_types',
			function( $post_types ) {
				return $this->remove_pagesathi_cpt_from_sitemap( $post_types );
			}
		);
	}

	public function on_template_update( \PageSathi\Core\Base\Document $document, array $data ) {
		if ( ! empty( $data['post_title'] ) ) {
			wp_update_post( [
				'ID' => $document->get_main_id(),
				'post_title' => $data['post_title'],
			] );
		}
	}

	/**
	 * @since 2.0.6
	 * @access public
	 */
	public function admin_columns_content( $column_name, $post_id ) {
		if ( 'pagesathi_library_type' === $column_name ) {
			/** @var Document $document */
			$document = Plugin::$instance->documents->get( $post_id );

			if ( $document && $document instanceof Library_Document ) {
				$document->print_admin_column_type();
			}
		}
	}

	/**
	 * @since 2.0.6
	 * @access public
	 */
	public function admin_columns_headers( $posts_columns ) {
		// Replace original column that bind to the taxonomy - with another column.
		unset( $posts_columns[ 'taxonomy-' . self::TAXONOMY_TYPE_SLUG ] );

		$offset = 2;

		$posts_columns = array_slice( $posts_columns, 0, $offset, true ) + [
			'pagesathi_library_type' => esc_html__( 'Type', 'pagesathi' ),
		] + array_slice( $posts_columns, $offset, null, true );

		return $posts_columns;
	}

	public function get_current_tab_group() {
		$current_tabs_group = \PageSathi_View_Query::token( 'tabs_group' ) ?? '';
		$type_slug = \PageSathi_View_Query::token( self::TAXONOMY_TYPE_SLUG );

		$current_tabs_group = is_string( $current_tabs_group ) ? sanitize_key( $current_tabs_group ) : '';
		if ( is_string( $type_slug ) && '' !== $type_slug ) {
			$doc_type = Plugin::$instance->documents->get_document_type( $type_slug, '' );
			if ( $doc_type ) {
				$current_tabs_group = $doc_type::get_property( 'admin_tab_group' );
			}
		}
		return $current_tabs_group;
	}

	private function get_library_title() {
		$title = '';

		if ( $this->is_current_screen() ) {
			$current_tab_group = $this->get_current_tab_group();

			if ( $current_tab_group ) {
				$titles = [
					'library' => esc_html__( 'Saved Templates', 'pagesathi' ),
					'theme' => esc_html__( 'Theme Builder', 'pagesathi' ),
					'popup' => esc_html__( 'Popups', 'pagesathi' ),
				];

				if ( ! empty( $titles[ $current_tab_group ] ) ) {
					$title = $titles[ $current_tab_group ];
				}
			}
		}

		return $title;
	}

	private function is_current_screen() {
		global $pagenow, $typenow;

		return 'edit.php' === $pagenow && self::CPT === $typenow;
	}

	/**
	 * @param array $post_types
	 *
	 * @return array
	 */
	private function remove_pagesathi_cpt_from_sitemap( array $post_types ) {
		unset( $post_types[ self::CPT ] );

		return $post_types;
	}

	private function avoid_rest_access_for_non_admins(): void {
		add_filter( 'rest_pre_dispatch', function ( $value, \WP_REST_Server $server, \WP_REST_Request $request ) {
			if ( strpos( $request->get_route(), self::CPT ) !== false ) {
				if ( ! current_user_can( 'manage_options' ) ) {
					return new \WP_Error( 'rest_forbidden', esc_html__( 'Sorry, you are not allowed to do that.', 'pagesathi' ), [ 'status' => rest_authorization_required_code() ] );
				}
			}

			return $value;
		}, 10, 3 );
	}

	public function save_bulk_items( array $args = [] ) {
		$items = [];

		foreach ( $args as $item ) {
			$items[] = $this->save_item( [
				'content' => $item['content'],
				'title' => $item['title'],
				'type' => $item['type'],
				'page_settings' => $item['page_settings'],
			] );
		}

		return $items;
	}

	/**
	 * Template library local source constructor.
	 *
	 * Initializing the template library local source base by registering custom
	 * template data and running custom actions.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function __construct() {
		parent::__construct();

		$this->add_actions();
	}

	public function format_args_for_bulk_action( $args ) {
		$bulk_args = [];

		foreach ( $args['from_template_id'] as $from_template_id ) {
			if ( ! $this->is_allowed_to_read_template( [
				'template_id' => $from_template_id,
			] ) ) {
				continue;
			}

			$document = Plugin::$instance->documents->get( $from_template_id );

			if ( ! $document ) {
				continue;
			}

			$page = SettingsManager::get_settings_managers( 'page' )->get_model( $from_template_id );

			$bulk_args[] = array_merge(
				$args,
				[
					'title' => $document->get_post()->post_title,
					'type' => $document::get_type(),
					'content' => $document->get_elements_data(),
					'page_settings' => $page->get_data( 'settings' ),
				]
			);
		}

		return $bulk_args;
	}

	public function format_args_for_single_action( $args ) {
		if ( ! $this->is_allowed_to_read_template( [
			'template_id' => $args['from_template_id'],
		] ) ) {
			return new \WP_Error(
				'template_error',
				esc_html__( 'You do not have permission to access this template.', 'pagesathi' )
			);
		}

		$document = Plugin::$instance->documents->get( $args['from_template_id'] );

		if ( ! $document ) {
			return new \WP_Error( 'template_error', 'Document not found.' );
		}

		$args['content'] = $document->get_elements_data();

		$page = SettingsManager::get_settings_managers( 'page' )->get_model( $args['from_template_id'] );
		$args['page_settings'] = $page->get_data( 'settings' );

		return $args;
	}

	public function is_allowed_to_read_template( array $args ): bool {
		if ( null === $this->wordpress_adapter ) {
			$this->set_wordpress_adapter( new WordPress_Adapter() );
		}

		$post_id = intval( $args['template_id'] );
		$post_status = $this->wordpress_adapter->get_post_status( $post_id );

		if ( 'publish' === $post_status && ! post_password_required( $post_id ) ) {
			return true;
		}

		$can_read_template = $this->wordpress_adapter->current_user_can( 'edit_post', $post_id );

		return apply_filters( 'pagesathi/template-library/is_allowed_to_read_template', $can_read_template, $args );
	}

	public function set_wordpress_adapter( Wordpress_Adapter_Interface $wordpress_adapter ) {
		$this->wordpress_adapter = $wordpress_adapter;
	}

	public function set_pagesathi_adapter( PageSathi_Adapter_Interface $pagesathi_adapter ): void {
		$this->pagesathi_adapter = $pagesathi_adapter;
	}
}
