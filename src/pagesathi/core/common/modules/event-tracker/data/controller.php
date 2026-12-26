<?php
namespace PageSathi\Core\Common\Modules\EventTracker\Data;

use PageSathi\Data\V2\Base\Controller as Controller_Base;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Backward-compatible controller with no tracking route. */
class Controller extends Controller_Base {
	public function get_name() {
		return 'send-event';
	}

	public function register_endpoints() {}

	public function get_permission_callback( $request ) {
		return false;
	}

	public function create_items( $request ) {
		return false;
	}
}
