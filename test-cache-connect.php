<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable')exit(2);
define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/wp-admin/';
require getcwd().'/wp-load.php';
if(home_url()!=='http://127.0.0.1:18550')exit(2);
wp_set_current_user(1);
use PageSathi\Modules\AtomicWidgets\PropTypeMigrations\Migrations_Cache as C;
use PageSathi\Core\Upgrade\Upgrades as U;
function ok36($b,$label){if(!$b)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
$option='pagesathi_migration_cache_generation';
$old=get_option($option,false);
$prefix='ps36_'.wp_generate_uuid4().'_';
$id=wp_insert_post(['post_type'=>'page','post_title'=>'Fixture 36','post_status'=>'draft'],true);
if(is_wp_error($id)||!$id)exit(3);
$legacy='_elementor_migrations_state_'.substr(md5('widgets'),0,4);
$other=$prefix.'Keep';
try {
 delete_option($option);
 update_post_meta($id,$legacy,C::get_version_fingerprint().':hash');
 ok36(!C::is_migrated($id,'widgets','hash'),'Elementor state cannot skip a PageSathi migration');
 C::mark_as_migrated($id,'widgets','hash');
 C::mark_as_migrated($id,'styles','other');
 ok36(C::is_migrated($id,'widgets','hash')&&!C::is_migrated($id,'widgets','changed'),'original PageSathi cache and manifest checks');
 C::clear_migration_cache($id,'widgets');
 ok36(!C::is_migrated($id,'widgets','hash')&&C::is_migrated($id,'styles','other'),'single invalidation scoped to identifier');
 C::clear_all();
 ok36(!C::is_migrated($id,'styles','other'),'site invalidation');
 C::mark_as_migrated($id,'styles','other');
 ok36(C::is_migrated($id,'styles','other'),'cache works after rotation');
 C::clear_all();
 ok36(!C::is_migrated($id,'styles','other')&&C::get_version_fingerprint().':hash'===get_post_meta($id,$legacy,true),'second invalidation preserves Elementor metadata');
 $m=new ReflectionMethod(U::class,'remove_options_by_prefix');
 $m->setAccessible(true);
 ok36(false===$m->invoke(null,''),'empty prefix rejected');
 for($i=0;$i<202;$i++)add_option($prefix.$i,'x','','no');
 add_option($other,'x','','no');
 add_option(str_replace('_','x',$other),'x','','no');
 ok36(203===$m->invoke(null,$prefix),'two batches cleaned');
 ok36(false===get_option($prefix.'201')&&'x'===get_option(str_replace('_','x',$other)),'option cache evicted and lookalike preserved');
 ok36(0===$m->invoke(null,$prefix),'repeat cleanup does nothing');
} finally {
 for($i=0;$i<202;$i++)delete_option($prefix.$i);
 delete_option($other);delete_option(str_replace('_','x',$other));
 wp_delete_post($id,true);
 if(false===$old)delete_option($option);else update_option($option,$old,false);
}
class Upgrade36 extends PageSathi\Core\Base\DB_Upgrades_Manager{
 public function __construct(){}
 public function get_name(){return 'qa';}
 public function get_action(){return 'qa';}
 public function get_plugin_name(){return 'qa';}
 public function get_plugin_label(){return 'qa';}
 public function get_new_version(){return '9.0';}
 public function get_version_option_name(){return 'qa36';}
 public function get_upgrades_class(){return U::class;}
 public function get_updater_label(){return 'qa';}
 protected function start_run(){}
}
(new Upgrade36())->on_runner_start();
ok36(defined('PAGESATHI_IS_UPGRADING')&&PAGESATHI_IS_UPGRADING,'namespaced upgrade marker');
