<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('DB_FILE',getenv('QA70_DB'));
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);

if(defined('FQDB')?basename(FQDB)!==DB_FILE:DB_NAME!=='pschecked70')exit(4);
function check70($ok,$label){echo ($ok?'PASS ':'FAIL ').$label.PHP_EOL;if(!$ok)exit(6);}

if(!defined('PAGESATHI_VERSION'))exit(5);
add_filter('wp_doing_ajax','__return_true');
class End70 extends Exception{}
add_filter('wp_die_ajax_handler',fn()=>function(){throw new End70;});
function ajax70($fn,$input){
 $_POST=$_REQUEST=wp_slash($input);$_FILES=[];
 ob_start();
 try{$fn();}catch(End70 $e){}catch(Throwable $e){ob_end_clean();throw $e;}
 $response=ob_get_clean();
 return $response===''?null:json_decode($response,true,512,JSON_THROW_ON_ERROR)['success'];
}
$on=new \PageSathi\App\Modules\Onboarding\Module();
$action=null;
foreach($GLOBALS['wp_filter']['admin_init']->callbacks as $group)foreach($group as $hook){
 $f=$hook['function'];
 if($f instanceof Closure&&(new ReflectionFunction($f))->getClosureThis()===$on)$action=$f;
}
check70(is_callable($action),'registered onboarding callback');
$nonce=wp_create_nonce('pagesathi_ajax');
$posted=fn($name,$data,$key=null)=>ajax70($action,['action'=>'pagesathi_'.$name,'_nonce'=>$key??$nonce,'data'=>is_array($data)?wp_json_encode($data):$data]);
$prior=get_option('blogname');
check70(null===$posted('update_site_name',['siteName'=>'Other'],['bad']),'reject malformed nonce');
check70(null===$posted('update_site_name',['siteName'=>'Other'],'wrong'),'reject unrelated nonce');
wp_set_current_user(0);
check70(null===$posted('update_site_name',['siteName'=>'Other'],wp_create_nonce('pagesathi_ajax')),'reject anonymous user with guest nonce');
wp_set_current_user(1);
check70(null===$posted('other_plugin',[]),'ignore unrelated action');
check70(false===$posted('update_site_name','{broken'),'reject invalid JSON');
check70(false===$posted('update_site_name',['siteName'=>['x']]),'reject nested name');
check70(false===$posted('update_site_name',['siteName'=>'  ']),'reject blank name');
check70(get_option('blogname')===$prior,'no rejected name persisted');
$observed='';
add_filter('pagesathi/onboarding/site-name',function($v)use(&$observed){$observed=$v;return $v;});
check70(true===$posted('update_site_name',['siteName'=>'Test मेरी साइट'])&&$observed==='Test मेरी साइट'&&get_option('blogname')===$observed,'Unicode name stored through original filter');
update_option('blogname',$prior);
check70(false===$posted('update_site_logo',['attachmentId'=>-1]),'reject negative ID');
check70(false===$posted('update_site_logo',['attachmentId'=>[1]]),'reject nested ID');
$id=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'Sample','post_status'=>'inherit','guid'=>home_url('/a.png')]);
update_post_meta($id,'_wp_attached_file','a.png');
check70(true===$posted('update_site_logo',['attachmentId'=>(string)$id])&&get_theme_mod('custom_logo')==$id,'accept real attachment record');
check70(false===$posted('upload_site_logo',[]),'reject absent upload');
check70(false===$posted('save_onboarding_features',['features'=>true]),'reject invalid feature shape');
check70(true===$posted('save_onboarding_features',['features'=>['advanced'=>['Forms']]]),'save supported features');
$mgr=new \PageSathi\Modules\ElementManager\Ajax;
$widget=fn($list,$n=null)=>ajax70([$mgr,'ajax_save_disabled_elements'],['widgets'=>$list,'nonce'=>$n??wp_create_nonce('e-element-manager-app')]);
$count=0;
add_action('pagesathi/element_manager/save_disabled_elements',function()use(&$count){$count++;});
check70(false===$widget('[]',['wrong']),'reject invalid widget nonce');
check70(false===$widget(['x']),'reject malformed widget body');
check70(false===$widget('["heading",["text"]]'),'reject nested widget list');
check70(true===$widget('["heading","addon:test"]')&&get_option('pagesathi_disabled_elements')===['heading','addon:test'],'store valid widgets');
check70($count===1,'widget hook fires once');
check70(true===$widget('[]'),'empty list restores widgets');
$logger=new class extends \PageSathi\Core\Logger\Manager{
 public $calls=0;
 public function __construct(){}
 public function get_logger($name=''){return $this;}
 public function log($item,$args=[]){$this->calls++;}
};
$log=fn($data)=>ajax70([$logger,'js_log'],['_nonce'=>$nonce,'data'=>$data]);
check70(false===$log('text'),'reject malformed log');
check70(false===$log([['message'=>'missing fields']]),'reject incomplete log');
check70(true===$log([['message'=>'ok','url'=>'','column'=>'','timestamp'=>time()]])&&$logger->calls===1,'record valid log');
$images=new class extends \PageSathi\Images_Manager{
 public $seen=[];
 function __construct(){}
 public function get_details($id,$size,$is_first_time,$persist_custom_size=true){$this->seen[]=$size;return [];}
};
$imagesFn=fn($items)=>ajax70([$images,'get_images_details'],['_nonce'=>$nonce,'items'=>$items]);
check70(false===$imagesFn('bad'),'reject malformed image list');
$sample=['id'=>$id,'size'=>'full','is_first_time'=>'true'];
check70(true===$imagesFn([null,['size'=>[]],['size'=>'custom_bad']+$sample,$sample,['size'=>'custom_180x90']+$sample])&&$images->seen===['full','custom_180x90'],'skip malformed image rows and retain valid sizes');
$lib=\PageSathi\Plugin::$instance->templates_manager;
$_REQUEST=['_nonce'=>'invalid'];
check70(is_wp_error($lib->direct_import_template()),'deny unsigned direct import');
$_REQUEST=['_nonce'=>$nonce];
$_FILES=['file'=>['name'=>['bad']]];
check70(is_wp_error($lib->direct_import_template()),'deny nested file name');
$_FILES=['file'=>['name'=>'test.json','size'=>11,'error'=>0,'tmp_name'=>'']];
check70(is_wp_error($lib->direct_import_template()),'deny missing upload source');
$feedback=(new ReflectionClass(\PageSathi\Core\Admin\Feedback::class))->newInstanceWithoutConstructor();
$calls=[];
add_filter('pre_http_request',function($pre,$args,$url)use(&$calls){$calls[]=$args['body']??[];return new WP_Error('offline','fixture');},999,3);
$send=fn($fields)=>ajax70([$feedback,'ajax_pagesathi_deactivate_feedback'],$fields+['_wpnonce'=>wp_create_nonce('_pagesathi_deactivate_feedback_nonce')]);
check70(false===$send(['reason_key'=>['bad']]),'reject malformed feedback reason');
check70(false===$send(['reason_key'=>'unknown']),'reject unknown reason');
check70(false===$send(['reason_key'=>'other','reason_other'=>['bad']])&&count($calls)===0,'invalid feedback never leaves site');
check70(true===$send(['reason_key'=>'temporary_deactivation','reason_temporary_deactivation'=>'not asked'])&&end($calls)['feedback']==='','feedback ignores text for a reason without a text field');
check70(true===$send(['reason_key'=>'other','reason_other'=>'My feedback'])&&end($calls)['feedback']==='My feedback','explicit feedback retained in mocked request');

$_GET=$_REQUEST=$_POST=[];
$one=wp_insert_post(['post_type'=>'page','post_title'=>'First page','post_status'=>'draft']);
$two=wp_insert_post(['post_type'=>'page','post_title'=>'Second page','post_status'=>'draft']);
$doc=\PageSathi\Plugin::$instance->documents->get($one);
function preview70($doc,$initial,$token){
 $_POST=['initial_document_id'=>$initial];
 $_REQUEST=['_nonce'=>$token]+$_POST;
 $url=$doc->get_wp_preview_url();
 parse_str(wp_parse_url($url,PHP_URL_QUERY),$parts);
 return $parts['page_id']??($parts['p']??null);
}
check70($one==preview70($doc,$two,'wrong'),'ignore unsigned preview override');
check70($one==preview70($doc,[$two],$nonce),'ignore malformed preview ID');
check70($one==preview70($doc,999999999,$nonce),'ignore missing document');
check70($two==preview70($doc,(string)$two,$nonce),'signed editable document preview');
$admin=(new ReflectionClass(\PageSathi\Core\Common\Modules\Connect\Admin::class))->newInstanceWithoutConstructor();
$manager70=\PageSathi\Plugin::$instance->common->get_component('connect');
$app70=new class{public $calls=0;function action_qa_noop(){$this->calls++;}};
$apps70=new ReflectionProperty($manager70,'apps');
$apps70->setAccessible(true);
$apps70->setValue($manager70,['fixture70'=>$app70]+$manager70->get_apps());
function redirect70($admin,$destination,$valid=true){
 $admin::$url='';
 $_GET=['app'=>'fixture70','action'=>'qa_noop','nonce'=>$valid?wp_create_nonce('fixture70qa_noop'):'invalid','redirect_to'=>$destination];
 try{$admin->on_load_page();}catch(End70 $e){return 'rejected';}
 return $admin::$url;
}
check70('rejected'===redirect70($admin,admin_url(),false),'Connect unsigned redirect denied');
check70(''===redirect70($admin,'https://example.invalid/wp-admin/'),'Connect foreign target refused');
check70(''===redirect70($admin,['bad']),'Connect array input ignored');
check70(admin_url()===redirect70($admin,admin_url()),'Connect signed local destination preserved');
check70($app70->calls===3,'signed action dispatch count');
echo "COMPLETE\n";
