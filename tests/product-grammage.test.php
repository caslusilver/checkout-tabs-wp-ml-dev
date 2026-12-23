<?php
/** Real module/template with isolated Woo adapters. Does not call a shop or database. */
define('ABSPATH',__DIR__.'/'); define('CHECKOUT_TABS_WP_ML_DIR',dirname(__DIR__).'/'); define('CHECKOUT_TABS_WP_ML_URL','https://fixture.example.test/plugin/');
$hooks=[];$products=[];$admin=true;$nonce=true;$errors=[];$transients=[];
function add_action($tag,$cb,...$args){$GLOBALS['hooks'][$tag]=$cb;}function add_filter(...$args){}function add_shortcode($tag,$cb){$GLOBALS['hooks'][$tag]=$cb;}function remove_action(...$args){$GLOBALS['removed'][]=$args;}
function wp_unslash($v){return $v;}function wp_verify_nonce(...$args){return $GLOBALS['nonce'];}function current_user_can(...$args){return $GLOBALS['admin']&&!in_array($args[0],$GLOBALS['fixture_denied_caps']??[],true)&&!($args[0]==='edit_post'&&in_array($args[1]??0,$GLOBALS['fixture_denied_products']??[],true));}
function wc_get_product($id){return $GLOBALS['products'][$id]??false;}function wc_get_product_id_by_sku($sku){foreach($GLOBALS['products'] as $p)if($p->sku===$sku&&$p->status!=='trash')return $p->id;return 0;}
function wc_get_price_decimals(){return 2;}function wc_format_decimal($v,$n=2){return is_numeric(str_replace(',','.',(string)$v))?number_format((float)str_replace(',','.',(string)$v),$n,'.',''):'';}
function sanitize_textarea_field($s){return strip_tags($s);}function wc_get_cart_url(){return 'https://fixture.example.test/cart/';}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}function esc_attr($s){return esc_html($s);}function esc_url($s){return esc_html($s);}function wp_json_encode($s){return json_encode($s,JSON_UNESCAPED_UNICODE);}
function get_queried_object_id(){return $GLOBALS['fixture_queried_id']??100;}function get_the_ID(){return $GLOBALS['fixture_post_id']??get_queried_object_id();}function shortcode_atts($defaults,$atts,...$args){return array_replace($defaults,$atts);}function absint($s){return abs((int)$s);}
function wp_enqueue_style(...$args){}function wp_enqueue_script(...$args){}function wp_style_is(...$args){return true;}function wp_print_styles(...$args){}
function checkout_tabs_wp_ml_get_version(){return '3.4.35';}function admin_url($path){return 'https://fixture.example.test/'.$path;}function wp_create_nonce(...$args){return 'fixture-nonce';}
function wc_get_price_to_display($p,$args=[]){return (float)($args['price']??$p->price)*($args['qty']??1);}function wc_price($v){return '<span class="amount">&#82;&#36;&nbsp;'.number_format((float)$v,2,',','.').'</span>';}function wp_strip_all_tags($s){return strip_tags($s);}
function wc_get_checkout_url(){return 'https://fixture.example.test/checkout/';}
function get_theme_mod(...$args){return 0;}function get_bloginfo(...$args){return 'Loja de teste';}function home_url($p=''){return 'https://fixture.example.test'.$p;}function wc_get_page_permalink($s){return home_url('/shop/');}
function wp_kses_post($s){return $s;}function wpautop($s){return '<p>'.$s.'</p>';}
function check_ajax_referer(...$args){return $GLOBALS['nonce'];}function nocache_headers(){}function wp_parse_url($s,$part){return parse_url($s,$part);}function wc_load_cart(){}
function maybe_unserialize($s){return is_string($s)&&str_starts_with($s,'a:')?unserialize($s):$s;}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}function set_transient($k,$v,...$args){$GLOBALS['transients'][$k]=$v;}
function woocommerce_mini_cart(){echo '<div>Native cart fixture</div>';}function apply_filters($tag,$v,...$args){return $tag==='woocommerce_add_to_cart_validation'?($GLOBALS['allow_add']??true):($tag==='woocommerce_update_cart_validation'?($GLOBALS['allow_update']??true):$v);}
class JsonResponse extends RuntimeException {function __construct(public $data,public $status,public $ok){parent::__construct('json');}}
function wp_send_json_error($d,$s=400){throw new JsonResponse($d,$s,false);}function wp_send_json_success($d){throw new JsonResponse($d,200,true);}
class WC_Admin_Meta_Boxes {static function add_error($m){$GLOBALS['errors'][]=$m;}}
class Product {
    public array $meta=[],$children=[];public bool $stock=true,$purchasable=true,$sold=false;public int $stockLimit=1000;public string $status='publish';
    function __construct(public int $id,public string $type,public string $sku,public string $price=''){}
    function get_id(){return $this->id;}function is_type($type){return $this->type===$type;}function get_sku(){return $this->sku;}function get_status(){return $this->status;}function get_price(){return $this->price;}
    function get_meta($k,...$args){return $this->meta[$k]??'';}function update_meta_data($k,$v){$this->meta[$k]=$v;}function delete_meta_data($k){unset($this->meta[$k]);}function save_meta_data(){}
    function get_children(){return $this->children;}function set_children($v){$this->children=$v;}function is_purchasable(){return $this->purchasable;}function is_in_stock(){return $this->stock;}function has_enough_stock($n){return $this->stock&&$n<=$this->stockLimit;}function is_sold_individually(){return CTWPML_Grammage::generated_multiplier($this->sold,$this);}
    function get_name(){return $this->id===100?'Produto 1':'Filho de teste';}function get_image_id(){return 0;}function get_gallery_image_ids(){return [];}function get_image(...$args){return '<img class="'.esc_attr($args[1]['class']??'cg-main-image').'" src="/fixture.svg" alt="Produto">';}
    function get_tax_status(){return 'taxable';}function get_tax_class(){return '';}
    function get_short_description(){return 'Uma descrição de referência, sem alteração do catálogo.';}function get_description(){return 'Descrição completa preservada.';}function get_price_suffix(){return '';}
}
class Cart {
    public array $lines=[];public bool $reject=false,$normalize=false;public int $writes=0;
    function get_cart(){return $this->lines;}function generate_cart_id($id,...$args){return md5((string)$id);}function find_product_in_cart($key){return isset($this->lines[$key])?$key:'';}
    function add_to_cart($id,$qty){if($this->reject)return false;$k=md5((string)$id);$this->lines[$k]=['product_id'=>$id,'variation_id'=>0,'quantity'=>$qty,'data'=>wc_get_product($id)];$this->writes++;return $k;}
    function remove_cart_item($k){unset($this->lines[$k]);return true;}function calculate_totals(){}function set_session(){WC()->session->data['cart']=$this->lines;}function get_cart_hash(){return md5(serialize($this->lines));}
    function set_quantity($key,$qty,$refresh=false){if($this->reject)return false;$this->lines[$key]['quantity']=$this->normalize?1:$qty;return true;}function set_cart_contents($lines){$this->lines=$lines;}
}
class Session {
    public array $data=[];public ?array $stored=null;
    function get($k,$d=[]){return $this->data[$k]??$d;}function get_session_data_from_storage(){return $this->stored??$this->data;}function set_customer_session_cookie($v){}function get_customer_id(){return 'fixture-session';}function save_data(){}
}
$woo=(object)['cart'=>new Cart(),'session'=>new Session()];function WC(){return $GLOBALS['woo'];}
$wpdb=new class {public bool $locked=true;public int $releases=0;function prepare($s,...$args){return $s;}function get_var($sql){if(str_contains($sql,'RELEASE_LOCK'))$this->releases++;return $this->locked?1:0;}};
function expect($a,$b,$m){if($a!==$b)throw new RuntimeException($m.' '.var_export([$a,$b],true));}
function rejects($fn,$code){try{$fn();}catch(DomainException $e){expect($e->getCode(),$code,'rejection');return;}throw new RuntimeException('Expected rejection');}
$products[100]=new Product(100,'grouped','2104');$products[4]=new Product(4,'simple','2104006','48.00');$products[10]=new Product(10,'simple','210412','120.00');$products[34]=new Product(34,'simple','210436','408.00');$products[200]=new Product(200,'simple','OTHER','15.00');
require dirname(__DIR__).'/inc/products/class-grammage.php';
$_POST=['ctwpml_grammage_nonce'=>'fixture','ctwpml_grams_enabled'=>'yes','ctwpml_grams_unit'=>'12','ctwpml_grams_bonus'=>'2','ctwpml_grams_rows'=>"4=006\n10=12\n34=36"];
CTWPML_Grammage::save($products[100]);expect($errors,[],'settings');
$c=CTWPML_Grammage::config($products[100]);expect($c['map'][4]['sku'],'2104006','literal zero suffix');expect($c['map'][10]['sku'],'210412','literal other suffix');expect($products[100]->children,[4,10,34],'native child ids');
if (($argv[1]??'')==='markup') {echo CTWPML_Grammage::shortcode(['produto'=>100]);exit;}
foreach(['','0','3','5','4.5','-4','2e2',[],1000000000] as $g)rejects(fn()=>CTWPML_Grammage::grams($g),422);
expect(CTWPML_Grammage::resolve(100,'34')[0]->id,34,'custom above 30');rejects(fn()=>CTWPML_Grammage::resolve(100,'8'),422);
expect(CTWPML_Grammage::parse('4=@2104006','OTHER',100)[4]['sku'],'2104006','full SKU override');
foreach(["4=006\n4=12","4=006\n10=006",'4=missing','4=<html>'] as $rows)rejects(fn()=>CTWPML_Grammage::parse($rows,'2104',100),422);
$products[4]->price='1.00';rejects(fn()=>CTWPML_Grammage::resolve(100,'4'),409);CTWPML_Grammage::save($products[100]);expect(CTWPML_Grammage::config($products[100]),$c,'invalid save preserves config');$products[4]->price='48.00';
$products[4]->stock=false;rejects(fn()=>CTWPML_Grammage::resolve(100,'4'),409);$products[4]->stock=true;
$products[4]->sku='changed';rejects(fn()=>CTWPML_Grammage::resolve(100,'4'),422);$products[4]->sku='2104006';
$admin=false;$products[100]->status='draft';rejects(fn()=>CTWPML_Grammage::resolve(100,'4'),404);$admin=true;$products[100]->status='publish';
$before=$products[100]->meta; $nonce=false;CTWPML_Grammage::save($products[100]);expect($products[100]->meta,$before,'nonce settings denied');$nonce=true;$admin=false;CTWPML_Grammage::save($products[100]);expect($products[100]->meta,$before,'cap settings denied');$admin=true;
$woo->cart->add_to_cart(200,2);$allow_add=false;rejects(fn()=>CTWPML_Grammage::add(100,'4'),409);expect(count($woo->cart->lines),1,'Woo validation filters preserved');$allow_add=true;
$r=CTWPML_Grammage::add(100,'4');expect($r['product_id'],4,'server resolves child, not family');expect(count($woo->cart->lines),2,'other items preserved');
CTWPML_Grammage::add(100,'4');expect($woo->cart->lines[md5('4')]['quantity'],1,'replay never multiplies');
rejects(fn()=>CTWPML_Grammage::add(100,'10'),409);$woo->cart->reject=true;rejects(fn()=>CTWPML_Grammage::add(100,'10',true),409);expect(isset($woo->cart->lines[md5('4')]),true,'native reject never removes old');$woo->cart->reject=false;
CTWPML_Grammage::add(100,'10',true);expect(isset($woo->cart->lines[md5('4')]),false,'explicit replacement');expect($woo->cart->lines[md5('200')]['quantity'],2,'other native product unchanged');
$item=new class {public array $meta=[];function add_meta_data($k,$v,...$args){$this->meta[$k]=$v;}};
CTWPML_Grammage::order_item($item,'key',['data'=>$products[10]],null);expect($item->meta['Gramas comprados'],10,'purchased');expect($item->meta['Gramas entregues'],12,'delivered');expect($item->meta['_ctwpml_grammage_sku'],'210412','frozen SKU');$c['bonus']=0;$products[100]->meta[CTWPML_Grammage::META]=$c;expect($item->meta['Gramas entregues'],12,'existing order audit immutable');
function request($expected){try{CTWPML_Grammage::ajax();}catch(JsonResponse $r){expect($r->status,$expected,'ajax status');return $r;}throw new RuntimeException('No JSON');}
$_SERVER=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://fixture.example.test'];$_POST=['product'=>'100','grams'=>'4','nonce'=>'fixture'];
$nonce=false;request(403);$nonce=true;$_SERVER['HTTP_ORIGIN']='https://evil.example.test';request(403);$_SERVER['HTTP_ORIGIN']='https://fixture.example.test';
$_POST['product']=[];request(422);$_POST['product']='100';$_POST['replace']='1';$_POST['price']='0.01';$_POST['sku']='OTHER';$r=request(200);expect($r->data['product_id'],4,'posted price/SKU ignored');expect(isset($r->data['fragments']),true,'native fragment contract');
$wpdb->locked=false;request(409);$wpdb->locked=true;
$woo->session->stored=['cart'=>['different'=>'latest']];$writes=$woo->cart->writes;request(409);expect($woo->cart->writes,$writes,'stale tab cannot overwrite latest cart');$woo->session->stored=null;
$_POST['grams']='5';request(422);expect($wpdb->releases>0,true,'lock released on failures');
// Core can legitimately normalize the current cart after loading; compare persisted state with the pre-normalization snapshot.
$_POST['grams']='4';$_REQUEST['action']='ctwpml_grammage_add';CTWPML_Grammage::snapshot();$woo->session->stored=$woo->session->data;$woo->session->data['cart']['core-normalization']='local';request(200);
$c['enabled']=false;$products[100]->meta[CTWPML_Grammage::META]=$c;rejects(fn()=>CTWPML_Grammage::resolve(100,'4'),404);
echo "Product grammage: mapping, zero preservation, native prices/IDs, stock, input/permission/CSRF/origin, order audit, explicit replace, replay and stale-session guards passed.\n";
