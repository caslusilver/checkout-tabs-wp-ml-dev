<?php
/** Real pricing/preparation/cart contracts, isolated Woo adapters. No store calls. */
ob_start();require __DIR__.'/product-grammage-auto.test.php';ob_end_clean();
$parent=$products[500];
$settings=array_replace($post,['ctwpml_grams_unit'=>'27','ctwpml_grams_bonus'=>'0','ctwpml_grams_minimum'=>'4','ctwpml_grams_minimum_basis'=>'purchased','ctwpml_grams_minimum_price'=>'110,00']);
$_POST=array_replace($settings,['ctwpml_grams_minimum_price'=>'']);CTWPML_Grammage::save($parent);$before=CTWPML_Grammage::config($parent);
$_POST=$settings;CTWPML_Grammage::save($parent);$c=CTWPML_Grammage::config($parent);
expect($c['minimum_price'],'110.00','localized override saved');expect($c['map'][4]['id'],$before['map'][4]['id'],'minimum reuses child');expect($c['map'][6]['id'],$before['map'][6]['id'],'larger size reuses child');
$first=wc_get_product($c['map'][4]['id']);$next=wc_get_product($c['map'][6]['id']);expect($first->get_price(),'110.00','actual native first price');expect($next->get_price(),'162.00','larger size remains per gram');expect(CTWPML_Grammage::resolve(500,'4')[0]->get_id(),$first->get_id(),'server guard accepts configured override');
$html=CTWPML_Grammage::shortcode(['produto'=>500]);preg_match('/data-config="([^"]+)"/',$html,$match);$config=json_decode(html_entity_decode($match[1],ENT_QUOTES,'UTF-8'),true);
expect(str_contains($config['options'][4]['totals'][6],'660,00'),true,'six minimum units display native 660');expect(str_contains($config['options'][6]['price'],'162,00'),true,'next display stays 162');
if(($argv[1]??'')==='front'){echo $html;exit;}
$woo->cart->lines=[];$woo->session->stored=null;$result=CTWPML_Grammage::add(500,4,false,6);expect($result['quantity'],6,'native quantity');expect($result['grams_total'],24,'grams unchanged by price');expect($woo->cart->get_cart()[md5((string)$first->get_id())]['data']->get_price(),'110.00','cart uses actual first price');
$snapshot=$parent->meta;
foreach(['0','-1','abc110','1e2',[],true,'1.234,56','0.000001'] as $bad){$_POST=array_replace($settings,['ctwpml_grams_minimum_price'=>$bad]);$count=count($errors);CTWPML_Grammage::save($parent);expect(count($errors),$count+1,'invalid override rejected');expect($parent->meta,$snapshot,'invalid save preserves family');expect($first->get_price(),'110.00','invalid save preserves native price');}
$_POST=array_replace($settings,['ctwpml_grams_minimum_price'=>'120']);$nonce=false;CTWPML_Grammage::save($parent);expect($first->get_price(),'110.00','nonce prevents repricing');$nonce=true;$admin=false;CTWPML_Grammage::save($parent);expect($first->get_price(),'110.00','capability prevents repricing');$admin=true;
$_POST=array_replace($settings,['ctwpml_grams_minimum_price'=>'']);CTWPML_Grammage::save($parent);expect($first->get_price(),'108.00','clearing restores per gram');expect($next->get_price(),'162.00','clearing does not reprice larger size differently');
$_POST=array_replace($settings,['ctwpml_grams_bonus'=>'2','ctwpml_grams_minimum_basis'=>'delivered','ctwpml_grams_minimum_price'=>'55']);CTWPML_Grammage::save($parent);$c=CTWPML_Grammage::config($parent);expect(wc_get_product($c['map'][2]['id'])->get_price(),'55.00','override follows calculated purchased minimum');expect(wc_get_product($c['map'][4]['id'])->get_price(),'108.00','old first returns to per gram when minimum changes');
// Manual links are verified, never repriced behind the operator's back.
$manual=$products[700];$manualBefore=$manual->meta;$_POST=array_replace($settings,['ctwpml_grams_mode'=>'existing','ctwpml_grams_unit'=>'10','ctwpml_grams_minimum_price'=>'45','ctwpml_grams_links'=>[['grams'=>'4','product'=>200]]]);CTWPML_Grammage::save($manual);expect($manual->meta,$manualBefore,'manual native mismatch blocks save');expect($products[200]->get_price(),'40.00','manual native price untouched');
$products[200]->price='45.00';CTWPML_Grammage::save($manual);expect(CTWPML_Grammage::resolve(700,'4')[0]->get_price(),'45.00','manual matching native override accepted');
echo "Minimum price: actual generated 4g=110/6g=162, native totals/cart units, clearing, minimum/bonus changes, input/nonce/capability guards, stable IDs/SKUs and manual product protection passed.\n";
