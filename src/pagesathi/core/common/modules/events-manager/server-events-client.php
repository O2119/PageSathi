<?php

namespace PageSathi\Core\Common\Modules\EventsManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Server_Events_Client {

	public static function track( string $event_name, array $properties = [] ): bool {
		return false;
	}
}
