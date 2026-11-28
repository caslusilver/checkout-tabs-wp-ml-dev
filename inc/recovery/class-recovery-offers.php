<?php
if (!defined('ABSPATH')) exit;

/** Recovery offers use the original Woo coupon: no cloned limits or financial writebacks. */
final class CTWPML_Recovery_Offers {
    const SCHEMA='3';
    const SESSION='ctwpml_recovery_offer';
    private static $coupon_check=false;
    private static $activating=false;
    private static $order_lock='';
    public static function init(): void {
        add_action('wp_ajax_ctwpml_recovery_offers',[__CLASS__,'admin']);
        foreach(['wp_ajax_ctwpml_recovery_offer','wp_ajax_nopriv_ctwpml_recovery_offer'] as $h)add_action($h,[__CLASS__,'client']);
        add_action('template_redirect',[__CLASS__,'landing'],1);
        add_action('template_redirect',[__CLASS__,'protect_session'],2);
        add_action('wp_enqueue_scripts',[__CLASS__,'assets'],130);
        add_filter('woocommerce_coupon_is_valid',[__CLASS__,'coupon_valid'],30,3);
        add_action('woocommerce_add_to_cart',[__CLASS__,'defer'],99);
        add_action('woocommerce_cart_loaded_from_session',[__CLASS__,'expire'],15);
        add_action('woocommerce_checkout_create_order',[__CLASS__,'attach'],90,2);
        add_action('woocommerce_after_checkout_validation',[__CLASS__,'validate_changed_total'],90,2);
        add_action('woocommerce_checkout_order_created',[__CLASS__,'created']);
        add_action('woocommerce_checkout_order_processed',[__CLASS__,'processed'],10,3);
        add_action('woocommerce_payment_complete',[__CLASS__,'sync_order']);
        add_action('woocommerce_order_status_changed',[__CLASS__,'sync_order']);
        add_action('woocommerce_order_refunded',[__CLASS__,'sync_order']);
        add_action('shutdown',[__CLASS__,'unlock']);
        add_action('ctwpml_recovery_cleanup',[__CLASS__,'cleanup'],30);
    }
    private static function t(string $name): string {global $wpdb;return $wpdb->prefix.'ctwpml_rec_'.$name;}
    private static function ready(): bool {return get_option('ctwpml_rec_offers_schema')===self::SCHEMA || (in_array(get_option('ctwpml_rec_offers_schema'),['1','2'],true) && self::install());}
    private static function utc(): string {return gmdate('Y-m-d H:i:s');}
    private static function encrypt(array $data): string {return wp_json_encode(CTWPML_Key_Vault::encrypt('recovery-offer',wp_json_encode($data)));}
    private static function decrypt(string $data): array {$plain=CTWPML_Key_Vault::decrypt('recovery-offer',(array)json_decode($data,true));return is_string($plain)?(array)json_decode($plain,true):[];}
    public static function install(): bool {
        if(get_option('ctwpml_rec_offers_schema')===self::SCHEMA)return true;
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$charset=$wpdb->get_charset_collate();
        $definitions=[
            'campaigns'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(120) NOT NULL, coupon_id bigint unsigned NOT NULL, token_hash varchar(64) NOT NULL, secret longtext NOT NULL, minutes int NOT NULL, active tinyint NOT NULL DEFAULT 1, issued bigint NOT NULL, PRIMARY KEY  (id), UNIQUE KEY token_hash (token_hash)",
            'campaign_visits'=>"campaign_id bigint unsigned NOT NULL, visitor_hash varchar(64) NOT NULL, offer_id bigint unsigned NOT NULL, PRIMARY KEY  (campaign_id,visitor_hash), UNIQUE KEY offer_id (offer_id)",
            'offers'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, case_id bigint unsigned NOT NULL, coupon_id bigint unsigned NOT NULL, token_hash varchar(64) NOT NULL, secret longtext NOT NULL, mode varchar(12) NOT NULL, items longtext NOT NULL, minutes int NOT NULL, window_no int NOT NULL DEFAULT 0, state varchar(12) NOT NULL DEFAULT 'ready', deadline bigint NOT NULL DEFAULT 0, issued bigint NOT NULL, order_id bigint unsigned NOT NULL DEFAULT 0, PRIMARY KEY  (id), UNIQUE KEY token_hash (token_hash), KEY case_id (case_id)",
            'drafts'=>"case_id bigint unsigned NOT NULL, content longtext NOT NULL, revision bigint unsigned NOT NULL DEFAULT 1, intervention_at datetime DEFAULT NULL, PRIMARY KEY  (case_id)",
            'journeys'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, case_id bigint unsigned NOT NULL, identity_hash varchar(64) NOT NULL, started_at datetime NOT NULL, updated_at datetime NOT NULL, context longtext NOT NULL, PRIMARY KEY  (id), KEY cohort (started_at), KEY identity_time (identity_hash,started_at), KEY case_id (case_id)",
            'members'=>"attempt_id bigint unsigned NOT NULL, journey_id bigint unsigned NOT NULL, PRIMARY KEY  (attempt_id), KEY journey_id (journey_id)",
            'sales'=>"order_id bigint unsigned NOT NULL, journey_id bigint unsigned NOT NULL DEFAULT 0, case_id bigint unsigned NOT NULL, offer_id bigint unsigned NOT NULL DEFAULT 0, manual tinyint NOT NULL DEFAULT 0, created_at datetime NOT NULL, paid_at datetime DEFAULT NULL, paid tinyint NOT NULL DEFAULT 0, total decimal(20,6) NOT NULL DEFAULT 0, freight decimal(20,6) NOT NULL DEFAULT 0, refunded decimal(20,6) NOT NULL DEFAULT 0, currency varchar(8) NOT NULL, PRIMARY KEY  (order_id), KEY journey_id (journey_id), KEY payment (paid_at), KEY case_id (case_id)"
        ];
        foreach($definitions as $name=>$columns){$table=self::t($name);dbDelta('CREATE TABLE '.$table." (\n".str_replace(', ',",\n",$columns)."\n) ENGINE=InnoDB $charset;");if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table)return false;}
        if(!$wpdb->get_var("SHOW COLUMNS FROM ".self::t('offers')." LIKE 'window_no'"))return false;
        $wpdb->query('UPDATE '.self::t('offers').' SET window_no=1 WHERE deadline>0 AND window_no=0');
        update_option('ctwpml_rec_offers_schema',self::SCHEMA,false);return true;
    }
    private static function fail(string $message,int $status=400): void {wp_send_json_error(['message'=>$message],$status);}
    private static function limited(string $kind,int $max): bool {
        $key='ctwpml_ro_'.hash_hmac('sha256',$kind.'|'.($_SERVER['REMOTE_ADDR']??'').'|'.gmdate('YmdHi'),wp_salt('nonce'));
        $n=(int)get_transient($key);if($n>=$max)return false;set_transient($key,$n+1,90);return true;
    }
    public static function config(): array {
        $s=(array)get_option('ctwpml_rec_campaign',[]);
        return ['enabled'=>!empty($s['enabled']),'minutes'=>max(1,min(60,(int)($s['minutes']??3))),'message'=>(string)($s['message']??'Oi, {nome}! Sua compra ficou pendente. Use {cupom} para retomar com desconto. Você terá {prazo} após aplicar: {link}')];
    }
    public static function admin(): void {
        nocache_headers();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options')||!check_ajax_referer('ctwpml_recovery_admin','nonce',false))self::fail('Acesso administrativo necessário.',403);
        if(!CTWPML_Recovery::install()||!self::install())self::fail('Armazenamento indisponível.',503);
        if(!self::limited('admin',100))self::fail('Aguarde antes de tentar novamente.',429);
        global $wpdb;$op=sanitize_key($_POST['operation']??'');$id=absint($_POST['id']??0);
        if($op==='config'){
            $ids=get_posts(['post_type'=>'shop_coupon','post_status'=>'publish','numberposts'=>100,'orderby'=>'date','order'=>'DESC','fields'=>'ids','s'=>substr(sanitize_text_field(wp_unslash($_POST['query']??'')),0,100)]);
            $coupons=array_map(static fn($id)=>new WC_Coupon((int)$id),$ids);$rows=[];
            foreach($coupons as $c)if(!$c->get_date_expires()||$c->get_date_expires()->getTimestamp()>time())$rows[]=['id'=>$c->get_id(),'code'=>$c->get_code(),'controlled'=>(bool)$c->get_meta('_ctwpml_recovery_controlled')];
            wp_send_json_success(['settings'=>self::config(),'coupons'=>$rows,'more'=>count($coupons)===100]);
        }
        if($op==='settings'){
            $settings=['enabled'=>!empty($_POST['enabled']),'minutes'=>max(1,min(60,(int)($_POST['minutes']??3))),'message'=>substr(sanitize_textarea_field(wp_unslash($_POST['message']??'')),0,3000)];
            update_option('ctwpml_rec_campaign',$settings,false);wp_send_json_success(['settings'=>$settings]);
        }
        if($op==='metrics')wp_send_json_success(self::metrics(max(1,min(90,(int)($_POST['days']??1)))));
        if(in_array($op,['campaign_list','campaign_create','campaign_toggle'],true))self::campaign_admin($op);
        $case=CTWPML_Recovery::case_data($id);if(!$case)self::fail('Atendimento não encontrado.',404);
        if($op==='draft'){
            $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::t('drafts').' WHERE case_id=%d',$id),ARRAY_A);
            $offer=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::t('offers').' WHERE case_id=%d ORDER BY id DESC LIMIT 1',$id),ARRAY_A);
            $content=$row?self::decrypt($row['content']):[];
            wp_send_json_success(['message'=>$content['message']??self::config()['message'],'revision'=>(int)($row['revision']??0),'offer'=>$offer?self::admin_offer($offer):null]);
        }
        if($op==='save_draft'){
            $revision=absint($_POST['revision']??0);$content=self::encrypt(['message'=>substr(sanitize_textarea_field(wp_unslash($_POST['message']??'')),0,3000)]);
            $table=self::t('drafts');
            $n=$revision?$wpdb->query($wpdb->prepare("UPDATE $table SET content=%s,revision=revision+1 WHERE case_id=%d AND revision=%d",$content,$id,$revision)):$wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (case_id,content) VALUES (%d,%s)",$id,$content));
            if(!$n)self::fail('O rascunho mudou em outra janela. Copie seu texto antes de recarregar.',409);
            wp_send_json_success(['revision'=>$revision+1]);
        }
        if($op==='contact'){
            self::intervene($id);CTWPML_Recovery::server_event($id,'RECOVERY_CONTACT_OPENED',['source'=>'server']);wp_send_json_success(['recorded'=>true]);
        }
        if($op==='create'){
            if(!self::config()['enabled'])self::fail('Ative as ofertas em Configurar primeiro.');
            if(!empty($case['order_id']))self::fail('Este atendimento já tem uma compra confirmada. Use uma tentativa ainda não concluída.');
            $coupon=new WC_Coupon(absint($_POST['coupon']??0));if(!$coupon->get_id()||get_post_status($coupon->get_id())!=='publish'||($coupon->get_date_expires()&&$coupon->get_date_expires()->getTimestamp()<=time()))self::fail('Escolha um cupom ativo.');
            if($coupon->get_free_shipping())self::fail('Nesta versão escolha um cupom de desconto sem frete grátis, para manter o comparativo de preços preciso.');
            if(!$coupon->get_meta('_ctwpml_recovery_controlled')&&empty($_POST['control_confirmed']))self::fail('Confirme o uso exclusivo deste cupom para ofertas.');
            $mode=sanitize_key($_POST['mode']??'restore');if(!in_array($mode,['restore','later'],true))self::fail('Destino inválido.');
            $items=(array)($case['context']['items']??[]);
            if($mode==='restore')foreach($items as $item)if(!self::resolve_item($item))self::fail('Um produto não pode ser recuperado com suas opções atuais. Confira o produto ou use Escolher produtos depois.');
            if($mode==='restore'&&!$items)self::fail('Sem produtos registrados. Use Escolher produtos depois.');
            // Explicit campaign opt-in: typing the shared base code cannot bypass an offer deadline.
            $coupon->update_meta_data('_ctwpml_recovery_controlled',1);$coupon->save();
            $token=bin2hex(random_bytes(32));$minutes=max(1,min(60,(int)($_POST['minutes']??self::config()['minutes'])));
            $wpdb->insert(self::t('offers'),['case_id'=>$id,'coupon_id'=>$coupon->get_id(),'token_hash'=>hash('sha256',$token),'secret'=>self::encrypt(['token'=>$token]),'mode'=>$mode,'items'=>wp_json_encode($items),'minutes'=>$minutes,'issued'=>time()]);
            $offer_id=(int)$wpdb->insert_id;if(!$offer_id)self::fail('Não foi possível criar a oferta.',503);
            $wpdb->query($wpdb->prepare('UPDATE '.self::t('offers')." SET state='revoked' WHERE case_id=%d AND id<>%d AND order_id=0 AND deadline=0",$id,$offer_id));
            CTWPML_Recovery::server_event($id,'OFFER_CREATED',['source'=>'server','offer_id'=>$offer_id]);
            $offer=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::t('offers').' WHERE id=%d',$offer_id),ARRAY_A);wp_send_json_success(['offer'=>self::admin_offer($offer)]);
        }
        self::fail('Operação inválida.');
    }
    private static function campaign_admin(string $op): void {
        global $wpdb;$table=self::t('campaigns');
        if($op==='campaign_create'){
            if(!self::config()['enabled'])self::fail('Ative as ofertas em Configurar primeiro.');
            $name=substr(sanitize_text_field(wp_unslash($_POST['name']??'')),0,120);
            $coupon=new WC_Coupon(absint($_POST['coupon']??0));
            if($name===''||!$coupon->get_id()||get_post_status($coupon->get_id())!=='publish'||($coupon->get_date_expires()&&$coupon->get_date_expires()->getTimestamp()<=time()))self::fail('Informe um nome e escolha um cupom ativo.');
            if($coupon->get_free_shipping())self::fail('Escolha um cupom sem frete grátis.');
            if(!$coupon->get_meta('_ctwpml_recovery_controlled')&&empty($_POST['control_confirmed']))self::fail('Confirme o uso deste cupom somente por ofertas.');
            $coupon->update_meta_data('_ctwpml_recovery_controlled',1);$coupon->save();
            $token=bin2hex(random_bytes(32));$ok=$wpdb->insert($table,['name'=>$name,'coupon_id'=>$coupon->get_id(),'token_hash'=>hash('sha256',$token),'secret'=>self::encrypt(['token'=>$token]),'minutes'=>max(1,min(60,(int)($_POST['minutes']??3))),'issued'=>time()]);
            if(!$ok)self::fail('Não foi possível criar a campanha.',503);
        }elseif($op==='campaign_toggle'){
            $id=absint($_POST['campaign_id']??0);if($wpdb->update($table,['active'=>empty($_POST['active'])?0:1],['id'=>$id])===false)self::fail('Não foi possível atualizar a campanha.',503);
        }
        $rows=$wpdb->get_results("SELECT * FROM $table ORDER BY id DESC LIMIT 100",ARRAY_A)?:[];$out=[];
        foreach($rows as $row){$secret=self::decrypt($row['secret']);$coupon=new WC_Coupon((int)$row['coupon_id']);$out[]=['id'=>(int)$row['id'],'name'=>$row['name'],'code'=>$coupon->get_code(),'minutes'=>(int)$row['minutes'],'active'=>(bool)$row['active'],'url'=>!empty($secret['token'])?add_query_arg('ctwpml_campaign',$secret['token'],home_url('/')):''];}
        wp_send_json_success(['campaigns'=>$out]);
    }
    /** Anonymous browser marker is offer accounting only: never identity or login authorization. */
    private static function campaign_visitor(): string {
        $key='ctwpml_campaign_browser';$value=is_string($_COOKIE[$key]??null)?$_COOKIE[$key]:(string)WC()->session->get($key,'');
        if(!preg_match('/^[a-f0-9]{64}$/D',$value))$value=bin2hex(random_bytes(32));
        WC()->session->set($key,$value);
        if(($_COOKIE[$key]??'')!==$value&&!headers_sent())setcookie($key,$value,['expires'=>time()+90*DAY_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
        return hash_hmac('sha256',$value,wp_salt('nonce'));
    }
    private static function campaign_offer(array $campaign,string $visitor): array {
        global $wpdb;$map=self::t('campaign_visits');$id=(int)$campaign['id'];$lock='ctwpml_camp_'.$id.'_'.substr($visitor,0,30);
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)throw new DomainException('campaign_busy');
        try{
            $existing=(int)$wpdb->get_var($wpdb->prepare("SELECT offer_id FROM $map WHERE campaign_id=%d AND visitor_hash=%s",$id,$visitor));
            if($existing){$row=self::offer($existing);if(!$row)throw new DomainException('campaign_missing');return $row;}
            if(!self::limited('campaign_browser',120))throw new DomainException('campaign_busy');
            $ok=$wpdb->insert(self::t('offers'),['case_id'=>0,'coupon_id'=>(int)$campaign['coupon_id'],'token_hash'=>hash('sha256',random_bytes(32)),'secret'=>self::encrypt([]),'mode'=>'later','items'=>'[]','minutes'=>(int)$campaign['minutes'],'issued'=>time()]);
            if(!$ok)throw new DomainException('campaign_unavailable');$offer_id=(int)$wpdb->insert_id;
            if(!$wpdb->insert($map,['campaign_id'=>$id,'visitor_hash'=>$visitor,'offer_id'=>$offer_id])){$wpdb->delete(self::t('offers'),['id'=>$offer_id]);throw new DomainException('campaign_unavailable');}
            $row=self::offer($offer_id);if(!$row)throw new DomainException('campaign_missing');return $row;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    private static function admin_offer(array $row): array {
        $secret=self::decrypt($row['secret']);$coupon=new WC_Coupon((int)$row['coupon_id']);
        return ['id'=>(int)$row['id'],'code'=>$coupon->get_code(),'minutes'=>(int)$row['minutes'],'deadline'=>(int)$row['deadline'],'chances_left'=>max(0,3-(int)($row['window_no']??0)),'state'=>$row['state'],'mode'=>$row['mode'],'url'=>!empty($secret['token'])?add_query_arg('ctwpml_offer',$secret['token'],home_url('/')):''];
    }
    private static function intervene(int $id): void {
        global $wpdb;$t=self::t('drafts');$wpdb->query($wpdb->prepare("INSERT INTO $t (case_id,content,intervention_at) VALUES (%d,%s,%s) ON DUPLICATE KEY UPDATE intervention_at=COALESCE(intervention_at,VALUES(intervention_at))",$id,self::encrypt([]),self::utc()));
    }
    public static function admin_changed(int $case,string $state): void {
        if(!self::ready())return;
        if(in_array($state,['contact','recovered'],true))self::intervene($case);
        if($state==='link'){$row=CTWPML_Recovery::case_data($case);if(!empty($row['manual_order_id']))self::sync_order((int)$row['manual_order_id'],$case);}
    }
    private static function offer(int $id=0): ?array {
        if(!self::ready())return null;
        if(!$id&&function_exists('WC')&&WC()->session)$id=(int)WC()->session->get(self::SESSION,0);
        if(!$id)return null;global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::t('offers').' WHERE id=%d',$id),ARRAY_A)?:null;
    }
    public static function live(array $row,int $now=0): bool {
        $now=$now?:time();return $row['state']==='ready'&&(!(int)$row['deadline']||(int)$row['deadline']>$now)&&!(int)$row['order_id'];
    }
    public static function can_retry(array $row): bool {return $row['state']==='ready'&&!(int)$row['order_id']&&(int)$row['deadline']>0&&(int)$row['deadline']<=time()&&(int)($row['window_no']??1)<3;}
    private static function reopen(array $row): array {
        if(self::live($row))return $row;if(!self::can_retry($row))throw new DomainException('offer_exhausted');
        global $wpdb;$lock='ctwpml_offer_'.(int)$row['id'];if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)throw new DomainException('offer_busy');
        try{$fresh=self::offer((int)$row['id']);if(self::live($fresh))return $fresh;if(!self::can_retry($fresh))throw new DomainException('offer_exhausted');
            $changed=$wpdb->query($wpdb->prepare('UPDATE '.self::t('offers')." SET deadline=0 WHERE id=%d AND window_no<3 AND order_id=0 AND state='ready'",(int)$row['id']));
            if(!$changed)throw new DomainException('offer_reopen_failed');
            CTWPML_Recovery::server_event((int)$row['case_id'],'OFFER_REOPENED',['source'=>'server','offer_id'=>(int)$row['id']]);return self::offer((int)$row['id']);
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    public static function landing(): void {
        $campaign_link=isset($_GET['ctwpml_campaign']);if(!$campaign_link&&!isset($_GET['ctwpml_offer']))return;
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);nocache_headers();header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
        $raw=$_GET[$campaign_link?'ctwpml_campaign':'ctwpml_offer'];$token=is_string($raw)?wp_unslash($raw):'';
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)||!self::ready()||!function_exists('WC'))wp_die('Oferta indisponível. Fale com a loja.','Oferta indisponível',['response'=>404]);
        if((!WC()->session||!WC()->cart)&&function_exists('wc_load_cart'))wc_load_cart();
        if(!WC()->session)wp_die('Sessão indisponível. Recarregue a página.','Oferta indisponível',['response'=>503]);
        // Link scanners must not create browser offers or consume a chance.
        if(self::preview_request()){wp_safe_redirect(wc_get_page_permalink('shop'));exit;}
        global $wpdb;
        if($campaign_link){
            $campaign=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::t('campaigns').' WHERE token_hash=%s',hash('sha256',$token)),ARRAY_A);
            if(!$campaign||!$campaign['active']||!self::config()['enabled']||(int)$campaign['issued']<time()-90*DAY_IN_SECONDS)wp_die('Campanha indisponível.','Campanha encerrada',['response'=>410]);
            try{$row=self::campaign_offer($campaign,self::campaign_visitor());}catch(DomainException $e){wp_die('Aguarde um momento e tente novamente.','Campanha indisponível',['response'=>503]);}
        }else $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::t('offers').' WHERE token_hash=%s',hash('sha256',$token)),ARRAY_A);
        if(!$row||(!self::live($row)&&!self::can_retry($row)))wp_die('As chances desta oferta terminaram. Você pode continuar comprando ou falar com a loja.','Oferta encerrada',['response'=>410]);
        // Use the existing commerce route. Do not render a second theme page/header/cart drawer.
        WC()->session->set_customer_session_cookie(true);
        try{
            $result=self::activate($row);
            // Persist both cart and offer before the native redirect (including a fresh mobile session).
            if(method_exists(WC()->session,'save_data'))WC()->session->save_data();
            wp_safe_redirect($result['redirect']);
        }catch(Throwable $error){
            CTWPML_Recovery::server_event((int)$row['case_id'],'OFFER_RESTORE_REJECTED',['source'=>'server','offer_id'=>(int)$row['id'],'reason'=>'native_cart_rejected']);
            wc_add_notice('Não foi possível retomar esta oferta. Seu carrinho foi preservado. Confira os produtos ou fale com a loja.','error');
            wp_safe_redirect(WC()->cart&&!WC()->cart->is_empty()?wc_get_cart_url():wc_get_page_permalink('shop'));
        }
        exit;
    }
    public static function preview_request(): bool {
        if(($_SERVER['REQUEST_METHOD']??'GET')==='HEAD')return true;
        $purpose=strtolower((string)($_SERVER['HTTP_SEC_PURPOSE']??$_SERVER['HTTP_PURPOSE']??''));
        if(strpos($purpose,'prefetch')!==false||strpos($purpose,'preview')!==false)return true;
        $agent=(string)($_SERVER['HTTP_USER_AGENT']??'');
        return !empty(preg_match('/facebookexternalhit|Facebot|Twitterbot|Slackbot-LinkExpanding|TelegramBot|Discordbot|LinkedInBot/i',$agent))||(stripos($agent,'WhatsApp')!==false&&($_SERVER['HTTP_SEC_FETCH_MODE']??'')!=='navigate'&&stripos((string)($_SERVER['HTTP_ACCEPT']??''),'text/html')===false);
    }
    private static function activate(array $row): array {
        if(!self::config()['enabled'])throw new DomainException('offer_unavailable');
        $row=self::reopen($row);
        $current=self::offer();
        if($current&&(int)$current['id']!==(int)$row['id']&&self::live($current))throw new DomainException('another_offer_active');
        if($row['mode']==='restore'&&!self::restore($row))throw new DomainException('products_unavailable');
        WC()->session->set(self::SESSION,(int)$row['id']);WC()->session->__unset('ctwpml_offer_pending');
        WC()->cart->calculate_totals();
        CTWPML_Recovery::server_event((int)$row['case_id'],'OFFER_OPENED',['source'=>'server','offer_id'=>(int)$row['id']]);
        // Opening a link restores products only. Login/address/shipping never consume the payment window.
        $result=self::status();$result['redirect']=$row['mode']==='later'&&WC()->cart->is_empty()?wc_get_page_permalink('shop'):wc_get_checkout_url();return $result;
    }
    public static function assets($force=false): void {
        if(!function_exists('WC')||!WC()->session||ctwpml_is_visual_editor())return;
        if(!$force&&!WC()->session->get(self::SESSION)&&!WC()->session->get('ctwpml_offer_pending'))return;
        wp_enqueue_style('ctwpml-recovery-offer',CHECKOUT_TABS_WP_ML_URL.'assets/css/recovery-offer.css',[],checkout_tabs_wp_ml_get_version());
        wp_enqueue_script('ctwpml-recovery-offer',CHECKOUT_TABS_WP_ML_URL.'assets/js/recovery-offer.js',['jquery'],checkout_tabs_wp_ml_get_version(),true);
        $proof=(string)WC()->session->get('ctwpml_offer_proof','');if($proof===''){$proof=bin2hex(random_bytes(32));WC()->session->set('ctwpml_offer_proof',$proof);}
        wp_localize_script('ctwpml-recovery-offer','ctwpmlRecoveryOffer',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ctwpml_recovery_offer'),'proof'=>$proof,'checkout'=>wc_get_checkout_url(),'shop'=>wc_get_page_permalink('shop')]);
    }
    public static function protect_session(): void {
        if(!function_exists('WC')||!WC()->session||(!WC()->session->get(self::SESSION)&&!WC()->session->get('ctwpml_offer_pending')))return;
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        if(!headers_sent())nocache_headers();
    }
    public static function coupon_valid($valid,$coupon,$discounts=null) {
        if(!$valid||self::$coupon_check||!$coupon->get_meta('_ctwpml_recovery_controlled'))return $valid;
        $row=self::offer();
        if(!$row||!self::live($row)||(!(int)$row['deadline']&&!self::$activating)||(int)$row['coupon_id']!==$coupon->get_id())throw new Exception('Este cupom precisa de uma oferta de recuperação válida.');
        return $valid;
    }
    public static function expire($cart=null): void {
        $row=self::offer();if(!$row||!WC()->cart)return;
        if(!self::live($row)){
            $coupon=new WC_Coupon((int)$row['coupon_id']);if(WC()->cart->has_discount($coupon->get_code())){
                WC()->cart->remove_coupon($coupon->get_code());wc_add_notice('A oferta encerrou. Seu carrinho foi mantido e o total será atualizado.','notice');
                WC()->session->set('ctwpml_offer_price_changed',1);
                WC()->cart->calculate_totals();
                CTWPML_Recovery::server_event((int)$row['case_id'],'TIMER_EXPIRED',['source'=>'server','offer_id'=>(int)$row['id']]);
            }
        }
    }
    public static function defer(): void {self::expire();}
    private static function retry(): array {
        self::expire();$row=self::offer();
        if(!$row||!self::can_retry($row))return self::status();
        try{self::reopen($row);}catch(DomainException $e){return ['state'=>'busy'];}
        return self::apply(false);
    }
    private static function apply(bool $replace): array {
        global $wpdb;$row=self::offer();if(!$row||!self::live($row))return self::status();
        $cart=WC()->cart;$coupon=new WC_Coupon((int)$row['coupon_id']);$code=$coupon->get_code();
        if($cart->is_empty()){CTWPML_Recovery::server_event((int)$row['case_id'],'COUPON_DEFERRED',['source'=>'server']);return ['state'=>'deferred'];}
        if($cart->has_discount($code)&&(int)$row['deadline']>0)return self::status();
        if($cart->has_discount($code))$cart->remove_coupon($code);
        $old=$cart->get_applied_coupons();if($old&&!$replace){CTWPML_Recovery::server_event((int)$row['case_id'],'COUPON_CONFLICT',['source'=>'server']);return ['state'=>'conflict','existing'=>array_values($old),'code'=>$code];}
        $lock='ctwpml_offer_'.(int)$row['id'];if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return ['state'=>'busy'];
        try{
            $row=self::offer((int)$row['id']);if(!self::live($row))return self::status();
            self::$activating=true;
            // Native validation includes product/category/email/spend and shared usage limits.
            $discounts=new WC_Discounts($cart);$valid=$discounts->is_coupon_valid($coupon);if(is_wp_error($valid)){CTWPML_Recovery::server_event((int)$row['case_id'],'COUPON_REJECTED',['source'=>'server','reason'=>'native_rules']);return ['state'=>'ineligible'];}
            $cart->calculate_totals();$before=(float)$cart->get_total('edit');
            foreach($old as $c)$cart->remove_coupon($c);
            $ok=false;try{$ok=$cart->apply_coupon($code);}finally{if(!$ok){foreach($old as $c)$cart->apply_coupon($c);$cart->calculate_totals();}}
            if(!$ok)return ['state'=>'ineligible'];
            $deadline=(int)$row['deadline']?:time()+(int)$row['minutes']*60;
            $n=$wpdb->query($wpdb->prepare('UPDATE '.self::t('offers')." SET window_no=window_no+IF(deadline=0,1,0),deadline=%d WHERE id=%d AND state='ready' AND order_id=0",$deadline,(int)$row['id']));
            if($n===false){$cart->remove_coupon($code);foreach($old as $c)$cart->apply_coupon($c);$cart->calculate_totals();return ['state'=>'unavailable'];}
            $cart->calculate_totals();WC()->session->set('ctwpml_offer_before',['id'=>(int)$row['id'],'amount'=>$before,'hash'=>$cart->get_cart_hash()]);WC()->session->__unset('ctwpml_offer_price_changed');
            CTWPML_Recovery::server_event((int)$row['case_id'],'COUPON_APPLIED',['source'=>'server','offer_id'=>(int)$row['id']]);return self::status();
        }finally{self::$activating=false;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    /** Identity exactly matches the core cart key; unknown additional item data fails closed. */
    private static function resolve_item(array $item): ?array {
        if(array_key_exists('restorable',$item)&&!$item['restorable'])return null;
        $id=absint($item['product_id']??0);$product=$id?wc_get_product($id):false;
        if(!$product||!$product->is_purchasable()||!$product->is_in_stock())return null;
        // Older recovery rows already contain the exact product/variation ID. Never fuzzy-match a title.
        if(!array_key_exists('restorable',$item)&&method_exists($product,'get_meta')&&$product->get_meta('_product_addons'))return null;
        $variation=$product->is_type('variation')?$id:0;$parent=$variation?$product->get_parent_id():$id;
        if(!$variation&&!$product->is_type('simple'))return null;
        $attributes=$variation?(array)($item['variation']??$product->get_variation_attributes()):[];
        if($variation)foreach($product->get_variation_attributes() as $key=>$value)if(!isset($attributes[$key])||$attributes[$key]===''||($value!==''&&$attributes[$key]!==$value))return null;
        return [$parent,max(1,min(99,absint($item['quantity']??1))),$variation,$attributes];
    }
    private static function restore(array $row): bool {
        $items=(array)json_decode($row['items'],true);$plan=[];$cart=WC()->cart;
        foreach($items as $item){
            $resolved=self::resolve_item((array)$item);if(!$resolved)return false;
            [$parent,$qty,$variation,$attributes]=$resolved;$key=$cart->generate_cart_id($parent,$variation,$attributes,[]);
            if($cart->find_product_in_cart($key))continue;
            $plan[]=[$parent,$qty,$variation,$attributes];
        }
        $added=[];
        foreach($plan as $args){$key=$cart->add_to_cart(...$args);if(!$key){foreach($added as $k)$cart->remove_cart_item($k);return false;}$added[]=$key;}
        return true;
    }
    private static function status(): array {
        self::expire();$row=self::offer();if(!$row)return ['state'=>'none','now'=>time()];if($row['state']==='used')return ['state'=>'ordered','now'=>time()];if(!self::live($row))return ['state'=>'expired','now'=>time(),'chances_left'=>self::can_retry($row)?max(0,3-(int)($row['window_no']??1)):0];
        $coupon=new WC_Coupon((int)$row['coupon_id']);$active=WC()->cart->has_discount($coupon->get_code());
        if(!$active)return ['state'=>WC()->cart->is_empty()?'deferred':'available','code'=>$coupon->get_code(),'now'=>time()];
        // Read the real allocated discount. Cloning/recalculating a cart would invoke session/shipping hooks.
        $after=(float)WC()->cart->get_total('edit');$discount=(float)WC()->cart->get_coupon_discount_amount($coupon->get_code(),true)+(float)WC()->cart->get_coupon_discount_tax_amount($coupon->get_code());
        $before=$after+$discount;$precision=wc_get_price_decimals();$factor=10**$precision;
        $baseline=WC()->session->get('ctwpml_offer_before',[]);
        if(is_array($baseline)&&(int)($baseline['id']??0)===(int)$row['id']&&($baseline['hash']??'')===WC()->cart->get_cart_hash())$before=(float)$baseline['amount'];
        return ['state'=>'active','code'=>$coupon->get_code(),'chance'=>max(1,(int)($row['window_no']??1)),'chances_left'=>max(0,3-(int)($row['window_no']??1)),'deadline'=>(int)$row['deadline'],'duration'=>(int)$row['minutes']*60,'now'=>time(),'before'=>wc_format_decimal($before,$precision),'after'=>wc_format_decimal($after,$precision),'saved'=>wc_format_decimal(max(0,round($before*$factor)-round($after*$factor))/$factor,$precision),'currency'=>get_woocommerce_currency(),'shipping_pending'=>!WC()->customer->has_calculated_shipping()&&WC()->cart->needs_shipping()];
    }
    public static function client(): void {
        nocache_headers();
        if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&function_exists('WC')&&(!WC()->session||!WC()->cart)&&function_exists('wc_load_cart'))wc_load_cart();
        $session_proof=function_exists('WC')&&WC()->session?(string)WC()->session->get('ctwpml_offer_proof',''):'';
        $proof=is_string($_POST['proof']??null)?wp_unslash($_POST['proof']):'';
        $signed=$session_proof!==''&&$proof!==''&&hash_equals($session_proof,$proof);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||(!check_ajax_referer('ctwpml_recovery_offer','nonce',false)&&!$signed))self::fail('Recarregue a página para continuar.',403);
        if(!self::ready()||!function_exists('WC')||!WC()->session||!WC()->cart)self::fail('Carrinho indisponível.',409);
        if(!self::limited('client',60))self::fail('Aguarde antes de tentar novamente.',429);
        $op=sanitize_key($_POST['operation']??'status');
        if($op==='activate'){
            if(!self::config()['enabled'])self::fail('As novas ofertas estão desativadas.');
            $row=self::offer((int)WC()->session->get('ctwpml_offer_pending',0));if(!$row||(!self::live($row)&&!self::can_retry($row)))self::fail('Oferta encerrada.',410);
            try{$result=self::activate($row);}catch(DomainException $e){self::fail('Não foi possível retomar os produtos. Confira o carrinho ou fale com a loja.');}
            wp_send_json_success($result);
        }
        if($op==='apply')wp_send_json_success(self::apply(!empty($_POST['replace'])));
        if($op==='retry')wp_send_json_success(self::retry());
        if($op==='status')wp_send_json_success(self::status());
        self::fail('Operação inválida.');
    }
    public static function unlock(): void {if(self::$order_lock){global $wpdb;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',self::$order_lock));self::$order_lock='';}}
    public static function validate_changed_total($data,$errors): void {
        if(function_exists('WC')&&WC()->session&&WC()->session->get('ctwpml_offer_price_changed')){
            WC()->session->__unset('ctwpml_offer_price_changed');
            $errors->add('ctwpml_offer_expired','O desconto expirou e o total mudou. Confira o novo valor antes de confirmar novamente.');
        }
    }
    public static function attach($order,$data=[]): void {
        if(!self::ready())return;
        $row=self::offer();if($row&&WC()->cart){$coupon=new WC_Coupon((int)$row['coupon_id']);if(WC()->cart->has_discount($coupon->get_code())){
            global $wpdb;$lock='ctwpml_offer_'.(int)$row['id'];if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)throw new Exception('A oferta está em uso. Tente novamente.');self::$order_lock=$lock;
            $row=self::offer((int)$row['id']);if(!self::live($row))throw new Exception('A oferta encerrou. Atualize o total antes de concluir.');
            $order->update_meta_data('_ctwpml_recovery_offer',(int)$row['id']);$order->update_meta_data('_ctwpml_recovery_offer_case',(int)$row['case_id']);
            $campaign=(int)$wpdb->get_var($wpdb->prepare('SELECT campaign_id FROM '.self::t('campaign_visits').' WHERE offer_id=%d',(int)$row['id']));
            if($campaign)$order->update_meta_data('_ctwpml_offer_campaign',$campaign);
        }}
        $attempt=(int)$order->get_meta('_ctwpml_recovery_attempt');if(!$attempt)return;
        global $wpdb;$member=$wpdb->get_var($wpdb->prepare('SELECT journey_id FROM '.self::t('members').' WHERE attempt_id=%d',$attempt));
        if($member)$order->update_meta_data('_ctwpml_recovery_journey',(int)$member);
    }
    public static function created($order): void {
        if(!self::ready())return;$id=(int)$order->get_meta('_ctwpml_recovery_offer');
        if($id){global $wpdb;$wpdb->query($wpdb->prepare('UPDATE '.self::t('offers')." SET state='used',order_id=%d WHERE id=%d AND order_id=0",(int)$order->get_id(),$id));if(function_exists('WC')&&WC()->session){WC()->session->__unset(self::SESSION);WC()->session->__unset('ctwpml_offer_before');WC()->session->__unset('ctwpml_offer_price_changed');}}
        self::unlock();self::sync_order((int)$order->get_id());
    }
    public static function processed($id,$data=[],$order=null): void {self::sync_order((int)$id);}
    public static function observe(int $attempt,int $case): void {
        if(!self::ready())return;global $wpdb;$row=CTWPML_Recovery::case_data($case);if(empty($row['identified']))return;
        $members=self::t('members');$journeys=self::t('journeys');$now=self::utc();$context=wp_json_encode($row['context']);
        $existing=(int)$wpdb->get_var($wpdb->prepare("SELECT journey_id FROM $members WHERE attempt_id=%d",$attempt));
        if($existing){$wpdb->update($journeys,['context'=>$context,'updated_at'=>$now],['id'=>$existing]);return;}
        $lock='ctwpml_journey_'.substr($row['identity_hash'],0,35);if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,1)',$lock))!==1)return;
        try{
            $j=$wpdb->get_var($wpdb->prepare("SELECT j.id FROM $journeys j WHERE identity_hash=%s AND started_at>=%s AND NOT EXISTS (SELECT 1 FROM ".self::t('sales')." s WHERE s.journey_id=j.id AND s.paid=1) ORDER BY j.id DESC LIMIT 1",$row['identity_hash'],gmdate('Y-m-d H:i:s',time()-DAY_IN_SECONDS)));
            if(!$j){$wpdb->insert($journeys,['case_id'=>$case,'identity_hash'=>$row['identity_hash'],'started_at'=>$now,'updated_at'=>$now,'context'=>$context]);$j=$wpdb->insert_id;}
            if($j)$wpdb->query($wpdb->prepare("INSERT IGNORE INTO $members (attempt_id,journey_id) VALUES (%d,%d)",$attempt,(int)$j));
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    public static function sync_order($id,$manual_case=0): void {
        if(!self::ready())return;$order=wc_get_order((int)$id);if(!$order)return;
        global $wpdb;$old=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::t('sales').' WHERE order_id=%d',(int)$id),ARRAY_A);
        $case=(int)($manual_case?:$order->get_meta('_ctwpml_recovery_offer_case')?:$order->get_meta('_ctwpml_recovery_case')?:($old['case_id']??0));if(!$case)return;
        $created=$order->get_date_created();if(!$created)return;
        global $wpdb;$table=self::t('sales');$journey=(int)$order->get_meta('_ctwpml_recovery_journey');
        $paid=$order->get_date_paid();$created_at=gmdate('Y-m-d H:i:s',$created->getTimestamp());
        $draft=$wpdb->get_row($wpdb->prepare('SELECT intervention_at FROM '.self::t('drafts').' WHERE case_id=%d',$case),ARRAY_A);
        $manual=!empty($draft['intervention_at'])&&$draft['intervention_at']<$created_at;
        $data=['order_id'=>(int)$id,'journey_id'=>$journey,'case_id'=>$case,'offer_id'=>(int)$order->get_meta('_ctwpml_recovery_offer'),'manual'=>$manual?1:0,'created_at'=>$created_at,'paid_at'=>$paid?gmdate('Y-m-d H:i:s',$paid->getTimestamp()):null,'paid'=>$paid&&($order->is_paid()||$order->get_status()==='refunded')?1:0,'total'=>(float)$order->get_total(),'freight'=>(float)$order->get_shipping_total()+(float)$order->get_shipping_tax(),'refunded'=>(float)$order->get_total_refunded(),'currency'=>$order->get_currency()];
        if(!$old)CTWPML_Recovery::server_event($case,'ORDER_CREATED',['source'=>'server','order_id'=>(int)$id,'offer_id'=>$data['offer_id'],'journey_id'=>$journey]);
        if($data['paid']&&empty($old['paid']))CTWPML_Recovery::server_event($case,'PAYMENT_CONFIRMED',['source'=>'server','order_id'=>(int)$id,'offer_id'=>$data['offer_id'],'journey_id'=>$journey]);
        if($data['paid']&&(int)$order->get_meta('_ctwpml_recovery_offer_case')){
            $source=CTWPML_Recovery::case_data($case);$email=(string)($source['contact']['email']??'');
            if(is_email($email)&&strtolower($email)===strtolower($order->get_billing_email()))$wpdb->query($wpdb->prepare('UPDATE '.$wpdb->prefix."ctwpml_recovery_cases SET state='bought',order_id=%d,revision=revision+1 WHERE id=%d AND order_id=0",(int)$id,$case));
        }
        // Updating the same order is idempotent, including partial/full refunds and status retries.
        if($old){if(!$data['journey_id'])$data['journey_id']=(int)$old['journey_id'];$data['manual']=max((int)$old['manual'],$data['manual']);$wpdb->update($table,$data,['order_id'=>(int)$id]);}else $wpdb->insert($table,$data);
    }
    public static function metrics(int $days): array {
        global $wpdb;$j=self::t('journeys');$s=self::t('sales');$since=gmdate('Y-m-d H:i:s',time()-$days*DAY_IN_SECONDS);
        $cohort=$wpdb->get_row($wpdb->prepare("SELECT COUNT(DISTINCT j.identity_hash) people,COUNT(DISTINCT CASE WHEN EXISTS(SELECT 1 FROM $s s WHERE s.journey_id=j.id AND s.created_at>=j.started_at AND s.created_at<=DATE_ADD(j.started_at,INTERVAL 24 HOUR)) THEN j.identity_hash END) created,COUNT(DISTINCT CASE WHEN EXISTS(SELECT 1 FROM $s s WHERE s.journey_id=j.id AND s.paid=1 AND s.paid_at>=j.started_at AND s.paid_at<=DATE_ADD(j.started_at,INTERVAL 24 HOUR)) THEN j.identity_hash END) paid,COUNT(DISTINCT CASE WHEN j.started_at>%s THEN j.identity_hash END) provisional FROM $j j WHERE j.started_at>=%s",gmdate('Y-m-d H:i:s',time()-DAY_IN_SECONDS),$since),ARRAY_A)?:[];
        // Financial totals are grouped by currency; never silently add different currencies.
        $money=$wpdb->get_results($wpdb->prepare("SELECT currency,COUNT(*) orders,SUM(GREATEST(0,total-refunded)) recovered,SUM(CASE WHEN manual=1 THEN GREATEST(0,total-refunded) ELSE 0 END) manual,SUM(CASE WHEN manual=0 AND offer_id>0 THEN GREATEST(0,total-refunded) ELSE 0 END) offer,SUM(freight) freight,SUM(refunded) refunded FROM $s WHERE paid=1 AND paid_at>=%s AND (manual=1 OR offer_id>0) GROUP BY currency",$since),ARRAY_A)?:[];
        $contexts=$wpdb->get_results($wpdb->prepare("SELECT j.id,j.identity_hash,j.context FROM $j j WHERE j.started_at>=%s AND NOT EXISTS(SELECT 1 FROM $s s WHERE s.journey_id=j.id AND s.paid=1) AND NOT EXISTS(SELECT 1 FROM $j newer WHERE newer.identity_hash=j.identity_hash AND newer.id>j.id) ORDER BY j.id DESC LIMIT 1001",$since),ARRAY_A)?:[];
        $potential=0;$incomplete=0;foreach(array_slice($contexts,0,1000)as $row){$c=(array)json_decode($row['context'],true);if(isset($c['currency'])&&$c['currency']!==get_woocommerce_currency()){$incomplete++;continue;}if(isset($c['total']))$potential+=max(0,(float)$c['total']);else $incomplete++;if(!isset($c['freight']))$incomplete++;}
        $orders=$wpdb->get_results($wpdb->prepare("SELECT order_id,total,freight,refunded,currency,manual,offer_id,paid_at FROM $s WHERE paid=1 AND paid_at>=%s AND (manual=1 OR offer_id>0) ORDER BY paid_at DESC LIMIT 50",$since),ARRAY_A)?:[];
        return ['cohort'=>$cohort,'money'=>$money,'potential'=>$potential,'potential_currency'=>get_woocommerce_currency(),'potential_incomplete'=>$incomplete,'potential_truncated'=>count($contexts)>1000,'orders'=>$orders,'since'=>$since,'timezone'=>wp_timezone_string(),'definition'=>'Pagamento aprovado em até 24 horas desde a entrada identificada. Janelas ainda abertas são provisórias.'];
    }
    public static function cleanup(): void {
        if(!self::ready())return;global $wpdb;$cutoff=gmdate('Y-m-d H:i:s',time()-90*DAY_IN_SECONDS);
        $campaigns=self::t('campaigns');$visits=self::t('campaign_visits');$offers=self::t('offers');
        $wpdb->query($wpdb->prepare("DELETE o FROM $offers o INNER JOIN $visits v ON v.offer_id=o.id INNER JOIN $campaigns c ON c.id=v.campaign_id WHERE c.issued<%d",time()-90*DAY_IN_SECONDS));
        $wpdb->query("DELETE v FROM $visits v LEFT JOIN $offers o ON o.id=v.offer_id WHERE o.id IS NULL");
        $wpdb->query($wpdb->prepare("DELETE FROM $campaigns WHERE issued<%d",time()-90*DAY_IN_SECONDS));
        $wpdb->query("DELETE o FROM $offers o LEFT JOIN ".$wpdb->prefix."ctwpml_recovery_cases c ON c.id=o.case_id LEFT JOIN $visits v ON v.offer_id=o.id WHERE c.id IS NULL AND v.offer_id IS NULL");
        foreach(['drafts','journeys','sales']as $name)$wpdb->query('DELETE r FROM '.self::t($name).' r LEFT JOIN '.$wpdb->prefix.'ctwpml_recovery_cases c ON c.id=r.case_id WHERE c.id IS NULL');
        $wpdb->query($wpdb->prepare('DELETE FROM '.self::t('journeys').' WHERE started_at<%s',$cutoff));
        $wpdb->query('DELETE m FROM '.self::t('members').' m LEFT JOIN '.self::t('journeys').' j ON j.id=m.journey_id WHERE j.id IS NULL');
    }
}
CTWPML_Recovery_Offers::init();
