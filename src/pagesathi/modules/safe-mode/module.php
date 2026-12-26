<?php
namespace PageSathi\Modules\SafeMode;

use PageSathi\Plugin;
use PageSathi\Settings;
use PageSathi\Tools;
use PageSathi\TemplateLibrary\Source_Local;
use PageSathi\Core\Common\Modules\Ajax\Module as Ajax;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends \PageSathi\Core\Base\Module {

	const OPTION_ENABLED = 'pagesathi_safe_mode';
	const OPTION_TOKEN = self::OPTION_ENABLED . '_token';
	const MU_PLUGIN_FILE_NAME = 'pagesathi-safe-mode.php';

	const EDITOR_NOTICE_TIMEOUT = 30000; /* ms */

	public function get_name() {
		return 'safe-mode';
	}

	public function register_ajax_actions( Ajax $ajax ) {
		$ajax->register_ajax_action( 'enable_safe_mode', [ $this, 'ajax_enable_safe_mode' ] );
		$ajax->register_ajax_action( 'disable_safe_mode', [ $this, 'disable_safe_mode' ] );
	}

	/**
	 * @param Tools $tools_page
	 */
	public function add_admin_button( $tools_page ) {
		$tools_page->add_fields( Settings::TAB_GENERAL, 'tools', [
			'safe_mode' => [
				'full_field_id' => self::OPTION_ENABLED,
				'label' => esc_html__( 'Safe Mode', 'pagesathi' ),
				'field_args' => [
					'type' => 'select',
					'std' => $this->is_enabled() ? 'global' : '',
					'options' => [
						'' => esc_html__( 'Disable', 'pagesathi' ),
						'global' => esc_html__( 'Enable', 'pagesathi' ),

					],
					'desc' => esc_html__( 'Safe Mode allows you to troubleshoot issues by only loading the editor, without loading the theme or any other plugin.', 'pagesathi' ),
				],
			],
		] );
	}

	public function on_update_safe_mode( $value ) {
		if ( 'yes' === $value || 'global' === $value ) {
			$this->enable_safe_mode();
		} else {
			$this->disable_safe_mode();
		}

		return $value;
	}

	/**
	 * @throws \Exception If the safe mode cannot be enabled.
	 */
	public function ajax_enable_safe_mode( $data ) {
		if ( ! current_user_can( 'install_plugins' ) ) {
			throw new \Exception( 'Access denied.' );
		}

		// It will run `$this->>update_safe_mode`.
		update_option( self::OPTION_ENABLED, 'yes' );

		$document = Plugin::$instance->documents->get( $data['editor_post_id'] );

		if ( $document ) {
			return add_query_arg( 'pagesathi-mode', 'safe', $document->get_edit_url() );
		}

		return false;
	}

	public function enable_safe_mode() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}

		WP_Filesystem();

		$this->update_allowed_plugins();

		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) {
			wp_mkdir_p( WPMU_PLUGIN_DIR );
			add_option( 'pagesathi_safe_mode_created_mu_dir', true );
		}

		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) {
			wp_die( esc_html__( 'Cannot enable Safe Mode', 'pagesathi' ) );
		}

		global $wp_filesystem;
		$results = $wp_filesystem && $wp_filesystem->copy(
			__DIR__ . '/mu-plugin/' . self::MU_PLUGIN_FILE_NAME,
			trailingslashit( WPMU_PLUGIN_DIR ) . self::MU_PLUGIN_FILE_NAME,
			true
		);

		if ( ! $results ) {
			return;
		}

		$this->remove_legacy_helper();

		$token = bin2hex( random_bytes( 32 ) );
		$expires = time() + HOUR_IN_SECONDS;
		// Keep the bearer value in the HTTP-only cookie. The MU loader validates expiry too.
		$record = [ 'digest' => hash( 'sha256', $token ), 'expires' => $expires ];
		if ( ! update_option( self::OPTION_TOKEN, $record, false ) ) {
			wp_die( esc_html__( 'Cannot start the Safe Mode session.', 'pagesathi' ) );
		}
		if ( ! setcookie( self::OPTION_TOKEN, $token, $expires, COOKIEPATH, '', is_ssl(), true ) ) {
			delete_option( self::OPTION_TOKEN );
			wp_die( esc_html__( 'Cannot set the Safe Mode cookie.', 'pagesathi' ) );
		}
	}

	public function disable_safe_mode() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}

		$file_path = trailingslashit( WPMU_PLUGIN_DIR ) . self::MU_PLUGIN_FILE_NAME;
		if ( file_exists( $file_path ) ) {
			wp_delete_file( $file_path );
		}

		$this->remove_legacy_helper();

		if ( get_option( 'pagesathi_safe_mode_created_mu_dir' ) ) {
			// It will be removed only if it's empty and don't have other mu-plugins.
			pagesathi_remove_empty_directory( WPMU_PLUGIN_DIR );
		}

		delete_option( self::OPTION_ENABLED );
		delete_option( 'pagesathi_safe_mode_allowed_plugins' );
		delete_option( 'theme_mods_pagesathi-safe' );
		delete_option( 'pagesathi_safe_mode_created_mu_dir' );

		delete_option( self::OPTION_TOKEN );
		setcookie( self::OPTION_TOKEN, '', 1, COOKIEPATH, '', is_ssl(), true );
	}

	private function remove_legacy_helper() {
		$path = trailingslashit( WPMU_PLUGIN_DIR ) . 'elementor-safe-mode.php';
		if ( ! is_file( $path ) || is_link( $path ) || ! is_readable( $path ) ) {
			return;
		}

		// Only remove known PageSathi copies of the helper.
		$known_hashes = [
			'422e849dedc7af7077c6b5591bf2f5c8204e065cf180839b9f3ed328f632d97d',
			'a86fea1d136091f3639068086fa616e8bf0098cbd66e768430a8d226ec0894c2',
			'5835fcaaf57f2d4c5d4568c857fa0309d55ed1517919dc1f7c83122ae1bd61f3',
		];
		if ( in_array( hash_file( 'sha256', $path ), $known_hashes, true ) ) {
			wp_delete_file( $path );
		}
	}

	public function filter_preview_url( $url ) {
		return add_query_arg( 'pagesathi-mode', 'safe', $url );
	}

	public function filter_template() {
		return PAGESATHI_PATH . 'modules/page-templates/templates/canvas.php';
	}

	public function print_safe_mode_css() {
		?>
		<style>
			.pagesathi-safe-mode-toast {
				position: absolute;
				z-index: 10000; /* Over the loading layer */
				inset-block-end: 10px;
				inset-inline-end: 10px;
				width: 400px;
				line-height: 30px;
				display: flex;
				flex-direction: column;
				gap: 20px;
				color: var(--e-a-color-txt);
				background: var(--e-a-bg-default);
				padding: 20px 25px 25px;
				box-shadow: 0 5px 20px rgba(0, 0, 0, 0.15);
				border-radius: 5px;
				font-family: var(--e-a-font-family);
			}

			#pagesathi-try-safe-mode {
				display: none;
			}

			.pagesathi-safe-mode-toast .pagesathi-toast-content {
				font-size: 13px;
				line-height: 22px;
			}

			.pagesathi-safe-mode-toast .pagesathi-toast-content a {
				color: var(--e-a-color-info);
			}

			.pagesathi-safe-mode-toast .pagesathi-toast-content hr {
				margin: 15px auto;
				border: 0 none;
				border-block-start: var(--e-a-border);
			}

			.pagesathi-safe-mode-toast header {
				display: flex;
				align-items: center;
				gap: 10px;
			}

			.pagesathi-safe-mode-toast header i {
				font-size: 25px;
				color: var(--e-a-color-warning);
			}

			.pagesathi-safe-mode-toast header h2 {
				flex-grow: 1;
				font-size: 18px;
			}

			.pagesathi-safe-mode-list {
				display: flex;
				flex-direction: column;
				gap: 10px;
			}

			.pagesathi-safe-mode-list-item {
				margin-inline-start: 15px;
				list-style: outside;
			}

			.pagesathi-safe-mode-list-item-content {
				font-style: italic;
				color: var(--e-a-color-txt);
			}

			.pagesathi-safe-mode-list-item-title {
				font-weight: 500;
			}

			.pagesathi-safe-mode-mu-plugins {
				background-color: var(--e-a-bg-hover);
				color: var(--e-a-color-txt-hover);
				margin-block-start: 20px;
				padding: 10px 15px;
			}
		</style>
		<?php
	}

	public function print_safe_mode_notice() {
		$this->print_safe_mode_css()
		?>
		<div class="pagesathi-safe-mode-toast" id="pagesathi-safe-mode-message">
			<header>
				<i class="eicon-warning" aria-hidden="true"></i>
				<h2><?php echo esc_html__( 'Safe Mode ON', 'pagesathi' ); ?></h2>
				<a class="pagesathi-button pagesathi-safe-mode-button pagesathi-disable-safe-mode" target="_blank" href="<?php echo esc_url( $this->get_admin_page_url() ); ?>">
					<?php echo esc_html__( 'Disable Safe Mode', 'pagesathi' ); ?>
				</a>
			</header>

			<div class="pagesathi-toast-content">
				<ul class="pagesathi-safe-mode-list">
					<li class="pagesathi-safe-mode-list-item">
						<div class="pagesathi-safe-mode-list-item-title"><?php echo esc_html__( 'Editor successfully loaded?', 'pagesathi' ); ?></div>
						<div class="pagesathi-safe-mode-list-item-content">
							<?php
								echo esc_html__( 'The issue was probably caused by one of your plugins or theme.', 'pagesathi' );
								echo ' ';

								printf(
									/* translators: %1$s Link open tag, %2$s: Link close tag. */
									esc_html__( '%1$sClick here%2$s to troubleshoot', 'pagesathi' ),
									'<a href="' . esc_url( $this->get_help_url() ) . '" target="_blank">', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									'</a>'
								);
							?>
						</div>
					</li>
					<li class="pagesathi-safe-mode-list-item">
						<div class="pagesathi-safe-mode-list-item-title"><?php echo esc_html__( 'Still experiencing issues?', 'pagesathi' ); ?></div>
						<div class="pagesathi-safe-mode-list-item-content">
							<?php
								printf(
									/* translators: %1$s Link open tag, %2$s: Link close tag. */
									esc_html__( '%1$sClick here%2$s to troubleshoot', 'pagesathi' ),
									'<a href="' . esc_url( $this->get_help_url() ) . '" target="_blank">', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									'</a>'
								);
							?>
						</div>
					</li>
				</ul>
				<?php
				$mu_plugins = wp_get_mu_plugins();

				if ( 1 < count( $mu_plugins ) ) : ?>
					<div class="pagesathi-safe-mode-mu-plugins">
						<?php
						printf(
							/* translators: %1$s Link open tag, %2$s: Link close tag. */
							esc_html__( 'Please note! We couldn\'t deactivate all of your plugins on Safe Mode. Please %1$sread more%2$s about this issue', 'pagesathi' ),
							'<a href="' . esc_url( $this->get_help_url() ) . '" target="_blank">', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'</a>'
						);
						?>
					</div>
				<?php endif; ?>
			</div>
		</div>

		<script>
			var PageSathiSafeMode = function() {
				var attachEvents = function() {
					jQuery( '.pagesathi-disable-safe-mode' ).on( 'click', function( e ) {
						if ( ! pagesathiCommon || ! pagesathiCommon.ajax ) {
							return;
						}

						e.preventDefault();

						pagesathiCommon.ajax.addRequest(
							'disable_safe_mode', {
								success: function() {
									if ( -1 === location.href.indexOf( 'pagesathi-mode=safe' ) ) {
										location.reload();
									} else {
										// Need to remove the URL from browser history.
										location.replace( location.href.replace( '&pagesathi-mode=safe', '' ) );
									}
								},
								error: function() {
									alert( 'An error occurred.' );
								},
							},
							true
						);
					} );
				};

				var init = function() {
					attachEvents();
				};

				init();
			};

			new PageSathiSafeMode();
		</script>
		<?php
	}

	public function print_try_safe_mode() {
		if ( ! $this->is_allowed_post_type() ) {
			return;
		}

		$this->print_safe_mode_css();
		?>
		<div class="pagesathi-safe-mode-toast" id="pagesathi-try-safe-mode">
		<?php if ( current_user_can( 'install_plugins' ) ) : ?>
			<header>
				<i class="eicon-warning" aria-hidden="true"></i>
				<h2><?php echo esc_html__( 'Can\'t Edit?', 'pagesathi' ); ?></h2>
				<a class="pagesathi-button e-primary pagesathi-safe-mode-button pagesathi-enable-safe-mode" target="_blank" href="<?php echo esc_url( $this->get_admin_page_url() ); ?>">
					<?php echo esc_html__( 'Enable Safe Mode', 'pagesathi' ); ?>
				</a>
			</header>
			<div class="pagesathi-toast-content">
				<?php echo esc_html__( 'Having problems loading PageSathi? Please enable Safe Mode to troubleshoot.', 'pagesathi' ); ?>
				<a href="<?php echo esc_url( $this->get_help_url() ); ?>" target="_blank"><?php echo esc_html__( 'Learn More', 'pagesathi' ); ?></a>
			</div>
		<?php else : ?>
			<header>
				<i class="eicon-warning" aria-hidden="true"></i>
				<h2><?php echo esc_html__( 'Can\'t Edit?', 'pagesathi' ); ?></h2>
			</header>
			<div class="pagesathi-toast-content">
				<?php echo esc_html__( 'If you are experiencing a loading issue, contact your site administrator to troubleshoot the problem using Safe Mode.', 'pagesathi' ); ?>
				<a href="<?php echo esc_url( $this->get_help_url() ); ?>" target="_blank"><?php echo esc_html__( 'Learn More', 'pagesathi' ); ?></a>
			</div>
		<?php endif; ?>
		</div>

		<script>
			var PageSathiTrySafeMode = function() {
				var attachEvents = function() {
					jQuery( '.pagesathi-enable-safe-mode' ).on( 'click', function( e ) {
						if ( ! pagesathiCommon || ! pagesathiCommon.ajax ) {
							return;
						}

						e.preventDefault();

						pagesathiCommon.ajax.addRequest(
							'enable_safe_mode', {
								data: {
									editor_post_id: '<?php
										// PHPCS - the method get_post_id is safe.
										echo absint( Plugin::$instance->editor->get_post_id() );
									?>',
								},
								success: function( url ) {
									location.assign( url );
								},
								error: function() {
									alert( 'An error occurred.' );
								},
							},
							true
						);
					} );
				};

				var isPageSathiLoaded = function() {
					if ( 'undefined' === typeof pagesathi ) {
						return false;
					}

					if ( ! pagesathi.loaded ) {
						return false;
					}

					if ( jQuery( '#pagesathi-loading' ).is( ':visible' ) ) {
						return false;
					}

					return true;
				};

				var handleTrySafeModeNotice = function() {
					var $notice = jQuery( '#pagesathi-try-safe-mode' );

					if ( isPageSathiLoaded() ) {
						$notice.remove();
						return;
					}

					if ( ! $notice.data( 'visible' ) ) {
						$notice.attr( 'style', 'display: flex;' );
					}

					// Re-check after 500ms.
					setTimeout( handleTrySafeModeNotice, 500 );
				};

				var init = function() {
					setTimeout( handleTrySafeModeNotice, <?php Utils::print_unescaped_internal_string( self::EDITOR_NOTICE_TIMEOUT ); ?> );

					attachEvents();
				};

				init();
			};

			new PageSathiTrySafeMode();
		</script>

		<?php
	}

	public function run_safe_mode() {
		remove_action( 'pagesathi/editor/footer', [ $this, 'print_try_safe_mode' ] );

		// Avoid notices like for comment.php.
		add_filter( 'deprecated_file_trigger_error', '__return_false' );

		add_filter( 'template_include', [ $this, 'filter_template' ], 999 );
		add_filter( 'pagesathi/document/urls/preview', [ $this, 'filter_preview_url' ] );
		add_action( 'pagesathi/editor/footer', [ $this, 'print_safe_mode_notice' ] );
		add_action( 'pagesathi/editor/before_enqueue_scripts', [ $this, 'register_scripts' ], 11 /* After Common Scripts */ );
	}

	public function register_scripts() {
		wp_add_inline_script( 'pagesathi-common', 'pagesathiCommon.ajax.addRequestConstant( "pagesathi-mode", "safe" );' );
	}

	private function is_enabled() {
		return get_option( self::OPTION_ENABLED, '' );
	}

	private function get_help_url() {
		return pagesathi_help_center_url() ?: admin_url( 'site-health.php' );
	}

	private function get_admin_page_url() {
		// A fallback URL if the Js doesn't work.
		return Tools::get_url();
	}

	public function plugin_action_links( $actions ) {
		$actions['disable'] = '<a href="' . self::get_admin_page_url() . '">' . esc_html__( 'Disable Safe Mode', 'pagesathi' ) . '</a>';

		return $actions;
	}

	public function on_deactivated_plugin( $plugin ) {
		if ( PAGESATHI_PLUGIN_BASE === $plugin ) {
			$this->disable_safe_mode();
			return;
		}

		$allowed_plugins = ( get_option( 'pagesathi_safe_mode_allowed_plugins', null ) ?? get_option( 'elementor_safe_mode_allowed_plugins', [] ) );
		$plugin_key = array_search( $plugin, $allowed_plugins, true );

		if ( false !== $plugin_key ) {
			unset( $allowed_plugins[ $plugin_key ] );
			update_option( 'pagesathi_safe_mode_allowed_plugins', $allowed_plugins );
		}
	}

	public function update_allowed_plugins() {
		$allowed_plugins = [
			'pagesathi' => PAGESATHI_PLUGIN_BASE,
		];

		if ( defined( 'PAGESATHI_PRO_PLUGIN_BASE' ) ) {
			$allowed_plugins['pagesathi_pro'] = PAGESATHI_PRO_PLUGIN_BASE;
		}

		if ( defined( 'WC_PLUGIN_BASENAME' ) ) {
			$allowed_plugins['woocommerce'] = WC_PLUGIN_BASENAME;
		}

		update_option( 'pagesathi_safe_mode_allowed_plugins', $allowed_plugins );
	}

	public function __construct() {
		if ( current_user_can( 'install_plugins' ) ) {
			add_action( 'pagesathi/admin/after_create_settings/pagesathi-tools', [ $this, 'add_admin_button' ] );
		}

		add_action( 'pagesathi/ajax/register_actions', [ $this, 'register_ajax_actions' ] );

		$plugin_file = self::MU_PLUGIN_FILE_NAME;
		add_filter( "plugin_action_links_{$plugin_file}", [ $this, 'plugin_action_links' ] );

		// Use pre_update, in order to catch cases that $value === $old_value and it not updated.
		add_filter( 'pre_update_option_' . self::OPTION_ENABLED, [ $this, 'on_update_safe_mode' ], 10, 2 );

		add_action( 'pagesathi/safe_mode/init', [ $this, 'run_safe_mode' ] );
		add_action( 'pagesathi/editor/footer', [ $this, 'print_try_safe_mode' ] );

		if ( $this->is_enabled() ) {
			add_action( 'activated_plugin', [ $this, 'update_allowed_plugins' ] );
			add_action( 'deactivated_plugin', [ $this, 'on_deactivated_plugin' ] );
		}
	}

	private function is_allowed_post_type() {
		$allowed_post_types = [
			'post',
			'page',
			'product',
			Source_Local::CPT,
		];

		$current_post_type = get_post_type( Plugin::$instance->editor->get_post_id() );

		return in_array( $current_post_type, $allowed_post_types );
	}
}
