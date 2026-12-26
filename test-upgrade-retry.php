<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
wp_set_current_user(1);
use PageSathi\Core\Upgrade\Upgrades;
use PageSathi\Modules\GlobalClasses\Database\Migrations\Reconcile_Downgraded_Posts as Decision47;
function ok47($b,$msg){if(!$b)throw new RuntimeException('FAIL '.$msg);echo "PASS $msg\n";}
$manager=new class {
 public $completed=0;
 public function get_action(){return 'qa47_'.get_current_blog_id();}
 public function get_legacy_actions(){return [];}
 public static function can_read_legacy_state(){return false;}
 public function on_runner_start(){}
 public function on_runner_complete($result){++$this->completed;}
};
$worker=new class($manager) extends PageSathi\Core\Base\Background_Task{
 public function run(){return $this->handle();}
 public function cron(){return $this->cron_hook_identifier;}
 public function batch(){return $this->get_batch()->data;}
};
$prev=get_option('pagesathi_install_history');
$old=$wpdb;
$shim=new class($old){
 public $inner,$pattern='',$last_error='',$hits=0;
 public function __construct($db){$this->inner=$db;}
 public function __get($k){return $this->inner->$k;}
 public function __call($k,$a){return $this->inner->$k(...$a);}
 public function get_col($sql,$index=0){
  if($this->pattern!==''&&str_contains($sql,$this->pattern)){
   ++$this->hits;$this->last_error='simulated read failure';return [];
  }
  $values=$this->inner->get_col($sql,$index);
  $this->last_error=$this->inner->last_error;
  return $values;
 }
};
try{
 wp_cache_set_posts_last_changed();
 $item=['callback'=>[Upgrades::class,'_v_0_3_2']];
 $worker->push_to_queue($item)->save();
 $shim->pattern='SELECT DISTINCT post_id FROM';
 $wpdb=$shim;
 try{$worker->run();throw new Exception('unexpected completion');}
 catch(RuntimeException $e){ok47($e->getMessage()==='Could not load legacy documents for migration.'&&$shim->hits===1,'legacy read failure propagated');}
 finally{$wpdb=$old;}
 ok47($worker->batch()===[$item]&&!$manager->completed,'failed task retained unchanged');
 ok47(null===$worker->get_current_item()&&!$worker->is_process_locked(),'failure releases lease and clears worker state');
 ok47((bool)wp_next_scheduled($worker->cron()),'retry scheduled');
 $worker->run();
 ok47($manager->completed===1&&$worker->batch()===[],'same worker completes retry once');
 $prevtime=time()-86400;
 update_option('pagesathi_install_history',['4.1.0'=>$prevtime]);
 wp_cache_set_posts_last_changed();
 $ref=new ReflectionClass(Decision47::class);
 $method=$ref->getMethod('should_overwrite_existing_posts');
 $method->setAccessible(true);$instance=$ref->newInstanceWithoutConstructor();
 $shim->pattern='SELECT DISTINCT pm.meta_value';$wpdb=$shim;
 try{$method->invoke($instance);throw new Exception('missed reconciliation error');}
 catch(RuntimeException $e){ok47($e->getMessage()==='Could not check document versions for reconciliation.'&&$shim->hits===2,'reconciliation failure propagated');}
 finally{$wpdb=$old;}
 $lookup=0;
 $watch=function($q)use(&$lookup){if(str_contains($q,'SELECT DISTINCT pm.meta_value'))++$lookup;return $q;};
 add_filter('query',$watch);
 try{ok47(is_bool($method->invoke($instance))&&$lookup===1,'retry rereads versions instead of caching failure');}
 finally{remove_filter('query',$watch);}
}finally{
 $wpdb=$old;
 wp_clear_scheduled_hook($worker->cron());
 $worker->delete_all_batches();
 if($prev===false)delete_option('pagesathi_install_history');else update_option('pagesathi_install_history',$prev);
}

