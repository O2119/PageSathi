<?php
namespace PageSathi\Core\RoleManager;

use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Plugin;
use PageSathi\Settings;
use PageSathi\Settings_Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Role_Manager extends Settings_Page {

	const PAGE_ID = 'pagesathi-role-manager';

	const ROLE_MANAGER_OPTION_NAME = 'exclude_user_roles';

	const ROLE_MANAGER_ADVANCED = 'role-manager';

	public const EXCLUDED_ROLES_OPTION = 'pagesathi_exclude_user_roles';
	public const ADVANCED_ROLES_OPTION = 'pagesathi_role_manager';

	/**
	 * @since 2.0.0
	 * @access public
	 */
	public static function get_role_manager_options() {
		$value = get_option( self::EXCLUDED_ROLES_OPTION, null );
		return (array) ( null === $value ? get_option( 'elementor_exclude_user_roles', [] ) : $value );
	}

	public static function get_role_manager_advanced_options() {
		$value = get_option( self::ADVANCED_ROLES_OPTION, null );
		return (array) ( null === $value ? get_option( 'elementor_role-manager', [] ) : $value );
	}

	public function get_user_advanced_options() {
		return self::get_role_manager_advanced_options();
	}

	/**
	 * @since 2.0.0
	 * @access protected
	 */
	protected function get_page_title() {
		return esc_html__( 'Role Manager', 'pagesathi' );
	}

	/**
	 * @since 2.0.0
	 * @access protected
	 */
	protected function create_tabs() {
		$validation_class = 'PageSathi\Settings_Validations';
		return [
			'general' => [
				'label' => esc_html__( 'General', 'pagesathi' ),
				'sections' => [
					'tools' => [
						'fields' => [
							'exclude_user_roles' => [
								'full_field_id' => self::EXCLUDED_ROLES_OPTION,
								'label' => esc_html__( 'Exclude Roles', 'pagesathi' ),
								'field_args' => [
									'type' => 'checkbox_list_roles',
									'exclude' => [ 'super_admin', 'administrator' ],
								],
								'setting_args' => [
									'sanitize_callback' => [ $validation_class, 'checkbox_list' ],
								],
							],
							self::ROLE_MANAGER_ADVANCED => [
								'full_field_id' => self::ADVANCED_ROLES_OPTION,
								'field_args' => [
									'type' => 'raw_html',
									'html' => '',
								],
								'setting_args' => [
									'sanitize_callback' => [ $this, 'save_advanced_options' ],
								],
							],
						],
					],
				],
			],
		];
	}

	public function save_advanced_options( $input ) {
		return (array) $input;
	}

	/**
	 * @since 2.0.0
	 * @access public
	 */
	public function display_settings_page() {
		$this->get_tabs();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html( $this->get_page_title() ); ?></h1>

			<div>
				<div id="pagesathi-role-manager">
					<h2><?php echo esc_html__( 'Manage What Your Users Can Edit in PageSathi', 'pagesathi' ); ?></h2>
					<form id="pagesathi-settings-form" method="post" action="options.php">
						<?php
						settings_fields( static::PAGE_ID );
						echo '<div class="pagesathi-settings-form-page pagesathi-active">';
						foreach ( get_editable_roles() as $role_slug => $role_data ) {
							if ( 'administrator' === $role_slug ) {
								continue;
							}
							$this->display_role_controls( $role_slug, $role_data );
						}
						submit_button( __( 'Save Changes', 'pagesathi' ), 'primary', 'submit', true, [ 'data-id' => 'pagesathi-role-manager-button-save-changes' ] );
						?>
					</form>
				</div>
			</div>
		</div><!-- /.wrap -->
		<?php
	}

	/**
	 * @since 2.0.0
	 * @access private
	 *
	 * @param string $role_slug The role slug.
	 * @param array  $role_data An array with role data.
	 */
	private function display_role_controls( $role_slug, $role_data ) {
		static $excluded_options = false;
		if ( false === $excluded_options ) {
			$excluded_options = $this->get_role_manager_options();
		}

		$row_classes = 'pagesathi-role-row ' . esc_attr( $role_slug ) . ' e-editor-one';

		?>
		<div class="<?php echo esc_attr( $row_classes ); ?>">
			<div class="pagesathi-role-label">
				<span class="pagesathi-role-name"><?php echo esc_html( translate_user_role( $role_data['name'] ) ); ?></span>
				<span data-excluded-label="<?php esc_attr_e( 'Role Excluded', 'pagesathi' ); ?>" class="pagesathi-role-excluded-indicator"></span>
				<span class="pagesathi-role-toggle" data-id="<?php echo esc_attr( $role_slug ); ?>-toggle"><span class="dashicons dashicons-arrow-down"></span></span>
			</div>
			<div class="pagesathi-role-controls hidden">
				<div class="pagesathi-role-control">
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::EXCLUDED_ROLES_OPTION ); ?>[]" value="<?php echo esc_attr( $role_slug ); ?>"<?php checked( in_array( $role_slug, $excluded_options, true ), true ); ?>>
						<?php echo esc_html__( 'No access to editor', 'pagesathi' ); ?>
					</label>
				</div>
				<div class="pagesathi-role-controls-advanced">
					<?php
					/**
					 * Role restrictions controls.
					 *
					 * Fires after the role manager checkbox that allows the user to
					 * exclude the role.
					 *
					 * This filter allows developers to add custom controls to the role
					 * manager.
					 *
					 * @since 2.0.0
					 *
					 * @param string $role_slug The role slug.
					 * @param array  $role_data An array with role data.
					 */
					do_action( 'pagesathi/role/restrictions/controls', $role_slug, $role_data );
					?>
				</div>
			</div>
		</div>
		<?php
	}

	public function add_json_enable_control( $role_slug ) {
		$value = 'json-upload';
		$id = self::ROLE_MANAGER_ADVANCED . '_' . $role_slug . '_' . $value;
		$name = self::ADVANCED_ROLES_OPTION . '[' . $role_slug . '][]';

		$advanced_options = $this->get_user_advanced_options();
		$checked = isset( $advanced_options[ $role_slug ] ) ? $advanced_options[ $role_slug ] : [];
		?>
		<div class="pagesathi-role-control">
			<label for="<?php echo esc_attr( $id ); ?>">
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $checked, true ), true ); ?>>
				<?php echo esc_html__( 'Enable the option to upload JSON files', 'pagesathi' ); ?>
			</label>
			<p class="pagesathi-role-control-warning"><strong><?php echo esc_html__( 'Heads up', 'pagesathi' ); ?>:</strong> <?php echo esc_html__( 'Giving broad access to upload JSON files can pose a security risk to your website because such files may contain malicious scripts, etc.', 'pagesathi' ); ?></p>
		</div>
		<?php
	}

	public function add_custom_html_enable_control( $role_slug ) {
		$value = 'custom-html';
		$id = self::ROLE_MANAGER_ADVANCED . '_' . $role_slug . '_' . $value;
		$name = self::ADVANCED_ROLES_OPTION . '[' . $role_slug . '][]';

		$advanced_options = $this->get_user_advanced_options();
		$checked = isset( $advanced_options[ $role_slug ] ) ? $advanced_options[ $role_slug ] : [];
		?>
		<div class="pagesathi-role-control">
			<label for="<?php echo esc_attr( $id ); ?>">
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $checked, true ), true ); ?>>
				<?php echo esc_html__( 'Enable the option to use the HTML widget', 'pagesathi' ); ?>
			</label>
			<p class="pagesathi-role-control-warning"><strong><?php echo esc_html__( 'Heads up', 'pagesathi' ); ?>:</strong> <?php echo esc_html__( 'Giving broad access to edit the HTML widget can pose a security risk to your website because it enables users to run malicious scripts, etc.', 'pagesathi' ); ?></p>
		</div>
		<?php
	}

	/**
	 * @since 2.0.0
	 * @access public
	 */
	public function get_go_pro_link_html() {
		$promotion = $this->get_go_pro_link_content();

		?>
		<div class="pagesathi-role-go-pro">
			<div class="pagesathi-role-go-pro__desc"><?php echo esc_html( $promotion['description'] ); ?></div>
			<div class="pagesathi-role-go-pro__link"><a class="pagesathi-button go-pro" target="_blank" href="<?php echo esc_url( $promotion['upgrade_url'] ); ?>"><?php echo esc_html( $promotion['upgrade_text'] ); ?></a></div>
		</div>
		<?php
	}

	public function get_go_pro_link_content() {
		$upgrade_url = ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) );

		$promotion = [
			'description' => esc_html__( 'Want to give access only to content?', 'pagesathi' ),
			'upgrade_url' => esc_url( $upgrade_url ),
			'upgrade_text' => esc_html__( 'Upgrade', 'pagesathi' ),
		];


		return Filtered_Promotions_Manager::get_filtered_promotion_data( $promotion, 'pagesathi/role/custom_promotion', 'upgrade_url' );
	}

	/**
	 * @since 2.0.0
	 * @access public
	 */
	public function get_user_restrictions_array() {
		$user = wp_get_current_user();
		$user_roles = $user->roles;
		$options = $this->get_user_restrictions();
		$restrictions = [];
		if ( empty( $options ) ) {
			return $restrictions;
		}

		foreach ( $user_roles as $role ) {
			if ( ! isset( $options[ $role ] ) ) {
				continue;
			}
			$restrictions = array_merge( $restrictions, $options[ $role ] );
		}
		return array_unique( $restrictions );
	}

	/**
	 * @since 2.0.0
	 * @access private
	 */
	private function get_user_restrictions() {
		static $restrictions = false;
		if ( ! $restrictions ) {
			$restrictions = [];

			/**
			 * Editor user restrictions.
			 *
			 * Filters the user restrictions in the editor.
			 *
			 * @since 2.0.0
			 *
			 * @param array $restrictions User restrictions.
			 */
			$restrictions = apply_filters( 'pagesathi/editor/user/restrictions', $restrictions );
		}
		return $restrictions;
	}

	/**
	 * @since 2.0.0
	 * @access public
	 *
	 * @param $capability
	 *
	 * @return bool
	 */
	public function user_can( $capability ) {
		$options = $this->get_user_restrictions_array();

		if ( in_array( $capability, $options, true ) ) {
			return false;
		}

		return true;
	}

	private function register_editor_one_menu( Menu_Data_Provider $menu_data_provider ) {
		$menu_data_provider->register_menu( new Editor_One_Role_Manager_Menu() );
	}

	/**
	 * @since 2.0.0
	 * @access public
	 */
	public function __construct() {
		parent::__construct();

		add_action( 'pagesathi/editor-one/menu/register', function ( Menu_Data_Provider $menu_data_provider ) {
			$this->register_editor_one_menu( $menu_data_provider );
		} );

		add_action( 'pagesathi/role/restrictions/controls', [ $this, 'add_json_enable_control' ] );
		add_action( 'pagesathi/role/restrictions/controls', [ $this, 'add_custom_html_enable_control' ] );
		add_action( 'pagesathi/role/restrictions/controls', [ $this, 'get_go_pro_link_html' ] );

		add_filter( 'pagesathi/editor/user/restrictions', [ $this, 'get_role_manager_advanced_options' ] );

		$content_only_save_guard = new Content_Only_Save_Guard();
		$content_only_save_guard->register();
	}
}
