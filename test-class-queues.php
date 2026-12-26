<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
wp_set_current_user(1);
use PageSathi\Modules\GlobalClasses\Database\Migrations\Migrate_All_Kits_Post_IDs;
use PageSathi\Modules\GlobalClasses\Global_Class_Post as G;
use PageSathi\Modules\GlobalClasses\Global_Class_Post_Type as T;
function ok35($b,$label){if(!$b)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
$r=new ReflectionClass(Migrate_All_Kits_Post_IDs::class);
$o=$r->newInstanceWithoutConstructor();
$m=$r->getMethod('query_cpt_post_ids_for_class');$m->setAccessible(true);
$key='qa-'.wp_generate_uuid4();
$ids=[];
try{
 foreach(['legacy','current','both','conflict','empty','draft','wrong'] as $kind){
  $id=wp_insert_post(['post_type'=>$kind==='wrong'?'page':T::CPT,'post_title'=>'QA '.$kind,'post_status'=>$kind==='draft'?'draft':'publish'],true);
  if(is_wp_error($id)||!$id)throw new RuntimeException($kind);
  $ids[]=$id;
  if($kind!=='current')add_post_meta($id,G::LEGACY_META_KEY_ID,$key);
  if($kind!=='legacy')add_post_meta($id,G::META_KEY_ID,['empty'=>'','conflict'=>'different'][$kind]??$key);
 }
 add_post_meta($ids[1],G::META_KEY_ID,$key);
 ok35(array_slice($ids,0,3)===$m->invoke($o,$key),'published classes only, legacy fallback, current precedence, stable order, unique IDs');
 update_post_meta($ids[3],G::META_KEY_ID,$key);
 ok35(array_slice($ids,0,4)===$m->invoke($o,$key),'metadata change invalidates class lookup');
 wp_delete_post($ids[0],true);
 ok35(array_slice($ids,1,3)===$m->invoke($o,$key),'deleted class excluded');
}finally{foreach($ids as $id)wp_delete_post($id,true);}
class Queue35 extends PageSathi\Core\Base\BackgroundProcess\WP_Background_Process{
 protected $cron_interval=7;
 public function __construct(){$this->identifier='qa35';}
 protected function task($item){return false;}
 public function aliases(){return $this->filter_queue_setting('_cron_interval',3,['qa35','old35','old35']);}
}
$q=new Queue35();
$seen=[];
add_filter('qa35_cron_interval',function($n)use(&$seen){$seen[]=$n;return $n+1;});
add_filter('old35_cron_interval',function($n)use(&$seen){$seen[]=$n;return $n*2;});
$s=$q->schedule_cron_healthcheck([]);
ok35($seen===[7]&&$s['qa35_cron_interval']['interval']===480,'custom cron filter runs once with actual default');
$seen=[];
ok35($q->aliases()===7&&$seen===[3,6],'legacy queue filter once before current filter');
