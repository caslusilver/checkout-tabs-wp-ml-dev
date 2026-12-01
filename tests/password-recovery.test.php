<?php
/** Isolated WordPress API fixture: no email, site or customer mutation. */
define('ABSPATH',__DIR__);define('DAY_IN_SECONDS',86400);
define('CHECKOUT_TABS_WP_ML_URL','/plugin/');
$hooks=[];$transients=[];$meta=[];$events=[];$auth=0;$nonce=true;$admin=true;$locked=true;$nativeKey='native-reset-key';$nativeReset=0;$policy=false;$signonFail=false;$exists=true;
class WP_Error {function __construct(public $code='',public $message=''){} function get_error_code(){return $this->code;}function get_error_message(){return $this->message;}function has_errors(){return $this->code!=='';}}
class WP_User {public $ID=42;public $user_login='fixture';}
class JSON_Result extends RuntimeException {function __construct(public $ok,public $data,public $status=200){parent::__construct('json');}}
function add_action($name,$callback,$priority=10,...$a){$GLOBALS['actionHooks'][$name][]=['priority'=>$priority,'callback'=>$callback];} function add_filter($name,$callback,...$a){$GLOBALS['hooks'][$name]=$callback;}function remove_filter($name,...$a){unset($GLOBALS['hooks'][$name]);}
function nocache_headers(){}function wp_parse_url($url,$part=-1){return parse_url($url,$part);}function home_url($p='/'){return 'https://shop.example.test'.$p;}function site_url($p='/'){return home_url($p);}function network_site_url($p,$scheme=null){return home_url('/'.$p);}function wc_get_checkout_url(){return home_url('/checkout/');}function wc_get_cart_url(){return home_url('/cart/');}
function wp_salt($s){return 'fixture-salt-'.$s;}function wp_json_encode($v){return json_encode($v);}function wp_generate_uuid4(){return '12345678-1234-1234-1234-123456789abc';}
function checkout_tabs_wp_ml_get_version(){return '3.4.45';}function is_ssl(){return true;}function is_user_logged_in(){return $GLOBALS['auth']>0;}function get_current_user_id(){return $GLOBALS['auth'];}
function get_user_meta($id,$k,$single){return $GLOBALS['meta'][$id][$k]??'';}function update_user_meta($id,$k,$v){$GLOBALS['meta'][$id][$k]=$v;}function delete_user_meta($id,$k){unset($GLOBALS['meta'][$id][$k]);}
function current_user_can(...$a){return $GLOBALS['admin'];}function user_can($id,$cap){return $id===1;}function absint($v){return abs((int)$v);}
function get_user_by($field,$v){return $GLOBALS['exists']?new WP_User():false;}function is_wp_error($v){return $v instanceof WP_Error;}function check_ajax_referer(...$a){return $GLOBALS['nonce'];}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}function set_transient($k,$v,...$a){$GLOBALS['transients'][$k]=$v;}
function wp_send_json_error($v,$status=400){throw new JSON_Result(false,$v,$status);}function wp_send_json_success($v){throw new JSON_Result(true,$v);}
function sanitize_email($v){return $v;}function wp_unslash($v){return $v;}function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}function esc_url_raw($v){return $v;}
function add_query_arg($key,$value=null,$url=null){if(is_array($key))return $value.'?'.http_build_query($key);return $url.'?'.http_build_query([$key=>$value]);}
function retrieve_password($email){
 if(!$GLOBALS['exists'])return new WP_Error('unknown');
 $key=$GLOBALS['nativeKey'];$user=new WP_User();$message='Native mail '.network_site_url('wp-login.php?action=rp&key='.$key.'&login='.$user->user_login);
 $GLOBALS['mail']=$GLOBALS['hooks']['retrieve_password_message']($message,$key,$user->user_login,$user);
 return true;
}
function check_password_reset_key($key,$login){return $key!==''&&$key===$GLOBALS['nativeKey']&&$login==='fixture'?new WP_User():new WP_Error('invalid_key');}
function do_action($name,$errors,$user){if($GLOBALS['policy'])$errors->code='policy';}
function reset_password($user,$password){$GLOBALS['nativeReset']++;$GLOBALS['nativeKey']='';}
function wp_signon(...$a){return $GLOBALS['signonFail']?new WP_Error('policy'):new WP_User();}function wp_set_current_user($id){$GLOBALS['auth']=$id;}
function ctwpml_preserve_auth_coupons(){$GLOBALS['preserved']=true;}function ctwpml_migrate_guest_data_to_user($id){$GLOBALS['migrated']=$id;}
class CTWPML_Recovery {static function valid_proof($t,$p){return $t==='trace'&&$p==='proof';}static function auth_event($context,$name,$detail,$ok){$GLOBALS['events'][]=[$context,$name,$detail,$ok];}}
class CTWPML_Passkeys {static function has_keys($id){return $id===42;}}
$session=new class {public $data=[];function set($k,$v){$this->data[$k]=$v;}function get($k,$d=null){return $this->data[$k]??$d;}};
function WC(){return (object)['session'=>$GLOBALS['session'],'cart'=>null];}
$wpdb=new class {function prepare($sql,...$a){return $sql;}function get_var($sql){return $GLOBALS['locked']?1:0;}};
require dirname(__DIR__).'/inc/security/recaptcha.php';
require dirname(__DIR__).'/inc/frontend/auth-flow.php';
require dirname(__DIR__).'/inc/frontend/password-recovery.php';
// Produce actual PHP UI markup for isolated browser checks.
if(in_array('--footer-markup',$argv,true)){
 function ctwpml_is_checkout_ui_request(){return true;}function ctwpml_is_visual_editor(){return false;}
 echo '<!doctype html><meta charset="utf-8"><div id="ctwpml-view-auth"><a href="https://shop.example.test/wp-login.php?action=lostpassword" target="_blank">Perdeu sua senha? Clique aqui</a><input id="ctwpml-login-email" value="fixture@example.test"><input id="checkout-kept" value="Edited address"></div>';
 // WordPress default: wp_print_footer_scripts on wp_footer priority 20.
 add_action('wp_footer',static function(){
  echo '<script>window.ctwpmlPasswordConfig={ajax:"/ajax",checkout:"https://shop.example.test/checkout/",requestNonce:"fixture",finishNonce:"fixture"};window.trace=[];window.CTWPMLRecovery={checkpoint:(name,ok,data)=>trace.push({name,ok,data}),authContext:()=>({}),flush:()=>{}};</script><script>'.file_get_contents(dirname(__DIR__).'/assets/js/password-recovery.js').'</script>';
 },20);
 $callbacks=$GLOBALS['actionHooks']['wp_footer'];usort($callbacks,fn($a,$b)=>$a['priority']<=>$b['priority']);foreach($callbacks as $item)($item['callback'])();exit;
}
if(in_array('--markup',$argv,true)){echo '<!doctype html><meta charset="utf-8"><button data-ctwpml-password-recovery>Perdeu sua senha?</button><input id="ctwpml-login-email" value="fixture@example.test"><input id="checkout-kept" value="Edited address">';CTWPML_Password_Recovery::dialog(true);exit;}
if(in_array('--reset-markup',$argv,true)){
 function wp_enqueue_style(...$a){}function wp_enqueue_script(...$a){}function wp_localize_script(...$a){}function wp_create_nonce($s){return 'fixture';}function admin_url($s){return home_url('/wp-admin/'.$s);}function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}function esc_url($s){return $s;}function get_bloginfo($s){return 'Fixture';}function wp_head(){}function wp_footer(){}
 $_GET=['ctwpml_password'=>'reset'];$_COOKIE['ctwpml_password_reset']=privateCall('pack',['key'=>'native-reset-key','login'=>'fixture','flow'=>str_repeat('a',64),'at'=>time()]);CTWPML_Password_Recovery::page();exit;
}
function callFlow($method){try{CTWPML_Password_Recovery::$method();}catch(JSON_Result $r){return $r;}throw new LogicException('No JSON');}
function yes($v,$m){if(!$v)throw new LogicException($m);}
function privateCall($method,...$args){return (new ReflectionMethod(CTWPML_Password_Recovery::class,$method))->invoke(null,...$args);}
function prepareReset($same=true){
 $GLOBALS['nativeKey']='native-reset-key';$GLOBALS['transients']=[];$GLOBALS['auth']=0;
 $_POST=['email'=>'fixture@example.test','ctwpml_recovery_trace'=>'trace','ctwpml_recovery_proof'=>'proof'];
 $response=callFlow('request');yes($response->ok,'Request rejected');
 parse_str(parse_url(trim(substr($GLOBALS['mail'],strlen('Native mail '))),PHP_URL_QUERY),$params);
 yes(($params['ctwpml_reset_key']??'')==='native-reset-key','Native key not preserved in scoped mail');
 $_COOKIE['ctwpml_password_reset']=privateCall('pack',['key'=>$params['ctwpml_reset_key'],'login'=>$params['ctwpml_reset_login'],'flow'=>$params['ctwpml_reset_flow'],'at'=>time()]);
 if(!$same)unset($_COOKIE['ctwpml_password_browser']);
 $_POST=['password'=>'fixture-long-password','confirm'=>'fixture-long-password'];return $response;
}
$_SERVER=['REQUEST_METHOD'=>'POST','REMOTE_ADDR'=>'127.0.0.1','HTTP_ORIGIN'=>'https://shop.example.test'];
$r=prepareReset();yes(isset($r->data['statusNonce']),'Missing scoped status nonce');$record=current(array_filter($transients,'is_array'));yes(!str_contains(json_encode($record),'native-reset-key'),'Stored reset key');
$r=callFlow('finish');yes($r->ok&&$r->data['loggedIn']&&$r->data['sameBrowser']&&$migrated===42&&$nativeReset===1,'Same-browser reset did not resume natively');
$statusNonce=$record['status_nonce'];$_POST=['status_nonce'=>'wrong'];yes(callFlow('status')->status===403,'Status missing nonce accepted');
// Recover original nonce from a fresh flow, then verify native sign-on and one-time status observation.
$r=prepareReset();$status=$r->data['statusNonce'];callFlow('finish');$_POST=['status_nonce'=>$status];yes(callFlow('status')->data['ready'],'Return tab did not see authenticated reset');yes(callFlow('status')->data['ready'],'Status not idempotent');
yes(count(array_filter($events,fn($e)=>$e[1]==='AUTH_RESET_RESUME_READY'))===1,'Repeated ready event');
$r=prepareReset(false);unset($GLOBALS['migrated']);$r=callFlow('finish');yes($r->ok&&!$r->data['sameBrowser']&&!isset($GLOBALS['migrated']),'Cross-browser draft migrated');
prepareReset();$policy=true;$before=$nativeReset;yes(!callFlow('finish')->ok&&$nativeReset===$before,'Password policy bypass');$policy=false;
prepareReset();$auth=99;yes(!callFlow('finish')->ok&&$auth===99,'Other account replaced');
prepareReset();$locked=false;yes(callFlow('finish')->status===409,'Concurrent attempt admitted');$locked=true;
prepareReset();$nativeKey='different';yes(!callFlow('finish')->ok,'Invalid key accepted');
prepareReset();$signonFail=true;$r=callFlow('finish');yes($r->ok&&!$r->data['loggedIn']&&$auth===0,'Policy failure fabricated a session');$signonFail=false;
prepareReset();$_POST['confirm']='different';yes(!callFlow('finish')->ok,'Confirmation ignored');
prepareReset();$_COOKIE['ctwpml_password_reset'].='tamper';yes(!callFlow('finish')->ok,'Tampered cookie accepted');
$_COOKIE['ctwpml_password_reset']=privateCall('pack',['at'=>time()-1801]);yes(privateCall('unpack')===[],'Expired context accepted');
$_COOKIE['ctwpml_password_reset']=privateCall('pack',['at'=>time()+600]);yes(privateCall('unpack')===[],'Future context accepted');
$nonce=false;yes(callFlow('request')->status===403,'Nonce ignored');$nonce=true;
$_SERVER['HTTP_ORIGIN']='http://shop.example.test';yes(callFlow('request')->status===403,'Origin scheme ignored');$_SERVER['HTTP_ORIGIN']='https://shop.example.test:444';yes(callFlow('request')->status===403,'Origin port ignored');$_SERVER['HTTP_ORIGIN']='https://shop.example.test';
$_SERVER['REQUEST_METHOD']='GET';yes(callFlow('request')->status===403,'GET request accepted');$_SERVER['REQUEST_METHOD']='POST';
// Test routing state is reversible and cannot mutate actual credentials.
$_POST=['user'=>42,'mode'=>'none'];try{CTWPML_Auth_Flow::test_set();}catch(JSON_Result $r){yes($r->ok&&$r->data['simulated'],'Test state not saved');}
yes(CTWPML_Passkeys::has_keys(42),'Real credentials changed');$_POST['mode']='real';try{CTWPML_Auth_Flow::test_set();}catch(JSON_Result $r){yes($r->ok&&!$r->data['simulated'],'Real routing not restored');}
$meta[42]['_ctwpml_auth_test_until']=time()-1;yes(!CTWPML_Auth_Flow::simulated(42),'Test state did not expire');
$_POST=['user'=>1,'mode'=>'none'];try{CTWPML_Auth_Flow::test_set();}catch(JSON_Result $r){yes(!$r->ok,'Privileged target accepted');}
$admin=false;$_POST['user']=42;try{CTWPML_Auth_Flow::test_set();}catch(JSON_Result $r){yes($r->status===403,'Nonadmin accepted');}$admin=true;
$all=json_encode($events);foreach(['fixture@example.test','fixture-long-password','native-reset-key','status_nonce'] as $secret)yes(!str_contains($all,$secret),'Secret in diagnostic events');
yes(CTWPML_Auth_Flow::destination(home_url('/'))==='home','Destination classification');
echo "Password recovery: native key/policy/sign-on, same/cross-browser draft isolation, status nonce, expiry/tamper, origin, nonce, concurrency, test-user permissions and privacy passed.\n";
