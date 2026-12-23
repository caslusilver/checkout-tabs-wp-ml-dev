<?php
/** Real service, AJAX and transport; no external calls and no cart writes. */
ob_start();require __DIR__.'/product-grammage.test.php';ob_end_clean();
class WP_Error {
    function __construct(public $code,public $message,public $data){}
    function get_error_message(){return $this->message;}function get_error_data(){return $this->data;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_salt($scheme){return 'isolated-fixture-secret';}
function checkout_tabs_wp_ml_get_webhook_url(){return 'https://provider.example.test/quote';}
function wp_safe_remote_post($url,$args){$GLOBALS['provider_calls'][]=[$url,$args];return $GLOBALS['provider_response'];}
function wp_remote_retrieve_response_code($response){return $response['status'];}
function wp_remote_retrieve_body($response){return $response['body'];}
function checkout_tabs_wp_ml_is_debug_enabled(){return true;}
function sanitize_key($value){return preg_replace('/[^a-z0-9_\-]/','',strtolower($value));}
function wp_upload_dir(){return ['basedir'=>sys_get_temp_dir().'/ctwpml-product-shipping-test-'.getmypid()];}
function wp_mkdir_p($dir){return is_dir($dir)||mkdir($dir,0777,true);}
require dirname(__DIR__).'/inc/debug-log-file.php';
function current_datetime(){return $GLOBALS['quote_now'];}function wp_timezone(){return new DateTimeZone('America/Sao_Paulo');}
function get_option($key,$fallback=[]){return $GLOBALS['quote_options'][$key]??$fallback;}
require dirname(__DIR__).'/inc/dispatch-schedule.php';
$quote_now=new DateTimeImmutable('2026-12-23 14:00:00',wp_timezone());
$quote_options=['checkout_tabs_wp_ml_dispatch_schedule'=>array_fill_keys(['mon','tue','wed','thu','fri','sat'],['15:00','18:00'])];
$provider_calls=[];ctwpml_clear_isolated_debug_log();
$raw=['motoboy_ch'=>'Motoboy','preco_motoboy'=>'18,50','prazo_motoboy'=>45,'sedex_ch'=>'Sedex','freteSedex'=>['valor'=>28.9,'prazo'=>2],'pacmini_ch'=>'PAC Mini','fretePACMini'=>['valor'=>'19.90','prazo'=>5],'address'=>'PRIVATE_ADDRESS','secret'=>'PRIVATE_PROVIDER_VALUE'];
$provider_response=['status'=>200,'body'=>json_encode(['data'=>[['raw'=>$raw]]])];
$transients=[];
$oldKey='ctwpml_pq_cache_'.substr(hash_hmac('sha256','01001000|'.checkout_tabs_wp_ml_get_webhook_url().'|v1',wp_salt('nonce')),0,40);
$transients[$oldKey]=['methods'=>[],'expires_at'=>time()+1800];
$result=CTWPML_Product_Shipping::quote('01001000');
expect($result['cache'],'provider','v1 incomplete cache is not reused by v2 normalizer');unset($transients[$oldKey]);
expect(count($result['methods']),3,'three normalized services');expect($result['methods'][0]['price'],18.5,'decimal comma');expect($result['methods'][0]['deadline'],'','motoboy minutes excluded');expect($result['methods'][1]['deadline'],'2 dias úteis','postal deadline');
expect($result['dispatch']['today'],true,'current calendar window');expect(str_contains($result['dispatch']['label'],'15:00'),true,'dispatch time separate');
expect(str_contains(json_encode($result),'PRIVATE'),false,'raw provider fields not returned');
expect($provider_calls[0][0],checkout_tabs_wp_ml_get_webhook_url(),'configured endpoint reused');expect(json_decode($provider_calls[0][1]['body'],true),['cep'=>'01001000','version'=>'1.0','event'=>'cep'],'established API contract');
expect($provider_calls[0][1]['limit_response_size'],131072,'bounded response');
expect(CTWPML_Product_Shipping::quote('01001000')['cache'],'server','server cache hit');expect(count($provider_calls),1,'cache hit avoids external call');
foreach($transients as $key=>&$value)if(str_starts_with($key,'ctwpml_pq_cache_'))$value['expires_at']=time()-1;unset($value);
CTWPML_Product_Shipping::quote('01001000');expect(count($provider_calls),2,'expired cache requires new quote');
expect(CTWPML_Product_Shipping::price('R$ 1.234,56'),1234.56,'localized price');foreach(['0',-2,'bad',[],true,'NaN']as $bad)expect(CTWPML_Product_Shipping::price($bad),null,'invalid price rejected');
$postal=$raw;unset($postal['motoboy_ch'],$postal['preco_motoboy'],$postal['prazo_motoboy']);expect(array_column(CTWPML_Product_Shipping::methods($postal),'id'),['sedex','pacmini'],'no invented Flash');
$postal['freteSedex']['valor']=0;expect(array_column(CTWPML_Product_Shipping::methods($postal),'id'),['pacmini'],'checkout-positive-price eligibility');
// Real legacy schemas: cosmetic labels are optional, but valid quote evidence is required.
$mixed=['raw'=>['freteMotoboy'=>['valor'=>18],'preco_sedex'=>'','freteSedex'=>['valor'=>'28,90','prazo'=>2]],'preco_pacmini'=>'19,90','prazo_pac'=>5];
$normalized=CTWPML_Product_Shipping::methods($mixed,'22222222-2222-4222-8222-222222222222');
expect(array_column($normalized,'id'),['motoboy','sedex','pacmini'],'all methods survive absent labels, empty primary price and split layers');
expect(array_column($normalized,'price'),[18.0,28.9,19.9],'first usable typed prices');
$mixed['freteSedex']=['available'=>false,'valor'=>40];
expect(array_column(CTWPML_Product_Shipping::methods($mixed),'id'),['motoboy','pacmini'],'explicit unavailable in either layer wins');
expect(array_column(CTWPML_Product_Shipping::methods(['preco_motoboy'=>15]),'id'),['motoboy'],'legitimate Flash-only response does not invent postal methods');
expect(CTWPML_Product_Shipping::methods(['sedex_ch'=>'Sedex','preco_sedex'=>'bad']),[],'label alone does not invent quote');
try { CTWPML_Product_Shipping::methods(['address'=>'PRIVATE']);throw new RuntimeException('Expected schema failure'); } catch(DomainException $e) { expect($e->getCode(),502,'unknown schema rejected'); }
$quote_now=$quote_now->setTime(20,0);expect(CTWPML_Product_Shipping::dispatch()['today'],false,'no today promise after final window');expect(str_contains(CTWPML_Product_Shipping::dispatch()['label'],'amanhã'),true,'next calendar day');
expect(CTWPML_Product_Shipping::limit('fixture',2),true,'first permitted');expect(CTWPML_Product_Shipping::limit('fixture',2),true,'second permitted');expect(CTWPML_Product_Shipping::limit('fixture',2),false,'limit enforced');
$wpdb->locked=false;expect(CTWPML_Product_Shipping::limit('fixture-concurrent',2),false,'counter lock contention fails closed');$wpdb->locked=true;
function quote_ajax(int $status){try{CTWPML_Product_Shipping::ajax();}catch(JsonResponse $r){expect($r->status,$status,'quote AJAX status');return $r;}throw new RuntimeException('Missing JSON response');}
$c=CTWPML_Grammage::config($products[100]);$c['enabled']=true;$c['shipping_preview']=true;$products[100]->meta[CTWPML_Grammage::META]=$c;
$_SERVER=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://fixture.example.test','REMOTE_ADDR'=>'192.0.2.1'];$_POST=['nonce'=>'fixture','product'=>'100','cep'=>'01001000','operation'=>'11111111-1111-4111-8111-111111111111'];
$nonce=false;quote_ajax(403);$nonce=true;$_POST['cep']=[];quote_ajax(422);$_POST['cep']='123';quote_ajax(422);$_POST['cep']='01001000';$_POST['product']='200';quote_ajax(404);$_POST['product']='100';
$_SERVER['HTTP_ORIGIN']='https://outside.example.test';quote_ajax(403);$_SERVER['HTTP_ORIGIN']='https://fixture.example.test';
$c['shipping_preview']=false;$products[100]->meta[CTWPML_Grammage::META]=$c;quote_ajax(404);$c['shipping_preview']=true;$products[100]->meta[CTWPML_Grammage::META]=$c;
$carts=serialize($woo->cart->lines);quote_ajax(200);expect(serialize($woo->cart->lines),$carts,'quote never changes cart');
$transients=[];$provider_response=['status'=>503,'body'=>'PRIVATE_PROVIDER_ERROR'];quote_ajax(502);
$_POST=['command'=>'events','nonce'=>'fixture','operation'=>'11111111-1111-4111-8111-111111111111','events'=>json_encode([['name'=>'MODAL_DISMISSED','version'=>'3.4.58','cep'=>'01001000','password'=>'PRIVATE_PASSWORD','sequence'=>2]])];quote_ajax(200);
$logs=ctwpml_read_isolated_debug_log();expect(str_contains($logs,'MODAL_DISMISSED'),true,'browser event survives collector and real file export');expect(str_contains($logs,'11111111-1111-4111-8111-111111111111'),true,'operation preserved');expect(str_contains($logs,'3.4.58'),true,'emitted version preserved');expect(str_contains($logs,'PRIVATE'),false,'secrets excluded');expect(str_contains($logs,'01001000'),false,'postcode excluded from logs');
expect(str_contains($logs,'METHOD_NORMALIZED'),true,'normalization evidence exported');expect(str_contains($logs,'22222222-2222-4222-8222-222222222222'),true,'normalization operation preserved');expect(str_contains($logs,'label_present'),true,'presence metadata survives real log collector');expect(str_contains($logs,'unavailable'),true,'skip reason survives export');
echo "Product shipping: real transport/schema, regional cache/expiry, calendar, AJAX nonce/origin/product scope, rate/lock rejection, no cart writes and safe event export passed.\n";
