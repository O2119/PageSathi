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
use PageSathi\Core\Frontend\Render_Mode_Manager as RM;
use PageSathi\Core\Frontend\RenderModes\Render_Mode_Normal as Normal;
class QA58Mode extends Normal {
 public static function get_name(){return 'custom:Cards/v2';}
 public function prepare_render(){}
}
class QA58Template extends QA58Mode {
 public static function get_name(){return 'cloud-template-preview';}
}
add_action('pagesathi/frontend/render_mode/register',function($manager){$manager->register_render_mode(QA58Mode::class)->register_render_mode(QA58Template::class);},PHP_INT_MAX);
add_filter('wp_die_handler',function(){return function($msg,$title,$args){throw new RuntimeException('denied',(int)$args['response']);};});
$nonce=wp_create_nonce(RM::get_nonce_action(72));
$valid=['post_id'=>'72','render_mode_nonce'=>$nonce,'render_mode'=>QA58Mode::get_name()];
$template=['template_id'=>'72','render_mode_nonce'=>$nonce,'render_mode'=>QA58Template::get_name()];
$failed=0;
function check58($name,$input,$expect,$id=0){
 global $failed;
 $_GET=wp_slash($input);
 set_error_handler(function($n,$m){throw new ErrorException($m,0,$n);},E_WARNING|E_NOTICE);
 try{
  $mode=(new RM())->get_current();
  $pass=get_class($mode)===$expect && (new ReflectionProperty(Normal::class,'post_id'))->getValue($mode)===$id;
 }catch(Throwable $ex){$pass=$expect==='denied'&&$ex->getCode()===403&&$ex->getMessage()==='denied';}
 finally{restore_error_handler();}
 echo ($pass?'PASS ':'FAIL ').$name."\n";
 if(!$pass)++$failed;
}
check58('no arguments',[],Normal::class);
check58('registered extension',$valid,QA58Mode::class,72);
check58('cloud template dispatch with test renderer',$template,QA58Template::class,72);
check58('unregistered mode',['render_mode'=>'unknown']+$valid,Normal::class,72);
check58('nonce bound to post',['post_id'=>'73']+$valid,Normal::class,73);
check58('wrong template nonce',['template_id'=>'73']+$template,'denied');
check58('array template nonce',['render_mode_nonce'=>['invalid']]+$template,'denied');
check58('array mode',['render_mode'=>['custom']]+$valid,Normal::class,72);
check58('array nonce',['render_mode_nonce'=>['invalid']]+$valid,Normal::class,72);
foreach([['72'],'-72','72x','+72',' 72','72.5','72'.chr(0),'99999999999999999999999999'] as $i=>$bad){
 check58('reject malformed post '.$i,['post_id'=>$bad]+$valid,Normal::class);
 check58('reject malformed template '.$i,['template_id'=>$bad]+$template,Normal::class);
}
$_GET=[];
exit($failed?1:0);
