<?php
/** Exercise actual capture allowlist, storage call and administrator export; in-memory DB. */
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
function add_action(...$a){}function add_filter(...$a){}function add_shortcode(...$a){}
function get_option($k,$d=null){return $k==='ctwpml_recovery_schema'?'1':['enabled'=>true];}
function wp_salt($s){return 'fixture-'.$s;}function wp_json_encode($v){return json_encode($v);}function wp_unslash($v){return $v;}
function check_ajax_referer(...$a){return true;}function nocache_headers(){}function current_user_can($v){return true;}
function sanitize_key($v){return $v;}function absint($v){return abs((int)$v);}function wp_next_scheduled(...$a){return true;}
function wp_generate_uuid4(){static $sequence=0;return 'aaaaaaaa-aaaa-aaaa-aaaa-'.str_pad((string)++$sequence,12,'0',STR_PAD_LEFT);}function get_transient(...$a){return 0;}function set_transient(...$a){}
function checkout_tabs_wp_ml_get_version(){return '3.4.49';}
class Trace_Result extends RuntimeException {function __construct(public $ok,public $data){}}
function wp_send_json_success($v){throw new Trace_Result(true,$v);}function wp_send_json_error($v,...$a){throw new Trace_Result(false,$v);}
$wpdb=new class {
 public $prefix='wp_';public $prepared=[],$rows=[];
 function prepare($sql,...$values){$key='query_'.count($this->prepared);$this->prepared[$key]=[$sql,$values];return $key;}
 function get_var($key){$sql=$this->prepared[$key][0]??$key;return str_contains($sql,'SELECT id')?71:count($this->rows);}
 function get_col($sql){return [14];}
 function query($key){[$sql,$v]=$this->prepared[$key];if(!str_contains($sql,'INSERT IGNORE'))throw new LogicException('Unexpected mutation');[$attempt,$eventKey,$name,$ok,$detail,$at]=$v;
  $this->rows[$eventKey]=['id'=>count($this->rows)+1,'name'=>$name,'ok'=>$ok,'detail'=>$detail,'created_at'=>$at,'trace_id'=>'12345678-1234-1234-1234-123456789abc','case_id'=>14,'device'=>'{}'];return 1;}
 function get_results($key,...$a){return array_values($this->rows);}
};
require dirname(__DIR__).'/inc/recovery/class-recovery.php';
$input=json_decode(stream_get_contents(STDIN),true);$trace='12345678-1234-1234-1234-123456789abc';
$_SERVER=['REQUEST_METHOD'=>'POST','REMOTE_ADDR'=>'127.0.0.1'];
$_POST=['batch'=>json_encode(['operation'=>'auth','trace'=>$trace,'proof'=>CTWPML_Recovery::proof($trace,time()+3600),'events'=>$input])];
try{CTWPML_Recovery::capture();}catch(Trace_Result $r){if(!$r->ok)throw new LogicException('Capture rejected');}
if(in_array('--versions',$argv,true)){
 CTWPML_Recovery::auth_event(['trace'=>$trace,'proof'=>CTWPML_Recovery::proof($trace,time()+3600)],'AUTH_SERVER_FIXTURE',['source'=>'server','version'=>'0.0.1','serverVersion'=>'0.0.2']);
 $wpdb->rows['historical']=['id'=>count($wpdb->rows)+1,'name'=>'ORDER_CREATED','ok'=>1,'detail'=>'{"source":"server"}','created_at'=>'2026-12-01 18:00:53','trace_id'=>$trace,'case_id'=>14,'device'=>'{}'];
}
if(in_array('--session',$argv,true)){
 CTWPML_Recovery::auth_event(['trace'=>$trace,'proof'=>CTWPML_Recovery::proof($trace,time()+3600)],'AUTH_SESSION_MIGRATION_RESULT',['source'=>'server','reason'=>'native_migration','sameCart'=>true,'cartItems'=>2]);
 CTWPML_Recovery::auth_event(['trace'=>$trace,'proof'=>CTWPML_Recovery::proof($trace,time()+3600)],'AUTH_REDIRECT',['source'=>'server','owner'=>'wp_redirect','component'=>'secure-passkeys/helper.php','line'=>123,'navigation'=>'home','password'=>'do-not-export']);
}
$_POST=['operation'=>'logs','ids'=>[14]];
try{CTWPML_Recovery::admin();}catch(Trace_Result $r){if(!$r->ok)throw new LogicException('Export rejected');echo json_encode(['format'=>'ctwpml-recovery-1','exporter_version'=>$r->data['exporter_version'],'events'=>$r->data['rows']]);}
