<?php
define('ABSPATH',__DIR__);define('CHECKOUT_TABS_WP_ML_URL','/plugin/');define('CHECKOUT_TABS_WP_ML_SETTINGS_GROUP','fixture');
$enabled=0;$editor=false;$received=false;$thankyou=false;$checkout=false;$reset=false;$styles=[];$scripts=[];
function add_action(...$a){}function get_option($k,$d=0){return $GLOBALS['enabled'];}function ctwpml_is_visual_editor(){return $GLOBALS['editor'];}function is_order_received_page(){return $GLOBALS['received'];}function ctwpml_is_checkout_ui_request(){return $GLOBALS['checkout'];}function checkout_tabs_wp_ml_get_version(){return '3.4.51';}
function wp_enqueue_style(...$a){$GLOBALS['styles'][]=$a;}function wp_enqueue_script(...$a){$GLOBALS['scripts'][]=$a;}
class CTWPML_Thankyou{static function page(){return $GLOBALS['thankyou'];}}class CTWPML_Password_Recovery{static function is_page(){return $GLOBALS['reset'];}}
require dirname(__DIR__).'/inc/frontend/chat-control.php';
foreach([[0,0,0,0,1,0,false],[1,0,0,0,0,0,false],[1,1,0,0,1,0,false],[1,0,1,0,1,0,false],[1,0,0,1,1,0,false],[1,0,0,0,1,0,true],[1,0,0,0,0,1,true]]as $case){
 [$enabled,$editor,$received,$thankyou,$checkout,$reset,$expected]=$case;$styles=[];$scripts=[];CTWPML_Chat_Control::assets();if((bool)$scripts!==$expected||(bool)$styles!==$expected)throw new LogicException('Chat page scope regressed');if($expected&&($scripts[0][3]!=='3.4.51'||$scripts[0][4]!==false))throw new LogicException('Unversioned or late chat asset');
}
echo "Chat: disabled/default, home, editor, thank-you and checkout/reset scopes passed; assets versioned and early.\n";
