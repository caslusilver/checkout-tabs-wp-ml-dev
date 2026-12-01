<?php
/** Isolated native API/transport fixtures: no email, live account or real order. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$argv[]='--bootstrap';require __DIR__.'/password-recovery.test.php';
function sanitize_text_field($v){return strip_tags($v);}function maybe_unserialize($v){return $v;}
function current_filter(){return $GLOBALS['currentHook']??'';}
function wc_get_order($id){return new class($id){function __construct(public $id){}function get_customer_id(){return 42;}function get_id(){return $this->id;}function get_checkout_order_received_url(){return home_url('/order-received/'.$this->id.'/');}};}
class PurchaseSession {
 public $data=[];public $id='guest';public $stored=[];
 function get($k,$d=null){return $this->data[$k]??$d;}function set($k,$v){$this->data[$k]=$v;}function __unset($k){unset($this->data[$k]);}
 function get_customer_id(){return $this->id;}function get_session($id,$default=null){return $this->stored[$id]??$default;}
 function save_data(){}function set_customer_session_cookie($v){}
}
class PurchaseCart {
 public $items=[],$coupons=[],$badProduct=false,$price=10,$shipping=5;
 function get_cart(){return $this->items;}function get_shipping_total(){return $this->shipping;}function get_applied_coupons(){return $this->coupons;}
 function get_total($context){return number_format(array_sum(array_column($this->items,'quantity'))*$this->price+$this->shipping,2,'.','');}
 function get_cart_contents_total(){return array_sum(array_column($this->items,'quantity'))*$this->price;}
 function set_session(){$GLOBALS['session']->set('cart',$this->items);}function set_cart_contents($v){$this->items=$v;}function set_applied_coupons($v){$this->coupons=$v;}
 function apply_coupon($c){$this->coupons[]=$c;}function calculate_totals(){}
 function add_to_cart($id,$qty,$vid,$var,$extra){if($this->badProduct)return false;$this->items['item']=['product_id'=>$id,'quantity'=>$qty,'variation_id'=>$vid,'variation'=>$var,'key'=>'item']+$extra;return 'item';}
}
class PurchaseCustomer {public $props=[];function get_data(){return ['billing'=>['first_name'=>'Fixture','phone'=>'fixture-phone'],'shipping'=>['address_1'=>'Test street'],'password'=>'do-not-store'];}function set_props($v){$this->props=$v;}}
function purchaseFlow($same=false,$accepted=true,$intent=true){
 $GLOBALS['purchaseOptions']=[];$GLOBALS['transients']=[];$GLOBALS['auth']=0;$GLOBALS['nonce']=true;$GLOBALS['locked']=true;$_COOKIE=[];
 $_SERVER=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://shop.example.test'];
 $GLOBALS['session']=new PurchaseSession();$GLOBALS['purchaseCart']=new PurchaseCart();$GLOBALS['purchaseCustomer']=new PurchaseCustomer();
 $c=$GLOBALS['purchaseCart'];$c->items=['item'=>['product_id'=>7,'quantity'=>2,'variation_id'=>0,'variation'=>[],'key'=>'item','ctwpml_grams'=>12]];
 // The modal uses the presentation alias pix; Woo persists the gateway's native ID.
 $s=$GLOBALS['session'];$s->set('chosen_shipping_methods',['flat_rate:3']);$s->set('chosen_payment_method','fixture_pix_gateway');$s->set('ctwpml_guest_address_payload_by_address',['addr'=>['rates'=>['flat_rate:3']]]);$s->set('ctwpml_guest_contact_meta',['cpf'=>'fixture-cpf']);
 $snapshot=['view'=>'review','resumeAfterAuth'=>true,'authEmail'=>'fixture@example.test','termsChecked'=>$accepted,'autoSubmit'=>$intent,'selectedAddressId'=>'addr','selectedPaymentMethod'=>'pix',
  'addressSnapshot'=>['id'=>'addr','number'=>'12','complement'=>'A'],'billingSnapshot'=>['phone'=>'fixture-phone'],'formSnapshot'=>['nome'=>'Fixture','comp'=>'A'],
  'selectedShipping'=>['methodId'=>'flat_rate:3','label'=>'Delivery','cost'=>0],'cart'=>['forged-product'=>999]];
 $GLOBALS['purchaseSnapshot']=$snapshot;$_POST=['checkout_snapshot'=>json_encode($snapshot),'ctwpml_recovery_trace'=>'trace','ctwpml_recovery_proof'=>'proof'];$flow=str_repeat('d',64);CTWPML_Password_Purchase::capture($flow,42,'fixture@example.test');
 $s->stored['guest']=['cart'=>$c->items]+$s->data;yes(CTWPML_Password_Purchase::verified($flow,42,$same),'Verified proof was not bound');
 $GLOBALS['auth']=42;$s->id='42';$s->data=[];$c->items=[];$_POST=['_ajax_nonce'=>'fixture'];return $flow;
}
function purchaseCall(){try{CTWPML_Password_Purchase::resume();}catch(JSON_Result $r){return $r;}throw new LogicException('No response');}
function pRecord($flow){return $GLOBALS['transients']['ctwpml_reset_purchase_'.hash('sha256',$flow)]??[];}
if(in_array('--response',$argv,true)){purchaseFlow(false,true,false);echo json_encode(purchaseCall()->data);exit;}
if(in_array('--automatic-response',$argv,true)){purchaseFlow(false);$purchaseCart->shipping=0;echo json_encode(purchaseCall()->data);exit;}
if(in_array('--auto-review',$argv,true)||in_array('--auto-review-rejected',$argv,true)){
 purchaseFlow(false);$purchaseCart->shipping=0;purchaseCall();if(!in_array('--auto-review-rejected',$argv,true))$purchaseCart->shipping=5;$_POST['confirm_review']='1';echo json_encode(purchaseCall()->data);exit;
}
if(in_array('--purchase-markup',$argv,true)){
 function wp_enqueue_style(...$a){}function wp_enqueue_script(...$a){}function wp_localize_script(...$a){}function wp_create_nonce($s){return 'fixture';}function admin_url($s){return home_url('/wp-admin/'.$s);}function esc_attr($s){return htmlspecialchars($s,ENT_QUOTES);}function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}function esc_url($s){return $s;}function get_bloginfo($s){return 'Fixture';}function wp_head(){}function wp_footer(){}
 purchaseFlow();$_GET=['ctwpml_password'=>'reset'];CTWPML_Password_Recovery::page();exit;
}
$flow=purchaseFlow();$r=purchaseCall();yes($r->ok&&$r->data['snapshot']['view']==='review'&&$r->data['autoSubmit'],'Verified isolated mail browser lost a prior unchanged submit intent');
yes($r->data['context']===['trace'=>'trace','proof'=>'proof']&&CTWPML_Password_Recovery::capture_context()===['trace'=>'trace','proof'=>'proof'],'Continuation lost diagnostic correlation after reset key consumption');
yes($purchaseCart->items['item']['quantity']===2&&!isset($purchaseCart->items['forged-product']),'Browser supplied cart trusted');
yes($session->get('ctwpml_guest_address_payload_by_address')!==null&&$r->data['snapshot']['selectedShipping']['cost']===5.0,'Real shipping/session data lost');
yes(!isset(pRecord($flow)['customer']['password']),'Customer secret copied');
yes(purchaseCall()->ok&&!purchaseCall()->data['autoSubmit'],'Retry repeated automatic submission');
$errors=new class {public $errors=[];function add($c,$m){$this->errors[]=$c;}function has_errors(){return !!$this->errors;}};
CTWPML_Password_Purchase::validate_order([],$errors);yes(!$errors->has_errors(),'Owner could not finish');
CTWPML_Password_Purchase::order_created(wc_get_order(91));CTWPML_Password_Purchase::validate_order([],$errors);yes($errors->has_errors(),'Repeated order was not blocked');
$r=purchaseCall();yes($r->ok&&$r->data['completed']&&str_contains($r->data['redirect'],'91'),'Completed order not recovered');yes(!isset(pRecord($flow)['cart']),'Personal draft retained after order');
$currentHook='woocommerce_add_to_cart';CTWPML_Password_Purchase::changed();yes(!$session->get('ctwpml_password_purchase_flow'),'New intentional purchase blocked by previous order');$currentHook='';
$flow=purchaseFlow(true);$r=purchaseCall();yes($r->ok&&$r->data['autoSubmit'],'Same-browser intent was lost');
$flow=purchaseFlow();$purchaseCart->items=['other'=>['product_id'=>8,'quantity'=>1]];$r=purchaseCall();yes($r->ok&&$r->data['conflict']&&isset($purchaseCart->items['other']),'Different cart silently replaced');
$_POST+=['replace_cart'=>'1','cart_revision'=>$r->data['cartRevision']];$r=purchaseCall();yes($r->ok&&$r->data['snapshot']['termsChecked']&&!$r->data['autoSubmit'],'Explicit replacement lost terms or bypassed review');
$flow=purchaseFlow();$purchaseCart->items=['other'=>['product_id'=>8,'quantity'=>1]];$r=purchaseCall();$_POST+=['replace_cart'=>'1','cart_revision'=>$r->data['cartRevision']];$purchaseCart->items['other']['quantity']=3;yes(!purchaseCall()->ok&&$purchaseCart->items['other']['quantity']===3,'Newer cart overwritten');
$flow=purchaseFlow();$session->stored['guest']['cart']=[];yes(!purchaseCall()->ok&&!$purchaseCart->items,'Removed source product resurrected');
$flow=purchaseFlow();$purchaseCart->badProduct=true;yes(!purchaseCall()->ok&&!$purchaseCart->items,'Unavailable product bypassed native validation');
$flow=purchaseFlow(true);$purchaseCart->price=12;$r=purchaseCall();yes($r->ok&&!$r->data['autoSubmit']&&$r->data['snapshot']['termsChecked'],'Changed price was auto-confirmed or policy acceptance lost');
yes($r->data['snapshot']['verifyAutoSubmit'],'Provisional difference cannot be rechecked after native review');
$purchaseCart->price=10;$_POST['confirm_review']='1';yes(purchaseCall()->data['autoSubmit'],'Restored native review did not recover the prior intent');yes(!purchaseCall()->data['autoSubmit'],'Automatic intent was reused');
$flow=purchaseFlow(false);$purchaseCart->price=12;purchaseCall();$_POST['confirm_review']='1';yes(!purchaseCall()->data['autoSubmit'],'Real price change bypassed consent');
$comparison=end($events)[2];yes($comparison['sameProductsTotal']===false&&$comparison['sameShippingTotal']===true,'Price comparison has no component evidence');
$flow=purchaseFlow(false);$purchaseCart->price=12;purchaseCall();$purchaseCart->price=10;$session->set('chosen_payment_method','another');$_POST['confirm_review']='1';yes(!purchaseCall()->data['autoSubmit'],'Changed payment reused intent');
$comparison=end($events)[2];yes($comparison['sameShippingMethod']===true&&$comparison['samePaymentMethod']===false&&$comparison['hasPaymentSnapshot']===true,'Changed gateway has no isolated evidence');
// Reproduce execution 58: shipping initially absent, then restored; UI pix != native gateway ID.
$flow=purchaseFlow(false);$purchaseCart->shipping=0;$r=purchaseCall();yes($r->data['snapshot']['verifyAutoSubmit'],'Missing provisional shipping did not wait for native review');
$comparison=end($events)[2];yes($comparison['sameShippingTotal']===false&&$comparison['sameProductsTotal']===true,'Provisional shipping cause was lost');
$purchaseCart->shipping=5;$_POST['confirm_review']='1';yes(purchaseCall()->data['autoSubmit'],'Same native gateway was rejected because of the modal alias');
$comparison=end($events)[2];yes($comparison['sameShippingMethod']&&$comparison['samePaymentMethod']&&$comparison['sameTotal'],'Recovered selections have no isolated evidence');yes(!purchaseCall()->data['autoSubmit'],'Shipping recheck reused the prior intent');
$flow=purchaseFlow(false);$purchaseCart->shipping=0;purchaseCall();$purchaseCart->shipping=5;$session->set('chosen_shipping_methods',['flat_rate:99']);$_POST['confirm_review']='1';yes(!purchaseCall()->data['autoSubmit'],'Same-cost different shipping reused intent');
$comparison=end($events)[2];yes($comparison['sameShippingMethod']===false&&$comparison['samePaymentMethod']===true,'Shipping mismatch was attributed to payment');
$flow=purchaseFlow(false);$record=pRecord($flow);$record['session']['chosen_payment_method']='';$transients['ctwpml_reset_purchase_'.hash('sha256',$flow)]=$record;$purchaseCart->shipping=0;purchaseCall();$purchaseCart->shipping=5;$_POST['confirm_review']='1';yes(!purchaseCall()->data['autoSubmit'],'Two absent payment IDs manufactured an unchanged selection');
$comparison=end($events)[2];yes($comparison['hasPaymentSnapshot']===false&&$comparison['samePaymentMethod']===false,'Missing gateway cannot be distinguished');
$flow=purchaseFlow(false);$purchaseCart->shipping=0;purchaseCall();$purchaseCart->shipping=5;$session->__unset('chosen_payment_method');$_POST['confirm_review']='1';yes(!purchaseCall()->data['autoSubmit'],'Missing current gateway reused intent');
$flow=purchaseFlow(false,true,false);$r=purchaseCall();yes(!$r->data['autoSubmit']&&!$r->data['snapshot']['verifyAutoSubmit'],'Opening recovery without submit manufactured intent');
$flow=purchaseFlow(true,false);$r=purchaseCall();yes($r->ok&&!$r->data['snapshot']['termsChecked']&&!$r->data['autoSubmit'],'Policy acceptance was fabricated');
$flow=purchaseFlow(true);$purchaseOptions['checkout_tabs_wp_ml_privacy_policy_url']='https://shop.example.test/new-policy/';$r=purchaseCall();yes($r->ok&&!$r->data['snapshot']['termsChecked']&&!$r->data['autoSubmit'],'Changed policy reused an old acceptance');yes(!purchaseCall()->data['snapshot']['termsChecked'],'Replay restored superseded policy acceptance');
$flow=purchaseFlow(true);$record=pRecord($flow);$record['total']='25.0';$transients['ctwpml_reset_purchase_'.hash('sha256',$flow)]=$record;$r=purchaseCall();yes($r->ok&&$r->data['autoSubmit']&&$r->data['snapshot']['termsChecked'],'Money formatting alone invalidated a matching review');
$flow=purchaseFlow();$auth=99;yes(purchaseCall()->status===403,'Wrong account received draft');
$flow=purchaseFlow();$nonce=false;yes(purchaseCall()->status===403,'Nonce ignored');$nonce=true;$_SERVER['HTTP_ORIGIN']='https://evil.example';yes(purchaseCall()->status===403,'Origin ignored');
$flow=purchaseFlow();$_COOKIE['ctwpml_password_purchase'].='x';yes(purchaseCall()->status===403,'Tampered cookie accepted');
$flow=purchaseFlow();$locked=false;yes(purchaseCall()->status===409,'Concurrent handoff accepted');$locked=true;
$flow=purchaseFlow();$r=pRecord($flow);$r['expires']=time()-1;$transients['ctwpml_reset_purchase_'.hash('sha256',$flow)]=$r;yes(purchaseCall()->status===403,'Expired handoff accepted');
$flow=purchaseFlow();purchaseCall();$session->id='other-session';$errors->errors=[];CTWPML_Password_Purchase::validate_order([],$errors);yes($errors->has_errors(),'Second context could submit the handoff');
// Full recovery boundary: native key is consumed before the signed handoff cookie is issued.
purchaseFlow();$transients=[];$_COOKIE=[];$auth=0;$nativeKey='native-reset-key';$session->id='guest';$session->data=$session->stored['guest'];$purchaseCart->items=$session->stored['guest']['cart'];
$_POST=['email'=>'fixture@example.test','checkout_snapshot'=>json_encode($purchaseSnapshot)];$request=callFlow('request');yes($request->ok,'Native request failed');
$flow=$_COOKIE['ctwpml_password_flow'];$_COOKIE['ctwpml_password_reset']=privateCall('pack',['flow'=>$flow,'key'=>'native-reset-key','login'=>'fixture','at'=>time()]);unset($_COOKIE['ctwpml_password_browser']);
$_POST=['password'=>'fixture-long-password','confirm'=>'fixture-long-password'];$finish=callFlow('finish');yes($finish->ok&&$finish->data['purchasePending']&&$finish->data['loggedIn']&&!$finish->data['sameBrowser'],'Native reset did not authorize the isolated handoff');
$_POST=['status_nonce'=>$request->data['statusNonce']];yes(callFlow('status')->status===403,'Isolated browser inherited original tab status proof');
$session->id='42';$session->data=[];$purchaseCart->items=[];$_POST=['_ajax_nonce'=>'fixture'];yes(purchaseCall()->ok,'Verified native reset could not recover the cart');
$all=json_encode($events);foreach(['fixture@example.test','fixture-phone','fixture-cpf','do-not-store',str_repeat('d',64)] as $secret)yes(!str_contains($all,$secret),'Secret in handoff diagnostic');
echo "Password purchase: native proof, isolated context, server cart, revalidation, explicit cart conflict, rollback, expiry, CSRF, ownership, replay and order lock passed.\n";
