<?php
namespace PageSathi\Core\Admin;

use PageSathi\Api;
use PageSathi\Core\Admin\UI\Components\Button;
use PageSathi\Core\Base\Module;
use PageSathi\Core\Utils\Hints;
use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Plugin;
use PageSathi\Tracker;
use PageSathi\User;
use PageSathi\Utils;
use PageSathi\Core\Admin\Notices\Base_Notice;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Admin_Notices extends Module {

	const DEFAULT_EXCLUDED_PAGES = [ 'plugins.php', 'plugin-install.php', 'plugin-editor.php' ];

	const EXIT_EARLY_FOR_BACKWARD_COMPATIBILITY = false;

	private $plain_notices = [
		'api_notice',
		'api_upgrade_plugin',
		'tracker',
		'tracker_last_update',
		'rate_us_feedback',
		'role_manager_promote',
		'plugin_image_optimization',
	];

	private $pagesathi_pages_count = null;

	private $install_time = null;

	private $current_screen_id = null;

	private function get_notices() {
		/**
		 * Admin notices.
		 *
		 * Filters PageSathi admin notices.
		 *
		 * This hook can be used by external developers to manage existing
		 * admin notice or to add new notices for PageSathi add-ons.
		 *
		 * @param array $notices A list of notice classes.
		 */
		$notices = apply_filters( 'pagesathi/core/admin/notices', [] );

		return $notices;
	}

	private function get_install_time() {
		if ( null === $this->install_time ) {
			$this->install_time = Plugin::$instance->get_install_time();
		}

		return $this->install_time;
	}

	private function get_pagesathi_pages_count() {
		if ( null === $this->pagesathi_pages_count ) {
			$pagesathi_pages = new \WP_Query( [
				'no_found_rows' => true,
				'post_type' => 'any',
				'post_status' => 'publish',
				'fields' => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query' => [ \PageSathi\Core\Base\Document::builder_mode_meta_clause( 'builder' ) ],
			] );

			$this->pagesathi_pages_count = $pagesathi_pages->post_count;
		}

		return $this->pagesathi_pages_count;
	}

	private function notice_api_upgrade_plugin() {
		if ( class_exists( '\AppSathi_PageSathi_Activation', false ) || ! current_user_can( 'update_plugins' ) || ! $this->is_pagesathi_admin_screen_with_system_info() ) {
			return false;
		}

		$updates = get_site_transient( 'update_plugins' );
		$product = is_object( $updates ) && isset( $updates->response[ PAGESATHI_PLUGIN_BASE ] ) ? $updates->response[ PAGESATHI_PLUGIN_BASE ] : null;
		if ( ! is_object( $product )
			|| 'pagesathi' !== ( $product->slug ?? null )
			|| PAGESATHI_PLUGIN_BASE !== ( $product->plugin ?? null )
			|| 'https://appsathi.com/pagesathi/' !== ( $product->id ?? null )
			|| ! is_string( $product->package ?? null ) || '' === $product->package
			|| ! is_string( $product->new_version ?? null ) || '' === $product->new_version
			|| ! version_compare( $product->new_version, PAGESATHI_VERSION, '>' ) ) {
			return false;
		}

		$notice_id = 'upgrade_notice_' . $product->new_version;
		if ( User::is_user_notice_viewed( $notice_id ) ) {
			return false;
		}

		$upgrade_url = wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . PAGESATHI_PLUGIN_BASE ), 'upgrade-plugin_' . PAGESATHI_PLUGIN_BASE );
		$this->print_admin_notice( [
			'title' => esc_html__( 'Update Notification', 'pagesathi' ),
			/* translators: %s: The version from the WordPress update entry for this PageSathi distribution. */
			'description' => sprintf( esc_html__( 'A new version of PageSathi is available: %s.', 'pagesathi' ), esc_html( $product->new_version ) ),
			'button' => [
				'icon_classes' => 'dashicons dashicons-update',
				'text' => esc_html__( 'Update Now', 'pagesathi' ),
				'url' => $upgrade_url,
			],
			'id' => $notice_id,
		] );
		return true;
	}

	private function notice_api_notice() {
		$admin_notice = Api::get_admin_notice();
		if ( empty( $admin_notice ) ) {
			return false;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( ! $this->is_pagesathi_admin_screen_with_system_info() ) {
			return false;
		}

		$notice_id = 'admin_notice_api_' . $admin_notice['notice_id'];
		if ( User::is_user_notice_viewed( $notice_id ) ) {
			return false;
		}

		$options = [
			'title' => esc_html__( 'Update Notification', 'pagesathi' ),
			'description' => $admin_notice['notice_text'],
			'id' => $notice_id,
		];

		$this->print_admin_notice( $options );

		return true;
	}

	private function notice_tracker() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		// Show tracker notice after 24 hours from installed time.
		if ( strtotime( '+24 hours', $this->get_install_time() ) > time() ) {
			return false;
		}

		if ( Tracker::is_notice_dismissed() ) {
			return false;
		}

		if ( Tracker::is_allow_track() ) {
			return false;
		}

		if ( 2 > $this->get_pagesathi_pages_count() ) {
			return false;
		}

		// TODO: Skip for development env.
		$optin_url = wp_nonce_url( add_query_arg( 'pagesathi_tracker', 'opt_into' ), 'opt_into' );
		$optout_url = wp_nonce_url( add_query_arg( 'pagesathi_tracker', 'opt_out' ), 'opt_out' );

		$tracker_description_text = esc_html__( 'Become a super contributor by helping us understand how you use our service to enhance your experience and improve our product.', 'pagesathi' );

		/**
		 * Tracker admin description text.
		 *
		 * Filters the admin notice text for non-sensitive data collection.
		 *
		 * @since 1.0.0
		 *
		 * @param string $tracker_description_text Description text displayed in admin notice.
		 */
		$tracker_description_text = apply_filters( 'pagesathi/tracker/admin_description_text', $tracker_description_text );

		$message = esc_html( $tracker_description_text ) . ' <a href="https://go.elementor.com/usage-data-tracking/" target="_blank">' . esc_html__( 'Learn more.', 'pagesathi' ) . '</a>';

		$options = [
			'title' => esc_html__( 'Want to shape the future of web creation?', 'pagesathi' ),
			'description' => $message,
			'dismissible' => false,
			'button' => [
				'text' => esc_html__( 'Sure! I\'d love to help', 'pagesathi' ),
				'url' => $optin_url,
				'type' => 'cta',
			],
			'button_secondary' => [
				'text' => esc_html__( 'No thanks', 'pagesathi' ),
				'url' => $optout_url,
				'variant' => 'outline',
				'type' => 'cta',
			],
		];

		$this->print_admin_notice( $options );

		return true;
	}

	private function notice_tracker_last_update() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( ! Tracker::has_terms_changed() ) {
			return false;
		}

		$notice_id = 'tracker_last_update_' . Tracker::LAST_TERMS_UPDATED;

		if ( User::is_user_notice_viewed( $notice_id ) ) {
			return false;
		}

		$optin_url = wp_nonce_url( add_query_arg( 'pagesathi_tracker', 'opt_into' ), 'opt_into' );

		$message = esc_html__( 'We\'re updating our Terms and Conditions to include the collection of usage and behavioral data. This information helps us understand how you use Elementor so we can make informed improvements to the product.', 'pagesathi' );

		$options = [
			'id' => $notice_id,
			'title' => esc_html__( 'Update regarding usage data collection', 'pagesathi' ),
			'description' => $message,
			'button' => [
				'text' => esc_html__( 'Opt in', 'pagesathi' ),
				'url' => $optin_url,
				'type' => 'cta',
			],
			'button_secondary' => [
				'text' => esc_html__( 'Learn more', 'pagesathi' ),
				'url' => 'https://go.elementor.com/wp-dash-update-usage-notice/',
				'new_tab' => true,
				'type' => 'cta',
			],
		];

		$this->print_admin_notice( $options );

		return true;
	}

	private function notice_rate_us_feedback() {
		// This distribution does not request reviews for the upstream product.
		return false;
	}

	private function notice_role_manager_promote() {
		$notice_id = 'role_manager_promote';

		if ( Utils::has_pro() ) {
			return false;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( 'pagesathi_page_pagesathi-role-manager' !== $this->current_screen_id || User::is_user_notice_viewed( $notice_id ) ) {
			return false;
		}

		$users = new \WP_User_Query( [
			'fields' => 'ID',
			'number' => 10,
		] );

		if ( 5 > $users->get_total() ) {
			return false;
		}

		$options = [
			'title' => esc_html__( 'Managing a multi-user site?', 'pagesathi' ),
			'description' => esc_html__( 'Use PageSathi Pro to control which users can edit your designs.', 'pagesathi' ),
			'id' => $notice_id,

			'button' => [
				'text' => esc_html__( 'Learn More', 'pagesathi' ),
				'url' => pagesathi_help_center_url() ?: admin_url( 'site-health.php' ),
				'new_tab' => true,
				'type' => 'cta',
			],
		];

		$options = Filtered_Promotions_Manager::get_filtered_promotion_data( $options, 'core/admin/notice_role_manager_promote', 'button', 'url' );

		$this->print_admin_notice( $options );

		return true;
	}

	private function get_installed_form_plugin_name() {
		static $detected_form_plugin = null;

		if ( null !== $detected_form_plugin ) {
			return $detected_form_plugin;
		}

		$form_plugins_constants_to_name_mapper = [
			'WPFORMS_VERSION' => 'WPForms',
			'WPCF7_VERSION' => 'Contact Form 7',
		];

		foreach ( $form_plugins_constants_to_name_mapper as $constant => $name ) {
			if ( defined( $constant ) ) {
				$detected_form_plugin = $name;
				return $detected_form_plugin;
			}
		}

		$form_plugins_classes_to_name_mapper = [
			'\GFCommon' => 'Gravity Forms',
			'\Ninja_Forms' => 'Ninja Forms',
		];

		foreach ( $form_plugins_classes_to_name_mapper as $class => $name ) {
			if ( class_exists( $class ) ) {
				$detected_form_plugin = $name;
				return $detected_form_plugin;
			}
		}

		$detected_form_plugin = false;
		return $detected_form_plugin;
	}

	private function is_pagesathi_admin_screen_with_system_info(): bool {
		return in_array( $this->current_screen_id, [ 'toplevel_page_pagesathi-dashboard', 'edit-pagesathi_library', 'pagesathi_page_pagesathi-system-info', 'edit-pagesathi_library', 'pagesathi-dashboard_page_pagesathi-system-info', 'dashboard' ], true );
	}
	private function get_plugin_button_install_url( $plugin_slug ) {
		return wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . $plugin_slug ), 'install-plugin_' . $plugin_slug );
	}

	private function get_plugin_button_activate_url( $plugin_file_path ) {
		return wp_nonce_url( 'plugins.php?action=activate&amp;plugin=' . $plugin_file_path . '&amp;plugin_status=all&amp;paged=1&amp;s', 'activate-plugin_' . $plugin_file_path );
	}

	private function get_plugin_button_connect_url( $plugin_settings_page ) {
		return self_admin_url( $plugin_settings_page );
	}

	private function get_plugin_cta_data( $plugin_slug, $plugin_file_path ) {
		if ( Hints::is_plugin_active( $plugin_slug ) ) {
			return false;
		}

		if ( Hints::is_plugin_installed( $plugin_slug ) ) {
			$url = $this->get_plugin_button_activate_url( $plugin_file_path );
			$cta_text = esc_html__( 'Activate now', 'pagesathi' );
		} else {
			$url = $this->get_plugin_button_install_url( $plugin_slug );
			$cta_text = esc_html__( 'Install now', 'pagesathi' );
		}

		return [
			'url' => $url,
			'text' => $cta_text,
		];
	}

	/**
	 * For testing purposes
	 */
	public function get_pagesathi_version() {
		return PAGESATHI_VERSION;
	}

	private function notice_plugin_image_optimization() {
		$notice_id = 'plugin_image_optimization';

		if ( 'upload' !== $this->current_screen_id ) {
			return false;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( User::is_user_notice_viewed( $notice_id ) ) {
			return false;
		}

		$attachments = new \WP_Query( [
			'post_type' => 'attachment',
			'post_status' => 'any',
			'fields' => 'ids',
		] );

		if ( 1 > $attachments->found_posts ) {
			return false;
		}

		$plugin_slug = 'image-optimization';
		$plugin_file_path = 'image-optimization/image-optimization.php';

		$one_subscription = Hints::is_plugin_connected_to_one_subscription();
		$is_installed = Hints::is_plugin_installed( $plugin_slug );
		$is_active = Hints::is_plugin_active( $plugin_slug );

		if ( $is_active ) {
			return false;
		}

		if ( $one_subscription ) {
			if ( ! $is_installed ) {
				$description = esc_html__( 'Automatically optimize images to improve site speed and performance. Included with your ONE subscription.', 'pagesathi' );
				$button_text = esc_html__( 'Install now', 'pagesathi' );
				$button_url = $this->get_plugin_button_install_url( $plugin_slug );
				$campaign_data = [
					'name' => 'pagesathi_image_optimization_campaign',
					'campaign' => 'io-plg-one',
					'source' => 'io-wp-media-library-one-install',
					'medium' => 'wp-dash-one',
				];
			} elseif ( ! $is_active ) {
				$description = esc_html__( 'Your ONE subscription includes Image Optimization. Activate it to optimize images and improve site performance.', 'pagesathi' );
				$button_text = esc_html__( 'Activate now', 'pagesathi' );
				$button_url = $this->get_plugin_button_activate_url( $plugin_file_path );
				$campaign_data = [
					'name' => 'pagesathi_image_optimization_campaign',
					'campaign' => 'io-plg-one',
					'source' => 'io-wp-media-library-one-activate',
					'medium' => 'wp-dash-one',
				];
			}
		} else {
			$description = esc_html__( 'Automatically compress and optimize images, resize larger files, or convert to WebP. Optimize images individually, in bulk, or on upload.', 'pagesathi' );

			if ( ! $is_installed ) {
				$button_text = esc_html__( 'Install now', 'pagesathi' );
				$button_url = $this->get_plugin_button_install_url( $plugin_slug );
				$campaign_data = [
					'name' => 'pagesathi_image_optimization_campaign',
					'campaign' => 'io-plg',
					'source' => 'io-wp-media-library-install',
					'medium' => 'wp-dash',
				];
			} elseif ( ! $is_active ) {
				$button_text = esc_html__( 'Activate now', 'pagesathi' );
				$button_url = $this->get_plugin_button_activate_url( $plugin_file_path );
				$campaign_data = [
					'name' => 'pagesathi_image_optimization_campaign',
					'campaign' => 'io-plg',
					'source' => 'io-wp-media-library-activate',
					'medium' => 'wp-dash',
				];
			}
		}

		$options = [
			'title' => esc_html__( 'Speed up your website with Image Optimization', 'pagesathi' ),
			'description' => $description,
			'id' => $notice_id,
			'type' => 'cta',
			'button' => [
				'text' => $button_text,
				'url' => self::add_plg_campaign_data( $button_url, $campaign_data ),
				'type' => 'cta',
				'data' => [
					'campaign' => $campaign_data['campaign'],
					'source' => $campaign_data['source'],
					'medium' => $campaign_data['medium'],
				],
			],
		];

		$this->print_admin_notice( $options );

		return true;
	}

	public function print_admin_notice( array $options, $exclude_pages = self::DEFAULT_EXCLUDED_PAGES ) {
		global $pagenow;

		if ( in_array( $pagenow, $exclude_pages, true ) ) {
			return;
		}

		$default_options = [
			'id' => null,
			'title' => '',
			'description' => '',
			'classes' => [ 'notice', 'e-notice' ], // We include WP's default notice class so it will be properly handled by WP's js handler
			'type' => '',
			'dismissible' => true,
			'icon' => 'pagesathi-brand-icon',
			'button' => [],
			'button_secondary' => [],
		];

		$options = array_replace_recursive( $default_options, $options );

		$notice_classes = $options['classes'];
		$dismiss_button = '';
		$icon = '';

		if ( $options['type'] ) {
			$notice_classes[] = 'e-notice--' . $options['type'];
		}

		$wrapper_attributes = [
			'role' => 'region',
			'aria-label' => esc_html__( 'PageSathi notice', 'pagesathi' ),
		];

		if ( $options['dismissible'] ) {
			$label = esc_html__( 'Dismiss this notice.', 'pagesathi' );
			$notice_classes[] = 'e-notice--dismissible';
			$dismiss_button = '<i class="e-notice__dismiss" role="button" aria-label="' . $label . '" tabindex="0"></i>';

			$wrapper_attributes['data-nonce'] = wp_create_nonce( 'pagesathi_set_admin_notice_viewed' );
		}

		if ( $options['icon'] ) {
			$notice_classes[] = 'e-notice--extended';
			$icon = '<div class="e-notice__icon-wrapper"><i class="' . esc_attr( $options['icon'] ) . '" aria-hidden="true"></i></div>';
		}

		$wrapper_attributes['class'] = $notice_classes;

		if ( $options['id'] ) {
			$wrapper_attributes['data-notice_id'] = $options['id'];
		}

		if ( ! empty( $options['source'] ) ) {
			$wrapper_attributes['data-source'] = $options['source'];
		}
		?>
		<div <?php Utils::print_html_attributes( $wrapper_attributes ); ?>>
			<?php echo $dismiss_button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="e-notice__aside">
				<?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
			<div class="e-notice__content">
				<?php if ( $options['title'] ) { ?>
					<h3><?php echo wp_kses_post( $options['title'] ); ?></h3>
				<?php } ?>

				<?php if ( $options['description'] ) { ?>
					<p><?php echo wp_kses_post( $options['description'] ); ?></p>
				<?php } ?>

				<?php if ( ! empty( $options['button']['text'] ) || ! empty( $options['button_secondary']['text'] ) ) { ?>
					<div class="e-notice__actions">
						<?php
						$one_subscription = Hints::is_plugin_connected_to_one_subscription();
						foreach ( [ $options['button'], $options['button_secondary'] ] as $index => $button_settings ) {
							if ( empty( $button_settings['variant'] ) && $index ) {
								$button_settings['variant'] = 'outline';
							}

							if ( empty( $button_settings['text'] ) ) {
								continue;
							}

							if ( $one_subscription ) {
								if ( ! isset( $button_settings['classes'] ) ) {
									$button_settings['classes'] = [];
								}
								if ( ! is_array( $button_settings['classes'] ) ) {
									$button_settings['classes'] = [ $button_settings['classes'] ];
								}
								// index 0 = button, index 1 = button_secondary
								$button_class = ( 0 === $index ) ? 'button-primary' : 'button-secondary';
								$button_settings['classes'][] = $button_class;
							}

							$button = new Button( $button_settings );
							$button->print_button();
						} ?>
					</div>
				<?php } ?>
			</div>
		</div>
	<?php }

	public function admin_notices() {
		$this->install_time = Plugin::$instance->get_install_time();
		$this->current_screen_id = get_current_screen()->id;

		foreach ( $this->plain_notices as $notice ) {
			$method_callback = "notice_{$notice}";
			if ( $this->$method_callback() ) {
				return;
			}
		}

		/** @var Base_Notice $notice_instance */
		foreach ( $this->get_notices() as $notice_instance ) {
			if ( ! $notice_instance->should_print() ) {
				continue;
			}

			$this->print_admin_notice( $notice_instance->get_config() );

			// It exits the method to make sure it prints only one notice.
			return;
		}
	}

	/** Map only owned campaign identities to the fixed external reader keys. */
	public static function get_plg_campaign_transient_key( $campaign_name ): ?string {
		if ( ! is_string( $campaign_name ) ) {
			return null;
		}

		$transient_keys = [
			'pagesathi_ea11y_campaign' => 'elementor_ea11y_campaign',
			'pagesathi_image_optimization_campaign' => 'elementor_image_optimization_campaign',
			'pagesathi_site_mailer_campaign' => 'elementor_site_mailer_campaign',
		];

		return $transient_keys[ $campaign_name ] ?? null;
	}

	private static function is_plg_campaign_query_name( $campaign_name ): bool {
		return is_string( $campaign_name ) && in_array( $campaign_name, [
			'pagesathi_image_optimization_campaign',
			'pagesathi_ea11y_campaign',
		], true );
	}

	public function maybe_log_campaign() {
		if ( empty( $_GET['plg_campaign'] ) || empty( $_GET['plg_campaign_name'] ) || ! is_string( $_GET['plg_campaign'] ) || ! is_string( $_GET['plg_campaign_name'] ) ) {
			return;
		}

		$campaign_name = sanitize_key( wp_unslash( $_GET['plg_campaign_name'] ) );
		if ( ! self::is_plg_campaign_query_name( $campaign_name ) ) {
			return;
		}

		if ( ! isset( $_GET['plg_campaign_nonce'] ) || ! is_string( $_GET['plg_campaign_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['plg_campaign_nonce'] ) ), $campaign_name ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( empty( $_GET['plg_source'] ) || empty( $_GET['plg_medium'] ) || ! is_string( $_GET['plg_source'] ) || ! is_string( $_GET['plg_medium'] ) ) {
			return;
		}

		$campaign_data = [
			'source' => sanitize_key( wp_unslash( $_GET['plg_source'] ) ),
			'campaign' => sanitize_key( wp_unslash( $_GET['plg_campaign'] ) ),
			'medium' => sanitize_key( wp_unslash( $_GET['plg_medium'] ) ),
		];

		set_transient( self::get_plg_campaign_transient_key( $campaign_name ), $campaign_data, 30 * DAY_IN_SECONDS );
	}

	public static function add_plg_campaign_data( $url, $campaign_data ) {
		if ( ! is_array( $campaign_data ) ) {
			return $url;
		}

		foreach ( [ 'name', 'campaign' ] as $key ) {
			if ( empty( $campaign_data[ $key ] ) || ! is_string( $campaign_data[ $key ] ) ) {
				return $url;
			}
		}

		if ( ! self::is_plg_campaign_query_name( $campaign_data['name'] ) ) {
			return $url;
		}

		foreach ( [ 'source', 'medium' ] as $key ) {
			if ( isset( $campaign_data[ $key ] ) && ! is_string( $campaign_data[ $key ] ) ) {
				return $url;
			}
		}

		return add_query_arg( [
			'plg_campaign_name' => $campaign_data['name'],
			'plg_campaign' => $campaign_data['campaign'],
			'plg_source' => empty( $campaign_data['source'] ) ? '' : $campaign_data['source'],
			'plg_medium' => empty( $campaign_data['medium'] ) ? '' : $campaign_data['medium'],
			'plg_campaign_nonce' => wp_create_nonce( $campaign_data['name'] ),
		], $url );
	}

	/**
	 * @since 2.9.0
	 * @access public
	 */
	public function __construct() {
		add_action( 'admin_notices', [ $this, 'admin_notices' ], 20 );
		add_action( 'admin_action_install-plugin', [ $this, 'maybe_log_campaign' ] );
		add_action( 'admin_action_activate', [ $this, 'maybe_log_campaign' ] );
	}

	/**
	 * Get module name.
	 *
	 * Retrieve the module name.
	 *
	 * @since  2.9.0
	 * @access public
	 *
	 * @return string Module name.
	 */
	public function get_name() {
		return 'admin-notices';
	}
}
