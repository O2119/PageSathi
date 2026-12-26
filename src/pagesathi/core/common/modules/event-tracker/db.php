<?php
namespace PageSathi\Core\Common\Modules\EventTracker;

use PageSathi\Core\Base\Base_Object;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compatibility surface for add-ons built against the legacy event tracker.
 * The directory build has no event store. Never claim or reset a shared table.
 */
class DB extends Base_Object {
	const TABLE_NAME = 'e_events';
	const DB_VERSION_OPTION_KEY = 'pagesathi_events_db_version';
	const CURRENT_DB_VERSION = '1.0.0';

	public function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}

	public function prepare_db_for_entry() {
		return false;
	}

	public function create_entry( $event_data ) {
		return false;
	}

	public function get_event_ids_from_db() {
		return [];
	}

	public static function reset_table() {
		return false;
	}
}
