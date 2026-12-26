<?php
namespace PageSathi\Core\Base { class Module {} }
namespace PageSathi\Core\Utils { class Exceptions { const BAD_REQUEST=400, UNAUTHORIZED=401, FORBIDDEN=403; } }
namespace PageSathi { class Utils { static function get_super_global_value($a,$k){return $a[$k]??null;} } }
namespace {
if(PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
$base=__DIR__.'/pagesathi/core/common/modules/';
function add_filter(...$args){}
require __DIR__.'/pagesathi/includes/pagesathi-admin-slugs.php';
require $base.'ajax/module.php';
require $base.'connect/apps/base-app.php';
function add_action(...$args){}
function absint($s){return abs((int)$s);}
function sanitize_text_field($s){return trim($s);}
function wp_verify_nonce($nonce,$action){return $nonce==='valid' && in_array($action,['pagesathi_ajax','testget_token'],true);}
function current_user_can($cap,$id){return $cap==='edit_post' && $id===3;}
function did_action($tag){return true;}
function do_action($tag,$module){$module->register_ajax_action('save',function($data){return $data;});}
function wp_unslash($s){return is_string($s)?stripslashes($s):$s;}
function esc_html__($s,$domain){return $s;}
function wp_send_json_error($a,$code){throw new RuntimeException('rejected',$code);}
function wp_json_encode($a){throw new RuntimeException(json_encode($a),200);}
function check($ok){if(!$ok) throw new LogicException('Failed at '.debug_backtrace()[0]['line']);}
class Manager extends PageSathi\Core\Common\Modules\Ajax\Module {

}
define('MINUTE_IN_SECONDS',60);
$uid=1;$blog=1;$session='one';$write=true;$remove=true;$cache=[];
function get_current_user_id(){return $GLOBALS['uid'];}
function get_current_blog_id(){return $GLOBALS['blog'];}
function wp_get_session_token(){return $GLOBALS['session'];}
function set_transient($key,$value,$ttl){
 check($ttl===600 && strlen($key)<172);
 if(!$GLOBALS['write'])return false;
 $GLOBALS['cache'][$key]=$value;
 return true;
}
function get_transient($key){return $GLOBALS['cache'][$key]??false;}
function delete_transient($key){
 if(!$GLOBALS['remove']||!isset($GLOBALS['cache'][$key]))return false;
 unset($GLOBALS['cache'][$key]);return true;
}
function is_wp_error($value){return $value instanceof Exception;}
class Connector extends PageSathi\Core\Common\Modules\Connect\Apps\Base_App {
 public $name='test',$client=0,$calls=[],$saved=[],$result;
 function __construct(){}
 protected function get_slug(){return $this->name;}
 protected function update_settings(){}
 function is_connected(){return false;}
 function get_admin_url($action,$params=[]){return 'https://example.invalid/';}
 protected function set($key,$value=null){$this->saved[]=$key;}
 function begin(){$this->set_client_id();return $this->set_request_state();}
 protected function request($action,$request_body=[],$as_array=false){
  if($action==='get_app_token_from_cli_token')return (object)['code'=>'valid-code'];
  if($action==='get_client_id')return (object)['client_id'=>++$this->client,'auth_secret'=>'fixture'];
  check($action==='get_token' && $request_body['code']==='valid-code');
  $this->calls[]=$request_body['client_id'];
  return $this->result;
 }
 protected function add_notice($content,$type='success'){}
 protected function redirect_to_admin_page($url=''){}
 function exchange($state,$code='valid-code'){
  $_GET=$_REQUEST=compact('state','code')+['nonce'=>'valid'];
  $this->action_get_token();
 }
}
function esc_attr($s){return $s;}
set_error_handler(function($n,$s){throw new LogicException($s);});
$app=new Connector();
$a=$app->begin();$b=$app->begin();check($a!==$b && count($cache)===2);
foreach([null,'',[],false,'invalid'] as $nonce){
 $_GET=$_REQUEST=['state'=>$a,'code'=>'valid-code','nonce'=>$nonce];
 $app->action_get_token();
}
check(!$app->calls && count($cache)===2);
echo "PASS missing or invalid callback nonce leaves state unused\n";
foreach(['',null,'token',[],str_repeat('a',32),$a."\n"] as $bad)$app->exchange($bad);
foreach(['',null,[],false,"a\tb",' '] as $bad)$app->exchange($a,$bad);
$uid=2;$app->exchange($a);$uid=1;
$blog=2;$app->exchange($a);$blog=1;
$session='two';$app->exchange($a);$session='one';
$app->name='other';$app->exchange($a);$app->name='test';
$app->set_auth_mode('popup');$app->exchange($a);$app->set_auth_mode('');
$remove=false;$app->exchange($a);$remove=true;
check(!$app->calls && count($cache)===2);
$app->result=(object)['access_token'=>'fixture','state'=>'ignored','auth_secret'=>'ignored'];
$app->exchange($a);$app->exchange($a);
check($app->calls===[1] && $app->saved===[['access_token'=>'fixture','client_id'=>1]]);
$app->result=new Exception();$app->exchange($b);$app->exchange($b);
check($app->calls===[1,2] && count($app->saved)===1 && !$cache);
$app->result=(object)[];$app->exchange($app->begin());
check(count($app->saved)===1);
$c=$app->begin();$cache[array_key_first($cache)]['expires']=time()-1;
$app->exchange($c);check(count($app->calls)===3);
$write=false;check(false===$app->begin());$write=true;
$uid=0;check(false===$app->begin());$uid=1;
foreach(['cli','rest'] as $mode){
 $internal=new Connector();
 $internal->set_auth_mode($mode);
 $internal->result=(object)['access_token'=>'fixture'];
 $state=$internal->begin();
 $_GET=$_REQUEST=['state'=>$state,'code'=>'valid-code','nonce'=>'valid'];
 $internal->action_get_token();
 check(!$internal->calls);
 $_GET=$_REQUEST=[];
 $internal->get_app_token_from_cli_token('local-fixture');
 check(!$_REQUEST);
 $internal->action_get_token();
 $internal->action_get_token();
 check($internal->calls===[1] && count($internal->saved)===1);
 echo "PASS isolated single-use $mode exchange without global code fields\n";
}
echo "PASS separate client IDs, user, site, session, app, mode, expiry, replay, error responses and storage failures\n";
foreach([[], 'bad json','null','3'] as $bad){
 $_REQUEST=['_nonce'=>'valid','actions'=>$bad];
 try{(new Manager())->handle_ajax_request();check(false);}catch(RuntimeException $e){check($e->getCode()===400);}
}
$data=['title'=>"Sam's <em>title</em>",'nested'=>[2,3]];
foreach([[[],401],[['_nonce'=>[]],401],[['_nonce'=>'valid','editor_post_id'=>[]],400],[['_nonce'=>'valid','editor_post_id'=>'-3'],400],[['_nonce'=>'valid','editor_post_id'=>'7'],403]] as [$input,$status]){
 $_REQUEST=$input;
 try{(new Manager())->handle_ajax_request();check(false);}catch(RuntimeException $e){check($e->getCode()===$status);}
}
$_REQUEST=['_nonce'=>'valid', 'actions'=>addslashes(json_encode([
 ['action'=>[]], ['action'=>'save','data'=>1], false, ['action'=>'save','data'=>$data],['action'=>'save','data'=>['editor_post_id'=>7]],['action'=>'save','data'=>['editor_post_id'=>'3']],['action'=>'save','data'=>null],['action'=>'save','data'=>['editor_post_id'=>null]]
]))];
try{(new Manager())->handle_ajax_request();check(false);}catch(RuntimeException $e){
 check($e->getCode()===200);
 $r=json_decode($e->getMessage(),true)['data']['responses'];
 check($r[7]['code']===403);
 foreach([0,1,2,6] as $k) check($r[$k]['code']===400);
 check($r[4]['code']===403 && $r[5]['data']['editor_post_id']===3);
 check($r[3]['success'] && $r[3]['data']===$data);
}
echo "PASS nonce and document checks, 4 invalid batches, 4 invalid actions and nested formatted data\n";
}
