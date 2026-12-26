<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);
require_once WP_PLUGIN_DIR.'/pagesathi/modules/safe-mode/mu-plugin/pagesathi-safe-mode.php';
use PageSathi\Core\Base\Document;
function ok38($b,$label){if(!$b)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
class Task38 extends PageSathi\Core\Base\Background_Task{
 public $size=1;
 public function __construct(){$this->current_item=['iterate_num'=>1];$this->identifier='qa38';}
 public function get_limit(){return $this->size;}
 protected function task($item){return false;}
}
$key=PageSathi_Safe_Mode::OPTION_TOKEN;
$prev=get_option($key,false);
$safe=new PageSathi_Safe_Mode();
$good=bin2hex(random_bytes(32));
$record=['digest'=>hash('sha256',$good),'expires'=>time()+500];
$ids=[];
try{
 update_option($key,$record,false);
 $_COOKIE[$key]=$good;
 ok38($safe->is_valid_token(),'valid Safe Mode session');
 foreach([[],str_repeat('0',64),$good."\n",$good.'<script>',null] as $bad){
  $_COOKIE[$key]=$bad;
  if($safe->is_valid_token())throw new RuntimeException('bad token accepted');
 }
 ok38(true,'malformed and wrong tokens rejected');
 $_COOKIE[$key]=$good;
 update_option($key,['expires'=>time()-1]+$record,false);
 ok38(!$safe->is_valid_token(),'expired server record rejected');
 update_option($key,$good,false);
 ok38(!$safe->is_valid_token(),'old unbounded session rejected');
 unset($_COOKIE[$key]);
 $tag='qa38-'.wp_generate_password(10,false);
 for($i=0;$i<3;$i++){
  $id=wp_insert_post(['post_type'=>'page','post_title'=>$tag.$i,'post_status'=>'draft'],true);
  if(is_wp_error($id)||!$id)throw new RuntimeException('fixture');
  $ids[]=$id;
  $data=wp_slash(wp_json_encode([['widgetType'=>$tag,'elType'=>$tag],['widgetType'=>'image']]));
  add_post_meta($id,'_pagesathi_data',$data);
  if(!$i)add_post_meta($id,'_pagesathi_data',$data);
 }
 add_post_meta($ids[0],Document::LEGACY_TYPE_META_KEY,'popup');
 add_post_meta($ids[0],Document::PAGE_META_KEY,'border_radius');
 $ops=[['widgetType',$tag],['elType',$tag],['images',''],['untyped',''],['family','page'],['popup','']];
 foreach($ops as $op){
  $all=new Task38();$all->size=10000;
  $expected=$all->query_col($op);
  $task=new Task38();
  $row=$task->query_col($op);
  ok38(count($expected)>0&&$row===array_slice($expected,0,1)&&(int)$task->get_current_item()['total']===count($expected),'distinct count and first page '.$op[0]);
 }
 $op=$ops[0];
 $start=$wpdb->num_queries;
 $cached=new Task38();
 $cached->query_col($op);
 ok38($start===$wpdb->num_queries,'repeat page and count served from cache');
 delete_post_meta($ids[1],'_pagesathi_data');
 $fresh=new Task38();
 $fresh->query_col($op);
 ok38((int)$fresh->get_current_item()['total']===2,'post metadata invalidates cached count');
 $from='https://'.$tag.'.invalid/a_b%20c';
 $to='https://'.$tag.'.invalid/updated';
 $original=wp_json_encode([['link'=>$from.'/details','other'=>str_replace('_','X',$from)]]);
 add_post_meta($ids[1],'_pagesathi_data',wp_slash($original));
 add_post_meta($ids[1],'_elementor_data',wp_slash($original));
 get_post_meta($ids[1],'_pagesathi_data',true);
 PageSathi\Utils::replace_urls($from,$to);
 $actual=json_decode(get_post_meta($ids[1],'_pagesathi_data',true),true);
 ok38(($actual[0]['link']??'')===$to.'/details'&&$actual[0]['other']===str_replace('_','X',$from),'literal wildcard characters in URL and warm cache');
 ok38($original===get_post_meta($ids[1],'_elementor_data',true),'Elementor URLs preserved');
}finally{
 foreach($ids as $id)wp_delete_post($id,true);
 if(false===$prev)delete_option($key);else update_option($key,$prev,false);
}
