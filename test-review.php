<?php
if ( PHP_SAPI !== 'cli' || getenv('PAGESATHI_QA') !== 'disposable' ) exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if (home_url()!=='http://127.0.0.1:18550')exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);
function verify32($b,$n){if(!$b)throw new RuntimeException($n);echo "PASS $n\n";}
$plugin=WP_PLUGIN_DIR.'/pagesathi/';
require_once $plugin.'modules/safe-mode/mu-plugin/pagesathi-safe-mode.php';
$safe=new PageSathi_Safe_Mode();
$_GET=['page'=>'wc-admin','path'=>'/product/45','action'=>'pagesathi','pagesathi-preview'=>'12'];
$_REQUEST=['pagesathi-mode'=>'safe'];
verify32($safe->is_requested() && $safe->is_editor() && $safe->is_editor_preview(),'safe mode valid selectors');
verify32(\PageSathi\Modules\WcProductEditor\Module::is_new_woocommerce_product_editor_page(),'WooCommerce product path');
$_GET=['page'=>'wc-admin','path'=>['/product/4'],'action'=>['pagesathi'],'pagesathi-preview'=>['12']];
$_REQUEST=['pagesathi-mode'=>['safe']];
verify32(!$safe->is_requested()&&!$safe->is_editor()&&!$safe->is_editor_preview(),'safe mode rejects arrays');
verify32(!\PageSathi\Modules\WcProductEditor\Module::is_new_woocommerce_product_editor_page(),'malformed product path rejected');
$_GET=$_REQUEST=[];
$report=(new ReflectionClass(\PageSathi\Modules\System_Info\Reporters\Server::class))->newInstanceWithoutConstructor();
verify32(!empty($report->get_mysql_version()['value']),'server reports driver version');
$id=wp_insert_post(['post_type'=>'page','post_title'=>'QA original','post_status'=>'publish']);
verify32($id>0,'created page');
try{
 $field=new \PageSathi\Modules\SiteNavigation\Rest_Fields\Page_User_Can();
 $field->register_rest_field();
 $req=new WP_REST_Request('GET','/wp/v2/pages/'.$id);
 $req->set_param('_fields','user_can');
 $data=rest_do_request($req)->get_data();
 verify32(!empty($data['user_can']['edit'])&&!empty($data['user_can']['delete']),'REST edit and delete flags even when id omitted');
 wp_set_current_user(0);
 $req->set_param('_fields',['user_can']);
 $data=rest_do_request($req)->get_data();
 verify32(isset($data['user_can']) && !$data['user_can']['edit']&&!$data['user_can']['delete'],'guest denied editor flags');
 wp_set_current_user(1);
 $req=new WP_REST_Request('GET','/wp/v2/pages/'.$id);
 verify32(!isset(rest_do_request($req)->get_data()['user_can']),'no field leakage across requests');
 add_post_meta($id,'_elementor_version','0.1');
 add_post_meta($id,'_elementor_version','0.1');
 $method=new ReflectionMethod(\PageSathi\Core\Upgrade\Upgrades::class,'legacy_version_ids');
 $method->setAccessible(true);
 verify32(count(array_keys(array_map('intval',$method->invoke(null,'0.1')),$id,true))===1,'legacy version duplicate rows processed once');
 if(strpos(get_class($GLOBALS['wpdb']),'SQLite')===false && !defined('DB_ENGINE')){
  $rid=wp_insert_post(['post_type'=>'revision','post_title'=>'Auto Save 2020-11-10 14:20','post_parent'=>$id,'post_status'=>'inherit']);
  add_metadata('post',$rid,'_pagesathi_data','[]');
  \PageSathi\Core\Upgrade\Upgrades::_v_2_0_1();
  verify32(get_post($rid)->post_title==='QA original','legacy autosave title repair');
  wp_delete_post($rid,true);
 }
} finally {wp_delete_post($id,true);}
class QA32Lease extends \PageSathi\Core\Base\Background_Task{
 public function __construct(){$this->identifier='pagesathi_test32';}
 protected function get_queue_identifiers(){return [$this->identifier];}
 public function acquire(){return $this->lock_process();}
 public function release(){$this->unlock_process();}
 public function key(){return $this->get_process_lock_key();}
}
$x=new QA32Lease();$y=new QA32Lease();
try{
 verify32($x->acquire()&&!$y->acquire(),'concurrent owner denied');
 delete_site_transient('pagesathi_test32_process_lock');
 verify32(!$y->acquire(),'database lease survives transient eviction');
 update_option($x->key(),wp_json_encode(['owner'=>'expired','expires'=>1]));
 verify32($y->acquire(),'expired lease recovered');
 $x->release();
 verify32(!$x->acquire(),'stale owner cannot release successor');
 $y->release();
 verify32($x->acquire(),'unlock permits reacquisition');
}finally{$x->release();$y->release();delete_option($x->key());delete_site_transient('pagesathi_test32_process_lock');}
