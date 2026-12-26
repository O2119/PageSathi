<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
wp_set_current_user(1);
function test50($b,$msg){if(!$b)throw new RuntimeException('FAIL '.$msg);echo "PASS $msg\n";}
$bugs=[];
$seen=[];
$worker=new class extends PageSathi\Core\Base\BackgroundProcess\WP_Async_Request{
 public function __construct(){$this->identifier='pagesathi_callback_test';}
 protected function handle(){}
 protected function get_query_url(){return 'https://qa.invalid/admin-ajax.php';}
 protected function get_query_args(){return ['action'=>$this->identifier,'test'=>'value'];}
};
$http=function($response,$args,$url)use(&$seen){$seen['posted']=[$url,$args['sslverify']];return ['headers'=>[],'body'=>'','response'=>['code'=>200,'message'=>'OK']];};
$one=function($v)use(&$seen){$seen['one']=$v;return $v;};
$two=function($v,$url)use(&$seen){$seen['two']=[$url,$v];return $v;};
add_filter('pre_http_request',$http,PHP_INT_MAX,3);
add_filter('https_local_ssl_verify',$one);
add_filter('https_local_ssl_verify',$two,11,2);
try{
 $worker->dispatch();
 test50(true===$seen['one'],'legacy TLS filter sees secure default');
 test50($seen['two']===$seen['posted']&&true===$seen['posted'][1]&&str_contains($seen['posted'][0],'test=value'),'TLS filter receives exact transport URL');
}catch(ArgumentCountError $e){$bugs[]='missing URL';}
finally{remove_filter('https_local_ssl_verify',$one);remove_filter('https_local_ssl_verify',$two,11);remove_filter('pre_http_request',$http,PHP_INT_MAX);}
require_once WP_PLUGIN_DIR.'/pagesathi/includes/widgets/text-editor.php';
require_once WP_PLUGIN_DIR.'/pagesathi/includes/widgets/wordpress.php';
$widget=new class extends PageSathi\Widget_Text_Editor{
 public function __construct(){}
 public function get_id(){return 'qa50';}
 protected function get_init_settings(){return ['qa'=>'text'];}
 public function text(){return $this->parse_text_editor('start');}
};
$short=function($v,$s){return $v.' '.$s['qa'];};
$full=function($v,$s,WP_Widget $w)use(&$seen){$seen['ctx']=$w;return $v.' end';};
add_filter('widget_text',$short,8,2);add_filter('widget_text',$full,9,3);
try{
 test50('start text end'===$widget->text(),'legacy and three-argument widget_text filters run in order');
 test50($seen['ctx'] instanceof WP_Widget_Text && $seen['ctx']->id_base==='text','standalone text widget context supplied');
}catch(ArgumentCountError $e){$bugs[]='missing text widget';}
finally{remove_filter('widget_text',$short,8);remove_filter('widget_text',$full,9);}
$wpWidget=new class extends WP_Widget{
 public function __construct(){parent::__construct('qa50','QA');}
 public function form($data){echo 'fixture';return 'noform';}
};
$form=new class($wpWidget) extends PageSathi\Widget_WordPress{
 private $original;
 public function __construct($w){$this->original=$w;}
 public function get_widget_instance(){return $this->original;}
 public function get_id(){return 'qa50';}
 protected function get_init_settings(){return ['wp'=>['label'=>'qa50']];}
};
$listener=function(&$widget,&$result,$data)use(&$seen){$seen['form']=[$widget,$result,$data];$result=null;echo ' extension';};
add_action('in_widget_form',$listener,10,3);
set_error_handler(function($severity,$message){if(str_contains($message,'reference'))throw new ErrorException($message);return false;});
$level=ob_get_level();
try{
 $html=$form->get_form();
 test50($seen['form']===[$wpWidget,'noform',['label'=>'qa50']],'in_widget_form receives object, return value and settings');
 test50(str_contains($html,'fixture extension'),'widget extension output preserved');
}catch(ErrorException $e){$bugs[]='missing form references';}
finally{while(ob_get_level()>$level)ob_end_clean();restore_error_handler();remove_action('in_widget_form',$listener);}
if($bugs){echo 'FAIL '.implode(', ',$bugs)."\n";exit(1);}

