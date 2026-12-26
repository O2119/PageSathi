<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
if(getenv('QA59_DEBUG')==='yes'){define('WP_DEBUG',true);define('WP_DEBUG_DISPLAY',false);}
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);
function verify59($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$d=new PageSathi\Modules\DevTools\Deprecation('4.5.31');
$meta=[];$order=[];$notices=[];
$action='pagesathi/qa59/legacy_action';$filter='pagesathi/qa59/legacy_filter';$replacement='pagesathi/qa59/current';
add_action('deprecated_hook_run',function($name,$next,$version,$message)use(&$meta,&$order){
 if(strpos($name,'pagesathi/qa59/')===0){$meta[]=[$name,$next,$version,$message];$order[]='notice';}
},10,4);
add_action('wp_trigger_error_run',function($fn,$message,$level)use(&$notices){if(strpos($message,'pagesathi/qa59/')!==false)$notices[]=$level;},10,3);
$d->do_deprecated_action('pagesathi/qa59/absent',[],'4.5.30');
verify59('v'===$d->apply_deprecated_filter('pagesathi/qa59/absent',['v'],'4.5.30') && !$meta,'unused hooks remain silent and preserve value');
verify59(false===$d->apply_deprecated_filter('pagesathi/qa59/absent',false,'4.5.30'),'scalar fallback');
$observed=[];
add_action($action,function(&$payload,$number)use(&$order,&$observed){$order[]='first';$observed[]=[current_action(),$number];$payload.='B';},5,2);
add_action($action,function($payload)use(&$order,&$observed){$order[]='second';$observed[]=$payload;},20,1);
$value='A';
$d->do_deprecated_action($action,[&$value,37],'4.5.30',$replacement);
verify59('AB'===$value && [[$action,37],'AB']===$observed,'reference and action arguments');
verify59(1===did_action($action) && 0===did_action($replacement),'action dispatch exactly once');
add_filter($filter,function($input,$suffix)use(&$order){$order[]='filter';return $input.$suffix;},10,2);
$result=$d->apply_deprecated_filter($filter,['first'=>'blue','second'=>'!'],'4.5.30',$replacement);
verify59('blue!'===$result && did_filter($filter)===1,'filter positional arguments and return value');
verify59(['first','second','filter']===array_values(array_diff($order,['notice'])),'callback priority preserved');
$single='pagesathi/qa59/single';
add_filter($single,fn($value)=>$value*2);
verify59(12===$d->apply_deprecated_filter($single,6,'4.5.30'),'registered scalar arguments');
$soft=$d->get_settings()['soft_notices'];
verify59(WP_DEBUG===isset($soft[$action],$soft[$filter],$soft[$single]),'PageSathi soft notice policy');
echo 'Core deprecations '.count($meta).', debug notices '.count($notices)."\n";
if(getenv('QA59_NATIVE')==='yes'){
 verify59([[$action,$replacement,'4.5.30',''],[$filter,$replacement,'4.5.30',''],[$single,'','4.5.30','']]===$meta,'native metadata and exact hook names');
 verify59(['notice','first','second','notice','filter','notice']===$order,'one native event before each dispatch');
 verify59(count($notices)===(WP_DEBUG?3:0),'WordPress debug diagnostics');
}

