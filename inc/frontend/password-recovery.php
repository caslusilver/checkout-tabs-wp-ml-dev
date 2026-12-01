<?php
if (!defined('ABSPATH')) exit;

/** Native recovery in the checkout. No password persistence; reset key only in a signed HttpOnly cookie. */
final class CTWPML_Password_Recovery {
    private const COOKIE = 'ctwpml_password_reset';
    private const BROWSER = 'ctwpml_password_browser';
    private const FLOW = 'ctwpml_password_flow';
    private static array $mail = [];
    public static function init(): void {
        if (self::is_page() && !defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
        foreach (['request','finish','status'] as $operation) foreach (['wp_ajax_','wp_ajax_nopriv_'] as $hook)
            add_action($hook.'ctwpml_password_'.$operation,[__CLASS__,$operation]);
        add_action('wp_enqueue_scripts',[__CLASS__,'assets'],115);
        // WordPress prints footer scripts at priority 20; render their target first.
        add_action('wp_footer',[__CLASS__,'dialog'],19);
        add_action('template_redirect',[__CLASS__,'page'],0);
    }
    public static function is_page(): bool { return isset($_GET['ctwpml_password']) && $_GET['ctwpml_password']==='reset'; }
    private static function token(): string { return bin2hex(random_bytes(32)); }
    private static function clean_cookie(string $name): string {
        $value=$_COOKIE[$name]??'';
        return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)?$value:'';
    }
    private static function cookie(string $name,string $value,int $ttl=3600): void {
        if (headers_sent()) return;
        setcookie($name,$value,['expires'=>time()+$ttl,'path'=>defined('COOKIEPATH')&&COOKIEPATH?COOKIEPATH:'/',
            'secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
        $_COOKIE[$name]=$value;
    }
    private static function flow_key(string $flow): string { return 'ctwpml_password_'.hash('sha256',$flow); }
    private static function binding(string $browser): string { return hash_hmac('sha256',$browser,wp_salt('auth')); }
    private static function origin_guard(): void {
        $origin=$_SERVER['HTTP_ORIGIN']??'';
        $normalize=static function($url) {
            if (!is_string($url)) return '';
            $parts=wp_parse_url($url);
            return is_array($parts)&&isset($parts['scheme'],$parts['host'])?strtolower($parts['scheme'].'://'.$parts['host']).':'.($parts['port']??($parts['scheme']==='https'?443:80)):'';
        };
        if ($origin && !in_array($normalize($origin),[$normalize(home_url('/')),$normalize(site_url('/'))],true)) wp_send_json_error(['message'=>'Origem inválida.'],403);
    }
    private static function guard(string $action): void {
        nocache_headers();self::origin_guard();
        $error=ctwpml_auth_request_guard($action);
        if (is_wp_error($error)) {
            CTWPML_Auth_Flow::event('RESET_REJECTED',['reason'=>$error->get_error_code()],null,false);
            wp_send_json_error(['message'=>$error->get_error_message(),'code'=>$error->get_error_code()],403);
        }
    }
    public static function request(): void {
        self::guard('ctwpml_password_request');
        $email=is_string($_POST['email']??null)?sanitize_email(wp_unslash($_POST['email'])):'';
        if (!$email||!is_email($email)) wp_send_json_error(['message'=>'Confira seu e-mail.'],400);
        CTWPML_Auth_Flow::event('RESET_REQUEST', ['authMethod'=>'reset']);
        // Cooldown per address is private and returns the same public answer for unknown accounts.
        $cooldown='ctwpml_reset_wait_'.hash_hmac('sha256',strtolower($email),wp_salt('nonce'));
        $answer=['message'=>'Se houver uma conta com este e-mail, você receberá um link para definir sua senha. Seu preenchimento continua salvo.'];
        if (get_transient($cooldown)) { CTWPML_Auth_Flow::event('RESET_MAIL_RESULT',['reason'=>'cooldown']);wp_send_json_success($answer); }
        set_transient($cooldown,1,60);
        $user=get_user_by('email',$email);$flow=self::token();$browser=self::clean_cookie(self::BROWSER)?:self::token();
        self::cookie(self::BROWSER,$browser);self::cookie(self::FLOW,$flow);
        $status_nonce=self::token();
        $record=['user'=>$user?(int)$user->ID:0,'browser'=>self::binding($browser),'status_nonce'=>hash('sha256',$status_nonce),'at'=>time(),
            'context'=>CTWPML_Auth_Flow::context(),'status'=>'waiting'];
        set_transient(self::flow_key($flow),$record,3600);
        self::$mail=['flow'=>$flow,'user'=>$record['user']];
        add_filter('retrieve_password_message',[__CLASS__,'mail_message'],99,4);
        try { $result=retrieve_password($email); }
        catch (Throwable $error) { $result=new WP_Error('mail_unavailable'); }
        finally { remove_filter('retrieve_password_message',[__CLASS__,'mail_message'],99);self::$mail=[]; }
        CTWPML_Auth_Flow::event('RESET_MAIL_RESULT',['reason'=>is_wp_error($result)?'not_sent':'sent'],null,!is_wp_error($result));
        wp_send_json_success($answer+['statusNonce'=>$status_nonce]);
    }
    public static function mail_message($message,$key,$login,$user) {
        if (!self::$mail || !self::$mail['user'] || (int)$user->ID!==self::$mail['user']) return $message;
        $url=add_query_arg(['ctwpml_password'=>'reset','ctwpml_reset_key'=>$key,'ctwpml_reset_login'=>$login,'ctwpml_reset_flow'=>self::$mail['flow']],wc_get_checkout_url());
        // Only replace the native reset URL in this request; keep branding, translations and mail hooks.
        $original=network_site_url('wp-login.php?action=rp&key='.$key.'&login='.rawurlencode($login),'login');
        if (strpos($message,$original)!==false) return str_replace($original,esc_url_raw($url),$message);
        // Mail plugins may change the URL; append a clearly scoped link rather than remove their content.
        return $message."\n\nDefina sua senha e retome sua compra:\n".esc_url_raw($url)."\n";
    }
    private static function pack(array $data): string {
        $payload=rtrim(strtr(base64_encode(wp_json_encode($data)),'+/','-_'),'=');
        return $payload.'.'.hash_hmac('sha256',$payload,wp_salt('auth'));
    }
    private static function unpack(): array {
        $raw=$_COOKIE[self::COOKIE]??'';
        if (!is_string($raw)||strlen($raw)>4096) return [];
        $parts=explode('.',$raw);
        if (count($parts)!==2||!hash_equals(hash_hmac('sha256',$parts[0],wp_salt('auth')),$parts[1])) return [];
        $data=json_decode((string)base64_decode(strtr($parts[0],'-_','+/'),true),true);
        $at=is_array($data)?(int)($data['at']??0):0;
        return $at>0&&$at<=time()&&time()-$at<1800?$data:[];
    }
    public static function capture_context(): array {
        $data=self::unpack();
        if (empty($data['key'])||empty($data['login'])||is_wp_error(check_password_reset_key($data['key'],$data['login']))) return [];
        $record=get_transient(self::flow_key((string)($data['flow']??'')));
        return is_array($record)?array_intersect_key((array)($record['context']??[]),array_flip(['trace','proof'])):[];
    }
    public static function page(): void {
        if (!self::is_page() || !function_exists('wc_get_checkout_url')) return;
        nocache_headers();header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
        if (isset($_GET['ctwpml_reset_key'])) {
            $key=is_string($_GET['ctwpml_reset_key'])?wp_unslash($_GET['ctwpml_reset_key']):'';
            $login=is_string($_GET['ctwpml_reset_login']??null)?wp_unslash($_GET['ctwpml_reset_login']):'';
            $flow=is_string($_GET['ctwpml_reset_flow']??null)?$_GET['ctwpml_reset_flow']:'';
            $record=preg_match('/^[a-f0-9]{64}$/D',$flow)?get_transient(self::flow_key($flow)):false;
            $user=check_password_reset_key($key,$login);
            $valid=!is_wp_error($user)&&is_array($record)&&(int)$record['user']===(int)$user->ID;
            $context=is_array($record)?($record['context']??[]):[];
            CTWPML_Auth_Flow::event('RESET_LINK_RESULT',['reason'=>$valid?'valid':'expired_or_invalid'],$context,$valid);
            self::cookie(self::COOKIE,self::pack($valid?['key'=>$key,'login'=>$login,'flow'=>$flow,'at'=>time()]:['at'=>time()]));
            // Strip reset credentials before any theme/analytics resource is rendered, as wp-login does.
            wp_safe_redirect(add_query_arg('ctwpml_password','reset',wc_get_checkout_url()));exit;
        }
        $data=self::unpack();$valid=false;
        if (!empty($data['key'])&&!empty($data['login'])) $valid=!is_wp_error(check_password_reset_key($data['key'],$data['login']));
        self::assets(true);
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="referrer" content="no-referrer"><title>Definir senha · '.esc_html(get_bloginfo('name')).'</title>';
        wp_head();echo '</head><body class="ctwpml-password-document"><main class="ctwpml-password-page"><section class="ctwpml-password-card"><h1>'.($valid?'Defina sua nova senha':'Vamos recuperar seu acesso').'</h1>';
        if ($valid) echo '<p>Depois, você poderá continuar sua compra.</p><form data-password-finish><label>Nova senha<input name="password" type="password" autocomplete="new-password" required minlength="8" maxlength="4096"></label><label>Repita a nova senha<input name="confirm" type="password" autocomplete="new-password" required minlength="8" maxlength="4096"></label><button type="submit">Salvar senha e continuar</button></form>';
        else echo '<p>O link expirou, já foi utilizado ou não é válido. Peça um novo link.</p><button type="button" data-ctwpml-password-recovery>Enviar novo link</button>';
        echo '<p role="status" data-password-feedback></p><a href="'.esc_url(wc_get_checkout_url()).'">Voltar à compra</a></section></main>';self::dialog(true);wp_footer();echo '</body></html>';exit;
    }
    public static function finish(): void {
        self::guard('ctwpml_password_finish');$data=self::unpack();
        $flow=(string)($data['flow']??'');$record=$flow?get_transient(self::flow_key($flow)):false;
        $context=is_array($record)?($record['context']??[]):[];
        CTWPML_Auth_Flow::event('RESET_SAVE_START',[], $context);
        $password=is_string($_POST['password']??null)?wp_unslash($_POST['password']):'';
        $confirm=is_string($_POST['confirm']??null)?wp_unslash($_POST['confirm']):'';
        if (strlen($password)<8||strlen($password)>4096||$password!==$confirm) {
            CTWPML_Auth_Flow::event('RESET_SAVE_REJECTED',['reason'=>'password_shape'],$context,false);
            wp_send_json_error(['message'=>'Use pelo menos 8 caracteres e repita a mesma senha.'],400);
        }
        // Serialize reset attempts for this flow; recheck the native key while holding the lock.
        global $wpdb;$lock='ctwpml_reset_'.substr(hash('sha256',$flow),0,32);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1) wp_send_json_error(['message'=>'Aguarde a conclusão da tentativa anterior.'],409);
        $error=null;$logged=false;$same=false;$reset_done=false;
        try {
            $user=check_password_reset_key((string)($data['key']??''),(string)($data['login']??''));
            if (!$record||is_wp_error($user)||(int)$record['user']!==(int)$user->ID||($record['status']??'')!=='waiting') $error='O link expirou ou já foi utilizado. Peça um novo link.';
            elseif (is_user_logged_in() && get_current_user_id()!==(int)$user->ID) $error='Saia da outra conta antes de redefinir esta senha.';
            else {
                // Keep the native hook contract used by password-policy integrations.
                $_POST['pass1']=$password;$_POST['pass2']=$confirm;
                $errors=new WP_Error();do_action('validate_password_reset',$errors,$user);
                if ($errors->has_errors()) $error='Não foi possível aceitar essa senha. Confira as regras da sua conta.';
                else {
                    $same=self::clean_cookie(self::BROWSER)!==''&&hash_equals($record['browser'],self::binding(self::clean_cookie(self::BROWSER)));
                    if (function_exists('ctwpml_preserve_auth_coupons')) ctwpml_preserve_auth_coupons();
                    reset_password($user,$password);
                    $reset_done=true;
                    $record['status']='done';set_transient(self::flow_key($flow),$record,900);
                    self::cookie(self::COOKIE,'',-3600);
                    // Reuse native sign-on/policies. A refused sign-on never becomes a fabricated session.
                    $signed=wp_signon(['user_login'=>$user->user_login,'user_password'=>$password,'remember'=>true],is_ssl());
                    $logged=!is_wp_error($signed)&&(int)$signed->ID===(int)$user->ID;
                    if ($logged) wp_set_current_user((int)$user->ID);
                    if ($logged&&$same&&function_exists('ctwpml_migrate_guest_data_to_user')) ctwpml_migrate_guest_data_to_user((int)$user->ID);
                }
            }
        } catch (Throwable $failure) {
            $logged=false;
            if (!$reset_done) $error='Não foi possível concluir agora. Tente novamente ou solicite outro link.';
            CTWPML_Auth_Flow::event('RESET_HANDLER_ERROR',['reason'=>'native_handler_failed'],$context,false);
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
        if ($error) { CTWPML_Auth_Flow::event('RESET_SAVE_REJECTED',['reason'=>'invalid_reset'],$context,false);wp_send_json_error(['message'=>$error],400); }
        CTWPML_Auth_Flow::event('RESET_SAVE_RESULT',['isLoggedIn'=>$logged,'sameBrowser'=>$same],$context);
        wp_send_json_success(['loggedIn'=>$logged,'sameBrowser'=>$same,'redirect'=>add_query_arg('ctwpml_session_refresh',time(),wc_get_checkout_url()),
            'message'=>$logged?'Senha salva. Retomando sua compra…':'Senha salva. Entre com sua nova senha para continuar.']);
    }
    public static function status(): void {
        nocache_headers();self::origin_guard();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_send_json_error(['message'=>'Método inválido.'],405);
        $flow=self::clean_cookie(self::FLOW);$browser=self::clean_cookie(self::BROWSER);
        $record=$flow&&$browser?get_transient(self::flow_key($flow)):false;
        $nonce=$_POST['status_nonce']??'';
        if (!is_string($nonce)||!is_array($record)||!hash_equals($record['status_nonce']??'',hash('sha256',$nonce))) wp_send_json_error(['message'=>'Abra a recuperação novamente para conferir.'],403);
        $bucket='ctwpml_reset_status_'.hash('sha256',$flow.'|'.floor(time()/60));$count=(int)get_transient($bucket);
        if ($count>=30) wp_send_json_error(['message'=>'Aguarde um minuto para conferir novamente.'],429);
        set_transient($bucket,$count+1,60);
        $done=is_array($record)&&hash_equals($record['browser'],self::binding($browser))&&($record['status']??'')==='done'&&is_user_logged_in()&&(int)$record['user']===get_current_user_id();
        if ($done && empty($record['observed'])) { CTWPML_Auth_Flow::event('RESET_RESUME_READY',['isLoggedIn'=>true],$record['context']??[]);$record['observed']=true;set_transient(self::flow_key($flow),$record,900); }
        wp_send_json_success(['ready'=>$done]);
    }
    public static function assets(bool $force=false): void {
        if ($force!==true && (!ctwpml_is_checkout_ui_request()||ctwpml_is_visual_editor())) return;
        wp_enqueue_style('ctwpml-password',CHECKOUT_TABS_WP_ML_URL.'assets/css/password-recovery.css',[],checkout_tabs_wp_ml_get_version());
        wp_enqueue_script('ctwpml-password',CHECKOUT_TABS_WP_ML_URL.'assets/js/password-recovery.js',[],checkout_tabs_wp_ml_get_version(),true);
        wp_localize_script('ctwpml-password','ctwpmlPasswordConfig',['ajax'=>admin_url('admin-ajax.php'),'checkout'=>wc_get_checkout_url(),
            'requestNonce'=>wp_create_nonce('ctwpml_password_request'),'finishNonce'=>wp_create_nonce('ctwpml_password_finish'),'resetPage'=>self::is_page()]);
    }
    public static function dialog(bool $force=false): void {
        if ($force!==true && (!ctwpml_is_checkout_ui_request()||ctwpml_is_visual_editor())) return;
        echo '<dialog id="ctwpml-password-dialog" class="ctwpml-password-card" aria-labelledby="ctwpml-password-title"><h2 id="ctwpml-password-title">Recupere sua senha</h2><p>Enviaremos um link para você definir uma nova senha e continuar sua compra.</p><form data-password-request><label>Seu e-mail<input type="email" name="email" autocomplete="email" required maxlength="254"></label><button type="submit">Enviar link de recuperação</button></form><p data-password-feedback role="status"></p><button type="button" class="ctwpml-password-secondary" data-password-check hidden>Já defini minha senha</button><button type="button" class="ctwpml-password-secondary" data-password-close>Voltar à compra</button></dialog>';
    }
}
CTWPML_Password_Recovery::init();
