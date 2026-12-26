<?php
namespace PageSathi\Core\Common\Modules\EventTracker;

use PageSathi\Core\Base\Base_Object;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** No PageSathi events to erase. Shared records belong to their original provider. */
class Personal_Data extends Base_Object {
	const WP_KEY = 'pagesathi-event-tracker';

	public function __construct() {}
}
