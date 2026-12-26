<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
wp_set_current_user(1);
require_once WP_PLUGIN_DIR.'/pagesathi/modules/safe-mode/mu-plugin/pagesathi-safe-mode.php';
use PageSathi\Modules\GlobalClasses\Database\Migrations\Reconcile_Downgraded_Posts as Decision;
use PageSathi\Core\Upgrade\Upgrades;
function ok37($b,$label){if(!$b)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function call37($class,$method,...$args){
 $r=new ReflectionClass($class);$m=$r->getMethod($method);$m->setAccessible(true);
 return $m->invoke($m->isStatic()?null:$r->newInstanceWithoutConstructor(),...$args);
}
$safe=new PageSathi_Safe_Mode();
foreach([true,false,[],['1'],'+1','-1',' 2','01',"1\n",'2.0','0','pagesathi',(string)PHP_INT_MAX.'0'] as $input){
 $_GET=['pagesathi-preview'=>$input];
 if($safe->is_editor_preview())throw new RuntimeException('malformed preview accepted');
}
ok37(true,'13 malformed safe mode preview IDs rejected');
$_GET=['action'=>'pagesathi','pagesathi-preview'=>'15'];
ok37($safe->is_editor_preview()&&$safe->is_editor(),'valid editor and preview');
$_GET=[];
$ids=[];
$prev=get_option('pagesathi_install_history',false);
$intro=time()-2;
$decision=fn()=>call37(Decision::class,'should_overwrite_existing_posts');
$counts=fn()=>call37(PageSathi_Migration_Center::class,'counts');
$rows=fn($id)=>call37(PageSathi_Migration_Center::class,'history_rows',[$id]);
$look=fn()=>call37(Upgrades::class,'legacy_version_ids','qa37');
$before=$counts();
try{
 foreach([['page','publish'],['page','draft'],['elementor_library','draft'],['elementor_library','publish'],['pagesathi_library','publish']] as [$type,$status]){
  $id=wp_insert_post(['post_type'=>$type,'post_title'=>'QA count','post_status'=>$status],true);
  if(is_wp_error($id)||!$id)throw new RuntimeException('post');
  $ids[]=$id;
 }
 [$one,$two,$header,$popup,$copy]=$ids;
 foreach([$one,$two] as $id){
  add_post_meta($id,'_elementor_data','[]');
  add_post_meta($id,PageSathi_Migration::BACKUP,'snapshot-private');
 }
 add_post_meta($one,'_elementor_data','[]');
 update_post_meta($header,'_elementor_template_type','header');
 update_post_meta($popup,'_elementor_template_type','popup');
 add_post_meta($copy,'_ps_template_origin',99);
 $after=$counts();
 foreach(['_elementor_data','_elementor_template_type','_ps_template_origin',PageSathi_Migration::BACKUP] as $k)ok37($after[$k]===$before[$k]+1,'distinct eligible count '.$k);
 delete_post_meta($copy,'_ps_template_origin');
 ok37($counts()['_ps_template_origin']===$before['_ps_template_origin'],'dashboard counts refresh after delete');
 $info=$rows($one);
 ok37(isset($info[$one][PageSathi_Migration::BACKUP])&&false===strpos(serialize($info),'snapshot-private'),'no backup content returned');
 $start=$wpdb->num_queries;
 ok37($rows($one)===$info && $wpdb->num_queries===$start,'history reuse without new queries');
 add_post_meta($one,PageSathi_Migration::HISTORY,'another-private');
 ok37(count($rows($one)[$one][PageSathi_Migration::HISTORY])===1,'history invalidation');
 add_post_meta($two,'_elementor_version','qa37');
 ok37(in_array($two,$look()),'legacy lookup');
 $start=$wpdb->num_queries;
 ok37(in_array($two,$look())&&$start===$wpdb->num_queries,'legacy lookup cache');
 delete_post_meta($two,'_elementor_version');
 ok37(!in_array($two,$look()),'legacy lookup invalidation');
 wp_update_post(['ID'=>$two,'post_status'=>'publish']);update_option('pagesathi_install_history',['4.1.0'=>$intro]);
 for($i=0;$i<12;$i++)add_post_meta($one,'_pagesathi_version','10.0.0');
 add_post_meta($one,'_pagesathi_version','broken');
 add_post_meta($one,'_elementor_version','3.9.0');
 ok37(!$decision(),'current key overrides legacy and invalid version ignored');
 add_post_meta($two,'_elementor_version','4.0.9');
 ok37($decision(),'downgrade detected after twelve newer records');
 update_post_meta($two,'_pagesathi_version','4.2.0');
 ok37(!$decision(),'downgrade cache invalidates after current version added');
} finally {
 if(false===$prev)delete_option('pagesathi_install_history');else update_option('pagesathi_install_history',$prev);
 foreach($ids as $id)wp_delete_post($id,true);
}

