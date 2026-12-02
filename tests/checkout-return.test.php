<?php
/** Navigation receipt tests: never authenticates, changes cart or authorizes submission. */
define('ABSPATH',__DIR__);
$transients=[];$auth=42;$empty=false;
function add_action(...$a){}function add_filter(...$a){}
function wp_generate_uuid4(){return '12345678-1234-1234-1234-123456789abc';}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}function set_transient($k,$v,...$a){$GLOBALS['transients'][$k]=$v;}function delete_transient($k){unset($GLOBALS['transients'][$k]);}
function is_user_logged_in(){return $GLOBALS['auth']>0;}function get_current_user_id(){return $GLOBALS['auth'];}function is_ssl(){return true;}
function home_url($path='/'){return 'https://shop.example.test/store'.$path;}function wc_get_checkout_url(){return home_url('/checkout/');}function wp_parse_url($v,$part=-1){return parse_url($v,$part);}
function add_query_arg($k,$v,$url){return $url.'?'.http_build_query([$k=>$v]);}function checkout_tabs_wp_ml_get_version(){return '3.4.56';}
function checkout_tabs_wp_ml_is_debug_enabled(){return true;}function wp_json_encode($v){return json_encode($v);}function ctwpml_write_isolated_debug_log($level,$message){$GLOBALS['isolated'][]=$message;}
function WC(){return (object)['cart'=>new class {function is_empty(){return $GLOBALS['empty'];}}];}
require dirname(__DIR__).'/inc/frontend/auth-flow.php';
function checkReturn($value,$message){if(!$value)throw new RuntimeException($message);}
function receipt(){$_POST=['ctwpml_context'=>'checkout-final'];$_COOKIE['ctwpml_checkout_return']=wp_generate_uuid4();return CTWPML_Auth_Flow::checkout_return(42);}
$_POST=[];checkReturn(CTWPML_Auth_Flow::checkout_return(42)==='','Menu login armed a checkout redirect');
checkReturn(receipt()===wc_get_checkout_url(),'Checkout target missing');$_SERVER=['REQUEST_METHOD'=>'GET','REQUEST_URI'=>'/store/'];
$auth=0;checkReturn(CTWPML_Auth_Flow::return_destination()==='','Receipt authenticated a guest');$auth=43;checkReturn(CTWPML_Auth_Flow::return_destination()==='','Receipt affected another account');$auth=42;
$_SERVER['REQUEST_URI']='/store/product/';checkReturn(CTWPML_Auth_Flow::return_destination()==='','Receipt hijacked unrelated navigation');$_SERVER['REQUEST_URI']='/store/';
checkReturn(str_starts_with(CTWPML_Auth_Flow::return_destination(),wc_get_checkout_url()),'Home landing was not repaired');checkReturn(CTWPML_Auth_Flow::return_destination()==='','Receipt replayed');
receipt();$_SERVER['REQUEST_URI']='/store/checkout/';checkReturn(CTWPML_Auth_Flow::return_destination()===''&&(bool)$transients,'Receipt consumed before late redirect hooks');
checkReturn(CTWPML_Auth_Flow::return_destination(true)===''&&!$transients,'Rendered checkout receipt not consumed');
receipt();foreach($transients as &$r)$r['at']=time()-121;unset($r);$_SERVER['REQUEST_URI']='/store/';checkReturn(CTWPML_Auth_Flow::return_destination()==='','Expired receipt accepted');
receipt();$empty=true;checkReturn(CTWPML_Auth_Flow::return_destination()==='','Empty cart forced to checkout');$empty=false;
receipt();$_COOKIE['ctwpml_checkout_return']='https://external.test/';checkReturn(CTWPML_Auth_Flow::return_destination()==='','Malformed receipt accepted');
CTWPML_Auth_Flow::event('PASSWORD_RESULT',['email'=>'private@example.test','password'=>'private-password','reason'=>'private@example.test','isLoggedIn'=>true,'attempt'=>1]);
CTWPML_Auth_Flow::event('SESSION_MIGRATION_RESULT',['reason'=>'native_migration','sameCart'=>true,'cartItems'=>2],[]);
CTWPML_Auth_Flow::event('REDIRECT',['owner'=>'wp_redirect','component'=>'secure-passkeys/helper.php','line'=>123,'navigation'=>'home'],[]);
$logs=json_encode($isolated);checkReturn(str_contains($logs,'CHECKOUT_RETURN_REPAIRED')&&str_contains($logs,'3.4.56')&&!str_contains($logs,'private@example.test')&&!str_contains($logs,'private-password'),'Isolated authentication log coverage/privacy failed');
$redirect=json_decode(substr(end($isolated),strlen('AUTH_REDIRECT ')),true);
checkReturn(str_contains($logs,'sameCart')&&str_contains($logs,'cartItems')&&($redirect['component']??'')==='secure-passkeys/helper.php','Safe session/redirect evidence missing from general download');
echo "Checkout return: canonical target, same authenticated owner, expiry, replay, subdirectory, unrelated navigation and empty cart passed.\n";
