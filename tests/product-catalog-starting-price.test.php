<?php
ob_start();require __DIR__.'/product-grammage-auto.test.php';ob_end_clean();
function is_admin(){return $GLOBALS['catalog_admin']??false;}function is_product(){return $GLOBALS['catalog_single']??false;}function doing_action($name){return $GLOBALS['catalog_loop']??false;}
$parent=$products[500];$settings=array_replace($post,['ctwpml_grams_unit'=>'27','ctwpml_grams_minimum'=>'4','ctwpml_grams_minimum_basis'=>'purchased','ctwpml_grams_bonus'=>'0','ctwpml_grams_minimum_price'=>'110','ctwpml_grams_catalog_regular_price'=>'147,00']);
$_POST=$settings;CTWPML_Grammage::save($parent);$c=CTWPML_Grammage::config($parent);$html=CTWPML_Grammage::catalog_price('RANGE',$parent);
expect($c['catalog_regular_price'],'147.00','localized reference price');expect(str_contains($html,'A partir de'),true,'starting label');expect(str_contains($html,'147,00'),true,'previous price');expect(str_contains($html,'110,00'),true,'actual minimum');expect(str_contains($html,'810,00'),false,'no upper price');expect(str_contains($html,'<del'),true,'strike');
expect(wc_get_product($c['map'][4]['id'])->get_price(),'110.00','reference never reprices actual item');
if(($argv[1]??'')==='card'){echo '<div class="woocommerce"><ul class="products"><li class="product ctwpml-grams-card"><a class="woocommerce-LoopProduct-link"><img src="/fixture.svg"><h2 class="woocommerce-loop-product__title">Produto para escolher quantidade</h2><span class="price">'.$html.'</span></a><a class="button">Escolher quantidade (g)</a></li></ul></div>';exit;}
$saved=$parent->meta;
foreach(['0','-1','1e2',false,[],"<script>",'1.234,56'] as $bad){$_POST=array_replace($settings,['ctwpml_grams_catalog_regular_price'=>$bad]);$n=count($errors);CTWPML_Grammage::save($parent);expect(count($errors),$n+1,'bad reference rejected');expect($parent->meta,$saved,'bad reference preserves settings');}
foreach(['','100','110'] as $value){$_POST=array_replace($settings,['ctwpml_grams_catalog_regular_price'=>$value]);CTWPML_Grammage::save($parent);expect(str_contains(CTWPML_Grammage::catalog_price('RANGE',$parent),'<del'),false,'blank/non-discount reference hidden');}
$_POST=$settings;CTWPML_Grammage::save($parent);$c=CTWPML_Grammage::config($parent);
$catalog_admin=true;expect(CTWPML_Grammage::catalog_price('ORIGINAL',$parent),'ORIGINAL','admin unchanged');$catalog_admin=false;$catalog_single=true;expect(CTWPML_Grammage::catalog_price('ORIGINAL',$parent),'ORIGINAL','single product unchanged');$catalog_loop=true;expect(str_contains(CTWPML_Grammage::catalog_price('ORIGINAL',$parent),'A partir de'),true,'related catalog loop');$catalog_single=false;$catalog_loop=false;
expect(CTWPML_Grammage::catalog_price('ORIGINAL',$products[200]),'ORIGINAL','ordinary product unchanged');
$first=wc_get_product($c['map'][4]['id']);$first->stock=false;$html=CTWPML_Grammage::catalog_price('RANGE',$parent);expect(str_contains($html,'162,00'),true,'first available price');expect(str_contains($html,'147,00'),false,'reference never applied to another size');
foreach($c['map'] as $row)wc_get_product($row['id'])->stock=false;expect(str_contains(CTWPML_Grammage::catalog_price('RANGE',$parent),'Indisponível'),true,'unavailable family');
echo "Catalog starting price: real available minimum, optional localized reference, no maximum, hidden invalid discount, protected settings, native prices and ordinary/single contexts preserved.\n";
