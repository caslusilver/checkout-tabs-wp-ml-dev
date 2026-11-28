<?php
/** Real offer service; isolated Woo/session/storage adapters. Never contacts a shop. */
require __DIR__.'/recovery.test.php';
require dirname(__DIR__).'/inc/recovery/class-recovery-offers.php';
function sanitize_textarea_field($s){return strip_tags($s);}
function get_woocommerce_currency(){return 'BRL';}function wc_get_price_decimals(){return 2;}function wc_format_decimal($n,$precision=2){return number_format((float)$n,$precision,'.','');}
function is_wp_error($v){return $v instanceof WP_Error;}class WP_Error{}
function wc_add_notice($s,$type='success'){$GLOBALS['offer_notices'][]=$s;}
function get_post_status($id){return 'publish';}
function get_posts($args){return [7];}
function home_url($s=''){return 'https://shop.example.test'.$s;}
function add_query_arg($key,$value,$url){return $url.'?'.$key.'='.rawurlencode($value);}
function get_woocommerce_currency_symbol(){return 'R$';}
class WC_Coupon {
    public function __construct(private $id=7){}
    function get_id(){return is_numeric($this->id)?(int)$this->id:7;}function get_code(){return 'purasorte';}
    function get_meta($k){return $GLOBALS['offer_controlled']??true;}function get_date_expires(){return null;}function get_free_shipping(){return false;}
    function update_meta_data($k,$v){$GLOBALS['offer_controlled']=(bool)$v;}function save(){}
}
class WC_Discounts {function __construct($cart){}function is_coupon_valid($coupon){return $GLOBALS['offer_invalid']??false?new WP_Error():true;}}
class Offer_Cart extends Recovery_Cart {
    public array $codes=[],$contents=[];public bool $reject=false;public float $total=95;
    function get_applied_coupons(){return $this->codes;}function has_discount($code){return in_array($code,$this->codes,true);}
    function remove_coupon($code){$this->codes=array_values(array_diff($this->codes,[$code]));}
    function apply_coupon($code){if($this->reject&&$code==='purasorte')return false;$this->codes[]=$code;return true;}
    function calculate_totals(){$this->total=$this->has_discount('purasorte')?87:95;}
    function get_total($context){return $this->total;}
    function get_coupon_discount_amount($code,$ex=true){return $this->has_discount($code)?8:0;}
    function get_coupon_discount_tax_amount($code){return 0;}function needs_shipping(){return true;}
    function get_cart_hash(){return hash('sha256',json_encode([$this->codes,$this->total,$this->contents]));}
    function generate_cart_id($id,$variation,$attributes,$extra){return hash('sha256',json_encode([$id,$variation,$attributes,$extra]));}
    function find_product_in_cart($key){return isset($this->contents[$key])?$key:'';}
    function add_to_cart($id,$qty,$variation,$attrs){$key=$this->generate_cart_id($id,$variation,$attrs,[]);$this->contents[$key]=['quantity'=>$qty];return $key;}
    function remove_cart_item($key){unset($this->contents[$key]);}
}
class Offer_Product {function is_purchasable(){return true;}function is_in_stock(){return true;}function is_type($type){return $type==='simple';}}
function wc_get_product($id){return array_key_exists($id,$GLOBALS['offer_products']??[])?$GLOBALS['offer_products'][$id]:($id===42?new Offer_Product():false);}
class Offer_DB extends Recovery_DB {
    public array $offer=[],$insertions=[],$sale=[],$draft=[];
    function get_row($sql,$type=null){
        if(str_contains($sql,'wp_ctwpml_rec_offers'))return $this->offer?:null;
        if(str_contains($sql,'wp_ctwpml_rec_sales'))return $this->sale?:null;
        if(str_contains($sql,'wp_ctwpml_rec_drafts'))return $this->draft?:null;
        return parent::get_row($sql,$type);
    }
    function query($sql){
        if(str_contains($sql,'window_no=window_no+')&&empty($this->offer['deadline']))$this->offer['window_no']=(int)($this->offer['window_no']??0)+1;
        if(preg_match('/[ ,]deadline=(\d+)/',$sql,$m))$this->offer['deadline']=(int)$m[1];
        if(str_contains($sql,"SET state='used'"))$this->offer['state']='used';
        return parent::query($sql);
    }
    function insert($table,$data){$this->insertions[]=[$table,$data];$this->insert_id=99;return 1;}
}
$wpdb=new Offer_DB();$options['ctwpml_rec_offers_schema']=CTWPML_Recovery_Offers::SCHEMA;$options['ctwpml_rec_campaign']=['enabled'=>true];
$woo=new class extends Recovery_Woo {public $customer;};$woo->cart=new Offer_Cart();$woo->customer=new class{function has_calculated_shipping(){return true;}};
$woo->session=new class{public array $data=[];function get($key,$default=[]){return $this->data[$key]??$default;}function set($key,$value){$this->data[$key]=$value;}function __unset($key){unset($this->data[$key]);}};
$row=['id'=>42,'case_id'=>9,'coupon_id'=>7,'state'=>'ready','issued'=>time(),'deadline'=>0,'window_no'=>0,'minutes'=>3,'order_id'=>0,'items'=>json_encode([['product_id'=>42,'quantity'=>2,'restorable'=>true]]),'mode'=>'restore'];$wpdb->offer=$row;
$woo->session->set(CTWPML_Recovery_Offers::SESSION,42);
checkRecovery(CTWPML_Recovery_Offers::live($row),'New offer invalid');
$expired=$row;$expired['deadline']=time()-1;checkRecovery(!CTWPML_Recovery_Offers::live($expired),'Expired offer accepted');
$used=$row;$used['order_id']=8;checkRecovery(!CTWPML_Recovery_Offers::live($used),'Consumed offer accepted');
$old=$row;$old['issued']=time()-8*DAY_IN_SECONDS;checkRecovery(CTWPML_Recovery_Offers::live($old),'Unused link prematurely expired');
try{CTWPML_Recovery_Offers::coupon_valid(true,new WC_Coupon(7));throw new LogicException('Typing controlled coupon started an unlimited offer');}catch(Exception $e){checkRecovery(!($e instanceof LogicException),'Coupon bypass');}
$apply=new ReflectionMethod(CTWPML_Recovery_Offers::class,'apply');
$woo->cart->codes=['black25'];$before=$woo->cart->codes;
$conflict=$apply->invoke(null,false);checkRecovery($conflict['state']==='conflict'&&$woo->cart->codes===$before,'Conflict removed existing coupon');
$offer_invalid=true;$invalid=$apply->invoke(null,true);checkRecovery($invalid['state']==='ineligible'&&$woo->cart->codes===$before,'Native restriction changed cart');$offer_invalid=false;
$woo->cart->reject=true;$failed=$apply->invoke(null,true);checkRecovery($failed['state']==='ineligible'&&$woo->cart->codes===['black25'],'Failed replacement lost original coupon');$woo->cart->reject=false;
$active=$apply->invoke(null,true);checkRecovery($active['state']==='active'&&$active['saved']==='8.00','Applied total/discount wrong');
$deadline=$wpdb->offer['deadline'];checkRecovery($deadline>time()&&$deadline<=time()+180,'Wrong deadline units');
$again=$apply->invoke(null,false);checkRecovery($wpdb->offer['deadline']===$deadline,'Reload extended deadline');
checkRecovery(CTWPML_Recovery_Offers::coupon_valid(true,new WC_Coupon(7))===true,'Active offer rejected');
$wpdb->offer['deadline']=time()-1;CTWPML_Recovery_Offers::expire();checkRecovery(!$woo->cart->has_discount('purasorte'),'Expired coupon retained');
$validation=new class{public array $messages=[];function add($key,$message){$this->messages[$key]=$message;}};
CTWPML_Recovery_Offers::validate_changed_total([],$validation);checkRecovery(isset($validation->messages['ctwpml_offer_expired']),'Changed total silently placed a higher-price order');
// Exactly three applied windows; refreshing and removing an item do not burn another chance.
$reopen=new ReflectionMethod(CTWPML_Recovery_Offers::class,'reopen');
checkRecovery($wpdb->offer['window_no']===1,'First application did not count exactly once');
for($chance=2;$chance<=3;$chance++){
    checkRecovery(CTWPML_Recovery_Offers::can_retry($wpdb->offer),'Expired window could not restart');
    $wpdb->offer=$reopen->invoke(null,$wpdb->offer);
    $offer_invalid=true;$apply->invoke(null,false);$offer_invalid=false;
    checkRecovery($wpdb->offer['window_no']===$chance-1,'Ineligible cart consumed a chance');
    $active=$apply->invoke(null,false);checkRecovery($active['chance']===$chance,'Incorrect applied chance');
    $reopen->invoke(null,$wpdb->offer);$apply->invoke(null,false);
    checkRecovery($wpdb->offer['window_no']===$chance,'Reload consumed another chance');
    $wpdb->offer['deadline']=time()-1;CTWPML_Recovery_Offers::expire();
}
checkRecovery(!CTWPML_Recovery_Offers::can_retry($wpdb->offer),'Fourth chance permitted');
try{$reopen->invoke(null,$wpdb->offer);throw new LogicException('Fourth window restarted');}catch(DomainException $e){}
checkRecovery(!CTWPML_Recovery_Offers::can_retry($used),'Consumed offer allowed restart');
// Retry uses the same authenticated session endpoint, including replay/exhaustion guards.
$wpdb->offer=$row;$wpdb->offer['deadline']=time()-1;$wpdb->offer['window_no']=1;$woo->cart->codes=[];
$_POST=['operation'=>'retry'];try{CTWPML_Recovery_Offers::client();}catch(Recovery_JSON $r){checkRecovery($r->ok&&$r->data['chance']===2,'In-page retry did not apply second chance');}
try{CTWPML_Recovery_Offers::client();}catch(Recovery_JSON $r){checkRecovery($r->data['chance']===2,'Double retry consumed a window');}
$wpdb->offer['deadline']=time()-1;$wpdb->offer['window_no']=3;
try{CTWPML_Recovery_Offers::client();}catch(Recovery_JSON $r){checkRecovery($r->data['state']==='expired'&&$r->data['chances_left']===0,'Retry bypassed last chance');}
$woo->cart->codes=[];$wpdb->offer=$row;CTWPML_Recovery_Offers::defer();checkRecovery(!$woo->cart->codes&&!$wpdb->offer['deadline'],'Adding products started timer before payment');
$restore=new ReflectionMethod(CTWPML_Recovery_Offers::class,'restore');$wpdb->offer=$row;
checkRecovery($restore->invoke(null,$row),'Restoration failed');checkRecovery($restore->invoke(null,$row),'Repeated restoration failed');checkRecovery(count($woo->cart->contents)===1&&reset($woo->cart->contents)['quantity']===2,'Repeated link duplicated quantity');
$other=$woo->cart->generate_cart_id(100,0,[],[]);$woo->cart->contents[$other]=['quantity'=>3];$restore->invoke(null,$row);checkRecovery($woo->cart->contents[$other]['quantity']===3,'Other cart item changed');
$custom=$row;$custom['items']=json_encode([['product_id'=>42,'quantity'=>1,'restorable'=>false]]);checkRecovery(!$restore->invoke(null,$custom),'Unsupported add-on silently dropped');
// Endpoint guards precede all administrative reads and writes.
$admin=false;foreach(['create','draft','save_draft','contact','metrics','settings','config']as $op){$_POST=['operation'=>$op];try{CTWPML_Recovery_Offers::admin();}catch(Recovery_JSON $r){checkRecovery($r->status===403,'Customer reached offer administration');}}
$admin=true;$nonce=false;try{CTWPML_Recovery_Offers::admin();}catch(Recovery_JSON $r){checkRecovery($r->status===403,'Missing nonce accepted');}$nonce=true;
$nonce=false;$_POST=['operation'=>'status','proof'=>'wrong','id'=>999];try{CTWPML_Recovery_Offers::client();}catch(Recovery_JSON $r){checkRecovery($r->status===403,'Public client accepted missing session proof and nonce');}
$woo->session->set('ctwpml_offer_proof','session-only-fixture');$_POST['proof']='session-only-fixture';try{CTWPML_Recovery_Offers::client();}catch(Recovery_JSON $r){checkRecovery($r->ok&&!isset($r->data['case_id'])&&!isset($r->data['token']),'Session resume leaked private offer data');}$nonce=true;
// Offer secrets/contacts are not accepted as diagnostic details.
checkRecovery(!CTWPML_Recovery::detail(['message'=>'private','token'=>'secret','coupon'=>'PURASORTE','email'=>'fixture@example.test']),'Offer diagnostic leaked free text');
class Offer_Order extends Recovery_Order {
    public float $refund=0;public int $born;function __construct($id){parent::__construct($id);$this->born=time()-60;$this->status='processing';}
    function get_date_created(){return new DateTimeImmutable('@'.$this->born);}function get_date_paid(){return new DateTimeImmutable('@'.($this->born+20));}
    function is_paid(){return $this->status==='processing';}function get_total(){return 87;}function get_shipping_total(){return 15;}function get_shipping_tax(){return 0;}function get_total_refunded(){return $this->refund;}function get_currency(){return 'BRL';}
}
$order=new Offer_Order(99);$order->meta=['_ctwpml_recovery_case'=>9,'_ctwpml_recovery_journey'=>12,'_ctwpml_recovery_offer'=>42];$orders[99]=$order;
$wpdb->draft=['intervention_at'=>gmdate('Y-m-d H:i:s',$order->born-30)];CTWPML_Recovery_Offers::sync_order(99);
$sale=end($wpdb->insertions)[1];checkRecovery($sale['manual']===1&&$sale['offer_id']===42&&$sale['paid']===1,'Manual + offer attribution wrong');
$wpdb->sale=$sale;$order->refund=12;CTWPML_Recovery_Offers::sync_order(99);$update=end($wpdb->updates)[1];checkRecovery($update['refunded']===12.0&&$update['order_id']===99,'Refund/repeated webhook appended a second sale');
$order->status='refunded';$order->refund=87;CTWPML_Recovery_Offers::sync_order(99);$update=end($wpdb->updates)[1];checkRecovery($update['paid']===1&&$update['total']-$update['refunded']===0.0,'Full refund inflated revenue or erased historical conversion');
$wpdb->sale=[];$wpdb->draft=['intervention_at'=>gmdate('Y-m-d H:i:s',$order->born+30)];CTWPML_Recovery_Offers::sync_order(99);checkRecovery(end($wpdb->insertions)[1]['manual']===0,'Order predating intervention counted as manual recovery');
echo "Recovery offers: deadline/replay, coupon typing guard, native rejection, conflict preservation, failed replacement rollback, idempotent cart, unsupported add-ons, admin/nonce and private diagnostics passed.\n";
