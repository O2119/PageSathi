<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('DB_FILE',getenv('QA68_DB'));
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);

if(defined('FQDB')?basename(FQDB)!==DB_FILE:DB_NAME!=='pschecked68')exit(4);
function check68($ok,$label){echo ($ok?'PASS ':'FAIL ').$label.PHP_EOL;if(!$ok)exit(6);}

class App68 extends \PageSathi\Core\Common\Modules\Connect\Apps\Base_App {
 public $connected=true;
 public $mock;
 public $target='https://example.org/?a=1&b=2';
 public $source;
 function __construct(){$this->set_auth_mode('popup');}
 protected function update_settings(){}
 protected function get_slug(){return 'qa68';}
 public function get_title(){return 'A & <b>Test</b>';}
 function get($key,$default_value=null){return $this->mock;}
 function is_connected(){return $this->connected;}
 function get_admin_url($action,$params=[]){return $this->target;}
 protected function get_app_info(){return [['label'=>'<b>Label</b>','value'=>1],['label'=>'Empty label','value'=>0]];}
 function render(){ob_start();$this->render_admin_widget();return ob_get_clean();}
 function id(){parse_str(parse_url($this->get_auth_redirect_uri(),PHP_URL_QUERY),$args);return $args['callback_id']??null;}
 protected function get_popup_success_event_data(){return ['title'=>"A&B </script>"]; }
 function popup(){ $this->print_popup_close_script($this->target); }
 protected function request($action,$request_body=[],$as_array=false){$this->source=$request_body['source'];return (object)['client_id'=>'qa','auth_secret'=>'fixture'];}
 function client(){ $this->set_client_id();return $this->source; }
}
$o=new App68;
$_GET=['action'=>'authorize','app'=>'qa68','nonce'=>wp_create_nonce('qa68authorize')];
$_REQUEST=$_GET+['callback_id'=>'cb42'];
if(getenv('QA68_POPUP')==='yes')$o->popup();
set_error_handler(function($severity,$message){throw new Exception($message);},E_WARNING|E_NOTICE);
function case68($title,$check){
 try{$ok=$check();}catch(Throwable $e){$ok=false;while(ob_get_level())ob_end_clean();}
 echo ($ok?'PASS ':'FAIL ').$title.PHP_EOL;
}
$o->mock=(object)['email'=>'a&b@example.org'];
case68('plain title',fn()=>str_contains($o->render(),'A &amp; &lt;b&gt;Test&lt;/b&gt;'));
case68('plain label',fn()=>str_contains($o->render(),'&lt;b&gt;Label&lt;/b&gt;'));
case68('email retained and escaped',fn()=>str_contains($o->render(),'<strong>a&amp;b@example.org</strong>'));
case68('Disconnect link',fn()=>str_contains(html_entity_decode($o->render()),'href="'.$o->target.'">Disconnect'));
case68('status colors',fn()=>str_contains($o->render(),'green">Exist')&&str_contains($o->render(),'red">Empty'));
$o->target='unsupported:example';
case68('reject invalid disconnect URL',fn()=>!str_contains($o->render(),$o->target));
$o->target='https://example.org/';
$o->mock=null;
case68('missing user',fn()=>str_contains($o->render(),'Disconnect'));
$o->mock=(object)['email'=>[]];
case68('malformed email',fn()=>str_contains($o->render(),'Disconnect'));
$o->connected=false;
case68('disconnected',fn()=>str_contains($o->render(),'Not Connected'));
case68('signed callback',fn()=>$o->id()==='cb42');
$_REQUEST['callback_id']='qa.a:1-test';
case68('extension callback',fn()=>$o->id()==='qa.a:1-test');
$_REQUEST['callback_id']=['bad'];
case68('array callback',fn()=>$o->id()==='');
$_REQUEST['callback_id']='one two';
case68('multiple events rejected',fn()=>$o->id()==='');
$_REQUEST['callback_id']=str_repeat('a',192);
case68('oversize callback',fn()=>$o->id()==='');
$_REQUEST['callback_id']='cb7';
$_GET['nonce']=wp_create_nonce('qa68disconnect');
case68('nonce for wrong action',fn()=>$o->id()==='');
$_GET['nonce']=[];
case68('malformed nonce',fn()=>$o->id()==='');
unset($_GET['nonce']);
case68('missing nonce',fn()=>$o->id()==='');
$_REQUEST['source']='editor';
case68('source forwarded',fn()=>$o->client()==='editor');
$_REQUEST['source']=['bad'];
case68('invalid source rejected',fn()=>$o->client()==='');
restore_error_handler();
echo "COMPLETE\n";
