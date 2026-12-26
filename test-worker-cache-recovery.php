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
class Lease55 extends PageSathi\Core\Base\Background_Task {
 public function __construct($id){$this->identifier=$id;}
 protected function task($item){return false;}
 protected function get_queue_identifiers(){return [$this->identifier];}
 public function key(){return $this->get_process_lock_key();}
 public function take(){return $this->lock_process();}
 public function give(){return $this->unlock_process();}
 public function value(){return $this->process_lock_value;}
}
$id='pagesathi_test55_'.wp_generate_uuid4();
$worker=new Lease55($id);
$key=$worker->key();
$prefix=$id.'_cleanup_';
$name=$prefix.'a';
$other=$prefix.'b';
$absent=$id.'_absent';
$fail=0;
function verify55($ok,$msg){global $fail;if(!$ok)$fail++;echo ($ok?'PASS ':'FAIL ').$msg."\n";}
$method=new ReflectionMethod(PageSathi\Core\Upgrade\Upgrades::class,'remove_options_by_prefix');
$method->setAccessible(true);
$db=$wpdb;
$shim=new class($db,$name,$key){
 public $db,$name,$key,$last_error='',$inject=false,$reject=false;
 public function __construct($db,$name,$key){$this->db=$db;$this->name=$name;$this->key=$key;}
 public function __get($n){return $this->db->$n;}
 public function __call($k,$args){$r=$this->db->$k(...$args);$this->last_error=$this->db->last_error;return $r;}
 public function get_var($sql,...$args){
  if($this->inject&&str_contains($sql,$this->key)){
   $this->last_error='QA lease lookup failed';return null;
  }
  return $this->__call('get_var',[$sql,...$args]);
 }
 public function delete($table,$where,...$args){
  if($this->reject&&($where['option_name']??null)===$this->name){
   $this->last_error='QA forced delete failure';return false;
  }
  return $this->__call('delete',[$table,$where,...$args]);
 }
};
try{
 $lease=wp_json_encode(['owner'=>'external','expires'=>microtime(true)+90]);
 get_option($absent);get_option($key);
 $db->insert($db->options,['option_name'=>$key,'option_value'=>$lease,'autoload'=>'no']);
 verify55($worker->is_process_locked(),'fresh database lease blocks contender');
 verify55(get_option($key)===$lease,'inspection repairs cached miss from a different worker');
 wp_cache_set($key,'old-owner','options');
 verify55($worker->is_process_locked()&&get_option($key)===$lease,'inspection evicts stale owner value');
 $db->delete($db->options,['option_name'=>$key]);
 verify55(!$worker->is_process_locked()&&get_option($key)===false,'inspection evicts owner after external release');
 $wpdb=$shim;$shim->inject=true;
 verify55($worker->is_process_locked(),'failed lease read prevents new work');
 $wpdb=$db;
 verify55(!$worker->is_process_locked(),'healthy lookup after failure permits new work');
 add_option($name,'keep-on-failure','','no');
 add_option($other,'later','','no');
 $shim->reject=true;$wpdb=$shim;
 $result=$method->invoke(null,$prefix);
 $wpdb=$db;
 verify55(false===$result,'cleanup reports failed option delete');
 verify55(get_option($name)==='keep-on-failure','failed deletion does not hide retained option');
 verify55(get_option($other)==='later','cleanup stops at first failed delete');
 verify55(isset(wp_cache_get('notoptions','options')[$absent]),'unrelated cached misses preserved');
 verify55(2===$method->invoke(null,$prefix)&&get_option($name)===false&&get_option($other)===false,'cleanup retry removes retained options');
}finally{
 $wpdb=$db;
 foreach([$key,$name,$other] as $n)delete_option($n);
}
exit($fail?1:0);
