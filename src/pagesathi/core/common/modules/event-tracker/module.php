<?php
namespace PageSathi\Core\Common\Modules\EventTracker;

use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Tracker;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Event Tracker Module Class
 *
 * @since 3.6.0
 */
class Module extends BaseModule {

	public function get_name() {
		return 'event-tracker';
	}

	/**
	 * Get init settings.
	 *
	 * @since 3.6.0
	 * @access protected
	 *
	 * @return array
	 */
	protected function get_init_settings() {
		return [
			'isUserDataShared' => Tracker::is_allow_track(),
		];
	}

	public function __construct() {
		// Retain the component contract, without registering tracking or erasure.
		$this->add_component( 'events-db', new DB() );
	}
}
