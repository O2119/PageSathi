<?php
namespace PageSathi\Modules\Notifications;
defined('ABSPATH') || exit;
class API {
	public static function get_notifications_by_conditions( $force_request = false ) {
		return apply_filters( 'pagesathi/core/admin/notifications', [] );
	}
}
