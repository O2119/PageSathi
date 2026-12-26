<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
if(getenv('QA60_SQLITE')==='yes')define('DB_FILE','.ht.qa60.sqlite');
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
if(getenv('QA60_SQLITE')==='yes' && basename(FQDB)!==DB_FILE)exit(4);
require_once ABSPATH.'wp-admin/includes/admin.php';
$worker=new class extends PageSathi\Core\Base\Background_Task {
 public function __construct(){$this->identifier='pagesathi_1_probe61_'.wp_generate_uuid4();}
 protected function get_queue_identifiers(){return [$this->identifier];}
 public function acquire(){return $this->lock_process();}
 public function release(){return $this->unlock_process();}
 public function key(){return $this->get_process_lock_key();}
 public function label(){return $this->identifier;}
 protected function task($item){return false;}
};
function verify61($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
if(!defined('FQDB')||basename(FQDB)!=='.ht.qa60.sqlite')exit(3);
$path=FQDB.'.pagesathi-queue.lock';
$other=new SplFileObject($path,'c');
verify61($other->flock(LOCK_EX|LOCK_NB),'second writer holds guard');
$start=microtime(true);
verify61(!$worker->acquire() && microtime(true)-$start<2,'busy writer defers worker within bounded time');
verify61(false===get_option($worker->key()) && !get_site_transient($worker->label().'_process_lock'),'contention leaves no lease or transient');
$other->flock(LOCK_UN);
try{
 verify61($worker->acquire(),'worker resumes after guard released');
 verify61((bool)get_site_transient($worker->label().'_process_lock'),'transient published before running callback');
 verify61($other->flock(LOCK_EX|LOCK_NB),'guard not held while processing');
 $other->flock(LOCK_UN);
}finally{$worker->release();}
verify61(false===get_option($worker->key()) && !get_site_transient($worker->label().'_process_lock'),'release clears persistent and compatibility locks');
verify61(filesize($path)===0,'guard contains no job data');

