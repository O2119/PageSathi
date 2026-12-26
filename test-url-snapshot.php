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
$ids=[];
$mark='qa55-'.wp_generate_uuid4();
$from='https://'.$mark.'.invalid/before';
$to='https://'.$mark.'.invalid/after';
$meta='_pagesathi_data';
$json=wp_json_encode([['link'=>$from]]);
$updated=wp_json_encode([['link'=>$to]]);
$failed56=0;
function check_url55($ok,$label){global $failed56;if(!$ok)$failed56++;echo ($ok?'PASS ':'FAIL ').$label."\n";}
try{
 foreach([1,2,3] as $i){
  $id=wp_insert_post(['post_type'=>'page','post_title'=>$mark.'-'.$i,'post_status'=>'draft'],true);
  if(is_wp_error($id))throw new RuntimeException('fixture');
  $ids[]=$id;
 }
 PageSathi\Utils::replace_urls($from,$to);
 add_post_meta($ids[0],$meta,wp_slash($json));
 get_post_meta($ids[0],$meta,true);
 PageSathi\Utils::replace_urls($from,$to);
 check_url55(get_post_meta($ids[0],$meta,true)===$updated,'same URL after prior empty lookup includes new page');
 add_post_meta($ids[1],$meta,wp_slash($json));
 get_post_meta($ids[1],$meta,true);
 $injected=false;
 $interleave=function($sql)use(&$injected,$ids,$meta,$json,$wpdb){
  if(!$injected&&str_starts_with($sql,"UPDATE {$wpdb->postmeta} ")&&str_contains($sql,'REPLACE(')&&str_contains($sql,$meta)){
   $injected=true;
   add_post_meta($ids[2],$meta,wp_slash($json));
   get_post_meta($ids[2],$meta,true);
  }
  return $sql;
 };
 add_filter('query',$interleave);
 try{PageSathi\Utils::replace_urls($from,$to);}finally{remove_filter('query',$interleave);}
 check_url55($injected,'another document committed between lookup and update');
 check_url55(get_post_meta($ids[1],$meta,true)===$updated,'original document refreshed');
 $view=get_post_meta($ids[2],$meta,true);
 wp_cache_delete($ids[2],'post_meta');
 $stored=get_post_meta($ids[2],$meta,true);
 check_url55($view===$stored,'late document cache agrees with storage');
 check_url55($stored===$json,'late document preserved for next run');
 PageSathi\Utils::replace_urls($from,$to);
 check_url55(get_post_meta($ids[2],$meta,true)===$updated,'next run updates late document');
}finally{foreach($ids as $id)wp_delete_post($id,true);}

exit($failed56?1:0);
