<?php
/** Real module and cart endpoint; isolated products/session. No store requests. */
ob_start();require __DIR__.'/product-grammage.test.php';ob_end_clean();
$parent=$products[100];$c=CTWPML_Grammage::config($parent);$c['enabled']=true;$c['bonus']=2;$parent->meta[CTWPML_Grammage::META]=$c;
expect(CTWPML_Grammage::cart_grams($products[4],1),6,'4 purchased + 2 bonus');
expect(CTWPML_Grammage::cart_grams($products[10],2),24,'quantity multiplies delivered grams');
expect(CTWPML_Grammage::cart_grams($products[200],1),null,'ordinary item has no invented grams');
expect(CTWPML_Grammage::cart_grams($products[10],0),null,'empty line has no grams');
$products[10]->sku='wrong';expect(CTWPML_Grammage::cart_grams($products[10],1),null,'SKU mismatch does not infer digits');$products[10]->sku='210412';
$c['bonus']=0;$parent->meta[CTWPML_Grammage::META]=$c;expect(CTWPML_Grammage::cart_grams($products[10],2),20,'without gift');
$c['bonus']=2;$parent->meta[CTWPML_Grammage::META]=$c;
expect(CTWPML_Grammage::catalog_classes(['product'],$parent),['product','ctwpml-grams-card'],'family scoped card');
expect(CTWPML_Grammage::catalog_classes(['product'],$products[200]),['product'],'ordinary class unchanged');
expect(CTWPML_Grammage::catalog_button('Ver produtos',$parent),'Escolher quantidade (g)','clear native CTA');
expect(CTWPML_Grammage::catalog_button('Comprar',$products[200]),'Comprar','ordinary CTA unchanged');
$c['enabled']=false;$parent->meta[CTWPML_Grammage::META]=$c;expect(CTWPML_Grammage::catalog_classes(['product'],$parent),['product'],'disabled family unchanged');$c['enabled']=true;$parent->meta[CTWPML_Grammage::META]=$c;

if (($argv[1]??'')==='catalog') {
    // Native Woo content-product template, with only its helpers isolated.
    class VisibleFamily extends Product { function is_visible(){return true;} }
    class_alias(Product::class,'WC_Product');
    $product=new VisibleFamily(100,'grouped','2104');$product->meta=$parent->meta;$product->children=$parent->children;
    function wc_product_class($class,$p){echo 'class="'.esc_attr(implode(' ',CTWPML_Grammage::catalog_classes(['product'],$p))).'"';}
    function do_action($tag){global $product;
        if($tag==='woocommerce_before_shop_loop_item'){CTWPML_Grammage::catalog_assets();echo '<a class="woocommerce-LoopProduct-link" href="/produto-1/">';}
        if($tag==='woocommerce_before_shop_loop_item_title')echo $product->get_image();
        if($tag==='woocommerce_shop_loop_item_title')echo '<h2 class="woocommerce-loop-product__title">'.esc_html($product->get_name()).'</h2>';
        if($tag==='woocommerce_after_shop_loop_item_title'){echo '<span class="price">'.CTWPML_Grammage::catalog_price('RANGE',$product).'</span>';CTWPML_Grammage::catalog_hint();}
        if($tag==='woocommerce_after_shop_loop_item')echo '</a><a class="button" href="/produto-1/">'.esc_html(CTWPML_Grammage::catalog_button('Ver produtos',$product)).'</a>';
    }
    echo '<div class="woocommerce"><ul class="products columns-1">';require getenv('WC_PRODUCT_TEMPLATE');echo '</ul></div>';exit;
}

function wc_placeholder_img_src(){return '';}
class PresentationCart extends Cart {
    function get_cart_contents_count(){return array_sum(array_column($this->lines,'quantity'));}
    function get_cart_subtotal(){return '240.00';}function get_total(){return '240.00';}
}
$woo->cart=new PresentationCart();$woo->cart->lines=[str_repeat('a',32)=>['product_id'=>10,'data'=>$products[10],'quantity'=>2,'line_total'=>240],str_repeat('b',32)=>['product_id'=>200,'data'=>$products[200],'quantity'=>1,'line_total'=>15]];
require dirname(__DIR__).'/inc/frontend/cart-api.php';
try {ctwpml_handle_get_cart_thumbs();throw new RuntimeException('No response');}catch(JsonResponse $r){
    expect($r->status,200,'read endpoint response');expect($r->data['items'][0]['quantity'],2,'units unchanged');expect($r->data['items'][0]['grams_total'],24,'delivered grams exposed');expect($r->data['items'][1]['grams_total'],null,'ordinary endpoint line unchanged');
}
echo "Presentation: native scoped card/CTA, disabled and ordinary products unchanged; delivered grams with/without bonus, quantities, SKU identity and real cart API passed.\n";
