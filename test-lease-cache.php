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
class Lease52 extends PageSathi\Core\Base\Background_Task {
 public function __construct($id){$this->identifier=$id;}
 protected function task($item){return false;}
 protected function get_queue_identifiers(){return [$this->identifier];}
 public function key(){return $this->get_process_lock_key();}
 public function take(){return $this->lock_process();}
 public function give(){return $this->unlock_process();}
 public function value(){return $this->process_lock_value;}
}
$id='pagesathi_qa_'.wp_generate_uuid4();
$a=new Lease52($id);
$b=new Lease52($id);
$key=$a->key();
$missing=$key.'_other';
$fail=0;
function check52($ok,$msg){global $fail;if(!$ok)$fail++;echo ($ok?'PASS ':'FAIL ').$msg."\n";}
try{
 get_option($missing);
 get_option($key);
 check52(isset(wp_cache_get('notoptions','options')[$key]),'lease absence cached in WordPress');
 check52($a->take()===true,'lease acquired after negative lookup');
 check52(get_option($key)===$a->value(),'WordPress sees active worker lease');
 check52(isset(wp_cache_get('notoptions','options')[$missing]),'unrelated negative cache entry retained');
 check52(!$b->take(),'contender rejected');
 $a->give();
 check52(get_option($key)===false,'released lease disappears');
 check52($b->take()&&get_option($key)===$b->value(),'WordPress sees replacement lease');
 $b->give();
 check52(get_option($key)===false,'replacement released');
}finally{
 $a->give();
 $b->give();
}
exit($fail?1:0);
