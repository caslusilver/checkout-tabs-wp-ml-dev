<?php
if (!defined('ABSPATH')) exit;

/** Short-lived purchase handoff. The reset proof authenticates the account, never a URL flag. */
final class CTWPML_Password_Purchase {
    private const COOKIE = 'ctwpml_password_purchase';
    private const SESSION = 'ctwpml_password_purchase_flow';
    private static string $lock = '';
    private static bool $restoring = false;
    private static function key(string $flow): string { return 'ctwpml_reset_purchase_'.hash('sha256',$flow); }
    private static function read(string $flow): array {
        $r=preg_match('/^[a-f0-9]{64}$/D',$flow)?get_transient(self::key($flow)):false;
        return is_array($r)&&(int)($r['expires']??0)>time()?$r:[];
    }
    private static function save(string $flow,array $record): void { set_transient(self::key($flow),$record,max(1,$record['expires']-time())); }
    private static function event(string $name,array $record,array $detail=[],bool $ok=true): void {
        CTWPML_Auth_Flow::event('RESET_PURCHASE_'.$name,$detail,$record['context']??[],$ok);
    }
    private static function cookie(string $flow): void {
        $value=$flow.'.'.hash_hmac('sha256',$flow,wp_salt('auth'));
        if (!headers_sent()) setcookie(self::COOKIE,$value,['expires'=>time()+1800,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
        $_COOKIE[self::COOKIE]=$value;
    }
    private static function cookie_flow(): string {
        $v=$_COOKIE[self::COOKIE]??'';
        if (!is_string($v)||!preg_match('/^([a-f0-9]{64})\.([a-f0-9]{64})$/D',$v,$m)) return '';
        return hash_equals(hash_hmac('sha256',$m[1],wp_salt('auth')),$m[2])?$m[1]:'';
    }
    public static function forget(): void {
        if (!headers_sent()) setcookie(self::COOKIE,'',['expires'=>time()-3600,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
        unset($_COOKIE[self::COOKIE]);
    }
    private static function cart(): array {
        $out=[];
        foreach ((array)WC()->cart->get_cart() as $key=>$item) { unset($item['data']);$out[$key]=$item; }
        return $out;
    }
    private static function signature(array $cart): string {
        // Totals/data hashes are revalidated separately; identity includes extension cart-item data.
        foreach ($cart as &$item) { unset($item['data'],$item['data_hash']);foreach (array_keys($item) as $k) if (strpos($k,'line_')===0) unset($item[$k]);ksort($item); } unset($item);
        ksort($cart);return hash('sha256',wp_json_encode($cart));
    }
    private static function session_keys(): array {
        return ['ctwpml_guest_addresses','ctwpml_guest_selected_address_id','ctwpml_guest_address_payload_by_address','ctwpml_guest_contact_meta',
            'webhook_shipping','ctwpml_selected_shipping_method','chosen_shipping_methods','chosen_payment_method','ctwpml_auth_coupons',
            'ctwpml_recovery_offer','ctwpml_offer_proof','ctwpml_offer_before','ctwpml_offer_pending','ctwpml_offer_price_changed','ctwpml_campaign_browser'];
    }
    private static function customer_props(array $data): array {
        $props=[];foreach (['billing','shipping'] as $group) foreach ((array)($data[$group]??[]) as $k=>$v)
            if (is_scalar($v)) $props[$group.'_'.$k]=$v;
        return $props;
    }
    private static function terms_revision(): string {
        $url=(string)get_option('checkout_tabs_wp_ml_privacy_policy_url','');
        $ids=[(int)get_option('woocommerce_terms_page_id',0),(int)get_option('wp_page_for_privacy_policy',0)];
        if ($url!==''&&function_exists('url_to_postid')) $ids[]=(int)url_to_postid($url);
        $versions=[];foreach (array_unique($ids) as $id) if ($id) $versions[$id]=function_exists('get_post_modified_time')?(string)get_post_modified_time('U',true,$id):'';
        return hash('sha256',wp_json_encode([$url,$versions]));
    }
    private static function same_total($before,$after): bool {
        $precision=function_exists('wc_get_price_decimals')?max(0,min(8,wc_get_price_decimals())):2;
        return is_numeric($before)&&is_numeric($after)&&number_format((float)$before,$precision,'.','')===number_format((float)$after,$precision,'.','');
    }
    private static function parts(): array {
        $out=[];$cart=WC()->cart;
        foreach(['Shipping'=>'get_shipping_total','Products'=>'get_cart_contents_total','Discount'=>'get_discount_total','Tax'=>'get_total_tax','Fee'=>'get_fee_total']as $name=>$method)
            if(is_callable([$cart,$method]))$out[$name]=(string)$cart->$method();
        return $out;
    }
    private static function compare_parts(array $record): array {
        $out=[];foreach(self::parts()as $name=>$value)if(isset($record['parts'][$name]))$out['same'.$name.'Total']=self::same_total($record['parts'][$name],$value);
        return $out;
    }
    public static function init(): void {
        add_action('wp_ajax_ctwpml_password_purchase_resume',[__CLASS__,'resume']);
        add_action('woocommerce_after_checkout_validation',[__CLASS__,'validate_order'],999,2);
        add_action('woocommerce_checkout_order_created',[__CLASS__,'order_created'],1);
        foreach (['woocommerce_add_to_cart','woocommerce_cart_item_removed','woocommerce_after_cart_item_quantity_update','woocommerce_cart_emptied'] as $hook)
            add_action($hook,[__CLASS__,'changed']);
        add_action('shutdown',[__CLASS__,'unlock'],0);
        add_filter('woocommerce_persistent_cart_enabled',static function($enabled){return self::$restoring?false:$enabled;});
    }
    public static function capture(string $flow,int $user,string $email): void {
        try {
            if (!$user||!function_exists('WC')||!WC()->session||!WC()->cart||!is_callable([WC()->session,'get_customer_id'])) return;
            $raw=$_POST['checkout_snapshot']??'';
            if (!is_string($raw)||strlen($raw)>30000) return;
            $s=json_decode(wp_unslash($raw),true);
            if (!is_array($s)||($s['view']??'')!=='review'||empty($s['resumeAfterAuth'])||strtolower((string)($s['authEmail']??''))!==strtolower($email)) return;
            $cart=self::cart();if (!$cart||count($cart)>50) return;
            // Only presentation/contact strings are accepted. Products, quantities, money and sessions come from Woo.
            $snapshot=['view'=>'review','resumeAfterAuth'=>true,'termsChecked'=>($s['termsChecked']??false)===true,'autoSubmit'=>($s['autoSubmit']??false)===true,'authEmail'=>$email];
            foreach (['selectedAddressId','billingName','selectedPaymentMethod'] as $k) if (is_string($s[$k]??null)) $snapshot[$k]=substr(sanitize_text_field($s[$k]),0,200);
            $fields=['formSnapshot'=>['addressId','nome','email','phone','phone_full','phone_country','phone_dial','cpf','cep','rua','numero','comp','bairro','city','state','label','info','cepConsultedFor'],
                'billingSnapshot'=>['firstName','lastName','email','phone','cpf','postcode','address1','number','neighborhood','city','state','country'],
                'addressSnapshot'=>['id','label','receiver_name','cep','address_1','number','complement','neighborhood','city','state','extra_info']];
            foreach ($fields as $group=>$keys) foreach ($keys as $k) if (is_string($s[$group][$k]??null)) $snapshot[$group][$k]=substr(sanitize_text_field($s[$group][$k]),0,300);
            $phone=$s['confirmedPhone']??null;
            if (is_array($phone)&&is_string($phone['key']??null)&&preg_match('/^(\+[1-9]\d{0,2})\|([0-9]{4,14})$/D',$phone['key'],$parts)&&
                ($phone['full']??'')===$parts[1].$parts[2]&&is_numeric($phone['ts']??null)&&abs(time()-((int)$phone['ts']/1000))<14400) {
                $snapshot['confirmedPhone']=['key'=>$phone['key'],'full'=>$phone['full'],'dialCode'=>$parts[1],
                    'country'=>preg_match('/^[A-Z]{2}$/D',(string)($phone['country']??''))?$phone['country']:'','ts'=>(int)$phone['ts']];
            }
            $chosen=(array)WC()->session->get('chosen_shipping_methods',[]);$method=(string)($chosen[0]??'');
            if ($method!==''&&($s['selectedShipping']['methodId']??'')===$method) $snapshot['selectedShipping']=['methodId'=>$method,'label'=>substr(sanitize_text_field((string)($s['selectedShipping']['label']??'')),0,100),'cost'=>(float)WC()->cart->get_shipping_total()];
            $data=[];foreach (self::session_keys() as $k) $data[$k]=WC()->session->get($k);
            $r=['user'=>$user,'source'=>(string)WC()->session->get_customer_id(),'cart'=>$cart,'signature'=>self::signature($cart),'session'=>$data,
                'coupons'=>array_slice(WC()->cart->get_applied_coupons(),0,10),'total'=>(string)WC()->cart->get_total('edit'),'snapshot'=>$snapshot,
                'customer'=>WC()->customer?array_intersect_key(WC()->customer->get_data(),['billing'=>true,'shipping'=>true]):[],
                'termsRevision'=>self::terms_revision(),'currency'=>function_exists('get_woocommerce_currency')?get_woocommerce_currency():'','parts'=>self::parts(),
                'expires'=>time()+1800,'status'=>'waiting','context'=>CTWPML_Auth_Flow::context()];
            self::save($flow,$r);WC()->session->set(self::SESSION,$flow);WC()->cart->set_session();WC()->session->set_customer_session_cookie(true);WC()->session->save_data();
            self::event('SAVED',$r,['cartItems'=>count($cart),'hasBillingSnapshot'=>!empty($snapshot['billingSnapshot'])]);
        } catch (Throwable $error) { CTWPML_Auth_Flow::event('RESET_PURCHASE_SAVED',['reason'=>'snapshot_unavailable'],null,false); }
    }
    /** Called only after the native reset key was revalidated and consumed. */
    public static function verified(string $flow,int $user,bool $same): bool {
        $r=self::read($flow);if (!$r||(int)$r['user']!==$user||$r['status']!=='waiting') return false;
        if (!function_exists('WC')||!WC()->session||!WC()->cart) return false;
        $stored=WC()->session->get_session($r['source'],null);
        $sourceCart=is_array($stored)&&isset($stored['cart'])?(array)maybe_unserialize($stored['cart']):self::cart();
        $r['sourceVerified']=self::signature($sourceCart)===$r['signature'];
        if (!$r['sourceVerified']) $r['changed']=true;
        $r['status']='verified';$r['sameBrowser']=$same;self::save($flow,$r);self::cookie($flow);
        self::event('VERIFIED',$r,['sameBrowser'=>$same]);return true;
    }
    public static function pending(string $flow): bool { $r=self::read($flow);return $r&&in_array($r['status'],['verified','claimed','ordered'],true); }
    public static function available(): bool {
        $r=self::read(self::cookie_flow());return $r&&(int)$r['user']===get_current_user_id()&&is_user_logged_in()&&in_array($r['status'],['verified','claimed','ordered'],true);
    }
    public static function has_cookie(): bool { return (bool)self::read(self::cookie_flow()); }
    public static function context(): array {
        if (!self::available()) return [];
        $r=self::read(self::cookie_flow());return array_intersect_key((array)($r['context']??[]),array_flip(['trace','proof']));
    }
    public static function changed(): void {
        if (self::$restoring||!function_exists('WC')||!WC()->session) return;
        $flow=(string)WC()->session->get(self::SESSION,'');$r=self::read($flow);
        if ($r&&$r['status']==='ordered'&&current_filter()==='woocommerce_add_to_cart') { WC()->session->__unset(self::SESSION);return; }
        if ($r&&in_array($r['status'],['waiting','verified'],true)) { $r['changed']=true;self::save($flow,$r); }
    }
    public static function resume(): void {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!check_ajax_referer('ctwpml_password_purchase','_ajax_nonce',false)||!self::available()) wp_send_json_error(['message'=>'Entre novamente para retomar sua compra.'],403);
        $origin=$_SERVER['HTTP_ORIGIN']??'';
        $normalize=static function($url){$p=is_string($url)?wp_parse_url($url):false;return is_array($p)&&isset($p['scheme'],$p['host'])?strtolower($p['scheme'].'://'.$p['host']).':'.($p['port']??($p['scheme']==='https'?443:80)):'';};
        if ($origin&&$normalize($origin)!==$normalize(home_url('/'))) wp_send_json_error(['message'=>'Origem inválida.'],403);
        $flow=self::cookie_flow();global $wpdb;$lock='ctwpml_purchase_'.substr(hash('sha256',$flow),0,32);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1) wp_send_json_error(['message'=>'Aguarde a retomada anterior.'],409);
        $result=[];$failure='';
        try {
            $r=self::read($flow);$session=WC()->session;$cart=WC()->cart;
            if (!$session||!$cart||!$r) throw new DomainException('purchase_unavailable');
            if ($r['status']==='ordered') { $order=wc_get_order((int)$r['order']);if ($order&&(int)$order->get_customer_id()===get_current_user_id()) $result=['redirect'=>$order->get_checkout_order_received_url(),'completed'=>true];else throw new DomainException('order_unavailable'); }
            elseif ($r['status']==='claimed') {
                if (!hash_equals($r['owner'],hash('sha256',(string)$session->get_customer_id()))) throw new DomainException('another_context');
                $snapshot=$r['snapshot'];$snapshot['autoSubmit']=false;
                $snapshot['termsChecked']=!empty($snapshot['termsChecked'])&&isset($r['termsRevision'])&&hash_equals($r['termsRevision'],self::terms_revision());
                // A replay never restores old items or repeats a consumed automatic intent.
                if (self::signature(self::cart())!==$r['claimed_signature']) throw new DomainException('destination_changed');
                if(($_POST['confirm_review']??'')==='1'){
                    // Recheck after the normal checkout has restored shipping/billing/totals.
                    // This consumes only a prior explicit submit intent; never changes prices.
                    $sameTotal=self::same_total($r['total'],$cart->get_total('edit'))&&($r['currency']??'')===(function_exists('get_woocommerce_currency')?get_woocommerce_currency():'');
                    $shipping=(array)$session->get('chosen_shipping_methods',[]);
                    $sameShippingMethod=$shipping===(array)($r['session']['chosen_shipping_methods']??[]);
                    // Compare Woo IDs with Woo IDs, never with the modal's alias (e.g. pix).
                    // An absent native selection is not evidence of an unchanged payment.
                    $originalPayment=(string)($r['session']['chosen_payment_method']??'');
                    $hasPaymentSnapshot=$originalPayment!=='';
                    $samePaymentMethod=$hasPaymentSnapshot&&hash_equals($originalPayment,(string)$session->get('chosen_payment_method',''));
                    $selection=$sameShippingMethod&&$samePaymentMethod;
                    $coupons=$cart->get_applied_coupons();$original=$r['coupons'];sort($coupons);sort($original);
                    $allowed=!empty($r['autoReviewPending'])&&$snapshot['termsChecked']&&$sameTotal&&$selection&&$coupons===$original;
                    $r['autoReviewPending']=false;self::save($flow,$r);
                    $result=['autoSubmit'=>$allowed];
                    self::event('REVIEW_CHECKED',$r,array_merge(['autoSubmit'=>$allowed,'sameTotal'=>$sameTotal,'sameCart'=>true,'termsPreserved'=>$snapshot['termsChecked'],
                        'sameShippingMethod'=>$sameShippingMethod,'samePaymentMethod'=>$samePaymentMethod,'hasPaymentSnapshot'=>$hasPaymentSnapshot,
                        'reason'=>$allowed?'review_ready':(!$selection?'selection_changed':'manual_review')],self::compare_parts($r)));
                }else{
                    $snapshot['verifyAutoSubmit']=!empty($r['autoReviewPending']);
                    $result=['snapshot'=>$snapshot,'redirect'=>wc_get_checkout_url(),'autoSubmit'=>false];
                }
            }
            else {
                if (!empty($r['changed'])) throw new DomainException('source_changed');
                $stored=$session->get_session($r['source'],null);
                if (is_array($stored)&&isset($stored['cart'])&&self::signature((array)maybe_unserialize($stored['cart']))!==$r['signature']) throw new DomainException('source_changed');
                if (is_array($stored)) {
                    if (!empty($stored['ctwpml_pk_expected_user'])&&(int)maybe_unserialize($stored['ctwpml_pk_expected_user'])!==(int)$r['user']) throw new DomainException('source_account_changed');
                    foreach (['ctwpml_guest_selected_address_id','ctwpml_guest_addresses','ctwpml_guest_contact_meta'] as $k)
                        if (maybe_unserialize($stored[$k]??null)!==($r['session'][$k]??null)) throw new DomainException('source_address_changed');
                }
                $current=self::cart();$different=$current&&self::signature($current)!==$r['signature'];
                if ($different&&($_POST['replace_cart']??'')!=='1') {
                    $result=['conflict'=>true,'cartRevision'=>self::signature($current),'message'=>'Existe outro carrinho neste navegador. Deseja substituí-lo pela compra do link?'];
                    self::event('CONFLICT',$r,['reason'=>'different_cart']);
                } else {
                    if ($different&&(!is_string($_POST['cart_revision']??null)||!hash_equals(self::signature($current),$_POST['cart_revision']))) throw new DomainException('destination_changed');
                    if (!$stored&&empty($r['sourceVerified'])&&self::signature($current)!==$r['signature']) throw new DomainException('source_unavailable');
                    $before=$cart->get_cart();$beforeCoupons=$cart->get_applied_coupons();$beforeSession=[];foreach (self::session_keys() as $k) $beforeSession[$k]=$session->get($k);
                    $beforeCustomer=WC()->customer?self::customer_props(WC()->customer->get_data()):[];
                    try {
                        self::$restoring=true;
                        foreach ($r['session'] as $k=>$v) $session->set($k,$v);
                        if (WC()->customer) WC()->customer->set_props(self::customer_props($r['customer']));
                        // Rebuild via native validation/current products, not old prices or a persistent-cart merge.
                        $cart->set_cart_contents([]);$cart->set_applied_coupons([]);
                        foreach ($r['cart'] as $item) {
                            $extra=$item;foreach (['key','product_id','variation_id','variation','quantity','data_hash'] as $k) unset($extra[$k]);foreach (array_keys($extra) as $k) if (strpos($k,'line_')===0) unset($extra[$k]);
                            $id=(int)$item['product_id'];$qty=$item['quantity'];$variation=(array)($item['variation']??[]);$vid=(int)($item['variation_id']??0);
                            if (!apply_filters('woocommerce_add_to_cart_validation',true,$id,$qty,$vid,$variation,$extra)||!$cart->add_to_cart($id,$qty,$vid,$variation,$extra)) throw new DomainException('product_changed');
                        }
                        foreach ($r['coupons'] as $code) $cart->apply_coupon($code);
                        $cart->calculate_totals();$cart->set_session();
                    } catch (Throwable $error) { $cart->set_cart_contents($before);$cart->set_applied_coupons($beforeCoupons);foreach ($beforeSession as $k=>$v) $session->set($k,$v);if (WC()->customer) WC()->customer->set_props($beforeCustomer);$cart->calculate_totals();$cart->set_session();throw new DomainException('revalidation_failed'); }
                    finally { self::$restoring=false; }
                    $snapshot=$r['snapshot'];$sameTotal=self::same_total($r['total'],$cart->get_total('edit'))&&($r['currency']??'')===(function_exists('get_woocommerce_currency')?get_woocommerce_currency():'');
                    $sameCart=self::signature(self::cart())===$r['signature'];$unchanged=$sameTotal&&$sameCart&&!$different;
                    // Acceptance belongs to the policy, independently of a final review of updated prices/items.
                    $snapshot['termsChecked']=!empty($snapshot['termsChecked'])&&isset($r['termsRevision'])&&hash_equals($r['termsRevision'],self::terms_revision());
                    // Native email proof binds the same account/intent even across browser contexts.
                    // A provisional total difference is checked again only after native review readiness.
                    $canAuto=!$different&&$sameCart&&!empty($snapshot['autoSubmit'])&&$snapshot['termsChecked'];
                    $snapshot['autoSubmit']=$unchanged&&$canAuto;
                    $snapshot['verifyAutoSubmit']=$canAuto&&!$snapshot['autoSubmit'];
                    $r['autoReviewPending']=$snapshot['verifyAutoSubmit'];
                    $r['status']='claimed';$r['snapshot']=$snapshot;$r['owner']=hash('sha256',(string)$session->get_customer_id());$r['claimed_signature']=self::signature(self::cart());
                    self::save($flow,$r);$session->set(self::SESSION,$flow);
                    $session->set('ctwpml_pk_expected_user',(int)$r['user']);
                    $session->set('ctwpml_auth_trace',$r['context']??[]);
                    if (function_exists('ctwpml_migrate_guest_data_to_user')) ctwpml_migrate_guest_data_to_user(get_current_user_id());
                    $session->set_customer_session_cookie(true);$session->save_data();
                    if (is_callable([$cart,'persistent_cart_update'])) $cart->persistent_cart_update();
                    $result=['snapshot'=>$snapshot,'redirect'=>add_query_arg(['ctwpml_session_refresh'=>time(),'ctwpml_password_resumed'=>'1'],wc_get_checkout_url()),'autoSubmit'=>$snapshot['autoSubmit']];
                    self::event('RESTORED',$r,array_merge(['sameBrowser'=>(bool)$r['sameBrowser'],'autoSubmit'=>$snapshot['autoSubmit'],'cartItems'=>count($r['cart']),
                        'sameTotal'=>$sameTotal,'sameCart'=>$sameCart,'termsPreserved'=>$snapshot['termsChecked'],'reason'=>$unchanged?'review_ready':'review_changed'],self::compare_parts($r)));
                }
            }
        } catch (Throwable $error) { $failure=$error instanceof DomainException?$error->getMessage():'resume_failed';self::event('REJECTED',$r??[],['reason'=>$failure],false); }
        finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
        if ($failure) wp_send_json_error(['message'=>'Não foi possível retomar automaticamente. Volte à aba da compra para conferir os dados.','code'=>$failure],409);
        $result['context']=array_intersect_key((array)($r['context']??[]),array_flip(['trace','proof']));
        wp_send_json_success($result);
    }
    public static function validate_order($data,$errors): void {
        $flow=function_exists('WC')&&WC()->session?(string)WC()->session->get(self::SESSION,''):'';$r=self::read($flow);
        if (!$r) return;
        global $wpdb;$lock='ctwpml_purchase_'.substr(hash('sha256',$flow),0,32);
        if (self::$lock!==$lock&&(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1) { $errors->add('ctwpml_purchase_busy','Aguarde a conclusão da sua compra.');return; }
        self::$lock=$lock;$r=self::read($flow);
        if ($r&&((int)$r['user']!==get_current_user_id()||$r['status']==='ordered'||(!empty($r['owner'])&&!hash_equals($r['owner'],hash('sha256',(string)WC()->session->get_customer_id()))))) {
            $errors->add('ctwpml_purchase_moved','Esta compra já foi retomada na página do e-mail ou já gerou um pedido. Confira essa página antes de continuar.');self::event('ORDER_BLOCKED',$r,['reason'=>$r['status']==='ordered'?'already_ordered':'another_context'],false);self::unlock();
        } elseif ($errors->has_errors()) self::unlock();
    }
    public static function order_created($order): void {
        $flow=function_exists('WC')&&WC()->session?(string)WC()->session->get(self::SESSION,''):'';$r=self::read($flow);
        if ($r&&(int)$r['user']===(int)$order->get_customer_id()) {
            $r=array_intersect_key($r,array_flip(['user','owner','context']));$r['status']='ordered';$r['order']=$order->get_id();$r['expires']=time()+DAY_IN_SECONDS;
            self::save($flow,$r);self::event('ORDERED',$r,['result'=>'order_created']);
        }
        self::unlock();
    }
    public static function unlock(): void { if (self::$lock) { global $wpdb;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',self::$lock));self::$lock=''; } }
}
CTWPML_Password_Purchase::init();
