<?php
if (!defined('ABSPATH')) exit;

/** Diagnostics and reversible presentation scenarios; never an authentication provider. */
final class CTWPML_Auth_Flow {
    private static string $operation = '';
    private const RETURN_COOKIE = 'ctwpml_checkout_return';
    public static function init(): void {
        add_action('show_user_profile', [__CLASS__, 'profile']);
        add_action('edit_user_profile', [__CLASS__, 'profile']);
        add_action('admin_enqueue_scripts', static function($hook) {
            if (in_array($hook,['profile.php','user-edit.php'],true) && current_user_can('manage_options'))
                wp_enqueue_style('ctwpml-auth-test',CHECKOUT_TABS_WP_ML_URL.'assets/css/auth-test-profile.css',[],checkout_tabs_wp_ml_get_version());
        });
        add_action('wp_ajax_ctwpml_auth_test_set', [__CLASS__, 'test_set']);
        add_action('template_redirect', [__CLASS__, 'return_guard'], -1);
        add_action('wp_footer', static function(){ self::return_destination(true); }, PHP_INT_MAX);
        add_action('woocommerce_created_customer', static function() { self::event('CUSTOMER_CREATED',self::facts()); });
        add_action('wp_login', static function() { self::event('NATIVE_LOGIN_RESULT',['result'=>'cookie_issued']); });
        add_filter('wp_redirect', static function($url) {
            try {
                $facts=['owner'=>'wp_redirect','navigation'=>self::destination($url)];
                foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,16) as $frame){
                    $file=str_replace('\\','/',$frame['file']??'');
                    if($file===str_replace('\\','/',__FILE__))continue;
                    if(preg_match('~/(?:plugins|mu-plugins)/([a-zA-Z0-9_.-]+)/~',$file,$match)){$facts['component']=$match[1].'/'.basename($file);$facts['line']=(int)($frame['line']??0);break;}
                }
                self::event('REDIRECT',$facts);
            } catch (Throwable $error) {}
            return $url;
        });
    }
    /** A return receipt is navigation only. It never signs in or authorizes an order. */
    public static function checkout_return(int $user): string {
        if (!in_array($_POST['ctwpml_context']??'',['checkout-final','checkout-late','checkout-early'],true)||!is_user_logged_in()||get_current_user_id()!==$user) return '';
        $token=wp_generate_uuid4();
        set_transient('ctwpml_return_'.hash('sha256',$token),['user'=>$user,'at'=>time()],120);
        if (!headers_sent()) setcookie(self::RETURN_COOKIE,$token,['expires'=>time()+120,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
        self::event('CHECKOUT_RETURN_ARMED',['navigation'=>'checkout']);
        return wc_get_checkout_url();
    }
    public static function return_destination(bool $rendered=false): string {
        $token=$_COOKIE[self::RETURN_COOKIE]??'';
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='GET'||!is_string($token)||!preg_match('/^[a-f0-9-]{36}$/D',$token)) return '';
        $key='ctwpml_return_'.hash('sha256',$token);$record=get_transient($key);
        if (!is_array($record)||time()-(int)$record['at']>120||!is_user_logged_in()||(int)$record['user']!==get_current_user_id()) return '';
        $path=(string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
        $checkout=wc_get_checkout_url();$home=rtrim((string)wp_parse_url(home_url('/'),PHP_URL_PATH),'/');
        $arrived=rtrim($path,'/')===rtrim((string)wp_parse_url($checkout,PHP_URL_PATH),'/');
        // Do not consume before later template_redirect hooks have had a chance to run.
        if ($arrived&&!$rendered) return '';
        if ($rendered&&!$arrived) return '';
        if (!$arrived&&rtrim($path,'/')!==$home) return '';
        delete_transient($key);
        if (!headers_sent()) setcookie(self::RETURN_COOKIE,'',['expires'=>time()-3600,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
        if ($arrived) { self::event('CHECKOUT_RETURN_ARRIVED',['navigation'=>'checkout']);return ''; }
        if (!function_exists('WC')||!WC()->cart||WC()->cart->is_empty()) return '';
        self::event('CHECKOUT_RETURN_REPAIRED',['navigation'=>'checkout','reason'=>'unexpected_home']);
        return add_query_arg('ctwpml_session_refresh',time(),$checkout);
    }
    public static function return_guard(): void {
        $target=self::return_destination();if (!$target) return;
        nocache_headers();wp_safe_redirect($target,302,'Checkout Tabs WP ML');exit;
    }
    public static function destination($url): string {
        if (!is_string($url)) return 'unknown';
        if (wp_parse_url($url, PHP_URL_HOST) !== wp_parse_url(home_url('/'), PHP_URL_HOST)) return 'external';
        $path=rtrim((string)wp_parse_url($url,PHP_URL_PATH),'/');
        if (function_exists('wc_get_checkout_url') && $path===rtrim((string)wp_parse_url(wc_get_checkout_url(),PHP_URL_PATH),'/')) return 'checkout';
        if (function_exists('wc_get_cart_url') && $path===rtrim((string)wp_parse_url(wc_get_cart_url(),PHP_URL_PATH),'/')) return 'cart';
        return preg_match('/order-received|obrigado/', $path)?'thankyou':($path===''?'home':'other');
    }
    public static function simulated(int $id): bool {
        return $id>0 && (int)get_user_meta($id,'_ctwpml_auth_test_until',true)>time();
    }
    public static function context(): array {
        $trace=$_POST['ctwpml_recovery_trace']??'';$proof=$_POST['ctwpml_recovery_proof']??'';
        if (is_string($trace)&&is_string($proof)&&class_exists('CTWPML_Recovery')&&CTWPML_Recovery::valid_proof($trace,$proof)) {
            $data=['trace'=>$trace,'proof'=>$proof,'at'=>time()];
            if (function_exists('WC') && WC()->session) WC()->session->set('ctwpml_auth_trace',$data);
            return $data;
        }
        $data=function_exists('WC')&&WC()->session?WC()->session->get('ctwpml_auth_trace',[]):[];
        return is_array($data)&&time()-(int)($data['at']??0)<1800?$data:[];
    }
    public static function event(string $name,array $data=[],?array $context=null,bool $ok=true): void {
        try {
            if (!self::$operation) {
                $operation=$_POST['ctwpml_auth_operation']??'';
                self::$operation=is_string($operation)&&preg_match('/^[a-f0-9-]{36}$/D',$operation)?$operation:wp_generate_uuid4();
            }
            if (class_exists('CTWPML_Recovery')) CTWPML_Recovery::auth_event($context??self::context(),'AUTH_'.$name,array_merge($data,
                ['source'=>'server','stage'=>'authentication','operation'=>self::$operation,'version'=>checkout_tabs_wp_ml_get_version()]),$ok);
            // The general checkout download must expose the same safe authentication boundaries.
            if (function_exists('ctwpml_write_isolated_debug_log')&&function_exists('checkout_tabs_wp_ml_is_debug_enabled')&&checkout_tabs_wp_ml_is_debug_enabled()) {
                $safe=['version'=>checkout_tabs_wp_ml_get_version(),'operation'=>self::$operation];
                foreach (['reason','result','navigation','owner','component','line','mailTransport','attempt','duration','status','isLoggedIn','sameBrowser','sameCart','cartItems','migrationVerified'] as $key) {
                    $value=$data[$key]??null;
                    if (is_bool($value)||is_int($value)||(is_string($value)&&preg_match('~^[a-zA-Z0-9_./:-]{1,100}$~D',$value))) $safe[$key]=$value;
                }
                if (preg_match('/^[A-Z0-9_]{1,80}$/D',$name)) ctwpml_write_isolated_debug_log($ok?'INFO':'WARN','AUTH_'.$name.' '.wp_json_encode($safe));
            }
        } catch (Throwable $error) { /* Diagnostics cannot affect authentication. */ }
    }
    public static function facts(): array {
        try {
        $session=function_exists('WC')?WC()->session:null;
        $guest=$session?(array)$session->get('ctwpml_guest_contact_meta',[]):[];
        return ['isLoggedIn'=>is_user_logged_in(),'hasPhone'=>!empty($guest['whatsapp'])||!empty($guest['phone_full']),
            'hasCpf'=>!empty($guest['cpf']),'cartItems'=>function_exists('WC')&&is_callable([WC()->cart,'get_cart_contents_count'])?(int)WC()->cart->get_cart_contents_count():0];
        } catch (Throwable $error) { return []; }
    }
    public static function profile($user): void {
        if (!current_user_can('manage_options') || !current_user_can('edit_user',$user->ID)) return;
        $has=class_exists('CTWPML_Passkeys')&&CTWPML_Passkeys::has_keys((int)$user->ID);
        $sim=self::simulated((int)$user->ID);
        wp_enqueue_script('ctwpml-auth-test',CHECKOUT_TABS_WP_ML_URL.'assets/js/auth-test-profile.js',[],checkout_tabs_wp_ml_get_version(),true);
        echo '<section id="ctwpml-user-auth-test" data-url="'.esc_url(admin_url('admin-ajax.php')).'" data-user="'.esc_attr($user->ID).'" data-nonce="'.esc_attr(wp_create_nonce('ctwpml_auth_test')).'"><h2>Acesso rápido · usuário de teste</h2><p>Chave ativa na conta: <strong>'.($has?'Tem':'Não tem').'</strong>.</p><p data-test-state>'.($sim?'Teste ativo: checkout considera sem chave, por até 24 horas.':'Estado real: checkout consulta as chaves cadastradas.').'</p><p>Este controle altera somente a oferta de acesso no checkout. Não apaga nem desativa as chaves do aparelho ou da conta.</p><button type="button" class="button" data-auth-test="none">Simular sem chave por 24 horas</button> <button type="button" class="button" data-auth-test="real">Restaurar estado real</button><p role="status" data-test-feedback></p></section>';
    }
    public static function test_set(): void {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!check_ajax_referer('ctwpml_auth_test','nonce',false)||!current_user_can('manage_options')) wp_send_json_error(['message'=>'Acesso não autorizado.'],403);
        $id=absint($_POST['user']??0);$mode=$_POST['mode']??'';
        if (!$id||!current_user_can('edit_user',$id)||!get_user_by('id',$id)||!in_array($mode,['none','real'],true)) wp_send_json_error(['message'=>'Usuário ou modo inválido.'],400);
        // A test account must not be an administrator/privileged operator.
        if (user_can($id,'manage_options')||user_can($id,'edit_users')) wp_send_json_error(['message'=>'Use uma conta de cliente para o teste.'],400);
        if ($mode==='none') update_user_meta($id,'_ctwpml_auth_test_until',time()+DAY_IN_SECONDS);
        else delete_user_meta($id,'_ctwpml_auth_test_until');
        wp_send_json_success(['simulated'=>self::simulated($id),'message'=>$mode==='none'?'Simulação ativada. As chaves reais foram preservadas.':'Estado real restaurado.']);
    }
}
CTWPML_Auth_Flow::init();
