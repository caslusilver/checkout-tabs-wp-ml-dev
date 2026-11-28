<?php
require __DIR__.'/recovery-offers.test.php';
class Campaign_DB extends Offer_DB {
 public $visits=[],$rows=[],$sequence=100,$failMap=false;
 function insert($table,$data){
  if(str_ends_with($table,'campaign_visits')){if($this->failMap)return false;$this->visits[$data['campaign_id'].'|'.$data['visitor_hash']]=$data['offer_id'];return 1;}
  if(str_ends_with($table,'offers')){$this->insert_id=++$this->sequence;$this->rows[$this->insert_id]=array_merge(['id'=>$this->insert_id,'state'=>'ready','window_no'=>0,'deadline'=>0,'order_id'=>0],$data);return 1;}
  return parent::insert($table,$data);
 }
 function get_var($sql){
  if(preg_match("/SELECT offer_id .*campaign_id=(\d+) AND visitor_hash='([^']+)'/",$sql,$m))return $this->visits[$m[1].'|'.$m[2]]??0;
  return parent::get_var($sql);
 }
 function get_row($sql,$type=null){if(preg_match('/FROM wp_ctwpml_rec_offers WHERE id=(\d+)/',$sql,$m))return $this->rows[(int)$m[1]]??null;return parent::get_row($sql,$type);}
 function delete($table,$where){if(str_ends_with($table,'offers'))unset($this->rows[$where['id']]);return parent::delete($table,$where);}
}
$wpdb=new Campaign_DB();$method=new ReflectionMethod(CTWPML_Recovery_Offers::class,'campaign_offer');
$campaign=['id'=>7,'coupon_id'=>7,'minutes'=>3];$first=$method->invoke(null,$campaign,str_repeat('a',64));$second=$method->invoke(null,$campaign,str_repeat('b',64));
checkRecovery($first['id']!==$second['id']&&$first['deadline']===0&&$second['window_no']===0,'Shared campaign consumed another browser chance');
$wpdb->rows[$first['id']]['deadline']=time()-1;$wpdb->rows[$first['id']]['window_no']=3;
$again=$method->invoke(null,$campaign,str_repeat('a',64));checkRecovery($again['id']===$first['id']&&!CTWPML_Recovery_Offers::can_retry($again),'Reopening campaign reset exhausted browser');
$wpdb->rows[$first['id']]['state']='used';$wpdb->rows[$first['id']]['order_id']=99;
$used=$method->invoke(null,$campaign,str_repeat('a',64));checkRecovery(!CTWPML_Recovery_Offers::live($used),'Used campaign offered another discount');
$other=$method->invoke(null,['id'=>8,'coupon_id'=>7,'minutes'=>3],str_repeat('a',64));checkRecovery($other['id']!==$first['id'],'Separate campaign reused consumed offer');
$wpdb->failMap=true;$before=count($wpdb->rows);try{$method->invoke(null,$campaign,str_repeat('c',64));throw new LogicException('Mapping failure accepted');}catch(DomainException $e){}
checkRecovery(count($wpdb->rows)===$before,'Mapping failure left an uncontrolled child');
$admin=false;foreach(['campaign_list','campaign_create','campaign_toggle'] as $op){$_POST=['operation'=>$op];try{CTWPML_Recovery_Offers::admin();}catch(Recovery_JSON $r){checkRecovery($r->status===403,'Campaign permission bypass');}}$admin=true;
$offer_controlled=false;$_POST=['operation'=>'campaign_create','name'=>'Campanha de e-mail','coupon'=>7,'minutes'=>3];
try{CTWPML_Recovery_Offers::admin();}catch(Recovery_JSON $r){checkRecovery(!$r->ok&&$r->status===400&&!$offer_controlled,'Campaign restricted coupon without consent');}
$_POST['control_confirmed']=1;try{CTWPML_Recovery_Offers::admin();}catch(Recovery_JSON $r){checkRecovery($r->ok&&$offer_controlled,'Authorized campaign creation failed');}
$created=end($wpdb->insertions);checkRecovery($created[0]==='wp_ctwpml_rec_campaigns'&&$created[1]['minutes']===3&&!isset($created[1]['case_id']),'Campaign required a recovery case');
echo "Campaigns: independent browsers, stable replay, exhaustion/used state, separate campaigns, failed write rollback and admin permissions passed.\n";
