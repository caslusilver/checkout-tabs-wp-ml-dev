<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
$allowed=true; $nonce=true; $orders=[]; $logs=[]; $hooks=[];
function check($test,$message) { if (!$test) throw new RuntimeException($message); }
function rejects($callback,$code) { try {$callback();} catch(DomainException $error) {check($error->getCode()===$code,'Expected status '.$code);return;} throw new RuntimeException('Expected rejection'); }
function add_action($name,$call,...$args) {$GLOBALS['hooks'][$name][]=$call;} function add_filter($name,$call,...$args) {add_action($name,$call);}
function current_user_can(...$args) {return $GLOBALS['allowed'];}
function wp_verify_nonce(...$args) {return $GLOBALS['nonce'];} function wp_unslash($value) {return $value;}
function sanitize_text_field($text) {return trim(strip_tags($text));} function wp_json_encode($data) {return json_encode($data);}
function delete_transient($key) {} function get_current_user_id() {return 1;} function nocache_headers() {}
function checkout_tabs_wp_ml_get_version() {return '3.4.62';}
function ctwpml_write_isolated_debug_log($level,$text) {$GLOBALS['logs'][]=$text;}
function wc_get_order($id) {return isset($GLOBALS['orders'][$id])?clone $GLOBALS['orders'][$id]:false;}
function wc_format_decimal($value,$places=2) {return number_format((float)$value,$places,'.','');}
class JSONResult extends RuntimeException {function __construct(public $ok,public $data,public $status=200){}}
function wp_send_json_success($data){throw new JSONResult(true,$data);} function wp_send_json_error($data,$status=400){throw new JSONResult(false,$data,$status);}
class TestDB {public $prefix='wp_';function prepare($sql,...$args){return $sql;} function get_var($sql){return 1;}}
$wpdb=new TestDB;
class WC_Order {
 public $id=7239,$type='shop_order',$billing=['first_name'=>'Cliente','last_name'=>'Teste','address_1'=>'Rua antiga','address_2'=>'Casa','city'=>'Cidade','state'=>'SP','postcode'=>'01000000','country'=>'BR','phone'=>'11988887777'];
 public $shipping,$meta=['_billing_cellphone'=>'11988887777','_ctwpml_dial_code'=>'+55','_ctwpml_phone_is_national'=>'yes','_ctwpml_phone_country'=>'BR','_billing_number'=>'7','_shipping_number'=>'7','_billing_neighborhood'=>'Bairro','_shipping_neighborhood'=>'Bairro','_billing_complemento'=>'Casa'];
 function __construct(){$this->shipping=$this->billing;unset($this->shipping['phone']);}
 function get_id(){return $this->id;} function get_type(){return $this->type;} function get_order_number(){return (string)$this->id;}
 function get_address($type){return $this->$type;} function get_meta($key){return $this->meta[$key]??'';} function update_meta_data($key,$value){$this->meta[$key]=$value;} function delete_meta_data($key){unset($this->meta[$key]);}
 function save(){$GLOBALS['orders'][$this->id]=clone $this;return $this->id;}
 function get_items(){return [];} function get_coupon_codes(){return [];}
 function __call($method,$args){if(preg_match('/^(get|set)_(billing|shipping)_(.+)$/',$method,$m)){if($m[1]==='get')return $this->{$m[2]}[$m[3]]??'';$this->{$m[2]}[$m[3]]=$args[0];return;}return '';}
}
class PPWOO_Routes_Store {
 static $ready=false,$route=['id'=>1,'state'=>'dispatched','revision'=>1,'details'=>['driver'=>['version'=>3,'current'=>0],'dispatched_calculation'=>['path'=>[['lat'=>1,'lng'=>2]],'stops'=>[['order_id'=>7239,'location'=>['lat'=>1,'lng'=>2],'eta_seconds'=>60]]]]];
 static function ready(){return self::$ready;}static function transaction($fn){return $fn();}static function stop($id){return ['order_id'=>$id,'route_id'=>1,'details'=>['eta_at'=>'old']];}static function route(...$args){return self::$route;}static function save_stop($stop){check(!isset($stop['details']['eta_at']),'Old ETA cleared');}static function save_route($route){self::$route=$route;self::$route['revision']++;}
}
class CTWPML_Driver_Mirror {static $targets=[];static function changed_orders(){}static function deliver_now($id){self::$targets[]=$id;return 'confirmed';}}
require dirname(__DIR__).'/packing-panel-woo-dev/inc/core/class-utils.php';
require dirname(__DIR__).'/packing-panel-woo-dev/inc/core/class-security.php';
require dirname(__DIR__).'/packing-panel-woo-dev/inc/core/class-customer-editor.php';
require dirname(__DIR__).'/packing-panel-woo-dev/inc/core/class-webhook.php';
PPWOO_Customer_Editor::init();
$orders[7239]=new WC_Order();
$before=PPWOO_Customer_Editor::snapshot(wc_get_order(7239));$input=['revision'=>$before['revision'],'fields'=>$before['fields']];
$input['fields']['dial_code']='+33';$input['fields']['phone']='6 12 34 56 78';
$saved=PPWOO_Customer_Editor::save(7239,$input);$order=wc_get_order(7239);
check($order->get_billing_phone()==='612345678' && $order->get_meta('_billing_cellphone')==='612345678','Canonical phone and cellphone updated together');
check($order->get_meta('_ctwpml_dial_code')==='+33' && $order->get_meta('_ctwpml_phone_country')==='','Stale Brazil phone country removed without changing address country');
check($order->get_billing_country()==='BR' && $order->get_billing_postcode()==='01000000','Country and CEP unchanged');
check(PPWOO_Utils::get_customer_whatsapp_url($order)==='https://wa.me/33612345678','Panel/driver links use corrected DDI');
$payload=(new ReflectionMethod(PPWOO_Webhook::class,'prepare_order_payload'))->invoke(null,$order);
check($payload['dial_code']==='+33' && $payload['billing']['phone']==='612345678' && $payload['meta']['_billing_cellphone']==='612345678','Real automation payload sees corrected order fields');
rejects(fn()=>PPWOO_Customer_Editor::save(7239,$input),409);
$allowed=false;rejects(fn()=>PPWOO_Customer_Editor::save(7239,['revision'=>$saved['revision'],'fields'=>$saved['fields']]),403);$allowed=true;
foreach ([['+55','123'],['+33','abc'],['+33','+5511999998888'],['+9999','612345678'],[[],[]]] as [$dial,$phone]) rejects(fn()=>PPWOO_Customer_Editor::phone($dial,$phone),422);
check(PPWOO_Customer_Editor::phone('+55','55999998888')['national']==='55999998888','DDD 55 is not mistaken for a repeated DDI');
check(PPWOO_Customer_Editor::phone('+33','+33612345678')['national']==='612345678','Explicit international input strips its matching prefix once');
PPWOO_Routes_Store::$ready=true;
$input=['revision'=>$saved['revision'],'fields'=>$saved['fields']];$input['fields']['first_name']='Nome corrigido';$input['fields']['address_1']='Rua corrigida';$input['fields']['number']='15';$input['fields']['postcode']='99999999';
$saved=PPWOO_Customer_Editor::save(7239,$input);$order=wc_get_order(7239);
check($order->get_shipping_first_name()==='Nome corrigido' && $order->get_billing_first_name()==='Nome corrigido','Matching recipient name follows customer correction');
check($order->get_shipping_address_1()==='Rua corrigida' && $order->get_billing_address_1()==='Rua corrigida','Matching delivery/billing address updated consistently');
check($order->get_shipping_postcode()==='01000000','Unexpected CEP input cannot overwrite CEP');
check(PPWOO_Routes_Store::$route['details']['dispatched_calculation']['path']===[] && !isset(PPWOO_Routes_Store::$route['details']['dispatched_calculation']['stops'][0]['location']),'Old map geometry invalidated after address edit');
check(PPWOO_Routes_Store::$route['details']['driver']['version']===3,'Contact/address change does not reset driver progress');
$order->billing['address_1']='Cobrança distinta';$order->save();$before=PPWOO_Customer_Editor::snapshot($order);
$input=['revision'=>$before['revision'],'fields'=>$before['fields']];$input['fields']['address_1']='Nova entrega';PPWOO_Customer_Editor::save(7239,$input);
check(wc_get_order(7239)->get_billing_address_1()==='Cobrança distinta','Independent billing address preserved');
$order=wc_get_order(7239);$fields=PPWOO_Customer_Editor::admin_field([], $order);
check($fields['ctwpml_dial_code']['id']==='_ctwpml_dial_code' && is_callable($fields['ctwpml_dial_code']['update_callback']),'Native admin DDI uses Woo metadata callback');
$_POST=['_ctwpml_dial_code'=>'+1','ppwoo_customer_admin_nonce'=>'ok','ppwoo_customer_admin_revision'=>PPWOO_Customer_Editor::snapshot($order)['revision'],'_billing_phone'=>'2025550123','_billing_cellphone'=>$order->get_meta('_billing_cellphone')];
PPWOO_Customer_Editor::admin_prepare(7239);$native=wc_get_order(7239);
$fields['ctwpml_dial_code']['update_callback']('_ctwpml_dial_code',$_POST['_ctwpml_dial_code'],$native);
$native->set_billing_phone($_POST['_billing_phone']);$native->save();PPWOO_Customer_Editor::admin_done(7239);
check(PPWOO_Utils::get_customer_whatsapp_url(wc_get_order(7239))==='https://wa.me/12025550123','Native billing phone edit synchronizes cellphone/DDI in the same Woo save');
check(CTWPML_Driver_Mirror::$targets===[1],'The edited order route is prioritized for propagation');
$nonce=false;rejects(fn()=>PPWOO_Customer_Editor::admin_prepare(7239),403);$nonce=true;
$_POST=['nonce'=>'bad','order_id'=>'7239','command'=>'read'];$_SERVER['REQUEST_METHOD']='POST';$nonce=false;
try {PPWOO_Customer_Editor::ajax();}catch(JSONResult $result){check(!$result->ok && $result->status===403,'AJAX rejects bad nonce');}$nonce=true;
check(str_contains(implode('\n',$logs),'saved') && !str_contains(implode('\n',$logs),'612345678') && !str_contains(implode('\n',$logs),'Rua corrigida'),'Diagnostic writer records states without contact values');
echo "Customer editor: permissions/nonce, conflict, canonical aliases, DDI, automation payload, CEP preservation, delivery/billing separation, route geometry and native admin save passed.\n";
