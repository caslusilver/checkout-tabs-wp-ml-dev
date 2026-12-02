<?php
if (!defined('ABSPATH')) exit;

/** Recuperação é observação/atendimento; nunca altera pagamento ou autentica um comprador. */
final class CTWPML_Recovery {
    const SCHEMA = '1';
    const OPTION = 'ctwpml_recovery_settings';
    const CLOSED = ['bought','recovered','lost'];
    public static function init(): void {
        add_shortcode('checkout_ml_recuperacao', [__CLASS__, 'shortcode']);
        add_action('template_redirect',[__CLASS__,'protect_page'],0);
        add_action('wp_enqueue_scripts', [__CLASS__, 'capture_assets'], 120);
        foreach (['wp_ajax_ctwpml_recovery_capture','wp_ajax_nopriv_ctwpml_recovery_capture'] as $hook) add_action($hook,[__CLASS__,'capture']);
        add_action('wp_ajax_ctwpml_recovery_admin',[__CLASS__,'admin']);
        add_action('admin_menu',static function(){
            add_submenu_page('checkout-tabs-wp-ml','Recuperação','Recuperação','manage_options','ctwpml-recovery',static function(){echo CTWPML_Recovery::shortcode();});
        },30);
        add_action('woocommerce_checkout_create_order',[__CLASS__,'attach_order'],20,2);
        add_action('woocommerce_order_status_processing',[__CLASS__,'order_processing']);
        add_action('woocommerce_order_status_completed',[__CLASS__,'order_processing']);
        add_action('woocommerce_payment_complete',[__CLASS__,'order_processing']);
        add_action('ctwpml_recovery_cleanup',[__CLASS__,'cleanup']);
        add_filter('secure_passkeys_login_redirect_url',[__CLASS__,'login_redirect'],30);
        add_filter('woocommerce_order_data_store_cpt_get_orders_query',[__CLASS__,'order_query'],10,2);
        add_action('ctwpml_shipping_selected',[__CLASS__,'remember_shipping'],10,4);
    }
    public static function settings(): array {
        $s=(array)get_option(self::OPTION,[]);
        return ['enabled'=>!empty($s['enabled']), 'idle'=>max(1,min(120,(int)($s['idle']??15)))];
    }
    public static function protect_page(): void {
        global $post;
        if(!$post||empty($post->ID))return;
        $content=(string)($post->post_content??'');
        $elementor=(string)get_post_meta($post->ID,'_elementor_data',true);
        if(strpos($content,'checkout_ml_recuperacao')===false&&strpos($elementor,'checkout_ml_recuperacao')===false)return;
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        if(headers_sent())return;
        nocache_headers();
        if(!is_user_logged_in()){
            $expiry=time()+900;$value=(int)$post->ID.'.'.$expiry;
            setcookie('ctwpml_recovery_return',$value.'.'.hash_hmac('sha256',$value,wp_salt('auth')),['expires'=>$expiry,'path'=>COOKIEPATH?:'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
        }
    }
    private static function table(string $name): string { global $wpdb; return $wpdb->prefix.'ctwpml_recovery_'.$name; }
    private static function now(): string { return gmdate('Y-m-d H:i:s'); }
    public static function install(): bool {
        global $wpdb;
        if (get_option('ctwpml_recovery_schema')===self::SCHEMA) {
            if (!wp_next_scheduled('ctwpml_recovery_cleanup')) wp_schedule_event(time()+3600,'daily','ctwpml_recovery_cleanup');
            return true;
        }
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $charset=$wpdb->get_charset_collate();$c=self::table('cases');$a=self::table('attempts');$e=self::table('events');
        dbDelta("CREATE TABLE $c (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            identity_hash varchar(64) NOT NULL,
            identified tinyint NOT NULL DEFAULT 0,
            contact longtext NOT NULL,
            context longtext NOT NULL,
            state varchar(20) NOT NULL DEFAULT 'active',
            has_error tinyint NOT NULL DEFAULT 0,
            order_id bigint unsigned NOT NULL DEFAULT 0,
            manual_order_id bigint unsigned NOT NULL DEFAULT 0,
            revision bigint unsigned NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY identity_state (identity_hash,state),
            KEY activity (updated_at),
            KEY queue (state,has_error)
        ) ENGINE=InnoDB $charset;");
        dbDelta("CREATE TABLE $a (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            trace_id varchar(36) NOT NULL,
            page_id varchar(36) NOT NULL,
            case_id bigint unsigned NOT NULL,
            device longtext NOT NULL,
            device_type varchar(20) NOT NULL DEFAULT 'unknown',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY trace_id (trace_id),
            KEY case_id (case_id)
        ) ENGINE=InnoDB $charset;");
        dbDelta("CREATE TABLE $e (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            attempt_id bigint unsigned NOT NULL,
            event_key varchar(64) NOT NULL,
            name varchar(80) NOT NULL,
            ok tinyint NOT NULL DEFAULT 1,
            detail longtext NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY deduplicate (attempt_id,event_key),
            KEY attempt_time (attempt_id,id)
        ) ENGINE=InnoDB $charset;");
        foreach ([$c,$a,$e] as $t) if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))!==$t) return false;
        update_option('ctwpml_recovery_schema',self::SCHEMA,false);
        if (!wp_next_scheduled('ctwpml_recovery_cleanup')) wp_schedule_event(time()+3600,'daily','ctwpml_recovery_cleanup');
        return true;
    }
    public static function identity(array $contact): string {
        $email=strtolower(trim((string)($contact['email']??'')));
        $phone=preg_replace('/\D/','',(string)($contact['phone']??''));
        $raw=is_email($email)?'email:'.$email:(strlen($phone)>=8&&strlen($phone)<=15?'phone:'.$phone:'');
        return $raw!==''?hash_hmac('sha256',$raw,wp_salt('auth')):'';
    }
    private static function protect(array $data): string {
        return wp_json_encode(CTWPML_Key_Vault::encrypt('recovery-contact',wp_json_encode($data)));
    }
    private static function reveal(string $data): array {
        $plain=CTWPML_Key_Vault::decrypt('recovery-contact',(array)json_decode($data,true));
        return is_string($plain)?(array)json_decode($plain,true):[];
    }
    public static function contact(array $data): array {
        $plain=static function($v,int $length):string{$v=is_scalar($v)?sanitize_text_field((string)$v):'';return function_exists('mb_substr')?mb_substr($v,0,$length):substr($v,0,$length);};
        return ['name'=>$plain($data['name']??'',100),
            'email'=>sanitize_email($plain($data['email']??'',254)),
            'phone'=>substr(preg_replace('/[^+\d]/','',$plain($data['phone']??'',40)),0,18),
            'city'=>$plain($data['city']??'',80),
            'region'=>$plain($data['region']??'',10),
            'neighborhood'=>$plain($data['neighborhood']??'',100),
            'postcode'=>substr(preg_replace('/[^a-zA-Z0-9 -]/','',$plain($data['postcode']??'',20)),0,20)];
    }
    private static function selected_address(string $id=''): array {
        $user=function_exists('get_current_user_id')?get_current_user_id():0;
        if($user&&function_exists('ctwpml_addresses_get_all')){
            $items=ctwpml_addresses_get_all($user);$selected=ctwpml_addresses_get_selected_id($user);
        }elseif(function_exists('ctwpml_guest_addresses_get_all')){
            $items=ctwpml_guest_addresses_get_all();$selected=ctwpml_guest_get_selected_id();
        }else return [];
        foreach($items as $item)if(is_array($item)&&(string)($item['id']??'')===($id!==''?$id:$selected))return $item;
        return [];
    }
    private static function address_location(array $address): array {
        return self::contact(['city'=>$address['city']??'','region'=>$address['state']??'','neighborhood'=>$address['neighborhood']??'','postcode'=>$address['cep']??$address['postcode']??'']);
    }
    private static function location_key(string $id,array $contact,array $address=[]): string {
        $parts=[$id];foreach(['postcode','city','region','neighborhood']as $key)$parts[]=strtolower(preg_replace($key==='postcode'?'/[^a-zA-Z0-9]/':'/\s+/u','',(string)($contact[$key]??'')));
        foreach(['address_1','number','complement']as $key)$parts[]=strtolower(trim((string)($address[$key]??'')));
        return implode('',array_slice($parts,1))!==''?hash_hmac('sha256',implode('|',$parts),wp_salt('auth')):'';
    }
    /** Observes a successful native selection. Never recalculates or changes shipping. */
    public static function remember_shipping($address_id,$method_id,$rates,$response): void {
        try{
            if(!self::settings()['enabled']||!function_exists('WC')||!WC()->session||!is_array($response)||(string)($response['applied_method']??'')!==(string)$method_id)return;
            $address=self::selected_address((string)$address_id);$label='';
            foreach((array)$rates as $rate)if((string)($rate['id']??'')===(string)$method_id){$label=sanitize_text_field((string)($rate['label']??''));break;}
            $cost=$response['cart_shipping_total']??null;
            if(!$address||$label===''||!is_numeric($cost)||(float)$cost<0)return;
            WC()->session->set('ctwpml_recovery_shipping_snapshot',['address_key'=>self::location_key((string)$address_id,self::address_location($address),$address),'method_id'=>(string)$method_id,'shipping'=>$label,'freight'=>(float)$cost,'at'=>time()]);
        }catch(Throwable $error){/* Observation cannot interrupt a purchase or log private data. */}
    }
    /** Allowlist: dados livres/PII nunca são copiados do logger para o histórico técnico. */
    public static function detail(array $data): array {
        $out=[];
        foreach (['stage','action','route','result','reason','field','navigation','version','serverVersion','request','source','owner','component'] as $key) {
            if (isset($data[$key])&&is_scalar($data[$key])) {
                $v=(string)$data[$key];
                // Códigos técnicos, não mensagens arbitrárias/URLs com parâmetros ou segredos.
                if (preg_match('/^[a-zA-Z0-9_.:\/-]{1,100}$/D',$v)) $out[$key]=$v;
            }
        }
        if(isset($out['request'])&&!preg_match('/^[a-f0-9-]{36}$/D',$out['request']))unset($out['request']);
        if(isset($data['operation'])&&is_string($data['operation'])&&preg_match('/^[a-f0-9-]{36}$/D',$data['operation']))$out['operation']=$data['operation'];
        if(in_array($data['authMethod']??null,['password','passkey','create','reset','unknown'],true))$out['authMethod']=$data['authMethod'];
        if(in_array($data['mailTransport']??null,['smtp','mail','sendmail','qmail','unknown'],true))$out['mailTransport']=$data['mailTransport'];
        if(in_array($data['browserMode']??null,['normal','private','unknown'],true))$out['browserMode']=$data['browserMode'];
        if(in_array($data['modeSource']??null,['declared','unknown'],true))$out['modeSource']=$data['modeSource'];
        foreach(['version','serverVersion']as $key)if(isset($out[$key])&&!preg_match('/^\d+\.\d+\.\d+$/D',$out[$key]))unset($out[$key]);
        if(isset($out['navigation'])&&!in_array($out['navigation'],['home','checkout','cart','thankyou','other','external','same','unknown'],true))unset($out['navigation']);
        if(isset($out['route'])&&!in_array($out['route'],['woo_ajax','admin_ajax'],true))unset($out['route']);
        foreach (['status','duration','line','column','width','height','sequence','elapsed','cartItems'] as $key)
            if (isset($data[$key])&&is_numeric($data[$key])) $out[$key]=max(0,min(86400000,(int)$data[$key]));
        foreach(['offer_id','order_id','journey_id','attempt']as $key)if(isset($data[$key])&&is_numeric($data[$key])&&(int)$data[$key]>0)$out[$key]=(int)$data[$key];
        foreach (['hasRedirect','hidden','online','persisted','checked','pending','billingReady','paymentReady','appliedMatch','totalsReady','pendingWooUpdate','pendingShipping','hasEmail','hasPhone','hasCpf','hasAddressId','hasBillingSnapshot','hasFormSnapshot','autoSubmit','resumeAfterAuth','isLoggedIn','hasPendingOrder','hasActiveKeys','simulated','migrationVerified','sameBrowser','sameTotal','sameCart','termsPreserved','sameShippingMethod','samePaymentMethod','hasPaymentSnapshot','sameShippingTotal','sameProductsTotal','sameDiscountTotal','sameTaxTotal','sameFeeTotal'] as $key)
            if (isset($data[$key])&&is_bool($data[$key])) $out[$key]=$data[$key];
        foreach(['requested','applied']as $key)if(isset($data[$key])&&is_string($data[$key])&&preg_match('/^[a-zA-Z0-9_:-]{1,100}$/D',$data[$key]))$out[$key]=$data[$key];
        if(isset($data['blockingReasons'])&&is_array($data['blockingReasons']))$out['blockingReasons']=array_values(array_intersect($data['blockingReasons'],['shipping_pending','woo_update_pending','totals_unavailable','shipping_method_unconfirmed','billing_incomplete','payment_unselected']));
        return $out;
    }
    /** Stamp on write only: an old browser page may differ from the receiving PHP version. */
    private static function event_detail(array $data,bool $server): array {
        $data['serverVersion']=checkout_tabs_wp_ml_get_version();
        if($server)$data['version']=$data['serverVersion'];
        return self::detail($data);
    }
    /** Historical missing versions stay unknown; exporting never applies today's version to them. */
    private static function export_event(array $row): array {
        $row['detail']=(array)json_decode($row['detail'],true);$row['device']=(array)json_decode($row['device'],true);
        foreach(['plugin_version'=>'version','server_version'=>'serverVersion']as $field=>$key){
            $value=$row['detail'][$key]??null;
            $row[$field]=is_string($value)&&preg_match('/^\d+\.\d+\.\d+$/D',$value)?$value:null;
        }
        return $row;
    }
    public static function device(array $data): array {
        $out=[];
        foreach (['os','browser','type'] as $k) $out[$k]=substr(preg_replace('/[^a-zA-Z0-9 ._-]/','',(string)($data[$k]??'unknown')),0,60);
        if(!in_array($out['type'],['mobile','desktop','unknown'],true))$out['type']='unknown';
        $out['width']=max(0,min(10000,(int)($data['width']??0)));
        $out['height']=max(0,min(10000,(int)($data['height']??0)));
        $out['touch']=!empty($data['touch']);
        return $out;
    }
    public static function proof(string $trace,int $expires): string {
        return $expires.'.'.hash_hmac('sha256','recovery|'.$trace.'|'.$expires,wp_salt('auth'));
    }
    public static function valid_proof(string $trace,string $proof): bool {
        if (!preg_match('/^[a-f0-9-]{36}$/D',$trace)||!preg_match('/^(\d{10})\.[a-f0-9]{64}$/D',$proof,$m)) return false;
        $expires=(int)$m[1];
        return $expires>=time()&&$expires<=time()+86400&&hash_equals(self::proof($trace,$expires),$proof);
    }
    private static function limit(string $kind,int $max): bool {
        $key='ctwpml_rec_'.hash_hmac('sha256',$kind.'|'.($_SERVER['REMOTE_ADDR']??'').'|'.gmdate('YmdHi'),wp_salt('nonce'));
        $n=(int)get_transient($key);if($n>=$max)return false;
        set_transient($key,$n+1,90);return true;
    }
    public static function capture_assets(): void {
        if (!self::settings()['enabled']||ctwpml_is_visual_editor()) return;
        wp_enqueue_script('ctwpml-recovery-capture',CHECKOUT_TABS_WP_ML_URL.'assets/js/recovery-capture.js',['jquery'],checkout_tabs_wp_ml_get_version(),false);
        $auth_page=class_exists('CTWPML_Password_Recovery')&&CTWPML_Password_Recovery::is_page();
        wp_localize_script('ctwpml-recovery-capture','ctwpmlRecoveryCapture',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ctwpml_recovery_capture'),'version'=>checkout_tabs_wp_ml_get_version(),'cart'=>function_exists('wc_get_cart_url')?wc_get_cart_url():'','checkout'=>ctwpml_is_checkout_ui_request(),'authPage'=>$auth_page,'authContext'=>$auth_page?CTWPML_Password_Recovery::capture_context():[]]);
    }
    public static function capture(): void {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_send_json_error(['code'=>'invalid_request'],403);
        $raw=(string)wp_unslash($_POST['batch']??'');if(strlen($raw)>24000)wp_send_json_error(['code'=>'too_large'],413);
        $body=json_decode($raw,true);
        // O nonce de visitante muda após login sem reload. A prova já emitida autoriza
        // somente continuar aquela execução; não dá acesso administrativo ou a contatos.
        $signed=is_array($body)&&self::valid_proof((string)($body['trace']??''),(string)($body['proof']??''));
        $valid_nonce=check_ajax_referer('ctwpml_recovery_capture','nonce',false);
        if(!$valid_nonce&&!$signed)wp_send_json_error(['code'=>'invalid_request'],403);
        if (!self::settings()['enabled']||get_option('ctwpml_recovery_schema')!==self::SCHEMA) wp_send_json_error(['code'=>'disabled'],409);
        if (!self::limit('capture',120)) wp_send_json_error(['code'=>'rate_limit'],429);
        if(!is_array($body))wp_send_json_error(['code'=>'invalid_body'],400);
        // A reset tab only appends technical events to its signed existing attempt.
        // It must never create a lead, replace the cart snapshot or merge identities.
        if (($body['operation']??'')==='auth') {
            if (!$signed) wp_send_json_error(['code'=>'invalid_request'],403);
            foreach (array_slice((array)($body['events']??[]),0,20) as $event) {
                if (!is_array($event)) continue;
                self::auth_event($body,(string)($event['name']??''),(array)($event['detail']??[]),($event['ok']??true)!==false,(string)($event['key']??''),true);
            }
            wp_send_json_success(['trace'=>$body['trace'],'proof'=>$body['proof']]);
        }
        if(function_exists('WC')&&!WC()->cart&&function_exists('wc_load_cart'))wc_load_cart();
        global $wpdb;$a=self::table('attempts');$c=self::table('cases');
        $trace=(string)($body['trace']??'');$proof=(string)($body['proof']??'');
        $page=(string)($body['page']??'');
        if(!preg_match('/^[a-f0-9-]{36}$/D',$page))wp_send_json_error(['code'=>'invalid_page'],400);
        $attempt=self::valid_proof($trace,$proof)?$wpdb->get_row($wpdb->prepare("SELECT * FROM $a WHERE trace_id=%s",$trace),ARRAY_A):null;
        if($attempt&&($body['operation']??'')==='begin'&&$attempt['page_id']!==$page){
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $c WHERE id=%d",(int)$attempt['case_id']),ARRAY_A);
            if($existing&&!in_array($existing['state'],self::CLOSED,true)){
                $trace=wp_generate_uuid4();$now=self::now();
                $device=self::device((array)($body['device']??[]));
                $wpdb->insert($a,['trace_id'=>$trace,'page_id'=>$page,'case_id'=>(int)$existing['id'],'device'=>wp_json_encode($device),'device_type'=>$device['type'],'created_at'=>$now,'updated_at'=>$now]);
                if(!$wpdb->insert_id)wp_send_json_error(['code'=>'unavailable'],503);
                $attempt=['id'=>(int)$wpdb->insert_id,'trace_id'=>$trace,'case_id'=>(int)$existing['id'],'page_id'=>$page];
                $proof=self::proof($trace,time()+7200);
            }else $attempt=null;
        }
        if (!$attempt) {
            if(!$valid_nonce)wp_send_json_error(['code'=>'invalid_request'],403);
            if (($body['operation']??'')!=='begin'||!self::limit('begin',12)) wp_send_json_error(['code'=>'trace_expired'],403);
            // Evita que a coleta se torne endpoint genérico de gravação fora de uma compra.
            if (!function_exists('WC')||!WC()->cart||WC()->cart->is_empty()) wp_send_json_error(['code'=>'no_cart'],409);
            $trace=wp_generate_uuid4();$now=self::now();
            $wpdb->insert($c,['identity_hash'=>hash('sha256',$trace),'contact'=>self::protect([]),'context'=>'{}','created_at'=>$now,'updated_at'=>$now]);
            $case=(int)$wpdb->insert_id;if(!$case)wp_send_json_error(['code'=>'unavailable'],503);
            $device=self::device((array)($body['device']??[]));
            $wpdb->insert($a,['trace_id'=>$trace,'page_id'=>$page,'case_id'=>$case,'device'=>wp_json_encode($device),'device_type'=>$device['type'],'created_at'=>$now,'updated_at'=>$now]);
            $attempt=['id'=>(int)$wpdb->insert_id,'trace_id'=>$trace,'case_id'=>$case];
            if(!$attempt['id']){$wpdb->delete($c,['id'=>$case]);wp_send_json_error(['code'=>'unavailable'],503);}
            $proof=self::proof($trace,time()+7200);
        }
        try {
            self::record($attempt,$body);
        } catch (Throwable $error) {
            // Falha da observação não retorna PII/SQL/segredos nem participa do submit da compra.
            wp_send_json_error(['code'=>$error instanceof DomainException?'identity_changed':'capture_unavailable'],503);
        }
        wp_send_json_success(['trace'=>$trace,'proof'=>$proof]); // Nenhum contato/ID de caso é exposto.
    }
    private static function record(array $attempt,array $body): void {
        global $wpdb;$c=self::table('cases');$a=self::table('attempts');$e=self::table('events');
        $case=(int)$attempt['case_id'];$now=self::now();
        $hint=(array)($body['checkout']??[]);$address=self::selected_address(is_scalar($hint['address_id']??null)?(string)$hint['address_id']:'');
        $contact=self::contact((array)($body['contact']??[]));
        foreach(['city','region','neighborhood','postcode']as $key)if($contact[$key]==='')$contact[$key]=self::address_location($address)[$key];
        $body['contact']=$contact;
        if (!empty($body['contact'])&&is_array($body['contact'])) {
            $contact=self::contact($body['contact']);$identity=self::identity($contact);
            $current=$wpdb->get_row($wpdb->prepare("SELECT * FROM $c WHERE id=%d",$case),ARRAY_A);
            if ($current&&!in_array($current['state'],self::CLOSED,true)&&$identity!=='') {
                $lock='ctwpml_rec_'.substr($identity,0,40);
                if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 1)',$lock))===1) {
                    try {
                        $target=$wpdb->get_row($wpdb->prepare("SELECT * FROM $c WHERE identity_hash=%s AND state IN ('active','attention','contact') AND updated_at>%s ORDER BY id DESC LIMIT 1",$identity,gmdate('Y-m-d H:i:s',time()-90*DAY_IN_SECONDS)),ARRAY_A);
                        $old=self::reveal($current['contact']);
                        // Identidade informada mudou dentro da tentativa: não migrar o histórico de outra pessoa.
                        $known=self::identity($old);
                        $promote_email=empty($old['email'])&&!empty($contact['email'])&&!empty($old['phone'])&&preg_replace('/\D/','',$old['phone'])===preg_replace('/\D/','',$contact['phone']??'');
                        $same=$known===''||hash_equals($known,$identity)||$promote_email;
                        if(!$same)throw new DomainException('identity_changed');
                        if ($same&&$target&&(int)$target['id']!==$case) {
                            $other=self::reveal($target['contact']);
                            $same_email=!empty($other['email'])&&!empty($contact['email'])&&strtolower(trim($other['email']))===strtolower(trim($contact['email']));
                            $conflict=!$same_email&&!empty($other['phone'])&&!empty($contact['phone'])&&preg_replace('/\D/','',$other['phone'])!==preg_replace('/\D/','',$contact['phone']);
                            if (!$conflict) {
                                $wpdb->update($a,['case_id'=>(int)$target['id']],['case_id'=>$case]);
                                $wpdb->query($wpdb->prepare("UPDATE $c SET has_error=GREATEST(has_error,%d),revision=revision+1 WHERE id=%d",(int)$current['has_error'],(int)$target['id']));
                                $wpdb->delete($c,['id'=>$case]);$case=(int)$target['id'];$old=$other;
                            }
                        }
                        if ($same) {
                            // Do not carry an old neighborhood into a newly selected destination.
                            $location_key=self::location_key(is_scalar($hint['address_id']??null)?(string)$hint['address_id']:(string)($address['id']??''),$contact,$address);
                            if(($location_key!==''&&!empty($old['_location_key'])&&$old['_location_key']!==$location_key)||(!empty($contact['postcode'])&&!empty($old['postcode'])&&strtolower(preg_replace('/[^a-zA-Z0-9]/','',$contact['postcode']))!==strtolower(preg_replace('/[^a-zA-Z0-9]/','',$old['postcode']))))
                                foreach(['city','region','neighborhood','postcode']as $key)$old[$key]='';
                            foreach ($contact as $k=>$v) if($v!=='')$old[$k]=$v;
                            if($location_key!=='')$old['_location_key']=$location_key;
                            $wpdb->update($c,['identity_hash'=>$identity,'identified'=>1,'contact'=>self::protect($old),'updated_at'=>$now],['id'=>$case]);
                        }
                    } finally {$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
                }
            }
        }
        // Contexte financeiro/produtos vem do carrinho do servidor, nunca de valores enviados pelo visitante.
        $previous=$wpdb->get_row($wpdb->prepare("SELECT context FROM $c WHERE id=%d",$case),ARRAY_A);
        $context=self::merge_context((array)json_decode($previous['context']??'{}',true),self::cart_context($body,$address));
        if(!empty($context['items']))$wpdb->query($wpdb->prepare("UPDATE $c SET context=%s,updated_at=%s,revision=revision+1 WHERE id=%d AND state IN ('active','attention','contact')",wp_json_encode($context),$now,$case));
        else $wpdb->query($wpdb->prepare("UPDATE $c SET updated_at=%s,revision=revision+1 WHERE id=%d AND state IN ('active','attention','contact')",$now,$case));
        $wpdb->update($a,['updated_at'=>$now],['id'=>(int)$attempt['id']]);
        $event_count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $e WHERE attempt_id=%d",(int)$attempt['id']));
        foreach (array_slice((array)($body['events']??[]),0,max(0,min(30,5000-$event_count))) as $event) {
            if(!is_array($event)||!is_string($event['name']??null)||!is_string($event['key']??null))continue;
            $name=substr(preg_replace('/[^A-Z0-9_.-]/','',strtoupper((string)($event['name']??''))),0,80);
            $key=(string)($event['key']??'');
            if($name===''||!preg_match('/^[a-f0-9-]{20,64}$/D',$key))continue;
            $ok=($event['ok']??true)!==false;
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $e (attempt_id,event_key,name,ok,detail,created_at) SELECT a.id,%s,%s,%d,%s,%s FROM $a a JOIN $c c ON c.id=a.case_id WHERE a.id=%d",$key,$name,$ok?1:0,wp_json_encode(self::event_detail((array)($event['detail']??[]),false)),$now,(int)$attempt['id']));
            if(!$ok)$wpdb->query($wpdb->prepare("UPDATE $c SET has_error=1,state=IF(state='active','attention',state) WHERE id=%d",$case));
        }
        // Cart facts come from the server, not a claim made by a browser event.
        if(function_exists('WC')&&WC()->cart&&WC()->session){
            $counts=(array)WC()->session->get('ctwpml_rec_cart_counts',[]);
            $count=0;foreach(WC()->cart->get_cart()as $item)$count+=(int)($item['quantity']??0);
            $trace=(string)$attempt['id'];
            if(!array_key_exists($trace,$counts)||(int)$counts[$trace]!==$count){
                $facts=self::event_detail(['source'=>'server','cartItems'=>$count,'hasPendingOrder'=>(int)WC()->session->get('order_awaiting_payment',0)>0],true);
                $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $e (attempt_id,event_key,name,ok,detail,created_at) VALUES (%d,%s,%s,1,%s,%s)",(int)$attempt['id'],wp_generate_uuid4(),$count?'CART_STATE_PRESENT':'CART_STATE_EMPTY',wp_json_encode($facts),$now));
                $counts[$trace]=$count;WC()->session->set('ctwpml_rec_cart_counts',array_slice($counts,-20,null,true));
            }
        }
        if(class_exists('CTWPML_Recovery_Offers'))CTWPML_Recovery_Offers::observe((int)$attempt['id'],$case);
    }
    public static function merge_context(array $old,array $fresh): array {
        $changed=false;
        foreach(['address_id','address_key','method_id']as $key)if(!empty($fresh[$key])&&$fresh[$key]!==($old[$key]??''))$changed=true;
        if($changed){$old['shipping']='';$old['freight']=null;$old['shipping_source']='pending';}
        foreach($fresh as $key=>$value){
            if($key==='items'&&!$value)continue;
            if(in_array($key,['shipping','address_id','address_key','method_id'],true)&&$value==='')continue;
            if(in_array($key,['freight','total'],true)&&$value===null)continue;
            if($key==='shipping_source'&&$value==='pending'&&!empty($old['shipping']))continue;
            $old[$key]=$value;
        }
        return $old;
    }
    private static function cart_context(array $body=[],array $address=[]): array {
        $hint=(array)($body['checkout']??[]);$contact=self::contact((array)($body['contact']??[]));
        $address_id=is_scalar($hint['address_id']??null)?substr(sanitize_text_field((string)$hint['address_id']),0,100):'';
        $requested=is_scalar($hint['method_id']??null)?substr(sanitize_text_field((string)$hint['method_id']),0,100):'';
        $out=['items'=>[],'shipping'=>'','freight'=>null,'total'=>null,'address_id'=>$address_id?:(string)($address['id']??''),'address_key'=>self::location_key($address_id?: (string)($address['id']??''),$contact,$address),'method_id'=>$requested,'shipping_source'=>'pending'];
        if(!function_exists('WC')||!WC()->cart)return $out;
        foreach (array_slice(WC()->cart->get_cart(),0,50) as $item) {
            $product=$item['data']??null;if(!$product)continue;
            $restorable=array_diff(array_keys($item),['key','product_id','variation_id','variation','quantity','data','data_hash','line_tax_data','line_subtotal','line_subtotal_tax','line_total','line_tax']);
            $out['items'][]=['product_id'=>(int)$product->get_id(),'variation_id'=>(int)($item['variation_id']??0),'variation'=>(array)($item['variation']??[]),'restorable'=>!$restorable,'name'=>sanitize_text_field($product->get_name()),'quantity'=>(int)$item['quantity'],'subtotal'=>(float)($item['line_subtotal']??0),'total'=>(float)($item['line_total']??0)];
        }
        $out['total']=(float)WC()->cart->get_total('edit');
        if(function_exists('get_woocommerce_currency'))$out['currency']=get_woocommerce_currency();
        $chosen=WC()->session?(array)WC()->session->get('chosen_shipping_methods',[]):[];
        $chosen=array_filter($chosen,static fn($id)=>is_string($id)&&$id!=='');
        $method=implode(' / ',$chosen);if($out['method_id']==='')$out['method_id']=$method;
        if($requested!==''&&$requested!==$method)return $out;
        $snapshot=WC()->session?WC()->session->get('ctwpml_recovery_shipping_snapshot',[]):[];
        if(is_array($snapshot)&&($snapshot['method_id']??'')===$method&&$method!==''&&($snapshot['address_key']??'')===$out['address_key']&&time()-(int)($snapshot['at']??0)<86400){
            $totals=WC()->session->get('cart_totals',[]);
            $cost=is_array($totals)&&isset($totals['shipping_total'])&&is_numeric($totals['shipping_total'])?(float)$totals['shipping_total']:(float)$snapshot['freight'];
            $out['shipping']=(string)$snapshot['shipping'];$out['freight']=max(0.0,$cost);$out['shipping_source']='selection_confirmed';return $out;
        }
        // A known new address must wait for the native selection confirmation, not reuse old rates.
        if($address_id!=='')return $out;
        $packages=WC()->shipping()?WC()->shipping()->get_packages():[];
        $freight=0.0;$resolved=false;
        foreach($chosen as $i=>$selected) {
            $package=$packages[$i]??[];
            $rate=$package['rates'][$selected]??null;
            if(!$rate&&WC()->session){$cached=WC()->session->get('shipping_for_package_'.$i,[]);$rate=is_array($cached)?($cached['rates'][$selected]??null):null;}
            if($rate){$resolved=true;$out['shipping'].=($out['shipping']?' / ':'').sanitize_text_field($rate->get_label());$freight+=(float)$rate->get_cost();}
            else {$resolved=false;break;}
        }
        if($resolved){$out['freight']=$freight;$out['shipping_source']='session_rates';}else $out['shipping']='';
        return $out;
    }
    /** Auth events bind only to an existing signed attempt; capture marks browser-origin events. */
    public static function auth_event(array $context,string $name,array $detail=[],bool $ok=true,string $key='',bool $browser=false): void {
        if (!self::settings()['enabled']||get_option('ctwpml_recovery_schema')!==self::SCHEMA||
            !self::valid_proof((string)($context['trace']??''),(string)($context['proof']??''))||!preg_match('/^AUTH_[A-Z_]{1,65}$/D',$name)) return;
        global $wpdb;$a=self::table('attempts');$e=self::table('events');
        $attempt=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $a WHERE trace_id=%s",$context['trace']));
        if (!$key || !preg_match('/^[a-f0-9-]{36}$/D',$key)) $key=wp_generate_uuid4();
        if ($attempt) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $e (attempt_id,event_key,name,ok,detail,created_at) VALUES (%d,%s,%s,%d,%s,%s)",$attempt,$key,$name,$ok?1:0,wp_json_encode(self::event_detail($detail,!$browser)),self::now()));
    }
    public static function attach_order($order,$data=[]): void {
        if(!self::settings()['enabled'])return;
        $trace=sanitize_text_field(wp_unslash($_POST['ctwpml_recovery_trace']??''));
        $proof=sanitize_text_field(wp_unslash($_POST['ctwpml_recovery_proof']??''));
        if(!self::valid_proof($trace,$proof))return;
        global $wpdb;$a=self::table('attempts');
        $attempt=$wpdb->get_row($wpdb->prepare("SELECT id,case_id FROM $a WHERE trace_id=%s",$trace),ARRAY_A);
        if($attempt){$order->update_meta_data('_ctwpml_recovery_attempt',(int)$attempt['id']);$order->update_meta_data('_ctwpml_recovery_case',(int)$attempt['case_id']);}
    }
    public static function order_processing($id): void {
        if(get_option('ctwpml_recovery_schema')!==self::SCHEMA)return;
        $order=wc_get_order($id);if(!$order||!in_array($order->get_status(),['processing','completed'],true))return;
        global $wpdb;$c=self::table('cases');$a=self::table('attempts');$e=self::table('events');
        $attempt=(int)$order->get_meta('_ctwpml_recovery_attempt');
        // Resolve a vinculação corrente, inclusive quando duas tentativas foram consolidadas.
        $case=$attempt?(int)$wpdb->get_var($wpdb->prepare("SELECT case_id FROM $a WHERE id=%d",$attempt)):0;
        if(!$case){self::reconcile_order($order);return;}
        $wpdb->query($wpdb->prepare("UPDATE $c SET state='bought',order_id=%d,updated_at=%s,revision=revision+1 WHERE id=%d AND order_id=0",$id,self::now(),$case));
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $e (attempt_id,event_key,name,ok,detail,created_at) SELECT a.id,%s,'ORDER_PROCESSING',1,%s,%s FROM $a a JOIN $c c ON c.id=a.case_id WHERE a.id=%d",'order-'.(int)$id,wp_json_encode(self::event_detail(['source'=>'server'],true)),self::now(),$attempt));
        self::reconcile_order($order);
    }
    /** Exact email is operational correlation only, never authorization or revenue attribution. */
    public static function reconcile_order($order): void {
        if(get_option('ctwpml_recovery_schema')!==self::SCHEMA || !$order || !in_array($order->get_status(),['processing','completed'],true))return;
        $email=strtolower(trim((string)$order->get_billing_email()));$born=$order->get_date_created();
        if(!is_email($email)||!$born)return;
        global $wpdb;$c=self::table('cases');$identity=self::identity(['email'=>$email]);
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $c WHERE identity_hash=%s AND identified=1 AND order_id=0 AND created_at<=%s AND created_at>=%s AND state IN ('active','attention','contact','recovered','lost') ORDER BY id DESC LIMIT 100",$identity,gmdate('Y-m-d H:i:s',$born->getTimestamp()),gmdate('Y-m-d H:i:s',$born->getTimestamp()-90*DAY_IN_SECONDS)),ARRAY_A);
        foreach($rows as $row){
            $contact=self::reveal($row['contact']);
            if(strtolower(trim((string)($contact['email']??'')))!==$email || strtotime($row['created_at'].' UTC')>$born->getTimestamp())continue;
            $changed=$wpdb->query($wpdb->prepare("UPDATE $c SET state='bought',order_id=%d,revision=revision+1 WHERE id=%d AND order_id=0",(int)$order->get_id(),(int)$row['id']));
            if($changed)self::server_event((int)$row['id'],'ORDER_EMAIL_RECONCILED',['source'=>'server','order_id'=>(int)$order->get_id(),'reason'=>'exact_email_after_attempt']);
        }
    }
    private static function reconcile_recent(): void {
        // Bounded repair on administrative refresh; no public contact lookup, no full order scan.
        if(get_transient('ctwpml_rec_reconcile'))return;
        set_transient('ctwpml_rec_reconcile',1,30);
        global $wpdb;$c=self::table('cases');
        $cursor=(int)get_transient('ctwpml_rec_reconcile_cursor');
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $c WHERE identified=1 AND order_id=0 AND id>%d AND state IN ('active','attention','contact','recovered','lost') ORDER BY id ASC LIMIT 25",$cursor),ARRAY_A);
        set_transient('ctwpml_rec_reconcile_cursor',$rows?(int)end($rows)['id']:0,3600);
        foreach($rows as $row){
            $contact=self::reveal($row['contact']);$email=strtolower(trim((string)($contact['email']??'')));
            if(!is_email($email))continue;
            $orders=wc_get_orders(['billing_email'=>$email,'status'=>['processing','completed'],'date_created'=>'>='.strtotime($row['created_at'].' UTC'),'orderby'=>'date','order'=>'ASC','limit'=>1]);
            foreach($orders as $order)self::reconcile_order($order);
        }
    }
    private static function related_cases(array $ids): array {
        global $wpdb;$c=self::table('cases');$in=implode(',',array_map('absint',$ids));
        if(!$in)return [0];
        $related=$wpdb->get_col("SELECT sibling.id FROM $c sibling JOIN $c chosen ON chosen.identity_hash=sibling.identity_hash AND chosen.identified=1 AND sibling.identified=1 WHERE chosen.id IN ($in) ORDER BY sibling.id DESC LIMIT 500");
        return array_values(array_unique(array_merge($ids,array_map('absint',$related))));
    }
    private static function admin_guard(): void {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options')||!check_ajax_referer('ctwpml_recovery_admin','nonce',false)) wp_send_json_error(['message'=>'Acesso administrativo necessário. Recarregue a página.'],403);
    }
    private static function ids($value): array { return array_slice(array_values(array_unique(array_filter(array_map('absint',(array)$value)))),0,50); }
    private static function hydrate(array $row): array {
        $row['has_error']=max((int)($row['has_error']??0),(int)($row['group_has_error']??0));
        $row['contact']=self::reveal($row['contact']);$row['context']=(array)json_decode($row['context'],true);
        foreach(['id','revision','order_id','manual_order_id','attempts','has_error']as $k)$row[$k]=(int)($row[$k]??0);
        return $row;
    }
    public static function case_data(int $id): array {
        global $wpdb;$row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table('cases').' WHERE id=%d',$id),ARRAY_A);
        return $row?self::hydrate($row):[];
    }
    public static function server_event(int $case,string $name,array $detail=[]): void {
        global $wpdb;$a=self::table('attempts');$e=self::table('events');
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $e (attempt_id,event_key,name,ok,detail,created_at) SELECT id,%s,%s,1,%s,%s FROM $a WHERE case_id=%d ORDER BY id DESC LIMIT 1",wp_generate_uuid4(),$name,wp_json_encode(self::event_detail($detail,true)),self::now(),$case));
    }
    /** Classic storage adapter; HPOS receives the equivalent meta_query. */
    public static function order_query($query,$vars) {
        if(!empty($vars['ctwpml_recovery_attempts'])){
            $ids=array_values(array_filter(array_map('absint',(array)$vars['ctwpml_recovery_attempts'])));
            if($ids)$query['meta_query'][]=['key'=>'_ctwpml_recovery_attempt','value'=>$ids,'compare'=>'IN','type'=>'NUMERIC'];
        }
        return $query;
    }
    private static function pix_order(array $row) {
        global $wpdb;$a=self::table('attempts');
        // Explicitly associated by an admin: recheck the same contact before revealing.
        if(!empty($row['manual_order_id'])){
            $order=wc_get_order((int)$row['manual_order_id']);$contact=self::reveal($row['contact']);
            if($order&&is_email($contact['email']??'')&&strtolower($order->get_billing_email())===strtolower($contact['email']))return $order;
        }
        $attempt_ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM $a WHERE case_id=%d ORDER BY id DESC LIMIT 500",(int)$row['id']));
        $ids=array_values(array_filter(array_map('absint',$attempt_ids)));
        if(!$ids||!function_exists('wc_get_orders'))return null;
        $orders=wc_get_orders(['limit'=>1,'orderby'=>'date','order'=>'DESC','ctwpml_recovery_attempts'=>$ids,'meta_query'=>[['key'=>'_ctwpml_recovery_attempt','value'=>$ids,'compare'=>'IN','type'=>'NUMERIC']]]);
        $order=$orders?reset($orders):null;
        // Even if a storage adapter ignores the query, never return an unrelated order.
        return $order&&in_array((int)$order->get_meta('_ctwpml_recovery_attempt'),$ids,true)?$order:null;
    }
    public static function admin(): void {
        self::admin_guard();global $wpdb;
        if(!self::install())wp_send_json_error(['message'=>'Não foi possível preparar o armazenamento.'],503);
        $op=sanitize_key($_POST['operation']??'list');$c=self::table('cases');$a=self::table('attempts');$e=self::table('events');
        if($op==='pix'){
            $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $c WHERE id=%d",absint($_POST['id']??0)),ARRAY_A);
            $order=$row?self::pix_order($row):null;
            if(!$order)wp_send_json_success(['available'=>false,'message'=>'Nenhum pedido vinculado. Se já existe, use Associar pedido para vinculá-lo pelo mesmo e-mail.']);
            $payload=ctwpml_order_pix_payload($order);
            wp_send_json_success(['available'=>$payload!=='','payload'=>$payload,'order_id'=>(int)$order->get_id(),'pending'=>in_array($order->get_status(),['pending','on-hold'],true),'message'=>$payload!==''?'Código salvo no pedido. Confira valor e validade antes de enviar.':'Pix ainda não disponível nos dados deste pedido.']);
        }
        if($op==='settings'){
            if(!function_exists('openssl_encrypt'))wp_send_json_error(['message'=>'OpenSSL indisponível.'],503);
            $settings=['enabled'=>!empty($_POST['enabled']),'idle'=>max(1,min(120,(int)($_POST['idle']??15)))];
            update_option(self::OPTION,$settings,false);wp_send_json_success(['settings'=>$settings]);
        }
        if($op==='list'||$op==='board'){
            self::reconcile_recent();
            $days=max(1,min(90,(int)($_POST['days']??7)));$since=gmdate('Y-m-d H:i:s',time()-$days*DAY_IN_SECONDS);
            $cutoff=gmdate('Y-m-d H:i:s',time()-self::settings()['idle']*60);
            $wpdb->query($wpdb->prepare("UPDATE $c SET state='attention',revision=revision+1 WHERE state='active' AND updated_at<%s",$cutoff));
            $page=max(1,(int)($_POST['page']??1));$state=sanitize_key($_POST['state']??'attention');
            $where=$wpdb->prepare('c.updated_at>=%s',$since);
            if(empty($_POST['anonymous']))$where.=' AND c.identified=1';
            $where.=" AND (c.identified=0 OR NOT EXISTS (SELECT 1 FROM $c newer WHERE newer.identified=1 AND newer.identity_hash=c.identity_hash AND newer.id>c.id AND newer.updated_at>=".$wpdb->prepare('%s',$since)."))";
            if(in_array($state,['active','attention','contact','bought','recovered','lost'],true))$where.=$wpdb->prepare(' AND c.state=%s',$state);
            elseif($state==='closed')$where.=" AND c.state IN ('bought','recovered','lost')";
            $search=substr(sanitize_text_field(wp_unslash($_POST['search']??'')),0,254);
            if($search!==''){
                $identity=self::identity(['email'=>$search,'phone'=>$search]);
                $parts=[];
                if($identity!=='')$parts[]=$wpdb->prepare('c.identity_hash=%s',$identity);
                if(ctype_digit($search)&&(int)$search>0)$parts[]=$wpdb->prepare('(c.order_id=%d OR c.manual_order_id=%d)',(int)$search,(int)$search);
                $where.=$parts?' AND ('.implode(' OR ',$parts).')':' AND 1=0';
            }
            $shipping=sanitize_text_field(wp_unslash($_POST['shipping']??''));
            if(in_array($shipping,['Motoboy','SEDEX','PAC'],true))$where.=$wpdb->prepare(' AND c.context LIKE %s','%'.$wpdb->esc_like($shipping).'%');
            $device=sanitize_key($_POST['device']??'');
            if(in_array($device,['mobile','desktop'],true))$where.=$wpdb->prepare(" AND EXISTS (SELECT 1 FROM $a d WHERE d.case_id=c.id AND d.device_type=%s)",$device);
            $count=(int)$wpdb->get_var("SELECT COUNT(*) FROM $c c WHERE $where");
            $rows=$wpdb->get_results($wpdb->prepare("SELECT c.*, (SELECT MAX(history.has_error) FROM $c history WHERE history.id=c.id OR (c.identified=1 AND history.identified=1 AND history.identity_hash=c.identity_hash)) AS group_has_error, (SELECT COUNT(*) FROM $a a JOIN $c history ON history.id=a.case_id WHERE history.id=c.id OR (c.identified=1 AND history.identified=1 AND history.identity_hash=c.identity_hash)) AS attempts FROM $c c WHERE $where ORDER BY group_has_error DESC,attempts DESC,c.updated_at DESC,c.id DESC LIMIT 25 OFFSET %d",($page-1)*25),ARRAY_A);
            $board_counts=[];
            if($op==='board'){
                $rows=[];
                foreach(['active','attention','contact','closed']as $lane){
                    $lane_where=$where.($lane==='closed'?" AND c.state IN ('bought','recovered','lost')":$wpdb->prepare(' AND c.state=%s',$lane));
                    $board_counts[$lane]=(int)$wpdb->get_var("SELECT COUNT(*) FROM $c c WHERE $lane_where");
                    $rows=array_merge($rows,$wpdb->get_results("SELECT c.*, (SELECT MAX(history.has_error) FROM $c history WHERE history.id=c.id OR (c.identified=1 AND history.identified=1 AND history.identity_hash=c.identity_hash)) AS group_has_error, (SELECT COUNT(*) FROM $a a JOIN $c history ON history.id=a.case_id WHERE history.id=c.id OR (c.identified=1 AND history.identified=1 AND history.identity_hash=c.identity_hash)) AS attempts FROM $c c WHERE $lane_where ORDER BY group_has_error DESC,attempts DESC,c.updated_at DESC,c.id DESC LIMIT 25",ARRAY_A)?:[]);
                }
            }
            $stats=$wpdb->get_row($wpdb->prepare("SELECT COUNT(DISTINCT identity_hash) AS people,COUNT(DISTINCT CASE WHEN has_error=1 THEN identity_hash END) AS errors,COUNT(DISTINCT CASE WHEN state='recovered' THEN identity_hash END) AS recovered,COUNT(DISTINCT CASE WHEN state='recovered' AND manual_order_id>0 THEN identity_hash END) AS linked,COUNT(DISTINCT CASE WHEN order_id>0 THEN identity_hash END) AS bought FROM $c WHERE updated_at>=%s AND identified=1",$since),ARRAY_A);
            // Tentativas anônimas não são apresentadas como pessoas identificadas.
            $stats['anonymous']=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $c WHERE updated_at>=%s AND identified=0",$since));
            $stats['devices']=$wpdb->get_results($wpdb->prepare("SELECT a.device_type,COUNT(DISTINCT c.identity_hash) AS people,COUNT(DISTINCT CASE WHEN EXISTS(SELECT 1 FROM $e e WHERE e.attempt_id=a.id AND e.ok=0) THEN c.identity_hash END) AS errors FROM $a a JOIN $c c ON c.id=a.case_id WHERE c.updated_at>=%s AND c.identified=1 GROUP BY a.device_type",$since),ARRAY_A);
            wp_send_json_success(['rows'=>array_map([__CLASS__,'hydrate'],$rows?:[]),'count'=>$count,'page'=>$page,'stats'=>$stats,'settings'=>self::settings(),'board_counts'=>$board_counts]);
        }
        if(in_array($op,['clear_logs_preview','clear_logs'],true)){
            $ids=self::ids($_POST['ids']??[]);if(!$ids)wp_send_json_error(['message'=>'Selecione um atendimento.'],400);
            $in=implode(',',self::related_cases($ids));$scope="a.case_id IN ($in)";
            if(!empty($_POST['attempts'])){$attempt_ids=self::ids($_POST['attempts']);if(!$attempt_ids)wp_send_json_error(['message'=>'Execuções inválidas.'],400);$scope.=' AND a.id IN ('.implode(',',$attempt_ids).')';}
            if($op==='clear_logs_preview'){
                $upper=(int)$wpdb->get_var("SELECT MAX(e.id) FROM $e e JOIN $a a ON a.id=e.attempt_id WHERE $scope");
                if(!empty($wpdb->last_error))wp_send_json_error(['message'=>'Não foi possível preparar a limpeza.','code'=>'cleanup_preview'],500);
                wp_send_json_success(['upper'=>$upper]);
            }
            if(($_POST['confirm']??'')!=='clear-execution-logs')wp_send_json_error(['message'=>'Confirme a limpeza.'],400);
            $upper=absint($_POST['upper']??0);
            $removed=0;
            if($upper){
                $phase='begin';
                try{
                    if($wpdb->query('START TRANSACTION')===false)throw new RuntimeException();
                    $phase='summary';
                    $summaries=$wpdb->get_results($wpdb->prepare("SELECT a.id,MIN(e.ok) AS was_ok FROM $e e JOIN $a a ON a.id=e.attempt_id WHERE $scope AND e.id<=%d GROUP BY a.id",$upper),ARRAY_A);
                    if(!is_array($summaries)||!empty($wpdb->last_error))throw new RuntimeException();
                    $phase='receipt';$values=[];$detail=wp_json_encode(self::event_detail(['source'=>'server','reason'=>'admin_cleanup'],true));$now=self::now();
                    foreach($summaries as $summary)$values[]=$wpdb->prepare("(%d,%s,'EXECUTION_LOGS_CLEARED',%d,%s,%s)",(int)$summary['id'],'clear-'.$upper.'-'.(int)$summary['id'],(int)$summary['was_ok'],$detail,$now);
                    // Avoid INSERT/SELECT against the same table; bounded batches work on host DB variants.
                    foreach(array_chunk($values,200) as $chunk)if($wpdb->query("INSERT INTO $e (attempt_id,event_key,name,ok,detail,created_at) VALUES ".implode(',',$chunk)." ON DUPLICATE KEY UPDATE ok=LEAST(ok,VALUES(ok))")===false)throw new RuntimeException();
                    $phase='delete';$removed=$wpdb->query($wpdb->prepare("DELETE e FROM $e e JOIN $a a ON a.id=e.attempt_id WHERE $scope AND e.id<=%d",$upper));
                    if($removed===false)throw new RuntimeException();
                    $phase='commit';if($wpdb->query('COMMIT')===false)throw new RuntimeException();
                }catch(Throwable $failure){
                    $wpdb->query('ROLLBACK');
                    if(function_exists('ctwpml_write_isolated_debug_log'))ctwpml_write_isolated_debug_log('WARN','RECOVERY_LOG_CLEANUP '.wp_json_encode(['reason'=>'cleanup_'.$phase,'version'=>checkout_tabs_wp_ml_get_version()]));
                    wp_send_json_error(['message'=>'Não foi possível limpar os logs.','code'=>'cleanup_'.$phase],500);
                }
            }
            // Keep attempt receipts: order/Pix associations and conversion metrics depend on them.
            wp_send_json_success(['removed'=>(int)$removed]);
        }
        if($op==='detail'){
            $id=absint($_POST['id']??0);$related=implode(',',self::related_cases([$id]));
            $attempts=$wpdb->get_results("SELECT a.id,a.trace_id,a.device,a.created_at,a.updated_at,(SELECT COUNT(*) FROM $e e WHERE e.attempt_id=a.id) AS log_count FROM $a a WHERE a.case_id IN ($related) ORDER BY a.id DESC LIMIT 100",ARRAY_A);
            foreach($attempts as &$attempt){$attempt['device']=(array)json_decode($attempt['device'],true);}
            wp_send_json_success(['attempts'=>$attempts]);
        }
        if($op==='update'){
            $ids=self::ids($_POST['ids']??[]);$state=sanitize_key($_POST['state']??'');
            if(!$ids||!in_array($state,['active','attention','contact','recovered','lost','delete','link'],true))wp_send_json_error(['message'=>'Ação inválida.'],400);
            if(count($ids)>1&&$state==='link')wp_send_json_error(['message'=>'Associe um pedido por atendimento.'],400);
            $updated=[];$conflicts=[];
            foreach($ids as $id){
                $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $c WHERE id=%d",$id),ARRAY_A);
                $revisions=(array)($_POST['revisions']??[]);
                if(!$row||!isset($revisions[$id])||(int)$revisions[$id]!== (int)$row['revision']){$conflicts[]=$id;continue;}
                if($state==='delete'){
                    // Bloqueia gravações concorrentes pela mesma linha antes de excluir seus dependentes.
                    $wpdb->query('START TRANSACTION');
                    $locked=$wpdb->get_row($wpdb->prepare("SELECT revision FROM $c WHERE id=%d FOR UPDATE",$id),ARRAY_A);
                    if(!$locked||(int)$locked['revision']!==(int)$revisions[$id]){$wpdb->query('ROLLBACK');$conflicts[]=$id;continue;}
                    $wpdb->query($wpdb->prepare("DELETE e FROM $e e INNER JOIN $a a ON a.id=e.attempt_id WHERE a.case_id=%d",$id));
                    $wpdb->delete($a,['case_id'=>$id]);$wpdb->delete($c,['id'=>$id]);$wpdb->query('COMMIT');$updated[]=$id;continue;
                }
                if($state==='link'){
                    $order=wc_get_order(absint($_POST['order']??0));
                    if(!$order)wp_send_json_error(['message'=>'Pedido não encontrado.'],400);
                    $contact=self::reveal($row['contact']);
                    if(!is_email($contact['email']??'')||strtolower($order->get_billing_email())!==strtolower($contact['email']))wp_send_json_error(['message'=>'O e-mail do pedido não corresponde ao atendimento.'],400);
                    $n=$wpdb->query($wpdb->prepare("UPDATE $c SET manual_order_id=%d,revision=revision+1 WHERE id=%d AND revision=%d",(int)$order->get_id(),$id,(int)$row['revision']));
                }else{
                    if($row['order_id']){$conflicts[]=$id;continue;} // Compra comprovada não volta por arraste.
                    $n=$wpdb->query($wpdb->prepare("UPDATE $c SET state=%s,revision=revision+1 WHERE id=%d AND revision=%d",$state,$id,(int)$row['revision']));
                }
                if($n){
                    $updated[]=$id;
                    if(class_exists('CTWPML_Recovery_Offers'))CTWPML_Recovery_Offers::admin_changed($id,$state);
                    $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $e (attempt_id,event_key,name,ok,detail,created_at) SELECT a.id,%s,%s,1,%s,%s FROM $a a WHERE a.case_id=%d ORDER BY a.id DESC LIMIT 1",wp_generate_uuid4(),'ADMIN_'.strtoupper($state),wp_json_encode(self::event_detail(['source'=>'server','action'=>'admin_update'],true)),self::now(),$id));
                }else $conflicts[]=$id;
            }
            wp_send_json_success(['updated'=>$updated,'conflicts'=>$conflicts]);
        }
        if($op==='logs'){
            $ids=self::ids($_POST['ids']??[]);if(!$ids)wp_send_json_error(['message'=>'Selecione atendimentos.'],400);
            $in=implode(',',self::related_cases($ids));$cursor=absint($_POST['cursor']??0);$upper=absint($_POST['upper']??0);
            if(!$upper)$upper=(int)$wpdb->get_var("SELECT MAX(e.id) FROM $e e JOIN $a a ON a.id=e.attempt_id WHERE a.case_id IN ($in)");
            $rows=$wpdb->get_results($wpdb->prepare("SELECT e.id,e.name,e.ok,e.detail,e.created_at,a.trace_id,a.case_id,a.device FROM $e e JOIN $a a ON a.id=e.attempt_id WHERE a.case_id IN ($in) AND e.id>%d AND e.id<=%d ORDER BY e.id LIMIT 501",$cursor,$upper),ARRAY_A);
            $more=count($rows)>500;$rows=array_slice($rows,0,500);
            $rows=array_map([__CLASS__,'export_event'],$rows);
            wp_send_json_success(['rows'=>$rows,'upper'=>$upper,'cursor'=>$rows?(int)end($rows)['id']:$cursor,'more'=>$more,'exporter_version'=>checkout_tabs_wp_ml_get_version()]);
        }
        wp_send_json_error(['message'=>'Operação inválida.'],400);
    }
    public static function cleanup(): void {
        if(get_option('ctwpml_recovery_schema')!==self::SCHEMA)return;
        global $wpdb;$c=self::table('cases');$a=self::table('attempts');$e=self::table('events');
        $ids=self::ids($wpdb->get_col($wpdb->prepare("SELECT id FROM $c WHERE created_at<%s ORDER BY id LIMIT 50",gmdate('Y-m-d H:i:s',time()-90*DAY_IN_SECONDS))));
        // Limpa fragmentos técnicos órfãos de uma exclusão simultânea à coleta.
        $wpdb->query("DELETE a FROM $a a LEFT JOIN $c c ON c.id=a.case_id WHERE c.id IS NULL");
        $wpdb->query("DELETE e FROM $e e LEFT JOIN $a a ON a.id=e.attempt_id WHERE a.id IS NULL");
        if(!$ids)return;$in=implode(',',$ids);
        $wpdb->query("DELETE e FROM $e e JOIN $a a ON a.id=e.attempt_id WHERE a.case_id IN ($in)");
        $wpdb->query("DELETE FROM $a WHERE case_id IN ($in)");$wpdb->query("DELETE FROM $c WHERE id IN ($in)");
        if(count($ids)===50&&!wp_next_scheduled('ctwpml_recovery_cleanup_batch')){wp_schedule_single_event(time()+60,'ctwpml_recovery_cleanup_batch');}
    }
    public static function login_redirect($url) {
        $raw=(string)($_COOKIE['ctwpml_recovery_return']??'');$parts=explode('.',$raw);
        if(count($parts)!==3)return $url;
        [$id,$expiry,$signature]=$parts;
        if(!ctype_digit($id)||!ctype_digit($expiry)||(int)$expiry<time()||!hash_equals(hash_hmac('sha256',$id.'.'.$expiry,wp_salt('auth')),$signature))return $url;
        $target=get_permalink((int)$id);$ref=wp_get_referer();
        if(!$target||!$ref||wp_parse_url($ref,PHP_URL_HOST)!==wp_parse_url($target,PHP_URL_HOST)||wp_parse_url($ref,PHP_URL_PATH)!==wp_parse_url($target,PHP_URL_PATH))return $url;
        if(!headers_sent())setcookie('ctwpml_recovery_return','',['expires'=>time()-3600,'path'=>COOKIEPATH?:'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
        return $target;
    }
    public static function shortcode(): string {
        if(ctwpml_is_visual_editor()&&!is_admin())return '';
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        if(!headers_sent())nocache_headers();
        wp_enqueue_style('ctwpml-recovery',CHECKOUT_TABS_WP_ML_URL.'assets/css/recovery.css',[],checkout_tabs_wp_ml_get_version());
        if(!current_user_can('manage_options')){
            if(is_user_logged_in())return '<section class="ctwpml-recovery"><h2>Acesso restrito</h2><p>Esta central está disponível somente para administradores.</p></section>';
            $page=(int)get_queried_object_id();$expiry=time()+900;$value=$page.'.'.$expiry;
            if($page&&!headers_sent())setcookie('ctwpml_recovery_return',$value.'.'.hash_hmac('sha256',$value,wp_salt('auth')),['expires'=>$expiry,'path'=>COOKIEPATH?:'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
            $login=shortcode_exists('secure_passkeys_login_form')?do_shortcode('[secure_passkeys_login_form]'):'';
            return '<section class="ctwpml-recovery ctwpml-recovery-login"><h2>Recuperação</h2><p>Entre com sua conta de administrador.</p>'.$login.'<a href="'.esc_url(wp_login_url(get_permalink())).'">Entrar com e-mail e senha</a></section>';
        }
        if(!self::install())return '<section class="ctwpml-recovery">Armazenamento indisponível.</section>';
        if(class_exists('CTWPML_Recovery_Offers')&&!CTWPML_Recovery_Offers::install())return '<section class="ctwpml-recovery">Armazenamento de ofertas indisponível.</section>';
        wp_enqueue_style('dashicons');
        wp_enqueue_script('ctwpml-recovery-offers-admin',CHECKOUT_TABS_WP_ML_URL.'assets/js/recovery-offers-admin.js',[],checkout_tabs_wp_ml_get_version(),true);
        wp_enqueue_script('ctwpml-recovery-admin',CHECKOUT_TABS_WP_ML_URL.'assets/js/recovery-admin.js',['ctwpml-recovery-offers-admin'],checkout_tabs_wp_ml_get_version(),true);
        wp_localize_script('ctwpml-recovery-offers-admin','ctwpmlRecoveryAdmin',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ctwpml_recovery_admin')]);
        ob_start();require __DIR__.'/view.php';return ob_get_clean();
    }
}
CTWPML_Recovery::init();
add_action('ctwpml_recovery_cleanup_batch',['CTWPML_Recovery','cleanup']);
