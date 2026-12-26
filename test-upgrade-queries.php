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
use PageSathi\Core\Base\Document;
use PageSathi\Core\Upgrade\Upgrades;
function assert33($ok,$name){if(!$ok)throw new RuntimeException('FAILED '.$name);echo "PASS $name\n";}
class Task33 extends \PageSathi\Core\Base\Background_Task {
 public $offset=0;
 public $size=1;
 public function __construct(){$this->current_item=['iterate_num'=>1];$this->identifier='pagesathi_qa33';}
 public function get_current_offset(){return $this->offset;}
 public function get_limit(){return $this->size;}
 protected function get_queue_identifiers(){return [$this->identifier,'pagesathi_qa33_legacy'];}
 protected function task($item){return false;}
 public function empty_queue(){return $this->is_queue_empty();}
 public function next_batch(){return $this->get_batch();}
}
$t=new Task33();
global $wpdb;
$posts=[];
$keys=['pagesathi_qa33_legacy_batch_abc','pagesathi_qa33_batch_xyz'];
try{
 foreach($keys as $k)delete_site_option($k);
 assert33($t->empty_queue(),'empty queue');
 foreach($keys as $k)update_site_option($k,[$k]);
 foreach($keys as $k){
  $batch=$t->next_batch();
  assert33(!$t->empty_queue()&&$batch->data===[$k]&&$batch->key===$k,'oldest batch including legacy');
  delete_site_option($k);
 }
 assert33($t->empty_queue(),'drained queue');
 $tag='qa33-'.wp_generate_password(8,false);
 $weird="it's a %_ test";
 for($i=0;$i<3;$i++){
  $id=wp_insert_post(['post_type'=>'page','post_title'=>$tag.$i,'post_status'=>'draft']);
  $posts[]=$id;
  $meta=wp_slash(wp_json_encode(['widgetType'=>$tag,'elType'=>$weird]));
  add_post_meta($id,'_pagesathi_data',$meta);
  if(0===$i)add_post_meta($id,'_pagesathi_data',$meta);
 }
 $t->offset=1;
 $actual=$t->query_col(['widgetType',$tag]);
 assert33(!$wpdb->last_error && array_map('intval',$actual)===[$posts[1]],'stable pagination and duplicate metadata');
 assert33((int)$t->get_current_item()['total']===3,'correct total pages');
 assert33(array_map('intval',Upgrades::get_post_ids_by_element_type($t,$weird))===[$posts[1]],'bound quote percent underscore');
 $legacy='SELECT ' . chr(96).'post_id'.chr(96).' FROM '.chr(96).$wpdb->postmeta.chr(96).' WHERE '.chr(96).'meta_key'.chr(96).' = "_pagesathi_data" AND '.chr(96).'meta_value'.chr(96).' LIKE \'%"widgetType":"'.$tag.'"%\';';
 assert33(array_map('intval',$t->query_col($legacy))===[$posts[1]],'Pro widget query compatibility');
 $t->offset=0;
 $t->size=100;
 $a=$posts[0];
 add_post_meta($a,Document::LEGACY_TYPE_META_KEY,'popup');
 add_post_meta($a,Document::PAGE_META_KEY,'border_radius');
 $bt=chr(96);
 $popup="SELECT pm1.post_id FROM {$wpdb->postmeta} AS pm1 LEFT JOIN {$wpdb->postmeta} AS pm2 ON (pm1.post_id = pm2.post_id) WHERE pm1.meta_key = '".Document::LEGACY_TYPE_META_KEY."' AND pm1.meta_value = 'popup' AND pm2.{$bt}meta_key{$bt} = '".Document::PAGE_META_KEY."' AND pm2.{$bt}meta_value{$bt} LIKE '%border_radius%';";
 assert33(in_array($a,$t->query_col($popup)),'Pro popup query compatibility');
 // The fixture may already contain more than one batch of pages.
 $family=[];
 do {
  $part=array_map('intval',$t->query_col(['family','page']));
  if($part && $family && min($part)<=max($family))throw new RuntimeException('overlapping or repeated page batch');
  $family=array_merge($family,$part);
  $t->offset+=count($part);
 }while(count($part)===$t->size);
 $t->offset=0;
 assert33(in_array($a,$family,true)&&!array_diff($posts,$family),'family query across '.count($family).' records');
 $pending=$t->query_col(['untyped','']);
 assert33(!in_array($a,$pending)&&in_array($posts[1],$pending),'missing type selection');
 $later=wp_insert_post(['post_type'=>'page','post_title'=>'later','post_status'=>'draft']);
 $posts[]=$later;
 add_post_meta($later,'_pagesathi_data','{"widgetType":"image"}');
 $t->offset=100;
 assert33(in_array($later,$t->query_col(['untyped',''])),'shrinking set cursor');
 $t->offset=0;
 assert33(in_array($later,$t->query_col(['images',''])),'image widget query');
 foreach(['SELECT 1','SELECT 1; SELECT 2',['other',''],['widgetType',[]],str_replace($tag,"a'b",$legacy)] as $bad){
  try{$t->query_col($bad);throw new RuntimeException('arbitrary query accepted');}catch(InvalidArgumentException $e){assert33(true,'invalid upgrade input rejected');}
 }
 $url='https://example.invalid/'.$tag.'.png';
 $hash=sha1($url);
 $loader=new ReflectionClass(\PageSathi\TemplateLibrary\Classes\Import_Images::class);
 $get=$loader->getMethod('get_saved_image');$get->setAccessible(true);
 $find=fn()=>$get->invoke($loader->newInstanceWithoutConstructor(),['id'=>992,'url'=>$url]);
 add_post_meta($a,'_pagesathi_source_image_hash',$hash);
 assert33(false===$find(),'unrelated post ignored');
 foreach(['_elementor_source_image_hash','_pagesathi_source_image_hash'] as $key){
  $asset=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'QA','post_status'=>'inherit','guid'=>$url]);
  $posts[]=$asset;
  add_post_meta($asset,$key,$hash);
  assert33(($find()['id']??null)===$asset,'attachment lookup '.$key);
 }
 $sizes=\PageSathi\Modules\AtomicWidgets\Utils\Image\Image_Sizes::get_keys();
 assert33(in_array('full',$sizes,true)&&in_array('medium',$sizes,true),'shared image controls');
 $twig=new \PageSathiDeps\Twig\Environment(new \PageSathiDeps\Twig\Loader\ArrayLoader(['a'=>'{% deprecated "QA" %}hello']));
 assert33(trim($twig->render('a'))==='hello','namespaced Twig deprecation and rendering');
}finally{
 foreach(array_reverse($posts) as $id)wp_delete_post($id,true);
 foreach($keys as $k)delete_site_option($k);
}
