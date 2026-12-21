<?php
// Run only on a disposable installation with Elementor and PageSathi enabled.
if ( PHP_SAPI !== 'cli' || getenv('PAGESATHI_QA') !== 'disposable' || !is_file(getcwd().'/wp-load.php') ) exit(2);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_URI']='/';
$_SERVER['REQUEST_METHOD']='POST';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);
use PageSathi_Migration as M;
class BatchRedirect extends Exception {}
class BatchRejected extends Exception {}
add_filter('wp_redirect',function($url){if(str_contains($url,'pagesathi-migrations')) throw new BatchRedirect;return $url;});
add_filter('wp_die_handler',function(){return function(){throw new BatchRejected;};});
function verify_bulk($value,$message){if(!$value)throw new Exception('FAIL '.$message);echo "PASS $message\n";}
function manager_html(){ob_start();M::manager();return ob_get_clean();}
function batch($op,$ids,$confirmed=true,$reject=false){
 $html=manager_html();
 $_POST=['_wpnonce'=>wp_create_nonce('pagesathi_batch'),'ids'=>$ids,'operation'=>$op,'confirmed'=>$confirmed?'yes':'no'];
 foreach($ids as $id)foreach(['ticket','preview'] as $key){
  if(!preg_match('~name="'.$key.'\['.$id.'\]" value="([^"]+)"~',$html,$m))throw new Exception('missing '.$key.' '.$id);
  $_POST[$key][$id]=$m[1];
 }
 $_REQUEST=$_POST;
 try{M::start();}catch(BatchRejected $e){if($reject)return true;throw $e;}catch(BatchRedirect $e){if($reject)throw new Exception('Expected rejection');}
 return get_option(M::JOB.'1');
}
function finish_batch($job){
 wp_set_current_user(0);
 for($i=0;$i<count($job['items']);$i++)do_action(M::TICK,1,$job['token']);
 if(get_current_user_id()!==0)throw new Exception('worker retained admin');
 wp_set_current_user(1);
 $final=get_option(M::JOB.'1');
 if($final['done']!==count($job['items']))throw new Exception('stalled');
 return $final['errors'];
}
$ids=[];
for($i=0;$i<4;$i++){
 $id=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'! QA bulk '.wp_generate_password(6,false).' '.$i,'post_content'=>'Original']);
 $ids[]=$id;
 update_post_meta($id,'_elementor_data',wp_slash(wp_json_encode([['id'=>'abc0123','elType'=>'widget','widgetType'=>$i===3?'unknown-qa-widget':'heading','settings'=>['title'=>'Sample '.$i],'elements'=>[]]])));
 update_post_meta($id,'_elementor_edit_mode','builder');
 update_post_meta($id,'_elementor_version',ELEMENTOR_VERSION);
 update_post_meta($id,'_wp_page_template','elementor_canvas');
}
[$a,$b,$c,$bad]=$ids;
$good=[$a,$b,$c];
$url=get_permalink($a);
$job=batch('check',$ids);
verify_bulk((bool)wp_next_scheduled(M::TICK,[1,$job['token']]),'worker scheduled');
M::tick(1,'wrong');
verify_bulk(!get_option(M::JOB.'1')['done'],'wrong token ignored');
$errors=finish_batch($job);
verify_bulk(count($errors)===1 && str_contains($errors[0],'unknown-qa-widget'),'unsupported widget isolated');
verify_bulk(batch('apply',$good,true,true),'no preview blocked');
verify_bulk(!finish_batch(batch('preview',$good)),'three private previews');
$old=get_user_meta(1,'pagesathi_preview_'.get_current_blog_id().'_'.$a,true);
verify_bulk(!finish_batch(batch('preview',[$a])) && $old && $old===get_user_meta(1,'pagesathi_preview_'.get_current_blog_id().'_'.$a,true),'preview reused');
verify_bulk(batch('apply',$good,false,true),'confirmation required');
$job=batch('apply',$good);
update_post_meta($c,'_elementor_page_settings',['hide_title'=>'yes']);
$errors=finish_batch($job);
verify_bulk(count($errors)===1 && !metadata_exists('post',$c,M::BACKUP),'stale page skipped');
verify_bulk(get_permalink($a)===$url && get_post_meta($a,M::BACKUP,true) && get_post_meta($b,M::BACKUP,true),'two pages switched with backup and URL intact');
verify_bulk(batch('apply',[$a],true,true),'duplicate import rejected');
verify_bulk(str_contains(manager_html(),'Already migrated') && str_contains(manager_html(),'Migration history'),'status and history');
update_post_meta($b,'_pagesathi_data','Edited after migration');
$errors=finish_batch(batch('rollback',[$a,$b]));
verify_bulk(count($errors)===1 && get_post_meta($b,'_pagesathi_data',true)==='Edited after migration' && get_post_meta($b,M::BACKUP,true),'edited page protected');
verify_bulk(get_post_meta($a,'_elementor_edit_mode',true)==='builder' && !metadata_exists('post',$a,M::BACKUP),'safe page restored');
verify_bulk(!finish_batch(batch('preview',[$a,$c]))&&!finish_batch(batch('apply',[$a,$c]))&&!finish_batch(batch('rollback',[$a,$c])),'two-page rollback');
verify_bulk(!get_post_meta($bad,'_pagesathi_edit_mode',true),'incompatible page unchanged');
wp_set_current_user(0);
verify_bulk(!M::allowed($a),'guest blocked');
