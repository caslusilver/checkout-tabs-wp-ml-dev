<?php
if (!defined('ABSPATH')) exit;

/** Diagnostics and reversible presentation scenarios; never an authentication provider. */
final class CTWPML_Auth_Flow {
    private static string $operation = '';
    public static function init(): void {
        add_action('show_user_profile', [__CLASS__, 'profile']);
        add_action('edit_user_profile', [__CLASS__, 'profile']);
        add_action('admin_enqueue_scripts', static function($hook) {
            if (in_array($hook,['profile.php','user-edit.php'],true) && current_user_can('manage_options'))
                wp_enqueue_style('ctwpml-auth-test',CHECKOUT_TABS_WP_ML_URL.'assets/css/auth-test-profile.css',[],checkout_tabs_wp_ml_get_version());
        });
        add_action('wp_ajax_ctwpml_auth_test_set', [__CLASS__, 'test_set']);
        add_action('woocommerce_created_customer', static function() { self::event('CUSTOMER_CREATED',self::facts()); });
        add_action('wp_login', static function() { self::event('NATIVE_LOGIN_RESULT',['result'=>'cookie_issued']); });
        add_filter('wp_redirect', static function($url) {
            try { self::event('REDIRECT', ['owner'=>'wp_redirect','navigation'=>self::destination($url)]); } catch (Throwable $error) {}
            return $url;
        });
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
