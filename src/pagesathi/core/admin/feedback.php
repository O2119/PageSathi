<?php
namespace PageSathi\Core\Admin;

use PageSathi\Api;
use PageSathi\Core\Base\Module;
use PageSathi\Plugin;
use PageSathi\Tracker;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Feedback extends Module {

	/**
	 * @since 2.2.0
	 * @access public
	 */
	public function __construct() {
		add_action( 'current_screen', function () {
			if ( class_exists( '\AppSathi_PageSathi_Activation', false ) || ! $this->is_plugins_screen() ) {
				return;
			}

			add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_feedback_dialog_scripts' ] );
		} );

		// Ajax.
		add_action( 'wp_ajax_pagesathi_deactivate_feedback', [ $this, 'ajax_pagesathi_deactivate_feedback' ] );
	}

	/**
	 * Get module name.
	 *
	 * Retrieve the module name.
	 *
	 * @since  1.7.0
	 * @access public
	 *
	 * @return string Module name.
	 */
	public function get_name() {
		return 'feedback';
	}

	/**
	 * Enqueue feedback dialog scripts.
	 *
	 * Registers the feedback dialog scripts and enqueues them.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function enqueue_feedback_dialog_scripts() {
		add_action( 'admin_footer', [ $this, 'print_deactivate_feedback_dialog' ] );

		$suffix = Utils::is_script_debug() ? '' : '.min';

		wp_register_script(
			'pagesathi-admin-feedback',
			PAGESATHI_ASSETS_URL . 'js/admin-feedback' . $suffix . '.js',
			[
				'pagesathi-common',
				'wp-i18n',
			],
			PAGESATHI_VERSION,
			true
		);

		wp_enqueue_script( 'pagesathi-admin-feedback' );

		wp_set_script_translations( 'pagesathi-admin-feedback', 'pagesathi' );
	}

	/**
	 * Print deactivate feedback dialog.
	 *
	 * Display a dialog box to ask the user why he deactivated PageSathi.
	 *
	 * Fired by `admin_footer` filter.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function print_deactivate_feedback_dialog() {
		$deactivate_reasons = [
			'no_longer_needed' => [
				'title' => esc_html__( 'I no longer need the plugin', 'pagesathi' ),
				'input_placeholder' => '',
			],
			'found_a_better_plugin' => [
				'title' => esc_html__( 'I found a better plugin', 'pagesathi' ),
				'input_placeholder' => esc_html__( 'Please share which plugin', 'pagesathi' ),
			],
			'couldnt_get_the_plugin_to_work' => [
				'title' => esc_html__( 'I couldn\'t get the plugin to work', 'pagesathi' ),
				'input_placeholder' => '',
			],
			'temporary_deactivation' => [
				'title' => esc_html__( 'It\'s a temporary deactivation', 'pagesathi' ),
				'input_placeholder' => '',
			],
			'elementor_pro' => [
				'title' => esc_html__( 'I have PageSathi Pro', 'pagesathi' ),
				'input_placeholder' => '',
				'alert' => esc_html__( 'PageSathi Pro requires the PageSathi plugin to stay active.', 'pagesathi' ),
			],
			'other' => [
				'title' => esc_html__( 'Other', 'pagesathi' ),
				'input_placeholder' => esc_html__( 'Please share the reason', 'pagesathi' ),
			],
		];

		?>
		<div id="pagesathi-deactivate-feedback-dialog-wrapper">
			<div id="pagesathi-deactivate-feedback-dialog-header">
				<i class="pagesathi-brand-icon" aria-hidden="true"></i>
				<span id="pagesathi-deactivate-feedback-dialog-header-title"><?php echo esc_html__( 'Quick Feedback', 'pagesathi' ); ?></span>
			</div>
			<form id="pagesathi-deactivate-feedback-dialog-form" method="post">
				<?php
				wp_nonce_field( '_pagesathi_deactivate_feedback_nonce' );
				?>
				<input type="hidden" name="action" value="pagesathi_deactivate_feedback" />

				<div id="pagesathi-deactivate-feedback-dialog-form-caption"><?php echo esc_html__( 'Why are you deactivating PageSathi? If you send feedback, Elementor receives your reason, site language and plugin version.', 'pagesathi' ); ?></div>
				<div id="pagesathi-deactivate-feedback-dialog-form-body">
					<?php foreach ( $deactivate_reasons as $reason_key => $reason ) : ?>
						<div class="pagesathi-deactivate-feedback-dialog-input-wrapper">
							<input id="pagesathi-deactivate-feedback-<?php echo esc_attr( $reason_key ); ?>" class="pagesathi-deactivate-feedback-dialog-input" type="radio" name="reason_key" value="<?php echo esc_attr( $reason_key ); ?>" />
							<label for="pagesathi-deactivate-feedback-<?php echo esc_attr( $reason_key ); ?>" class="pagesathi-deactivate-feedback-dialog-label"><?php echo esc_html( $reason['title'] ); ?></label>
							<?php if ( ! empty( $reason['input_placeholder'] ) ) : ?>
								<input class="pagesathi-feedback-text" type="text" name="reason_<?php echo esc_attr( $reason_key ); ?>" placeholder="<?php echo esc_attr( $reason['input_placeholder'] ); ?>" />
							<?php endif; ?>
							<?php if ( ! empty( $reason['alert'] ) ) : ?>
								<div class="pagesathi-feedback-text"><?php echo esc_html( $reason['alert'] ); ?></div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Ajax pagesathi deactivate feedback.
	 *
	 * Send the user feedback when PageSathi is deactivated.
	 *
	 * Fired by `wp_ajax_pagesathi_deactivate_feedback` action.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function ajax_pagesathi_deactivate_feedback() {
		if ( class_exists( '\AppSathi_PageSathi_Activation', false ) ) {
			wp_send_json_error( null, 403 );
		}

		if ( ! is_string( $_POST['_wpnonce'] ?? null )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), '_pagesathi_deactivate_feedback_nonce' ) ) {
			wp_send_json_error();
		}

		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( 'Permission denied' );
		}

		$reason_key = Utils::get_super_global_value( $_POST, 'reason_key' );
		if ( ! in_array( $reason_key, [ 'no_longer_needed', 'found_a_better_plugin', 'couldnt_get_the_plugin_to_work', 'temporary_deactivation', 'elementor_pro', 'other' ], true ) ) {
			wp_send_json_error();
		}
		$reason_text = '';
		if ( in_array( $reason_key, [ 'found_a_better_plugin', 'other' ], true ) ) {
			$reason_text = Utils::get_super_global_value( $_POST, "reason_{$reason_key}" ) ?? '';
			if ( ! is_string( $reason_text ) ) {
				wp_send_json_error();
			}
			$reason_text = sanitize_textarea_field( $reason_text );
		}

		Api::send_feedback( $reason_key, $reason_text );

		wp_send_json_success();
	}

	/**
	 * @since 2.3.0
	 * @access private
	 */
	private function is_plugins_screen() {
		return in_array( get_current_screen()->id, [ 'plugins', 'plugins-network' ] );
	}
}
