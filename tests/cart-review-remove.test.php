<?php
/** Actual public endpoint, isolated session/cart; never contacts a store. */
define('ABSPATH',__DIR__);$nonce=true;
class CartResponse extends RuntimeException {function __construct(public $ok,public $data,public $status){}}
function add_action(...$args){} function wp_unslash($v){return $v;}
function wp_send_json_error($v,$s=400){throw new CartResponse(false,$v,$s);}
function wp_send_json_success($v){throw new CartResponse(true,$v,200);}
function check_ajax_referer(...$args){if(!$GLOBALS['nonce'])wp_send_json_error([],403);}
function wc_load_cart(){} function wc_price($v){return number_format($v,2);}
function wp_strip_all_tags($v){return strip_tags($v);} function wc_placeholder_img_src(){return '';}
class LineProduct {function get_image_id(){return 0;} function get_name(){return 'Same product / different options';} function get_price(){return 10;}}
$woo=(object)['session'=>new class {public $saved=0;function save_data(){$this->saved++;}},'cart'=>new class {
 public $items=[],$removed=[],$calculations=0;
 function get_cart(){return $this->items;} function get_cart_contents_count(){return array_sum(array_column($this->items,'quantity'));}
 function remove_cart_item($key){$this->removed[]=$key;unset($this->items[$key]);return true;}
 function calculate_totals(){$this->calculations++;} function get_cart_subtotal(){return 10*$this->get_cart_contents_count();}
 function get_total(){return number_format($this->get_cart_subtotal()+($this->items?5:0),2);}function set_session(){}
}];
function WC(){return $GLOBALS['woo'];}
require dirname(__DIR__).'/inc/frontend/cart-api.php';
function callRemove($key,$method='POST') {$_SERVER['REQUEST_METHOD']=$method;$_POST=['key'=>$key];try{ctwpml_handle_remove_cart_item();throw new LogicException('No response');}catch(CartResponse $r){return $r;}}
function verifyCart($ok,$msg){if(!$ok)throw new LogicException($msg);}
$a=str_repeat('a',32);$b=str_repeat('b',32);$woo->cart->items=[$a=>['data'=>new LineProduct(),'quantity'=>2,'line_total'=>20],$b=>['data'=>new LineProduct(),'quantity'=>1,'line_total'=>10]];
$nonce=false;verifyCart(callRemove($a)->status===403&&count($woo->cart->items)===2,'Nonce bypass');$nonce=true;
verifyCart(callRemove($a,'GET')->status===405,'GET mutation');verifyCart(callRemove(['bad'])->status===400,'Invalid key');
$r=callRemove($a);verifyCart($r->ok&&$r->data['item_count']===1&&$r->data['total']==='15.00'&&isset($woo->cart->items[$b]),'Wrong line or total');
callRemove($a);verifyCart(count($woo->cart->removed)===1&&isset($woo->cart->items[$b]),'Duplicate request removed another line');
$r=callRemove($b);verifyCart($r->ok&&$r->data['item_count']===0&&$r->data['total']==='0.00','Last line not empty');
echo "Cart review remove: POST/nonce, exact option key, totals, replay and empty cart passed.\n";
