<?php
/** Isolated WordPress API fixture: no email, site or customer mutation. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('ABSPATH',__DIR__);define('DAY_IN_SECONDS',86400);
define('CHECKOUT_TABS_WP_ML_URL','/plugin/');
$hooks=[];$transients=[];$meta=[];$events=[];$auth=0;$nonce=true;$admin=true;$locked=true;$nativeKey='native-reset-key';$nativeReset=0;$policy=false;$signonFail=false;$exists=true;$mailMode='accepted';
class WP_Error {function __construct(public $code='',public $message='',public $data=[]){} function get_error_code(){return $this->code;}function get_error_message(){return $this->message;}function get_error_data(){return $this->data;}function has_errors(){return $this->code!=='';}}
class WP_User {public $ID=42;public $user_login='fixture';public $user_email='fixture@example.test';}
class JSON_Result extends RuntimeException {function __construct(public $ok,public $data,public $status=200){parent::__construct('json');}}
function add_action($name,$callback,$priority=10,...$a){$GLOBALS['actionHooks'][$name][]=['priority'=>$priority,'callback'=>$callback];}
function remove_action($name,$callback,...$a){$GLOBALS['actionHooks'][$name]=array_values(array_filter($GLOBALS['actionHooks'][$name]??[],fn($item)=>$item['callback']!==$callback));}
function add_filter($name,$callback,$priority=10,...$a){$GLOBALS['hooks'][$name][$priority][]=$callback;}
function remove_filter($name,$callback,$priority=10){$GLOBALS['hooks'][$name][$priority]=array_values(array_filter($GLOBALS['hooks'][$name][$priority]??[],fn($v)=>$v!==$callback));}
function apply_filters($name,$value,...$args){$items=$GLOBALS['hooks'][$name]??[];ksort($items);foreach($items as $callbacks)foreach($callbacks as $callback)$value=$callback($value,...$args);return $value;}

function nocache_headers(){}function wp_parse_url($url,$part=-1){return parse_url($url,$part);}function home_url($p='/'){return 'https://shop.example.test'.$p;}function site_url($p='/'){return home_url($p);}function network_site_url($p,$scheme=null){return home_url('/'.$p);}function wc_get_checkout_url(){return home_url('/checkout/');}function wc_get_cart_url(){return home_url('/cart/');}
function wp_salt($s){return 'fixture-salt-'.$s;}function wp_json_encode($v){return json_encode($v);}function wp_generate_uuid4(){return '12345678-1234-1234-1234-123456789abc';}
function checkout_tabs_wp_ml_get_version(){return '3.4.51';}function is_ssl(){return true;}function is_user_logged_in(){return $GLOBALS['auth']>0;}function get_current_user_id(){return $GLOBALS['auth'];}
function get_user_meta($id,$k,$single){return $GLOBALS['meta'][$id][$k]??'';}function update_user_meta($id,$k,$v){$GLOBALS['meta'][$id][$k]=$v;}function delete_user_meta($id,$k){unset($GLOBALS['meta'][$id][$k]);}
function current_user_can(...$a){return $GLOBALS['admin'];}function user_can($id,$cap){return $id===1;}function absint($v){return abs((int)$v);}
function get_user_by($field,$v){return $GLOBALS['exists']?new WP_User():false;}function is_wp_error($v){return $v instanceof WP_Error;}function check_ajax_referer(...$a){return $GLOBALS['nonce'];}
function get_option($key,$default=false){if(in_array('--logo',$GLOBALS['argv'],true)){if($key==='ctwpml_thankyou_logo')return 'https://shop.example.test/logo.svg';if($key==='ctwpml_logo_height')return 34;}return $key==='checkout_tabs_wp_ml_recaptcha_enabled'?'0':($GLOBALS['purchaseOptions'][$key]??$default);}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}function set_transient($k,$v,...$a){$GLOBALS['transients'][$k]=$v;}
function wp_send_json_error($v,$status=400){throw new JSON_Result(false,$v,$status);}function wp_send_json_success($v){throw new JSON_Result(true,$v);}
class Reset_Redirect extends RuntimeException {function __construct(public $url){}}
function wp_safe_redirect($url){throw new Reset_Redirect($url);}
function sanitize_email($v){return $v;}function wp_unslash($v){return $v;}function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}function esc_url_raw($v){return $v;}
function add_query_arg($key,$value=null,$url=null){if(is_array($key))return $value.'?'.http_build_query($key);return $url.'?'.http_build_query([$key=>$value]);}
function retrieve_password($email){
 if(!$GLOBALS['exists'])return new WP_Error('unknown');
 $key=$GLOBALS['nativeKey'];$user=new WP_User();
 if(!apply_filters('send_retrieve_password_email',$GLOBALS['mailMode']!=='suppressed',$user->user_login,$user))return true;
 $message='Native mail '.network_site_url('wp-login.php?login='.rawurlencode($user->user_login).'&key='.$key.'&action=rp&wp_lang=pt_BR');
 $message=apply_filters('retrieve_password_message',$message,$key,$user->user_login,$user);
 if(!$message)return true;
 $envelope=apply_filters('retrieve_password_notification_email',['to'=>$email,'message'=>$message],$key,$user->user_login,$user);$GLOBALS['mail']=$envelope['message'];
 $short=apply_filters('pre_wp_mail',$GLOBALS['mailMode']==='delegated'?true:null,$envelope);
 if($short!==null)return $short?true:new WP_Error('mail_failed');
 $mailer=(object)['Mailer'=>$GLOBALS['mailMethod']??'smtp','Body'=>$envelope['message'],'Host'=>'private-smtp-host','Password'=>'private-smtp-password'];
 do_action('phpmailer_init',$mailer);if($mailer->Body!==$envelope['message']||$mailer->Mailer!==($GLOBALS['mailMethod']??'smtp'))throw new LogicException('Diagnostic changed mail transport/content');
 do_action('phpmailer_init',(object)['Mailer'=>'qmail','Body'=>'Unrelated message']);
 if($GLOBALS['mailMode']==='failed'){do_action('wp_mail_failed',new WP_Error('wp_mail_failed','private-mail-failure',$envelope));return new WP_Error('mail_failed');}
 do_action('wp_mail_succeeded',$envelope);return true;
}

function check_password_reset_key($key,$login){return $key!==''&&$key===$GLOBALS['nativeKey']&&$login==='fixture'?new WP_User():new WP_Error('invalid_key');}
function do_action($name,...$args){if($name==='validate_password_reset'&&$GLOBALS['policy'])$args[0]->code='policy';$items=$GLOBALS['actionHooks'][$name]??[];usort($items,fn($a,$b)=>$a['priority']<=>$b['priority']);foreach($items as $item)($item['callback'])(...$args);}
function reset_password($user,$password){$GLOBALS['nativeReset']++;$GLOBALS['nativeKey']='';}
function wp_signon(...$a){return $GLOBALS['signonFail']?new WP_Error('policy'):new WP_User();}function wp_set_current_user($id){$GLOBALS['auth']=$id;}
function ctwpml_preserve_auth_coupons(){$GLOBALS['preserved']=true;}function ctwpml_migrate_guest_data_to_user($id){$GLOBALS['migrated']=$id;}
class CTWPML_Recovery {static function valid_proof($t,$p){return $t==='trace'&&$p==='proof';}static function auth_event($context,$name,$detail,$ok){$GLOBALS['events'][]=[$context,$name,$detail,$ok];}}
class CTWPML_Passkeys {static function has_keys($id){return $id===42;}}
$session=new class {public $data=[];function set($k,$v){$this->data[$k]=$v;}function get($k,$d=null){return $this->data[$k]??$d;}};
function WC(){return (object)['session'=>$GLOBALS['session'],'cart'=>$GLOBALS['purchaseCart']??null,'customer'=>$GLOBALS['purchaseCustomer']??null];}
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
 function wp_enqueue_style(...$a){}function wp_enqueue_script(...$a){}function wp_localize_script(...$a){}function wp_create_nonce($s){return 'fixture';}function admin_url($s){return home_url('/wp-admin/'.$s);}function esc_attr($s){return htmlspecialchars($s,ENT_QUOTES);}function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}function esc_url($s){return $s;}function get_bloginfo($s){return 'Fixture';}function wp_head(){}function wp_footer(){}
 $_GET=['ctwpml_password'=>'reset'];$_COOKIE['ctwpml_password_reset']=privateCall('pack',['key'=>'native-reset-key','login'=>'fixture','flow'=>str_repeat('a',64),'at'=>time()]);CTWPML_Password_Recovery::page();exit;
}
function callFlow($method){try{CTWPML_Password_Recovery::$method();}catch(JSON_Result $r){return $r;}throw new LogicException('No JSON');}
function yes($v,$m){if(!$v)throw new LogicException($m);}
function privateCall($method,...$args){return (new ReflectionMethod(CTWPML_Password_Recovery::class,$method))->invoke(null,...$args);}
function prepareReset($same=true){
 $GLOBALS['nativeKey']='native-reset-key';$GLOBALS['transients']=[];$GLOBALS['auth']=0;
 $_POST=['email'=>'fixture@example.test','ctwpml_recovery_trace'=>'trace','ctwpml_recovery_proof'=>'proof'];
 $response=callFlow('request');yes($response->ok,'Request rejected');
 preg_match_all('~https?://[^\s<>]+~',$GLOBALS['mail'],$links);
 yes(count($links[0])===1&&parse_url($links[0][0],PHP_URL_PATH)==='/checkout/','Mail kept a native first link or duplicate reset links');
 parse_str(parse_url(trim(substr($GLOBALS['mail'],strlen('Native mail '))),PHP_URL_QUERY),$params);
 yes(($params['ctwpml_reset_key']??'')==='native-reset-key','Native key not preserved in scoped mail');
 $_COOKIE['ctwpml_password_reset']=privateCall('pack',['key'=>$params['ctwpml_reset_key'],'login'=>$params['ctwpml_reset_login'],'flow'=>$params['ctwpml_reset_flow'],'at'=>time()]);
 if(!$same)unset($_COOKIE['ctwpml_password_browser']);
 $_POST=['password'=>'fixture-long-password','confirm'=>'fixture-long-password'];return $response;
}
if(in_array('--bootstrap',$argv,true))return;
$_SERVER=['REQUEST_METHOD'=>'POST','REMOTE_ADDR'=>'127.0.0.1','HTTP_ORIGIN'=>'https://shop.example.test'];
$r=prepareReset();yes(isset($r->data['statusNonce']),'Missing scoped status nonce');$record=current(array_filter($transients,'is_array'));yes(!str_contains(json_encode($record),'native-reset-key'),'Stored reset key');
$mailEvent=end($events);yes($mailEvent[2]['result']==='first_request'&&is_int($mailEvent[2]['duration'])&&$mailEvent[2]['duration']>=0,'First mail duration/kind missing');
yes($mailEvent[2]['mailTransport']==='smtp','Actual mail transport missing or unrelated message interfered');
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
$all=json_encode($events);foreach(['fixture@example.test','fixture-long-password','native-reset-key','status_nonce','private-mail-failure'] as $secret)yes(!str_contains($all,$secret),'Secret in diagnostic events');
yes(CTWPML_Auth_Flow::destination(home_url('/'))==='home','Destination classification');
// A resend keeps the flow and both tabs' status nonces; a changed recipient cannot inherit it.
$r=prepareReset();yes($r->data['retryAfter']===25,'Initial resend interval must be 25 seconds');$firstNonce=$r->data['statusNonce'];$firstFlow=$_COOKIE['ctwpml_password_flow'];
$_POST=['email'=>'fixture@example.test'];$cool=callFlow('request');yes($cool->data['retryAfter']>0&&$cool->data['retryAfter']<=25&&$_COOKIE['ctwpml_password_flow']===$firstFlow,'Cooldown rotated the flow');
foreach(array_keys($transients) as $k)if(str_starts_with($k,'ctwpml_reset_wait_'))unset($transients[$k]);
$_POST=['email'=>'fixture@example.test'];$second=callFlow('request');yes($second->ok&&$firstFlow===$_COOKIE['ctwpml_password_flow'],'Resend lost the original flow');
yes(end($events)[2]['result']==='resend','Resend was not identified in mail diagnostics');
$_POST=['password'=>'fixture-long-password','confirm'=>'fixture-long-password'];callFlow('finish');
foreach([$firstNonce,$second->data['statusNonce']] as $watcher){$_POST=['status_nonce'=>$watcher];yes(callFlow('status')->data['ready'],'Resend invalidated a waiting tab');}
$r=prepareReset();$nonceBefore=$r->data['statusNonce'];$session->data['ctwpml_pk_expected_user']=99;unset($GLOBALS['migrated']);callFlow('finish');$_POST=['status_nonce'=>$nonceBefore];$changed=callFlow('status');yes(!$changed->data['ready']&&$changed->data['state']==='checkout_changed'&&!isset($GLOBALS['migrated']),'Changed checkout identity resumed/migrated automatically');$session->data['ctwpml_pk_expected_user']=0;
// Transport acceptance is not delivery, and suppression must never be called sent.
foreach(['accepted'=>'transport_accepted','delegated'=>'delegated_accepted','suppressed'=>'suppressed_by_policy','failed'=>'transport_failed'] as $mode=>$reason){
 $mailMode=$mode;$transients=[];$auth=0;$_POST=['email'=>'fixture@example.test'];$r=callFlow('request');yes($r->ok,'Neutral public reply changed');
 $last=end($events);yes($last[1]==='AUTH_RESET_MAIL_RESULT'&&$last[2]['reason']===$reason,'Mail outcome is misleading');
}$mailMode='accepted';
foreach(['smtp','mail','sendmail','qmail','custom']as $method){$mailMethod=$method;$transients=[];$_POST=['email'=>'fixture@example.test'];callFlow('request');yes(end($events)[2]['mailTransport']===($method==='custom'?'unknown':$method),'Transport classification failed');}
unset($mailMethod);yes(empty($actionHooks['phpmailer_init']),'Mail diagnostics stayed installed after the request');
$blank=static fn($message)=>'';add_filter('retrieve_password_message',$blank,200,4);$transients=[];$_POST=['email'=>'fixture@example.test'];callFlow('request');yes(end($events)[2]['reason']==='message_suppressed','Empty mail message was reported as sent');remove_filter('retrieve_password_message',$blank,200);
$bucket='ctwpml_auth_'.hash('sha256','ctwpml_password_request|127.0.0.1|'.floor(time()/60));$transients[$bucket]=5;yes(callFlow('request')->status===429,'Rate-limit cooldown not signaled');$transients=[];
// Real core URL order, legacy order, HTML entities and notification filters all lead to one UI.
$mailState=new ReflectionProperty(CTWPML_Password_Recovery::class,'mail');$user=new WP_User();
foreach(['https://shop.example.test/wp-login.php?login=fixture&key=native-reset-key&action=rp&wp_lang=pt_BR',
 'https://shop.example.test/wp-login.php?action=rp&key=native-reset-key&login=fixture',
 'https://shop.example.test/wp-login.php?login=fixture&amp;key=native-reset-key&amp;action=rp&amp;wp_lang=pt_BR'] as $native){
 $mailState->setValue(null,['flow'=>str_repeat('a',64),'user'=>42,'transport'=>'not_observed']);
 $rewritten=CTWPML_Password_Recovery::mail_message('Mail '.$native,'native-reset-key','fixture',$user);
 yes(!str_contains($rewritten,'wp-login.php')&&substr_count($rewritten,'https://')===1,'Native reset link survived rewriting');
}
$mailState->setValue(null,[]);$native='https://shop.example.test/wp-login.php?login=fixture&key=native-reset-key&action=rp';
yes(CTWPML_Password_Recovery::mail_message($native,'native-reset-key','fixture',$user)===$native,'Global reset email changed');
// The final structured filter repairs a later message customization and is removed afterwards.
$later=static function($data,$key,$login,$user){$data['message']='Mail '.network_site_url('wp-login.php?login='.$login.'&key='.$key.'&action=rp');return $data;};
add_filter('retrieve_password_notification_email',$later,200,4);prepareReset();yes(!str_contains($mail,'wp-login.php'),'Later customization bypassed the checkout link');remove_filter('retrieve_password_notification_email',$later,200);
// Legacy mail links are bridged only with this browser's active checkout flow and valid key.
prepareReset();$_SERVER['REQUEST_METHOD']='GET';$_GET=['action'=>'rp','key'=>'native-reset-key','login'=>'fixture'];
try{CTWPML_Password_Recovery::bridge_native_link();throw new LogicException('Valid checkout legacy link was not bridged');}catch(Reset_Redirect $r){yes(!str_contains($r->url,'native-reset-key')&&str_contains($r->url,'ctwpml_password=reset'),'Legacy bridge leaked credentials');}
$browser=$_COOKIE['ctwpml_password_browser'];unset($_COOKIE['ctwpml_password_browser']);CTWPML_Password_Recovery::bridge_native_link();$_COOKIE['ctwpml_password_browser']=$browser;
$_GET['key']='invalid';CTWPML_Password_Recovery::bridge_native_link();$_GET=[];$_SERVER['REQUEST_METHOD']='POST';
$all=json_encode($events);foreach(['fixture@example.test','fixture-long-password','native-reset-key','private-mail-failure','private-smtp-host','private-smtp-password'] as $secret)yes(!str_contains($all,$secret),'Recovery diagnostics leaked a secret');
// Public counters/cooldowns are identical for known and unknown accounts; never claim delivery.
foreach([true,false] as $accountExists){
 $exists=$accountExists;$transients=[];$_POST=['email'=>'fixture@example.test'];
 foreach([25,35,45,60] as $i=>$seconds){
  $cooldown='ctwpml_reset_wait_'.hash_hmac('sha256','fixture@example.test',wp_salt('nonce'));unset($transients[$cooldown]);
  $transients['ctwpml_auth_'.hash('sha256','ctwpml_password_request|127.0.0.1|'.floor(time()/60))]=0;
  $r=callFlow('request');yes($r->data['attempt']===$i+1&&$r->data['retryAfter']===$seconds,'Resend count/interval diverged');
  $cool=callFlow('request');yes($cool->data['attempt']===$i+1,'Cooldown counted a send that never happened');
 }
 unset($transients[$cooldown]);$_COOKIE['ctwpml_password_browser']=str_repeat($accountExists?'b':'c',64);
 $r=callFlow('request');yes($r->data['attempt']===1,'Another browser learned prior attempt counts');
}
$exists=true;$r=prepareReset();$statusNonce=$r->data['statusNonce'];callFlow('finish');
$flowKey=privateCall('flow_key',$_COOKIE['ctwpml_password_flow']);$transients[$flowKey]['purchase_elsewhere']=true;
$_POST=['status_nonce'=>$statusNonce];$r=callFlow('status');yes($r->data['state']==='resume_elsewhere'&&!$r->data['ready'],'Old tab reactivated after delegated purchase finished');
echo "Password recovery: native proof, policy, sign-on, tab isolation, expiry, nonce, concurrency, privacy, progressive resend and terminal previous tab passed.\n";
