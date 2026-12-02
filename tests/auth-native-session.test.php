<?php
namespace Automattic\WooCommerce\StoreApi\Utilities { class SessionConcurrencyGuard {static function capture(...$args){}} }
namespace {
/** Actual public Woo session initializer/private migration; storage and browser cookie are isolated. */
$root=getenv('WC_NATIVE_SESSION_DIR');if(!$root){echo "Set WC_NATIVE_SESSION_DIR to official Woo session source files.\n";exit;}
define('ABSPATH',__DIR__);$auth=0;$hooks=[];$events=[];
function is_user_logged_in(){return $GLOBALS['auth']>0;}function get_current_user_id(){return $GLOBALS['auth'];}
function add_action($name,$callback,...$args){$GLOBALS['hooks'][$name][]=$callback;}function add_filter(...$args){}function do_action(...$args){}function apply_filters($name,$v,...$args){return $v;}
function sanitize_key($v){return $v;}function maybe_serialize($v){return is_array($v)||is_object($v)?serialize($v):$v;}function maybe_unserialize($v){return is_string($v)&&str_starts_with($v,'a:')?unserialize($v):$v;}
function wp_json_encode($v){return json_encode($v);}function WC(){return $GLOBALS['woo'];}
class CTWPML_Auth_Flow {static function event($name,$data=[]){$GLOBALS['events'][]=[$name,$data];}static function facts(){return [];}}
require $root.'/abstract-wc-session.php';require $root.'/class-wc-session-handler.php';
class NativeSessionFixture extends \WC_Session_Handler {
 public array $db=[],$requestCookie=[],$cookies=[];
 function __construct(){ $this->_customer_id='t_fixture';$this->_session_expiration=time()+7200;$this->_session_expiring=time()+3600;$this->requestCookie=['t_fixture',$this->_session_expiration,$this->_session_expiring,'fixture-hash']; }
 function get_session_cookie(){return $this->requestCookie;}
 function get_session_data(){return $this->get_session($this->_customer_id,[]);}
 function get_session($id,$default=false){return $this->db[$id]??$default;}
 function save_data($old=''){ $this->db[$this->_customer_id]=$this->_data;if($old)unset($this->db[$old]); }
 function set_customer_session_cookie($set){$this->cookies[]=$this->_customer_id;}
 function set_session_expiration(){$this->_session_expiration=time()+7200;$this->_session_expiring=time()+3600;}
 function update_session_timestamp($id,$timestamp){}
}
class NativeCartFixture {
 public array $lines=['item-key'=>['product_id'=>701,'variation_id'=>0,'quantity'=>2,'ctwpml_grammage'=>['grams'=>4]]];
 function get_cart(){return $this->lines;}function get_applied_coupons(){return ['TEST'];}
 function set_session(){WC()->session->set('cart',$this->lines);}
}
$session=new NativeSessionFixture();$woo=(object)['session'=>$session,'cart'=>new NativeCartFixture()];
require dirname(__DIR__).'/inc/frontend/addresses-api.php';
ctwpml_preserve_auth_coupons();$before=ctwpml_auth_cart_signature();
if(!isset($session->db['t_fixture']))throw new \RuntimeException('Guest cart not persisted before auth');
$auth=42;ctwpml_finish_auth_session(43);if($session->get_customer_id()!=='t_fixture')throw new \RuntimeException('Wrong owner migrated');
ctwpml_finish_auth_session(42);
if($session->get_customer_id()!=='42'||end($session->cookies)!=='42'||isset($session->db['t_fixture']))throw new \RuntimeException('Native guest migration/cookie did not complete');
$next=new NativeSessionFixture();$next->db=$session->db;$next->requestCookie[0]='42';$next->init_session_cookie();
if(($next->get('cart',[])['item-key']['quantity']??0)!==2)throw new \RuntimeException('Authenticated next request lost cart');
ctwpml_finish_auth_session(42);if(ctwpml_auth_cart_signature()!==$before)throw new \RuntimeException('Repeated sync changed cart');
$woo->cart->lines['item-key']['quantity']=3;if(ctwpml_auth_cart_signature()===$before)throw new \RuntimeException('Changed quantity reused the same fingerprint');
if(!array_filter($events,fn($e)=>$e[0]==='SESSION_MIGRATION_RESULT'&&($e[1]['sameCart']??false)&&($e[1]['migrationVerified']??false)))throw new \RuntimeException('Migration diagnostics missing');
echo "Native Woo session: guest persistence, authenticated ownership, real migration/cookie, next-request cart, repeat sync and changed-quantity fingerprint passed.\n";
}
