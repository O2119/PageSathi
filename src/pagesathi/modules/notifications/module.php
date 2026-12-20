<?php
namespace PageSathi\Modules\Notifications;

use PageSathi\Core\Base\Module as BaseModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {

	public function get_name() {
		return 'notification-center';
	}

	public function __construct() {
		parent::__construct();

		add_action( 'pagesathi/admin_top_bar/before_enqueue_scripts', function() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			wp_enqueue_script(
				'e-admin-notifications',
				$this->get_js_assets_url( 'admin-notifications' ),
				[
					'pagesathi-v2-ui',
					'pagesathi-v2-icons',
					'pagesathi-v2-query',
					'wp-i18n',
				],
				PAGESATHI_VERSION,
				true
			);

			wp_localize_script(
				'e-admin-notifications',
				'pagesathiNotifications',
				$this->get_app_js_config()
			);

			wp_set_script_translations( 'e-editor-notifications', 'pagesathi' );
		}, 5 /* Before PageSathi's admin enqueue scripts */ );

		add_action( 'pagesathi/editor/v2/scripts/enqueue', [ $this, 'enqueue_editor_scripts' ] );
		add_action( 'pagesathi/editor/after_enqueue_scripts', [ $this, 'enqueue_editor_scripts' ] );

		add_action( 'pagesathi/ajax/register_actions', [ $this, 'register_ajax_actions' ] );
	}

	public function enqueue_editor_scripts() {
		$deps = [
			'pagesathi-editor',
			'pagesathi-v2-ui',
			'pagesathi-v2-icons',
			'pagesathi-v2-query',
			'pagesathi-v2-editor-app-bar',
			'wp-i18n',
		];

		wp_enqueue_script(
			'e-editor-notifications',
			$this->get_js_assets_url( 'editor-notifications' ),
			$deps,
			PAGESATHI_VERSION,
			true
		);

		wp_localize_script(
			'e-editor-notifications',
			'pagesathiNotifications',
			$this->get_app_js_config()
		);

		wp_set_script_translations( 'e-editor-notifications', 'pagesathi' );
	}

	private function get_app_js_config(): array {
		return [
			'is_unread'    => Options::has_unread_notifications(),
			'unread_count' => Options::get_unread_count(),
		];
	}

	public function register_ajax_actions( $ajax ) {
		$ajax->register_ajax_action( 'notifications_get', [ $this, 'ajax_get_notifications' ] );
	}

	public function ajax_get_notifications() {
		$notifications = API::get_notifications_by_conditions( true );

		Options::mark_notification_read( $notifications );

		return $notifications;
	}
}

add_action('pagesathi/app/init',static function(){
 if(!current_user_can('manage_options') || !wp_script_is('pagesathi-theme-builder-ui','enqueued'))return;
 $data=['items'=>API::get_notifications_by_conditions(),'seen'=>Options::get_notifications_dismissed(),'url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ps_news_seen')];
 wp_add_inline_script('pagesathi-theme-builder-ui','(function(data){'.file_get_contents(__DIR__.'/news-panel.js').'})( '.wp_json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS).' );');
},100);
add_action('wp_ajax_ps_news_seen',static function(){
 check_ajax_referer('ps_news_seen');
 if(!current_user_can('manage_options'))wp_send_json_error(null,403);
 $ids = isset( $_POST['ids'] ) ? array_map( 'sanitize_text_field', array_filter( (array) wp_unslash( $_POST['ids'] ), 'is_string' ) ) : [];
 $items=array_filter(API::get_notifications_by_conditions(),static function($i)use($ids){return in_array($i['id'],$ids,true);});
 Options::mark_notification_read($items);
 wp_send_json_success();
});

