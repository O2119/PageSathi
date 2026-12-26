<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
wp_set_current_user(1);
$fail=0;
function verify54($ok,$label){global $fail;if(!$ok)++$fail;echo ($ok?'PASS ':'FAIL ').$label."\n";}
$manager=new class {
 public $completed=0;
 public function get_action(){return 'qa54';}
 public function get_legacy_actions(){return ['qa54old'];}
 public static function can_read_legacy_state(){return true;}
 public function on_runner_start(){}
 public function on_runner_complete($ok){++$this->completed;}
};
$worker=new class($manager) extends PageSathi\Core\Base\Background_Task {
 public $runs=0,$unchanged=false;
 public function key(){return $this->identifier.'_batch_demo';}
 public function cron(){return $this->cron_hook_identifier;}
 public function arm(){$this->schedule_event();}
 public function run(){$this->handle();}
 public function peek(){return $this->get_batch();}
 protected function task($item){if(++$this->runs>3)throw new RuntimeException('replayed batch');return $this->unchanged?$item:false;}
};
$key=$worker->key();
$old=$wpdb;
$shim=new class($old,$key){
 public $inner,$key,$miss=false,$reject=false,$last_error='',$hits=0;
 public function __construct($db,$key){$this->inner=$db;$this->key=$key;}
 public function __get($name){return $this->inner->$name;}
 public function __call($k,$args){$r=$this->inner->$k(...$args);$this->last_error=$this->inner->last_error;return $r;}
 public function get_results($sql,...$rest){
  if($this->miss&&str_contains($sql,' AS batch_id')&&str_contains($sql,'qa54old')){
   $this->last_error='fixture lookup failure';++$this->hits;return [];
  }
  return $this->__call('get_results',[$sql,...$rest]);
 }
 public function delete($table,$where,...$rest){
  if($this->reject&&($where['option_name']??'')===$this->key){
   $this->last_error='fixture delete failure';$this->reject=false;return false;
  }
  return $this->__call('delete',[$table,$where,...$rest]);
 }
};
try{
 $worker->delete_all_batches();
 $worker->arm();
 $shim->miss=true;
 $wpdb=$shim;
 $worker->handle_cron_healthcheck();
 verify54($shim->hits>0&&wp_next_scheduled($worker->cron()),'failed status read preserves scheduled retry');
 $wpdb=$old;
 $worker->arm();
 add_option($key,['job'],'','no');
 $wpdb=$shim;
 $worker->run();
 verify54($worker->runs===0&&!$manager->completed,'failed legacy read prevents partial processing');
 verify54(!$worker->is_process_locked(),'failed scan releases worker lease');
 $worker->kill_process();
 verify54(wp_next_scheduled($worker->cron())&&get_option($key)===['job'],'incomplete cleanup scan preserves all jobs and cron');
 $wpdb=$old;
 $worker->runs=$manager->completed=0;
 update_option($key,['job'],false);
 $worker->arm();
 $wpdb=$shim;
 $shim->miss=false;$shim->reject=true;
 $worker->run();
 verify54($worker->runs===1,'failed deletion stops immediate replay');
 verify54(!$manager->completed&&!$worker->is_process_locked()&&wp_next_scheduled($worker->cron()),'failed write retains retry without completion');
 $wpdb=$old;
 update_option($key,['job'],false);
 wp_cache_delete($key,'options');
 $missing=wp_cache_get('notoptions','options')?:[];
 $missing[$key]=true;$missing[$key.'_absent']=true;
 wp_cache_set('notoptions',$missing,'options');
 verify54(get_site_option($key)===false,'stale cached miss hides persisted job');
 $batch=$worker->peek();
 verify54($batch->key===$key&&$batch->data===['job']&&get_site_option($key)===['job'],'live batch repairs stale negative cache');
 verify54(isset(wp_cache_get('notoptions','options')[$key.'_absent']),'other cached misses retained');
 $worker->runs=$manager->completed=0;
 $worker->unchanged=true;
 $worker->run();
 verify54($worker->runs===1&&!$manager->completed&&wp_next_scheduled($worker->cron()),'unchanged job yields to scheduler');
 $worker->unchanged=false;
 $worker->runs=$manager->completed=0;
 $worker->run();
 verify54($worker->runs===1&&$manager->completed===1&&!$worker->is_running(),'manual retry drains remaining work');
}finally{
 $wpdb=$old;
 $worker->kill_process();
}
exit($fail?1:0);
