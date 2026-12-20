<?php
if(PHP_SAPI!=='cli')exit;
$ctx=$argv[1]??'browser';
if(!in_array($ctx,['browser','xhr','rest','cli'],true))exit(2);
define('REST_REQUEST',$ctx==='rest');
define('WP_CLI',$ctx==='cli');
function wp_doing_ajax(){return $GLOBALS['ctx']==='xhr';}
function sanitize_key($value){return preg_replace('/[^a-z0-9_\-]/','',strtolower($value));}
require __DIR__.'/test-input.php';
$baseClass=PageSathi\Core\Common\Modules\Connect\Apps\Base_App::class;
$init=new ReflectionMethod($baseClass,'init_auth_mode');
$modeProp=new ReflectionProperty($baseClass,'auth_mode');
$default=in_array($ctx,['xhr','rest'],true)?'xhr':'';
$cases=[null,[],17,false,'','popup','Popup','popup ','popup.','popup/',' popup','xhr','rest','cli','other'];
foreach($cases as $mode){
 $_REQUEST=['mode'=>$mode];
 $app=new Connector();
 $init->setAccessible(true);$modeProp->setAccessible(true);$init->invoke($app);
 $want=($mode==='popup'||($mode==='rest'&&REST_REQUEST)||($mode==='cli'&&WP_CLI))?$mode:$default;
 check($modeProp->getValue($app)===$want);
}
echo "PASS $ctx mode selection, ".count($cases)." cases\n";
if($ctx!=='browser')exit;
$invalid=['-1','+3',' 3','03','3.0',"3\n",'3e1','0x3',(string)PHP_INT_MAX.'0',[],['3'],true,false];
foreach($invalid as $value){
 $_REQUEST=['_nonce'=>'valid','editor_post_id'=>$value];
 try{(new Manager())->handle_ajax_request();check(false);}catch(RuntimeException $e){check($e->getCode()===400);}
}
echo 'PASS '.count($invalid)." malformed top-level IDs rejected\n";
$input=['title'=>"नमस्ते <em>Studio</em> 100% O'Neil", 'lines'=>"A\nB\\C",'options'=>[true,false,null,1]];
$batch=[];
foreach($invalid as $v)$batch[]=['action'=>'save','data'=>['editor_post_id'=>$v]];
$batch[]=['action'=>'not_registered','data'=>[]];
$batch[]=['action'=>'save','data'=>$input];
$_REQUEST=['_nonce'=>'valid','actions'=>addslashes(json_encode($batch))];
try{(new Manager())->handle_ajax_request();check(false);}catch(RuntimeException $e){
 check($e->getCode()===200);
 $results=json_decode($e->getMessage(),true)['data']['responses'];
 check(count($results)===count($batch));
 foreach($invalid as $i=>$v)check($results[$i]['code']===403);
 check($results[count($invalid)]['code']===400);
 check(end($results)['data']===$input);
}
echo "PASS invalid nested IDs, unregistered action and formatted bilingual payload in one batch\n";
