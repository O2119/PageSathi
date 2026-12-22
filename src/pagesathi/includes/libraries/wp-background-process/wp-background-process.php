<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Older add-ons explicitly include this file. Do not replace another provider.
if ( ! class_exists( 'WP_Background_Process' ) ) {
	class_alias( \PageSathi\Core\Base\BackgroundProcess\WP_Background_Process::class, 'WP_Background_Process' );
}
