<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('DB_FILE',getenv('QA70_DB'));
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);

if(defined('FQDB')?basename(FQDB)!==DB_FILE:DB_NAME!=='pschecked70')exit(4);
function check70($ok,$label){echo ($ok?'PASS ':'FAIL ').$label.PHP_EOL;if(!$ok)exit(6);}

if(!defined('PAGESATHI_VERSION'))exit(5);

// Only use the disposable WordPress fixtures described in README.md.
$shared = [ 'e-floating-buttons', 'elementor_component', 'e_global_class', 'e_default_style' ];
foreach ( array_merge( $shared, [ 'pagesathi_component', 'pagesathi_library' ] ) as $type ) {
	check70( post_type_exists( $type ), 'registered ' . $type );
	if ( in_array( $type, $shared, true ) ) {
		check70( 1 === did_action( 'registered_post_type_' . $type ), 'single registration ' . $type );
	}
}
check70( is_object_in_taxonomy( 'e-floating-buttons', 'pagesathi_library_type' ), 'floating taxonomy' );
check70( post_type_supports( 'e-floating-buttons', 'pagesathi' ), 'floating editor' );
check70( 'manage_options' === get_post_type_object( 'e-floating-buttons' )->cap->edit_posts, 'floating permissions' );
register_post_type( 'ps_portfolio', [ 'public' => true, 'label' => 'Portfolio' ] );
register_post_type( 'ps_hidden', [ 'public' => false, 'label' => 'Hidden' ] );
add_filter( 'pre_option_pagesathi_cpt_support', static function () {
	return [ 'page', 'ps_portfolio', 'elementor_library', 'attachment', 'pagesathi_library', 'e-floating-buttons' ];
} );
check70( [ 'page', 'ps_portfolio' ] === PageSathi\Plugin::get_enabled_post_types(), 'ignore stale builder selections' );
$render = new ReflectionMethod( PageSathi\Settings_Controls::class, 'checkbox_list_cpt' );
$render->setAccessible( true );
ob_start();
$render->invoke( null, [ 'id' => 'pagesathi_cpt_support', 'std' => [], 'exclude' => PageSathi\Plugin::RESERVED_EDITOR_TYPES ] );
$html = ob_get_clean();
check70( (bool) preg_match( '/value="ps_portfolio"[^>]+checked/', $html ), 'public portfolio checked' );
foreach ( [ 'elementor_library', 'pagesathi_library', 'e-floating-buttons', 'ps_hidden', 'attachment' ] as $type ) {
	check70( false === strpos( $html, 'value="' . $type . '"' ), 'exclude ' . $type );
}
echo "COMPLETE\n";
