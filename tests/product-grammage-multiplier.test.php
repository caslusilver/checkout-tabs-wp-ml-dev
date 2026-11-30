<?php
/** Actual module, isolated Woo adapters; never writes to a store. */
ob_start();require __DIR__.'/product-grammage-auto.test.php';ob_end_clean();
$parent=$products[500];$c=CTWPML_Grammage::config($parent);$c['enabled']=true;$parent->meta[CTWPML_Grammage::META]=$c;
$woo->cart->lines=[];$woo->cart->add_to_cart(200,2);$woo->session->stored=null;
$child=wc_get_product($c['map'][30]['id']);$sku=$child->get_sku();
$r=CTWPML_Grammage::add(500,'30',false,'6');$key=md5((string)$child->get_id());expect($woo->cart->lines[$key]['quantity'],6,'six native units');expect($r['grams_total'],192,'30 + 2 bonus times six');expect($child->get_sku(),$sku,'SKU unchanged');
CTWPML_Grammage::add(500,'30',false,6);expect($woo->cart->lines[$key]['quantity'],6,'repeat sets six, never twelve');expect($woo->cart->lines[md5('200')]['quantity'],2,'other product preserved');
CTWPML_Grammage::add(500,'30',false,3);expect($woo->cart->lines[$key]['quantity'],3,'absolute update');
CTWPML_Grammage::add(500,'30');expect($woo->cart->lines[$key]['quantity'],3,'old cached request without quantity preserves existing units');
foreach([0,7,-1,'1.0',1.0,'06','1e0',true,[],null] as $bad)rejects(fn()=>CTWPML_Grammage::quantity($bad),422);
$child->stockLimit=2;rejects(fn()=>CTWPML_Grammage::add(500,'30',false,6),409);expect($woo->cart->lines[$key]['quantity'],3,'stock failure preserves cart');$child->stockLimit=1000;
$allow_update=false;rejects(fn()=>CTWPML_Grammage::add(500,'30',false,4),409);expect($woo->cart->lines[$key]['quantity'],3,'extension validation preserved');$allow_update=true;
$woo->cart->reject=true;rejects(fn()=>CTWPML_Grammage::add(500,'30',false,4),409);expect($woo->cart->lines[$key]['quantity'],3,'write rejection preserves selection');$woo->cart->reject=false;
$woo->cart->normalize=true;rejects(fn()=>CTWPML_Grammage::add(500,'30',false,4),409);expect($woo->cart->lines[$key]['quantity'],3,'extension normalization restores exact earlier cart');expect($woo->cart->lines[md5('200')]['quantity'],2,'failed update preserves other product');$woo->cart->normalize=false;
rejects(fn()=>CTWPML_Grammage::add(500,'4',false,2),409);expect($woo->cart->lines[$key]['quantity'],3,'other size needs explicit confirmation');
CTWPML_Grammage::add(500,'4',true,2);expect(isset($woo->cart->lines[$key]),false,'confirmed replace');
// Old generated products marked individually become compatible without a remote migration.
$child->sold=true;expect($child->is_sold_individually(),false,'mapped generated old product supports units');
$child->stockLimit=2;$html=CTWPML_Grammage::shortcode(['produto'=>500]);preg_match('/data-config="([^"]+)"/',$html,$matched);$config=json_decode(html_entity_decode($matched[1],ENT_QUOTES,'UTF-8'),true);expect(array_keys($config['options'][30]['totals']),[1,2],'UI offers only units permitted by stock');$child->stockLimit=1000;
$products[200]->sold=true;expect($products[200]->is_sold_individually(),true,'ordinary single-sale restriction preserved');$products[200]->sold=false;
$child->sku='changed';expect($child->is_sold_individually(),true,'wrong SKU never bypasses single-sale rule');$child->sku=$sku;
// Actual HTTP handler accepts quantity, ignores client pricing and returns configured checkout URL.
$_SERVER=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://fixture.example.test'];$_POST=['product'=>'500','grams'=>'4','quantity'=>'6','replace'=>'1','price'=>'0.01','checkout_url'=>'https://evil.example.test/'];
$woo->session->data['cart']=selfCart();$woo->session->stored=null;
(new ReflectionProperty(CTWPML_Grammage::class,'cart_snapshot'))->setValue(null,null);
function selfCart(){return WC()->cart->get_cart();}
$r=request(200);expect($r->data['quantity'],6,'endpoint quantity');expect($r->data['checkout_url'],wc_get_checkout_url(),'checkout URL comes only from server');expect($r->data['grams_total'],36,'4 + 2 bonus times six');
$_POST['quantity']='7';request(422);expect($woo->cart->lines[md5((string)$r->data['product_id'])]['quantity'],6,'invalid quantity cannot mutate saved cart');
echo "Multiplier: 1..6 server validation, native quantities/SKU, delivered bonus, replay, absolute update, legacy payload, stock/single-sale/extension guards, replace and configured checkout URL passed.\n";
