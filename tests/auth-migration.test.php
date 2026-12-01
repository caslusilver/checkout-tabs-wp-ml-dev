<?php
define('ABSPATH',__DIR__);$meta=[];$fail=[];$events=[];
// ASCII fixture only; PHP CLI here has no mbstring. Production still uses the original helper.
if(!function_exists('mb_strtolower')){function mb_strtolower($v){return strtolower($v);}}
function add_action(...$a){}function get_user_meta($id,$k,$single){return $GLOBALS['meta'][$id][$k]??'';}function update_user_meta($id,$k,$v){if(!in_array($k,$GLOBALS['fail'],true))$GLOBALS['meta'][$id][$k]=$v;}
function delete_user_meta($id,$k){unset($GLOBALS['meta'][$id][$k]);}function current_user_can($cap){return false;}function sanitize_text_field($v){return $v;}function remove_accents($v){return $v;}
class CTWPML_Auth_Flow {static function facts(){return [];}static function event($name,$detail=[],$context=null,$ok=true){$GLOBALS['events'][]=[$name,$detail,$ok];}}
$woo=(object)['session'=>new class{public $data=[];function get($k){return $this->data[$k]??null;}function set($k,$v){$this->data[$k]=$v;}function set_customer_session_cookie(...$a){}}];function WC(){return $GLOBALS['woo'];}
require dirname(__DIR__).'/inc/frontend/addresses-api.php';
function prepareMigration(){global $woo;$woo->session->data=[CTWPML_GUEST_ADDRESSES_SESSION_KEY=>[['id'=>'fixture-address','address_1'=>'Fixture Street','number'=>'12','complement'=>'A','city'=>'Fixture','state'=>'SP','cep'=>'01000000']],CTWPML_GUEST_SELECTED_ADDRESS_ID_SESSION_KEY=>'fixture-address',CTWPML_GUEST_ADDRESS_PAYLOAD_MAP_SESSION_KEY=>['fixture-address'=>['city'=>'Fixture']],CTWPML_GUEST_CONTACT_META_SESSION_KEY=>['whatsapp'=>'11999990000','phone_full'=>'+5511999990000','country_code'=>'BR','dial_code'=>'+55','cpf'=>'12345678901']];}
function checkMigration($v){if(!$v)throw new LogicException('Migration assertion failed');}
prepareMigration();ctwpml_migrate_guest_data_to_user(42);checkMigration(ctwpml_guest_addresses_get_all()===[]);checkMigration(get_user_meta(42,'_ctwpml_whatsapp',true)==='11999990000');checkMigration(get_user_meta(42,'_ctwpml_cpf',true)==='12345678901');checkMigration(ctwpml_addresses_get_all(42)[0]['number']==='12');checkMigration(ctwpml_addresses_get_all(42)[0]['complement']==='A');checkMigration(end($events)[1]['migrationVerified']);
// Even a nonempty older phone cannot be mistaken for the failed new write.
prepareMigration();$meta[42]['_ctwpml_whatsapp']='11888880000';$fail=['_ctwpml_whatsapp'];ctwpml_migrate_guest_data_to_user(42);checkMigration(ctwpml_guest_contact_meta_get()!==[]);checkMigration(!end($events)[1]['migrationVerified']);$fail=[];
// The locked CPF remains protected; a successful phone retry allows draft cleanup.
$meta[42]['_ctwpml_cpf']='98765432100';$meta[42]['_ctwpml_cpf_locked']='1';ctwpml_migrate_guest_data_to_user(42);checkMigration(get_user_meta(42,'_ctwpml_cpf',true)==='98765432100');checkMigration(ctwpml_guest_addresses_get_all()===[]);
prepareMigration();$meta=[];$fail=[CTWPML_ADDRESSES_META_KEY];ctwpml_migrate_guest_data_to_user(42);checkMigration(ctwpml_guest_addresses_get_all()!==[]);checkMigration(!end($events)[1]['migrationVerified']);
echo "Guest migration: address/number/complement/contact readback, locked CPF, stale phone and failed write retaining draft passed.\n";
