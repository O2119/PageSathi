<?php
// Only run in an isolated disposable WP installation. See MIGRATION.md.
if ( 'cli' !== PHP_SAPI || 'disposable' !== getenv('PAGESATHI_QA') || !is_file(getcwd().'/wp-load.php') ) exit(2);
$step=$argv[1]??'';
if(!in_array($step,['seed','preview','apply','rollback','verify','stale'],true))exit(2);
$_SERVER['HTTP_HOST']='127.0.0.1:18550';
$_SERVER['REQUEST_URI']='/';
$_SERVER['REQUEST_METHOD']='GET';
require getcwd().'/wp-load.php';
if ('http://127.0.0.1:18550' !== home_url()) exit(2);
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);
function ok($bool,$s){if(!$bool)throw new Exception($s);echo "$s OK\n";}
$id=(int)get_option('qa_id');
$draft=(int)get_option('qa_draft');
function flags($id,$want){
 ok(\PageSathi\Plugin::$instance->documents->get($id)->is_built_with_pagesathi()===$want,'PageSathi flag');
 ok((bool)\Elementor\Plugin::$instance->documents->get($id)->is_built_with_elementor()!==$want,'Elementor flag');
}
if('seed'===$step){
 $id=wp_insert_post(['post_type'=>'page','post_title'=>'Migration sample','post_status'=>'publish','post_content'=>'Plain fallback']);
 $json='[{"id":"aba12dc","elType":"container","settings":[],"elements":[{"id":"ac21de4","elType":"widget","widgetType":"heading","settings":{"title":"A sample heading","title_color":"#256348","align_mobile":"center"},"elements":[]}]}]';
 update_post_meta($id,'_elementor_data',wp_slash($json));
 update_post_meta($id,'_elementor_edit_mode','builder');
 update_post_meta($id,'_elementor_version','4.4.1');
 update_post_meta($id,'_elementor_page_settings',['hide_title'=>'yes']);
 update_option('qa_id',$id);
 update_option('qa_orig',get_post_meta($id));
 echo "$id\n";exit;
}
echo PAGESATHI_VERSION.' '.get_option('pagesathi_builder_policy')."\n";
if('preview'===$step){
 flags($id,false);
 ok(!get_post_meta($id,'_pagesathi_data',true),'no borrowed data');
 ok(get_option('elementor_active_kit')!==get_option('pagesathi_active_kit'),'separate kits');
 $raw=get_post_meta($id,'_elementor_data',true);
 update_post_meta($id,'_elementor_data',str_replace('heading','unknown-widget',$raw));
 ok(in_array('unknown-widget',PageSathi_Migration::report($id)[1],true),'unsupported blocked');
 update_post_meta($id,'_elementor_data',$raw);
 ok(PageSathi_Migration::report($id)===[1,[]],'report');
 wp_set_current_user(0);ok(!PageSathi_Migration::allowed($id),'visitor blocked');wp_set_current_user(1);
}
if('apply'===$step){
 flags($id,false);flags($draft,true);
 foreach(get_option('qa_orig') as $k=>$v)ok($v===get_post_meta($id)[$k],"unchanged $k");
 $_GET=['source'=>$id,'draft'=>$draft];
 ob_start();PageSathi_Migration::screen();$html=ob_get_clean();
 ok(substr_count($html,'<iframe')===3 && str_contains($html,'Switch this page'),'preview controls');
 $out=\PageSathi\Plugin::$instance->frontend->get_builder_content_for_display($draft);
 ok(str_contains($out,'A sample heading'),'draft render');
}
if('rollback'===$step){
 flags($id,true);
 $out=\PageSathi\Plugin::$instance->frontend->get_builder_content_for_display($id);
 ok(str_contains($out,'A sample heading'),'published render');
}
if('verify'===$step){
 flags($id,false);
 foreach(get_option('qa_orig') as $k=>$v)ok($v===get_post_meta($id)[$k],"restore $k");
 ok(!get_post_meta($id,'_pagesathi_switch_backup',true),'rollback complete');
 ok(str_contains(\Elementor\Plugin::$instance->frontend->get_builder_content_for_display($id),'A sample heading'),'original render');
 exit;
}
if('stale'===$step){
 update_post_meta($id,'_elementor_page_settings',['hide_title'=>'no']);
 add_filter('wp_die_handler',function(){return function(){
  global $id;
  ok(!metadata_exists('post',$id,'_pagesathi_edit_mode'),'stale preview blocked');
  exit;
 };});
 $step='apply';
}
$draft='apply'===$step?$draft:0;
$_POST=['source'=>$id,'step'=>$step,'draft'=>$draft,'reviewed'=>1,'_wpnonce'=>wp_create_nonce("pagesathi_switch_{$step}_{$id}_{$draft}")];
$_REQUEST=$_POST;
add_filter('wp_redirect',function($url){parse_str(parse_url($url,PHP_URL_QUERY),$args);update_option('qa_draft',$args['draft']);echo "redirect OK\n";return false;});
PageSathi_Migration::handle();
