<?php

namespace PageSathi\Core\Common\Modules\EventsManager\RestApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Events_Proxy_REST_API {
	const API_NAMESPACE = 'pagesathi/v1';
	const API_BASE = 'events';

	/** The Free edition exposes no analytics proxy or REST authentication overrides. */
	public function register_hooks() {}
}
