<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
wp_set_current_user(1);
use PageSathi\Modules\GlobalClasses\ImportExportUtils\Import_Utils as Importer;
function ok39($b,$label){if(!$b)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
$dir=sys_get_temp_dir().'/ps39-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))exit(3);
$a=['id'=>'g-1a2b3c4','label'=>'qa-alpha'];
$b=['id'=>'g-1a2b3c5','label'=>'qa-beta'];
$raw=fn($entry)=>wp_json_encode($entry+['type'=>'class','variants'=>[]]);
$prep=new ReflectionMethod(Importer::class,'prepare_replacement');
$prep->setAccessible(true);
$check=fn($order)=>$prep->invoke(null,$dir,$order);
try{
 file_put_contents($dir.'/'.$a['id'].'.json',$raw($a));
 $file=$dir.'/'.$b['id'].'.json';
 ok39(count($check([$a,$b])['failed'])===1,'missing file prevents replacement');
 file_put_contents($file,'{');
 ok39($check([$a,$b])['failed'][0]['error']==='invalid_json','invalid JSON fails preflight');
 file_put_contents($file,$raw($a));
 ok39($check([$b])['failed'][0]['error']==='id_mismatch','mismatched class ID rejected');
 file_put_contents($file,$raw($b));
 ok39(count($check([$a,$a])['failed'])===1,'duplicate entry rejected');
 ok39(count($check([$a,null])['failed'])===1,'malformed order rejected');
 ok39(count($check([['id'=>'../other','label'=>'bad']])['failed'])===1,'class file must be local to import directory');
 $result=$check([$a,$b]);
 ok39(empty($result['failed'])&&array_keys($result['items'])===[$a['id'],$b['id']],'valid styles kept in order');
 file_put_contents($dir.'/order.json',wp_json_encode([$a,$b]));
 file_put_contents($file,'{');
 $transactions=[];
 $watch=function($sql)use(&$transactions){if(in_array(trim($sql),['START TRANSACTION','COMMIT','ROLLBACK'],true))$transactions[]=$sql;return $sql;};
 $kit=PageSathi\Plugin::$instance->kits_manager->get_active_kit();
 ok39($kit instanceof PageSathi\Core\Kits\Documents\Kit,'disposable kit available');
 add_filter('query',$watch);
 try{$result=Importer::import_classes($dir,['conflict_resolution'=>'override-all']);}
 finally{remove_filter('query',$watch);}
 ok39(!$transactions && count($result['failed'])===1 && !$result['created'],'mixed invalid replacement blocked before transaction');
}finally{
 foreach(['order.json',$a['id'].'.json',$b['id'].'.json'] as $name)if(is_file($dir.'/'.$name))unlink($dir.'/'.$name);
 rmdir($dir);
}
