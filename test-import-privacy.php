<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
require_once ABSPATH.'wp-admin/includes/class-wp-importer.php';
wp_set_current_user(1);
use PageSathi\Core\Common\Modules\EventTracker\DB;
use PageSathi\Core\Upgrade\Upgrades;
use PageSathi\Core\Base\Document;
function check34($ok,$msg){if(!$ok)throw new RuntimeException('FAILED '.$msg);echo "PASS $msg\n";}
function prop34($o,$k,$v){$p=new ReflectionProperty($o,$k);$p->setAccessible(true);$p->setValue($o,$v);}
function call34($o,$k){$p=new ReflectionMethod($o,$k);$p->setAccessible(true);return $p->invoke($o);}
$seen=[];
$spy=function($sql)use(&$seen){if(stripos($sql,'e_events')!==false)$seen[]=$sql;return $sql;};
add_filter('query',$spy);
$db=new DB();
check34(!$db->create_entry(['ts'=>1]) && false===DB::reset_table() && $db->get_event_ids_from_db()===[],'legacy event store inactive');
check34(\PageSathi\Tracker::get_events()===[]&&$seen===[],'no shared analytics reads, writes or reset');
remove_filter('query',$spy);
$routes=rest_get_server()->get_routes();
foreach(array_keys($routes) as $route)if(strpos($route,'pagesathi')!==false&&strpos($route,'send-event')!==false)throw new RuntimeException('tracking route');
check34(!isset(apply_filters('wp_privacy_personal_data_erasers',[])['pagesathi-event-tracker']),'no PageSathi tracker route or shared eraser');
$created=[];
try{
 $old='https://old.invalid/file';$new='https://new.invalid/path';
 $original="पेज ".$old.".png ".$old." \\test";
 $expected="पेज ".$new.".png ".$new." \\test";
 for($i=0;$i<4;$i++){
  $id=wp_insert_post(wp_slash(['post_title'=>'WP QA '.$i,'post_status'=>'draft','post_type'=>'page','post_content'=>$original]));
  $created[]=$id;
  add_post_meta($id,'enclosure',$old.'.png');
  add_post_meta($id,'enclosure','leave');
 }
 [$child,$prior,$other,$unrelated]=$created;
 $session=wp_generate_uuid4();
 update_post_meta($prior,'_pagesathi_import_session_id',$session);
 update_post_meta($other,'_pagesathi_import_session_id','other');
 $w=(new ReflectionClass(\PageSathi\Core\Utils\ImportExport\WP_Import::class))->newInstanceWithoutConstructor();
 prop34($w,'created_posts',[$child=>true]);
 prop34($w,'processed_posts',[11=>$child,12=>$prior,13=>$other]);
 prop34($w,'post_orphans',[11=>12,13=>12]);
 prop34($w,'posts_meta',['_pagesathi_import_session_id'=>$session]);
 prop34($w,'url_remap',[$old=>$new,$old.'.png'=>$new.'.png',$new=>'https://no.invalid',''=>'bad']);
 call34($w,'backfill_parents');
 check34((int)get_post($child)->post_parent===$prior&&!get_post($other)->post_parent,'only new WXR child reparented');
 call34($w,'backfill_attachment_urls');
 foreach([$child,$prior,$other,$unrelated] as $i=>$id){
  check34(get_post($id)->post_content===($i<2?$expected:$original),'post content scope '.$i);
  check34(get_post_meta($id,'enclosure',false)===[($i<2?$new:$old).'.png','leave'],'enclosure scope '.$i);
 }
 $custom=(new ReflectionClass(\PageSathi\App\Modules\ImportExportCustomization\Runners\Import\PageSathi_Content::class))->newInstanceWithoutConstructor();
 prop34($custom,'processed_posts',[11=>$child,12=>$prior,13=>$unrelated]);
 prop34($custom,'post_orphans',[11=>13,12=>12]);
 call34($custom,'backfill_parents');
 check34((int)get_post($child)->post_parent===$unrelated&&!get_post($prior)->post_parent,'custom import links and self-parent prevention');
 $date='2020-11-10 14:20:00';
 foreach(['revision','attachment'] as $kind){
  $rid=wp_insert_post(['post_type'=>$kind,'post_title'=>'Auto Save 2020-11-10 14:20','post_date'=>$date,'post_parent'=>$child,'post_status'=>'inherit']);
  $created[]=$rid;
  add_metadata('post',$rid,'_pagesathi_data','[]');
 }
 Upgrades::_v_2_0_0();
 check34(get_post($created[4])->post_title==='WP QA 0','exact historical revision repair');
 Upgrades::_v_2_0_1();
 Upgrades::_v_2_0_10();
 check34(get_post($created[5])->post_title==='Auto Save 2020-11-10 14:20','media title preserved');
 update_post_meta($child,Document::LEGACY_TYPE_META_KEY,'page');
 $task=new class{function query_col($a){throw new RuntimeException('read Elementor state');}};
 check34(false===Upgrades::rename_document_base_to_wp($task,'page')&&get_post_meta($child,Document::LEGACY_TYPE_META_KEY,true)==='page','Elementor legacy key protected');
}finally{foreach(array_reverse($created)as $id)wp_delete_post($id,true);}
