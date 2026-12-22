<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Older add-ons explicitly include this file. Do not replace another provider.
if ( ! class_exists( 'WP_Async_Request' ) ) {
	class_alias( \PageSathi\Core\Base\BackgroundProcess\WP_Async_Request::class, 'WP_Async_Request' );
}
