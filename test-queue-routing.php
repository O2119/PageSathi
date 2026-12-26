<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
wp_set_current_user(1);
function ok40($b,$msg){if(!$b)throw new RuntimeException('FAIL '.$msg);echo "PASS $msg\n";}
$worker=new class extends \PageSathi\Core\Base\Background_Task {
 public function __construct(){$this->identifier='qa40_'.bin2hex(random_bytes(6));}
 protected function get_queue_identifiers(){return [$this->identifier,$this->identifier.'_old'];}
 protected function task($item){return false;}
 public function name(){return $this->identifier;}
 public function peek(){return $this->get_batch();}
 public function emptyQueue(){return $this->is_queue_empty();}
 public function keysOnly(){return $this->read_batch_rows($this->get_queue_patterns()[0],false,10);}
};
$id=$worker->name();
$a=$id.'_old_batch_a';
$b=$id.'_batch_b';
$c=$id.'_batch_c';
$x=str_replace('_','X',$id).'XbatchXb';
$payload=['a'=>str_repeat('x',65536)];
$extra=function($name)use($b,$c){if($name===$b)add_site_option($c,['new']);};
try{
 ok40($worker->emptyQueue(),'queue starts empty');
 add_site_option($a,['old']);add_site_option($b,$payload);add_site_option($x,['other']);
 ok40(!$worker->emptyQueue()&&$worker->peek()->key===$a,'legacy work first');
 $rows=$worker->keysOnly();
 ok40(count($rows)===1&&$rows[0]->batch_key===$b&&$rows[0]->batch_value===null,'no payload in status and cleanup results');
 $worker->delete($a);
 ok40($worker->peek()->data===$payload,'full payload on consume');
 add_site_option($a,['legacy']);
 add_action('deleted_option',$extra);
 $worker->delete_all_batches();
 remove_action('deleted_option',$extra);
 ok40(false===get_site_option($a)&&false===get_site_option($b),'snapshot removes both queue families');
 ok40(get_site_option($x)===['other'],'LIKE wildcards excluded');
 ok40($worker->peek()->key===$c,'hook-submitted work preserved');
 $worker->delete_all_batches();
 ok40($worker->emptyQueue(),'empty after second cleanup');
}finally{remove_action('deleted_option',$extra);foreach([$a,$b,$c,$x] as $key)delete_site_option($key);}
$editor=PageSathi\Plugin::$instance->editor;
$m=new ReflectionMethod($editor,'is_editor_ajax_request');
$m->setAccessible(true);
$extend=fn($actions)=>array_merge($actions,['custom:act.1','1']);
add_filter('pagesathi/editor/ajax_actions',$extend);
$old=$_REQUEST;
try{
 foreach(['pagesathi','pagesathi_library_direct_actions','custom:act.1','1'] as $action){
  $_REQUEST=['action'=>$action];ok40($m->invoke($editor),'editor route '.$action);
 }
 foreach([true,1,[],['pagesathi'],"pagesathi\n",'pagesathi%','unknown'] as $value){
  $_REQUEST=['action'=>$value];if($m->invoke($editor))throw new RuntimeException('invalid editor action');
 }
 ok40(true,'reject arrays, non-string and malformed actions');
 $_REQUEST=['other'=>'popup','mode'=>'popup'];
 ok40(PageSathi_View_Query::request_choice('other',['popup'])===null,'ignore unrelated fields');
 ok40(PageSathi_View_Query::request_choice('mode',['popup'])==='popup','explicit mode choice');
}finally{$_REQUEST=$old;remove_filter('pagesathi/editor/ajax_actions',$extend);}
