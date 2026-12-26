<?php
if(PHP_SAPI!=='cli'||getenv('PAGESATHI_QA')!=='disposable'||!is_multisite()||!str_starts_with(DB_NAME,'psnetwork44')||get_current_network_id()!=1||get_site_url()!=='http://qa44.test')throw new RuntimeException('Fixture mismatch');
function ok44($b,$m){if(!$b)throw new RuntimeException('FAIL '.$m); echo "PASS $m\n";}
$manager=new class{
 public static function can_read_legacy_state(){return true;}
 public function get_action(){return 'test44';}
 public function get_legacy_actions(){return ['old44'];}
};
$make=fn()=>new class($manager) extends \PageSathi\Core\Base\Background_Task{
 protected function task($v){return false;}
 public function peek(){return $this->get_batch();}
 public function emptyNow(){return $this->is_queue_empty();}
 public function acquire(){return $this->lock_process();}
 public function release(){$this->unlock_process();}
 public function label(){return $this->identifier;}
};
$one=$make();
ok44($one->label()==='pagesathi_1_test44'&&$one->emptyNow(),'network primary queue starts empty');
add_site_option('elementor_1_old44_batch_old',['old']);
add_site_option('pagesathi_1_test44_batch_a',['first']);
add_site_option('pagesathiX1Xtest44XbatchXa',['foreign']);
$missing=wp_cache_get('1:notoptions','site-options')?:[];
$missing['elementor_1_old44_batch_old']=true;
$missing['qa54_other']=true;
wp_cache_set('1:notoptions',$missing,'site-options');
ok44(false===get_site_option('elementor_1_old44_batch_old'),'network cached miss prior to read');
ok44($one->peek()->data===['old'],'legacy queue ordered by network metadata ID');
ok44(get_site_option('elementor_1_old44_batch_old')===['old'],'network payload repairs cached miss');
ok44(isset(wp_cache_get('1:notoptions','site-options')['qa54_other']),'network unrelated miss retained');
ok44($one->acquire()&&!$make()->acquire(),'concurrent worker refused');
switch_to_blog(2);
$two=$make();
ok44($two->label()==='pagesathi_2_test44'&&$two->emptyNow(),'other blog sees no primary batches');
ok44($two->acquire(),'second blog can lock independently');
add_site_option('pagesathi_2_test44_batch_b',['second']);
ok44($two->peek()->data===['second'],'second blog reads own payload');
restore_current_blog();
$one->delete_all_batches();
ok44($one->emptyNow()&&false===get_site_option('elementor_1_old44_batch_old'),'primary cleanup clears both families');
ok44(get_site_option('pagesathiX1Xtest44XbatchXa')===['foreign'],'similar option survives');
$one->release();
switch_to_blog(2);
ok44($two->peek()->data===['second']&&!$make()->acquire(),'second blog job and lease preserved');
$two->delete_all_batches();$two->release();restore_current_blog();
ok44(false===get_site_option('elementor_1_old44_batch_old'),'network deletion remains visible after switching blogs');
ok44($one->acquire(),'primary lock reacquired after release');$one->release();


$manager60=new class{
 public static function can_read_legacy_state(){return true;}
 public function get_action(){return 'qa60';}
 public function get_legacy_actions(){return ['old60'];}
 public function on_runner_start(){}
 public function on_runner_complete($result){}
};
$make60=fn()=>new class($manager60) extends \PageSathi\Core\Base\Background_Task{
 public $calls=[];
 protected function task($v){$this->calls[]=[get_current_blog_id(),$v];return false;}
 public function pending(){return $this->data;}
 public function peek(){return $this->get_batch();}
 public function lockNow(){return $this->lock_process();}
 public function unlockNow(){$this->unlock_process();}
};
$owner=$make60();
$log60=[];
add_action('pagesathi_1_qa60_cron',function()use(&$log60){$log60[]=get_current_blog_id();},1);
add_site_option('pagesathi_1_qa60_batch_test',['only-primary']);
switch_to_blog(2);
$secondary=$make60();
$checks=[];
$checks['foreign runner cannot claim site-local lease']=!$owner->lockNow();
if(!$checks['foreign runner cannot claim site-local lease'])$owner->unlockNow();
$checks['foreign request does not match old site']=!$owner->is_request_action('pagesathi_1_qa60')&&!$owner->is_request_action('elementor_1_old60');
$checks['foreign schedule not advertised']=!isset(wp_get_schedules()['pagesathi_1_qa60_cron_interval']);
$owner->dispatch();
$checks['no foreign fallback cron']=false===wp_next_scheduled('pagesathi_1_qa60_cron');
$checks['foreign runner cannot read job']=empty($owner->peek()->data);
$owner->push_to_queue('alien')->save();
$checks['switched input not pushed']=empty($owner->pending());
$owner->update('pagesathi_1_qa60_batch_test',['overwrite']);
$checks['no switched update']=['only-primary']===get_site_option('pagesathi_1_qa60_batch_test');
$owner->delete('pagesathi_1_qa60_batch_test');
$owner->kill_process();
$owner->cancel_process();
$checks['no switched cleanup']=['only-primary']===get_site_option('pagesathi_1_qa60_batch_test');
$owner->continue_run();
$checks['no foreign cron dispatch']=[]===$log60;
do_action('elementor_1_old60_cron');
do_action('pagesathi_1_qa60_cron');
$checks['manual and legacy hooks cannot execute foreign task']=[]===$owner->calls;
$checks['primary data preserved while switched']=['only-primary']===get_site_option('pagesathi_1_qa60_batch_test');
add_site_option('pagesathi_2_qa60_batch_test',['secondary']);
$secondary->continue_run();
$checks['secondary tasks execute on secondary']=[[2,'secondary']]===$secondary->calls;
restore_current_blog();
$log60=[];
$owner->continue_run();
$checks['restored owner executes original job once']=[[1,'only-primary']]===$owner->calls && [1]===$log60;
$checks['owner schedule available']=isset(wp_get_schedules()['pagesathi_1_qa60_cron_interval']);
add_site_option('elementor_1_old60_batch_test',['legacy']);
do_action('elementor_1_old60_cron');
$checks['owner legacy hook still processes old queue']=[[1,'only-primary'],[1,'legacy']]===$owner->calls;
$checks['owner lock acquired after restore']=$owner->lockNow();
switch_to_blog(2);
$owner->unlockNow();
restore_current_blog();
$checks['switched release did not lose ownership']=!$make60()->lockNow();
$owner->unlockNow();
$checks['owner release after restore']=$owner->lockNow();
$owner->unlockNow();
foreach($checks as $m=>$ok)echo ($ok?'PASS ':'FAIL ').$m."\n";
if(in_array(false,$checks,true))throw new RuntimeException('Queue scope failed');
