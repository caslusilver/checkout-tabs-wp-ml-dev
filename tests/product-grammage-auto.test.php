<?php
/** Generic fixtures only: no WordPress database, shop, payment or order is called. */
require __DIR__.'/product-grammage.test.php';
function sanitize_text_field($s){return strip_tags($s);}function get_option($k,$default=false){return $GLOBALS['fixture_options'][$k]??$default;}
function wc_get_weight($v,$to,$from){return $to==='g'?$v*1000:$v;}
function wp_trash_post($id){$GLOBALS['products'][$id]->status='trash';return $GLOBALS['products'][$id];}
class WC_Product_Simple extends Product {
    public array $props=[];
    function __construct(){parent::__construct(0,'simple','');}
    function __call($method,$args){
        if(str_starts_with($method,'set_')){$key=substr($method,4);$this->props[$key]=$args[0];if(in_array($key,['sku','price','status'],true))$this->$key=$args[0];if($key==='stock_status')$this->stock=$args[0]==='instock';return;}
        throw new RuntimeException($method);
    }
    function get_name(){return $this->props['name']??'Generated fixture';}
    function get_data(){return array_merge($this->props,['price'=>$this->price]);}
    function set_props($props){foreach($props as $k=>$v)$this->{'set_'.$k}($v);}
    function save(){if(!empty($GLOBALS['fixture_save_fail'])&&--$GLOBALS['fixture_save_fail']===0)throw new RuntimeException('fixture save failure');if(!$this->id)$this->id=++$GLOBALS['fixture_product_id'];$GLOBALS['products'][$this->id]=$this;return $this->id;}
}
$fixture_product_id=1000;$parent=$products[500]=new Product(500,'grouped','DEMO-');
$base=CTWPML_Grammage::config($parent);
$post=['ctwpml_grammage_nonce'=>'fixture','ctwpml_grams_enabled'=>'yes','ctwpml_grams_mode'=>'auto','ctwpml_grams_unit'=>'10','ctwpml_grams_bonus'=>'0','ctwpml_grams_minimum'=>'4','ctwpml_grams_minimum_basis'=>'delivered','ctwpml_grams_digits'=>'4','ctwpml_grams_sku_basis'=>'delivered','ctwpml_grams_extra'=>'34','ctwpml_grams_packing'=>'2','ctwpml_grams_available'=>'yes'];
$settings=CTWPML_Grammage_Catalog::settings($post,array_replace($base,['unit'=>'10','bonus'=>0]));
$plan=CTWPML_Grammage_Catalog::plan($parent,$settings);expect($plan[4]['sku'],'DEMO-0004','auto four digit suffix');expect($plan[34]['sku'],'DEMO-0034','custom mapped automatically');
expect(CTWPML_Grammage_Catalog::sku('DEMO-',10000,$settings),'DEMO-10000','never truncate above mask width');
expect(CTWPML_Grammage_Catalog::minimum(array_replace($settings,['bonus'=>2])),2,'minimum total 4 with gift 2 starts purchased 2');
expect(CTWPML_Grammage_Catalog::minimum(array_replace($settings,['bonus'=>2,'minimum_basis'=>'purchased'])),4,'minimum purchased can remain 4');
expect(CTWPML_Grammage_Catalog::sku('DEMO-',4,array_replace($settings,['bonus'=>2])),'DEMO-0006','SKU includes gift by default');
expect(CTWPML_Grammage_Catalog::sku('DEMO-',4,array_replace($settings,['bonus'=>2,'sku_basis'=>'purchased'])),'DEMO-0004','optional SKU basis');
$products[600]=new Product(600,'simple','DEMO-0014','1');$before=count($products);rejects(fn()=>CTWPML_Grammage_Catalog::prepare($parent,$settings),409);expect(count($products),$before,'late collision creates no preceding children');expect($products[600]->price,'1','never overwrite old product');unset($products[600]);
$admin=false;rejects(fn()=>CTWPML_Grammage_Catalog::prepare($parent,$settings),403);$admin=true;$wpdb->locked=false;rejects(fn()=>CTWPML_Grammage_Catalog::prepare($parent,$settings),409);$wpdb->locked=true;
$fixture_denied_caps=['publish_products'];rejects(fn()=>CTWPML_Grammage_Catalog::prepare($parent,$settings),403);$fixture_denied_caps=[];
$_POST=$post;CTWPML_Grammage::save($parent);$c=CTWPML_Grammage::config($parent);expect(count($c['map']),15,'four through thirty plus custom');expect($c['map'][4]['sku'],'DEMO-0004','actual SKU saved');
$child=wc_get_product($c['map'][4]['id']);expect($child->price,'40.00','native price');expect($child->props['weight'],'0.006000','native shipping weight includes packaging');expect($child->props['catalog_visibility'],'hidden','children hidden');
$ids=array_column($c['map'],'id');CTWPML_Grammage::save($parent);expect(array_column(CTWPML_Grammage::config($parent)['map'],'id'),$ids,'replay reuses exact child IDs');
$productsBefore=count($products);$oldId=$c['map'][4]['id'];$_POST['ctwpml_grams_unit']='12';CTWPML_Grammage::save($parent);expect(count($products),$productsBefore,'price update does not duplicate');expect(wc_get_product($oldId)->price,'48.00','only generated price synchronized');expect($products[4]->price,'48.00','legacy product untouched');
$fixture_denied_products=[$oldId];rejects(fn()=>CTWPML_Grammage_Catalog::prepare($parent,$settings),403);$fixture_denied_products=[];
// Full module/cart path, snapshot and normal coupon/shipping code keep native line identity.
$woo->session->stored=null;CTWPML_Grammage::add(500,'4');expect($woo->cart->lines[md5((string)$oldId)]['quantity'],1,'generated native child cart identity');
$beforeUnknown=count($products);rejects(fn()=>CTWPML_Grammage::add(500,'36'),422);expect(count($products),$beforeUnknown,'public unknown quantities never create products');
// Reproduce the operator's report: valid prices/links but unchecked availability saves out-of-stock children.
$_POST=array_replace($post,['ctwpml_grams_unit'=>'27']);unset($_POST['ctwpml_grams_available']);CTWPML_Grammage::save($parent);$unavailable=CTWPML_Grammage::config($parent);expect($unavailable['available'],false,'unchecked stock is a real saved state');
$blockedChild=wc_get_product($unavailable['map'][4]['id']);expect($blockedChild->price,'108.00','correct price does not imply stock');expect($blockedChild->stock,false,'unchecked generated child is out of stock');rejects(fn()=>CTWPML_Grammage::add(500,'4'),409);
expect(str_contains(CTWPML_Grammage::shortcode(['produto'=>500]),'fora de estoque'),true,'public options retain the actual reason');
expect(str_contains(CTWPML_Grammage::saved_status($parent),'0 disponíveis'),true,'admin reports saved zero availability');
expect(str_contains(CTWPML_Grammage::saved_status($parent),'Marque Liberar compra'),true,'admin explains how to restore availability');
$_POST['ctwpml_grams_available']='yes';CTWPML_Grammage::save($parent);expect(CTWPML_Grammage::config($parent)['map'][4]['id'],$blockedChild->id,'stock correction does not create duplicate products');expect(CTWPML_Grammage::add(500,'4')['product_id'],$blockedChild->id,'cart allowed only after explicit stock save');
expect(str_contains(CTWPML_Grammage::saved_status($parent),'15 disponíveis'),true,'saved status becomes ready after restock');
$_POST=array_replace($post,['ctwpml_grams_unit'=>'12']);CTWPML_Grammage::save($parent);
$_POST['ctwpml_grams_bonus']='2';CTWPML_Grammage::save($parent);$c=CTWPML_Grammage::config($parent);expect($c['map'][2]['sku'],'DEMO-0004','campaign total minimum 4');expect(wc_get_product($c['map'][2]['id'])->price,'24.00','pay two grams, receive four');
$_POST['ctwpml_grams_bonus']='0';CTWPML_Grammage::save($parent);expect(CTWPML_Grammage::config($parent)['map'][4]['id'],$oldId,'returning campaign reuses owned inactive children');$_POST['ctwpml_grams_bonus']='2';CTWPML_Grammage::save($parent);
// Visual association uses product ID; no typed suffix is necessary.
$linked=$products[700]=new Product(700,'grouped','OTHER-');$_POST=array_replace($post,['ctwpml_grams_mode'=>'existing','ctwpml_grams_links'=>[['grams'=>'4','product'=>200]]]);$products[200]->price='40.00';CTWPML_Grammage::save($linked);expect(CTWPML_Grammage::config($linked)['map'][4]['id'],200,'visual ID association');
// Failure halfway through a new preparation trashes created rows and leaves config unenabled.
$failed=$products[800]=new Product(800,'grouped','FAIL-');$fixture_save_fail=3;$_POST=$post;$errorsBefore=count($errors);CTWPML_Grammage::save($failed);expect(count($errors),$errorsBefore+1,'write failure surfaced');expect(CTWPML_Grammage::config($failed)['enabled'],false,'failed preparation not enabled');
foreach($products as $p)if($p->is_type('simple')&&str_starts_with($p->sku,'FAIL-'))expect($p->status,'trash','partial creations rolled back');
echo "Auto catalog: deterministic SKU/mask, both minimum/bonus bases, optional gift, preflight collisions, admin permissions/lock, native hidden children/price/weight, replay, manual ID lookup, native cart identity and partial-write rollback passed.\n";
