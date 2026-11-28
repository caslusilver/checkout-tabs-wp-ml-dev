<?php
/** Exercise the actual link controller, not a visual mock. Redirect terminates like WordPress. */
require __DIR__.'/recovery-offers.test.php';
function wc_get_checkout_url(){return 'https://shop.example.test/checkout/';}
function wc_get_cart_url(){return 'https://shop.example.test/cart/';}
function wc_get_page_permalink($page){return 'https://shop.example.test/'.$page.'/';}
function get_header(){throw new LogicException('Recovery must not render a theme header');}
function get_footer(){throw new LogicException('Recovery must not render a theme footer');}
function wp_safe_redirect($url){
    $result=['redirect'=>$url,'cart'=>array_values(WC()->cart->contents),'coupons'=>WC()->cart->codes,'saved'=>WC()->session->saved,'deadline'=>$GLOBALS['wpdb']->offer['deadline'],'notices'=>$GLOBALS['offer_notices']??[]];
    echo 'OFFER_REDIRECT_JSON:'.json_encode($result)."\n";exit;
}
$mode=$argv[1]??'legacy';
$woo->cart=new class extends Offer_Cart {function is_empty(){return !$this->contents;}};
$woo->session=new class {
    public array $data=[];public bool $saved=false;
    function get($k,$d=[]){return $this->data[$k]??$d;}function set($k,$v){$this->data[$k]=$v;}
    function __unset($k){unset($this->data[$k]);}function set_customer_session_cookie($yes){}function save_data(){$this->saved=true;}
};
$row['items']=json_encode([['product_id'=>42,'name'=>'Nome antigo de referência','quantity'=>2]]);$row['deadline']=0;$row['issued']=time();$row['mode']='restore';$wpdb->offer=$row;
if($mode==='repeat'){$key=$woo->cart->generate_cart_id(42,0,[],[]);$woo->cart->contents[$key]=['quantity'=>7];}
if($mode!=='preview'){$key=$woo->cart->generate_cart_id(999,0,[],[]);$woo->cart->contents[$key]=['quantity'=>3];}
if($mode==='variation'){
    $offer_products[43]=new class extends Offer_Product {function is_type($type){return $type==='variation';}function get_parent_id(){return 10;}function get_variation_attributes(){return ['attribute_pa_size'=>'m'];}};
    $wpdb->offer['items']=json_encode([['product_id'=>43,'quantity'=>1]]);
}
if($mode==='unavailable')$offer_products[42]=false;
$_GET=['ctwpml_offer'=>str_repeat('a',64)];$_SERVER=['REQUEST_METHOD'=>'GET','HTTP_USER_AGENT'=>$mode==='preview'?'WhatsApp/2.0':'Mozilla/5.0','HTTP_ACCEPT'=>$mode==='preview'?'*/*':'text/html'];
CTWPML_Recovery_Offers::landing();
