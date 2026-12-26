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
use PageSathi\App\Modules\ImportExport\Module as Kit63;
use PageSathi\Core\Common\Modules\Ajax\Module as Ajax63;
class Stop63 extends Exception {}
class KitProbe63 extends Kit63 {
 public function __construct(){}
 public function upload_kit($file,$referrer,$kit_id=null){throw new Stop63('file:'.$file.':'.$referrer);}
 public function import_kit(string $path,array $settings,bool $split_to_chunks=false):array{throw new Stop63('import:'.$path);}
 public function import_kit_by_runner(string $session_id,string $runner_name):array{throw new Stop63('runner:'.$session_id.':'.$runner_name);}
 public function export_kit(array $settings){throw new Stop63('export:'.$settings['kitInfo']['source']);}
}
$kit=new KitProbe63();
$register=new ReflectionMethod(Kit63::class,'register_actions');
$register->setAccessible(true);
$register->invoke($kit);
$dispatch=null;
foreach($GLOBALS['wp_filter']['admin_init']->callbacks as $callbacks){
 foreach($callbacks as $entry){
  $cb=$entry['function'];
  if($cb instanceof Closure && (new ReflectionFunction($cb))->getClosureThis()===$kit)$dispatch=$cb;
 }
}
if(!$dispatch)throw new RuntimeException('registered callback not found');
add_filter('wp_doing_ajax','__return_true');
add_filter('wp_die_ajax_handler',fn()=>function(){throw new Stop63('reply');});
add_filter('pagesathi/import/kit/result',function($args){throw new Stop63('url:'.$args['file_url']);},-1000);
add_filter('pagesathi/import/kit/result/qa63',function($args){throw new Stop63('source:'.$args['source'].':'.$args['kit_id']);},-1000);
add_filter('pagesathi/import/kit/result/qa_error',fn()=>new WP_Error('kit','offline error'),-1000);
add_filter('pagesathi/import/kit/result/qa_invalid',fn()=>[], -1000);
$failed=0;
function probe63($label,$extra,$expect,$files=[]){
 global $kit,$dispatch,$failed;
 $_POST=wp_slash($extra+['action'=>Kit63::UPLOAD_TRIGGER_KEY,'_nonce'=>wp_create_nonce(Ajax63::NONCE_KEY),'e_kit_library_nonce'=>wp_create_nonce('kit-library-import')]);
 $_FILES=$files;
 $actual='ignored';
 ob_start();
 set_error_handler(function($errno,$msg){throw new ErrorException($msg,0,$errno);},E_WARNING|E_NOTICE);
 try{$dispatch();}catch(Stop63 $e){$actual=$e->getMessage();}catch(Throwable $e){$actual=get_class($e);}
 finally{restore_error_handler();$out=ob_get_clean();}
 if('reply'===$actual){$parsed=json_decode($out,true);$actual=isset($parsed['success'])&&false===$parsed['success']?($parsed['data']??'bad-response'):'bad-response';}
 if($expect!==$actual){$failed++;echo 'FAIL '.$label.' '.substr((string)$actual,0,55)."\n";}else echo 'PASS '.$label."\n";
}
$u='https://download.example.invalid/test.zip?Key=Ab%2B%2F%3D&X=3+4';
probe63('signed URL unchanged',['e_import_file'=>$u],'url:'.$u);
probe63('custom source unchanged',['source'=>'qa63','kit_id'=>'A7'],'source:qa63:A7');
probe63('provider error passed back',['source'=>'qa_error'],'offline error');
probe63('bad provider response',['source'=>'qa_invalid'],'Invalid kit response.');
probe63('local file',['e_import_file'=>''],'file:local-qa:local',['e_import_file'=>['name'=>'local.zip','tmp_name'=>'local-qa','error'=>0]]);
probe63('missing file',[],'Invalid kit upload.');
probe63('upload error',[],'Invalid kit upload.',['e_import_file'=>['name'=>'fail.zip','tmp_name'=>'bad','error'=>UPLOAD_ERR_PARTIAL]]);
probe63('missing library nonce',['e_import_file'=>$u,'e_kit_library_nonce'=>null],'Invalid kit library nonce.');
foreach(['httpx://site.invalid/kit','https://x:y@site.invalid/kit','wrong',['array'], 'ftp://site.invalid'] as $i=>$url)probe63('reject malformed URL '.$i,['e_import_file'=>$url],Kit63::KIT_LIBRARY_ERROR_KEY);
foreach(['_nonce'=>['bad'],'action'=>[Kit63::UPLOAD_TRIGGER_KEY]] as $field=>$v)probe63('reject array '.$field,[$field=>$v,'e_import_file'=>$u],'ignored');
probe63('wrong nonce',['_nonce'=>'invalid','e_import_file'=>$u],'ignored');
probe63('unknown action',['action'=>'unrelated','e_import_file'=>$u],'ignored');
probe63('source array',['source'=>['qa63']],'Invalid kit details.');
probe63('kit id array',['kit_id'=>['abc'],'source'=>'qa63'],'Invalid kit details.');
probe63('invalid JSON',['action'=>Kit63::IMPORT_TRIGGER_KEY,'data'=>'{'],'Invalid kit settings.');
probe63('invalid session',['action'=>Kit63::IMPORT_TRIGGER_KEY,'data'=>'{"session":"../bad"}'],'Invalid kit session.');
probe63('missing runner',['action'=>Kit63::IMPORT_RUNNER_TRIGGER_KEY,'data'=>'{"session":"q-63"}'],'Invalid kit runner.');
probe63('import session',['action'=>Kit63::IMPORT_TRIGGER_KEY,'data'=>'{"session":"kit.123-45"}'],'import:kit.123-45');
probe63('runner',['action'=>Kit63::IMPORT_RUNNER_TRIGGER_KEY,'data'=>'{"session":"kit.123-45","runner":"settings"}'],'runner:kit.123-45:settings');
probe63('export',['action'=>Kit63::EXPORT_TRIGGER_KEY,'data'=>'{"kitInfo":{"source":"local"}}'],'export:local');
wp_set_current_user(0);
probe63('guest denied valid nonce',['e_import_file'=>$u],'ignored');
$_POST=[];$_FILES=[];
exit($failed?1:0);
