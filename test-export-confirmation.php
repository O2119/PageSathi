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
use PageSathi\Core\Utils\ImportExport\WP_Exporter;
if (!class_exists(WP_Exporter::class)) require_once WP_PLUGIN_DIR.'/pagesathi/core/utils/import-export/wp-exporter.php';
$ids=[];
for($i=0;$i<21;$i++)$ids[]=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'Sample '.$i]);
$a=$ids[0];$b=$ids[1];
$attachment=wp_insert_attachment(['post_title'=>'Image','post_mime_type'=>'image/png','post_status'=>'inherit'],'',$a);
update_post_meta($a,'_thumbnail_id',$attachment);
update_post_meta($b,'_thumbnail_id',$attachment);
update_post_meta($a,'sample_marker','sample-value');
$c=wp_insert_comment(['comment_post_ID'=>$a,'comment_content'=>'Retained comment','comment_approved'=>1]);
add_comment_meta($c,'example_key','example_value');
wp_insert_comment(['comment_post_ID'=>$a,'comment_content'=>'Filtered comment','comment_approved'=>'spam']);
$args=['content'=>'post','include'=>$ids,'include_post_featured_image_as_attachment'=>true];
$export=new WP_Exporter($args);
$result=$export->run();
check70(count($result['ids'])===21 && count($result['posts'])===22,'21 posts across batches plus one distinct attachment');
check70(isset($result['posts'][$attachment]),'attachment included');
check70(str_contains($result['xml'],'Retained comment')&&!str_contains($result['xml'],'Filtered comment'),'comment filtering');
check70(str_contains($result['xml'],'example_value')&&str_contains($result['xml'],'sample-value'),'comment and post metadata');
update_post_meta($a,'_thumbnail_id',[$attachment]);update_post_meta($b,'_thumbnail_id','invalid');
check70(count($export->run()['posts'])===21,'invalid thumbnails ignored and state reset');
$args['include']=[-1,[$a],'abc'];
$result=(new WP_Exporter($args))->run();
check70(!$result['ids'] && !$result['posts'] && !str_contains($result['xml'],'<wp:author>'),'empty selection has no authors or posts');
$args['include']=[(string)$a,$b];$args['meta_query']=[['key'=>'sample_marker','value'=>'sample-value']];
check70(array_map('intval',(new WP_Exporter($args))->run()['ids'])===[$a],'metadata and selection intersect');
check70(!$wpdb->last_error,'no database error');
$kit=PageSathi\Plugin::$instance->kits_manager;
$method=new ReflectionMethod($kit,'has_kit_confirmation');
$method->setAccessible(true);
$_GET=['force_delete_kit'=>'1','_wpnonce'=>wp_create_nonce('trash-post_'.$a)];
check70($method->invoke($kit,$a,false),'trash confirmation for intended post');
check70(!$method->invoke($kit,$b,false),'wrong post rejected');
check70(!$method->invoke($kit,$a,true),'wrong action rejected');
$_GET['_wpnonce']=wp_create_nonce('delete-post_'.$a);
check70($method->invoke($kit,$a,true),'permanent deletion confirmation');
$_GET['_wpnonce']=['invalid'];
check70(!$method->invoke($kit,$a,true),'malformed token rejected');
$_GET=['pagesathi_usage_recalc'=>'1','_wpnonce'=>'bad'];
$reporter=(new ReflectionClass(PageSathi\Modules\Usage\Usage_Reporter::class))->newInstanceWithoutConstructor();
class StopQA74 extends Exception {}
add_filter('wp_die_handler',fn()=>function(){throw new StopQA74();});
function denied74($reporter){try{$reporter->get_usage();return false;}catch(StopQA74 $e){return true;}}
check70(denied74($reporter),'invalid usage nonce rejected');
$_GET['_wpnonce']=wp_create_nonce('pagesathi_usage_recalc');
check70(!denied74($reporter),'admin with valid nonce');
wp_set_current_user(0);
$_GET['_wpnonce']=wp_create_nonce('pagesathi_usage_recalc');
check70(denied74($reporter),'guest with nonce denied');
echo "COMPLETE\n";
