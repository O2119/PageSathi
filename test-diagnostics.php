<?php
namespace PageSathi { class Plugin { public static $instance; } }
namespace PageSathi\Modules\Components {
 class Components_Access_Controller { public static function can_delete(){return true;} }
}
namespace {
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
define('WP_DEBUG',true);
define('WP_DEBUG_LOG',true);
define('WP_DEBUG_DISPLAY',false);
define('FIXTURE','private-fixture-784');
function do_action(...$args){$GLOBALS['qa_events'][]=$args;}
function verify_safe($ok){if(!$ok)throw new LogicException('Check failed on line '.debug_backtrace()[0]['line']);}
function __($message,$domain){return $message;}
function get_current_user_id(){return 1;}
function get_post($id){throw new RuntimeException(FIXTURE);}
function delete_post_meta(...$args){throw new RuntimeException(FIXTURE);}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error {
 public $code,$message,$data;
 function __construct($code,$message,$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;}
 function get_error_message(){return $this->message;}
}
class WP_REST_Request {function get_param($key){return 'componentIds'===$key?[4]:'draft';}}
class WP_CLI_Command {}
class WP_CLI {
 static function error($message){throw new RuntimeException($message);}
 static function success($message){throw new LogicException('Expected an import failure');}
}
class StubServices {
 public $entries=[];
 function error($message,$context){$this->entries[]=[$message,$context];}
 function archive($ids,$status){throw new RuntimeException(FIXTURE);}
 function get_source($name){return $this;}
 function import_template($name,$path){return 'ok.json'===$name?true:new WP_Error('fixture',FIXTURE);}
}
$root=__DIR__.'/pagesathi/';
require $root.'core/utils/api/error-builder.php';
require $root.'modules/components/document-lock-manager.php';
require $root.'modules/components/components-rest-api.php';
require $root.'modules/atomic-widgets/logger/logger.php';
require $root.'modules/wp-cli/library.php';
$services=new StubServices();
PageSathi\Plugin::$instance=(object)['logger'=>$services,'templates_manager'=>$services];
$tmp=sys_get_temp_dir().'/pagesathi-qa-'.bin2hex(random_bytes(10));
if(!mkdir($tmp,0700))throw new RuntimeException('Temporary directory unavailable');
$previous=ini_set('error_log',$tmp.'/trace.log');
try{
 verify_safe(false!==$previous);
 $doc=new PageSathi\Modules\Components\Document_Lock_Manager();
 verify_safe(false===$doc->lock(42)&&false===$doc->unlock(42));
 $api=new PageSathi\Modules\Components\Components_REST_API();
 $prop=new ReflectionProperty($api,'repository');
 $prop->setAccessible(true);
 $prop->setValue($api,$services);
 $method=new ReflectionMethod($api,'archive_components');
 $method->setAccessible(true);
 $error=$method->invoke($api,new WP_REST_Request());
 verify_safe('archive_failed'===$error->code && 500===$error->data['status'] && []===$error->data['meta']);
 verify_safe(false===strpos(serialize($error),FIXTURE));
 echo "PASS lock failure and archive response exclude exception details\n";
 PageSathi\Modules\AtomicWidgets\Logger\Logger::error(FIXTURE,['payload'=>FIXTURE],true);
 verify_safe([['Atomic widget diagnostic',[]]]===$services->entries);
 PageSathi\Modules\AtomicWidgets\Logger\Logger::warning('Migration failed',['payload'=>FIXTURE]);
 PageSathi\Modules\AtomicWidgets\Logger\Logger::warning(FIXTURE);
 verify_safe(!file_exists($tmp.'/trace.log') || !filesize($tmp.'/trace.log'));
 verify_safe($GLOBALS['qa_events']===[['pagesathi/atomic/diagnostic','warning','Migration failed'],['pagesathi/atomic/diagnostic','warning','Atomic widget diagnostic']]);
 echo "PASS diagnostic hook and database logger exclude arbitrary context without direct file output\n";
 file_put_contents($tmp.'/ok.json','{}');
 file_put_contents($tmp.'/'.FIXTURE.'.json','{}');
 try{(new PageSathi\Modules\WpCli\Library())->import_dir([$tmp]);verify_safe(false);}
 catch(RuntimeException $e){verify_safe('Imported 1 item(s). Failed to import 1 file(s).'===$e->getMessage());}
 echo "PASS partial import reports counts without filenames or provider messages\n";
}finally{
 if(false!==$previous)ini_set('error_log',$previous);
 foreach(['ok.json',FIXTURE.'.json','trace.log'] as $name)if(is_file($tmp.'/'.$name))unlink($tmp.'/'.$name);
 rmdir($tmp);
}
}
