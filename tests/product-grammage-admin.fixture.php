<?php
ob_start();require __DIR__.'/product-grammage-auto.test.php';ob_end_clean();
if (($argv[1]??'')==='front-stock') { $_POST=$post;unset($_POST['ctwpml_grams_available']);CTWPML_Grammage::save($parent);echo CTWPML_Grammage::shortcode(['produto'=>500]);exit; }
if (($argv[1]??'')==='front') { echo CTWPML_Grammage::shortcode(['produto'=>500]);exit; }
function wp_nonce_field($a,$b){echo '<input type="hidden" name="'.esc_attr($b).'" value="fixture">';}
function woocommerce_wp_text_input($a){echo '<p class="form-field"><label for="'.esc_attr($a['id']).'">'.esc_html($a['label']).'</label><input id="'.esc_attr($a['id']).'" name="'.esc_attr($a['id']).'" type="'.esc_attr($a['type']??'text').'" value="'.esc_attr($a['value']).'"> <span class="description">'.esc_html($a['description']??'').'</span></p>';}
function woocommerce_wp_checkbox($a){echo '<p class="form-field"><label for="'.esc_attr($a['id']).'">'.esc_html($a['label']).'</label><input id="'.esc_attr($a['id']).'" name="'.esc_attr($a['id']).'" type="checkbox" '.($a['value']==='yes'?'checked':'').'> <span class="description">'.esc_html($a['description']??'').'</span></p>';}
function woocommerce_wp_select($a){echo '<p class="form-field"><label for="'.esc_attr($a['id']).'">'.esc_html($a['label']).'</label><select id="'.esc_attr($a['id']).'" name="'.esc_attr($a['id']).'">';foreach($a['options'] as $v=>$label)echo '<option value="'.esc_attr($v).'" '.($v===$a['value']?'selected':'').'>'.esc_html($label).'</option>';echo '</select></p>';}
$product_object=$parent;
CTWPML_Grammage::panel();
