<?php
// Offline contract check. Run from the source checkout with php test-privacy.php.
namespace PageSathi\Core\Base {
	class Module {}
}
namespace PageSathi\Modules\EditorOne\Classes {
	class Menu_Data_Provider {
		public static function instance() { return new self(); }
		public function get_event_ids_by_slug() { return [ 'home' => 'home' ]; }
	}
}
namespace {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'PAGESATHI_EDITOR_EVENTS_MIXPANEL_TOKEN', 'offline-stub' );

	use PageSathi\Tracker;
	use PageSathi\Core\Common\Modules\EventsManager\Module;
	use PageSathi\Core\Common\Modules\EventsManager\Server_Events_Client;
	use PageSathi\Core\Common\Modules\EventsManager\RestApi\Events_Proxy_REST_API;

	function get_option( $key, $default = false ) {
		return 'pagesathi_allow_tracking' === $key ? 'yes' : $default;
	}
	function check_disabled( $test, $label ) {
		if ( ! $test ) {
			throw new RuntimeException( $label );
		}
		echo "PASS $label\n";
	}
	$dir = __DIR__ . '/pagesathi/core/common/modules/events-manager/';
	require __DIR__ . '/pagesathi/includes/tracker.php';
	require $dir . 'module.php';
	require $dir . 'rest-api/events-proxy-rest-api.php';
	require $dir . 'server-events-client.php';

	// No WP HTTP, scheduler, auth filters or preference setters are provided.
	// Reintroducing a call to one of those APIs must fail this test.
	Tracker::init();
	Tracker::migrate_scheduled_event();
	Tracker::set_opt_in( true );
	Tracker::send_tracking_data( true );
	check_disabled( ! Tracker::is_allow_track(), 'Existing tracking preference does not enable reporting' );
	check_disabled( 'no' === Tracker::check_for_settings_optin( 'yes' ), 'No tracking opt-in' );
	( new Events_Proxy_REST_API() )->register_hooks();
	Module::dispatch_event( 'test' );
	check_disabled( ! Server_Events_Client::track( 'test' ), 'No server events' );
	$config = Module::get_editor_events_config();
	check_disabled( ! $config['can_send_events'] && ! $config['flags_enabled'] && ! $config['session_recording_percent'], 'No editor analytics' );
	check_disabled( ! $config['token'] && ! $config['proxy_api_host'] && ! $config['proxy_lib_base_path'], 'No analytics endpoints' );
	check_disabled( ! array_intersect( [ 'user_id', 'site_key', 'user_agent', 'site_url', 'subscription_id' ], array_keys( $config ) ), 'No identifiers in editor events config' );
}
