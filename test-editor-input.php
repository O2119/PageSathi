<?php
// AppSathi regression checks for a local, disposable WordPress CLI fixture.
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ) {
	exit( 1 );
}
if ( ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run as an administrator on a local fixture.' );
}
$pagesathi_old_request = $_REQUEST;
$pagesathi_old_get = $_GET;
try {
	foreach ( [ [], [ '1' ], '-1', '0', '1bad', '' ] as $pagesathi_invalid_id ) {
		$_GET['pagesathi-preview'] = $pagesathi_invalid_id;
		$_REQUEST['post'] = $pagesathi_invalid_id;
		if ( PageSathi\Plugin::$instance->preview->is_preview_mode( 1 ) ) {
			throw new RuntimeException( 'Invalid preview ID accepted' );
		}
		PageSathi\Plugin::$instance->editor->init( false );
	}
	echo "PASS invalid preview and editor input checks completed\n";
} finally {
	$_REQUEST = $pagesathi_old_request;
	$_GET = $pagesathi_old_get;
}
