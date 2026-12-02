<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/password-purchase.php';

/** Native recovery in the checkout. No password persistence; reset key only in a signed HttpOnly cookie. */
final class CTWPML_Password_Recovery {
    private const RESEND_SECONDS = 25;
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
        add_action('login_init',[__CLASS__,'bridge_native_link'],0);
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
    private static function checkout_matches(int $user): bool {
        $expected=function_exists('WC')&&WC()->session?(int)WC()->session->get('ctwpml_pk_expected_user',0):0;
        return $expected===0||$expected===$user;
    }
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
            $limited=$error->get_error_code()==='rate_limited';
            wp_send_json_error(['message'=>$error->get_error_message(),'code'=>$error->get_error_code(),'retryAfter'=>$limited?60:0],$limited?429:403);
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
        $browser=self::clean_cookie(self::BROWSER)?:self::token();self::cookie(self::BROWSER,$browser);
        $attempt_key=$cooldown.'_'.hash('sha256',$browser);$attempts=(int)get_transient($attempt_key);
        $until=(int)get_transient($cooldown);
        if ($until>time()) { CTWPML_Auth_Flow::event('RESET_MAIL_RESULT',['reason'=>'cooldown','attempt'=>$attempts]);wp_send_json_success($answer+['attempt'=>$attempts,'retryAfter'=>min(60,$until-time())]); }
        $attempts++;$wait=$attempts===1?self::RESEND_SECONDS:($attempts===2?35:($attempts===3?45:60));
        set_transient($attempt_key,$attempts,900);set_transient($cooldown,time()+$wait,$wait);
        $user=get_user_by('email',$email);
        $flow=self::clean_cookie(self::FLOW);$previous=$flow?get_transient(self::flow_key($flow)):false;
        $reuse=$user&&is_array($previous)&&(int)$previous['user']===(int)$user->ID&&($previous['status']??'')==='waiting'&&hash_equals($previous['browser'],self::binding($browser));
        if (!$reuse) $flow=self::token();
        self::cookie(self::BROWSER,$browser);self::cookie(self::FLOW,$flow);
        $status_nonce=self::token();
        $watchers=$reuse?(array)($previous['watchers']??[$previous['status_nonce']]):[];
        $watchers[]=hash('sha256',$status_nonce);
        $record=['user'=>$user?(int)$user->ID:0,'browser'=>self::binding($browser),'status_nonce'=>hash('sha256',$status_nonce),'watchers'=>array_slice($watchers,-5),'at'=>time(),
            'context'=>CTWPML_Auth_Flow::context(),'status'=>'waiting'];
        set_transient(self::flow_key($flow),$record,3600);
        CTWPML_Password_Purchase::forget();
        CTWPML_Password_Purchase::capture($flow,(int)$record['user'],$email);
        self::$mail=['flow'=>$flow,'user'=>$record['user'],'transport'=>'not_observed','mailTransport'=>'unknown'];
        add_filter('retrieve_password_message',[__CLASS__,'mail_message'],PHP_INT_MAX,4);
        add_filter('retrieve_password_notification_email',[__CLASS__,'notification_email'],PHP_INT_MAX,4);
        add_filter('send_retrieve_password_email',[__CLASS__,'mail_policy'],PHP_INT_MAX,3);
        add_filter('pre_wp_mail',[__CLASS__,'mail_shortcircuit'],PHP_INT_MAX,2);
        add_action('wp_mail_succeeded',[__CLASS__,'mail_accepted']);
        add_action('wp_mail_failed',[__CLASS__,'mail_failed']);
        add_action('phpmailer_init',[__CLASS__,'mail_transport'],PHP_INT_MAX);
        $mailStarted=hrtime(true);
        try { $result=retrieve_password($email); }
        catch (Throwable $error) { $result=new WP_Error('mail_unavailable'); }
        finally {
            $mail=self::$mail;
            remove_filter('retrieve_password_message',[__CLASS__,'mail_message'],PHP_INT_MAX);
            remove_filter('retrieve_password_notification_email',[__CLASS__,'notification_email'],PHP_INT_MAX);
            remove_filter('send_retrieve_password_email',[__CLASS__,'mail_policy'],PHP_INT_MAX);
            remove_filter('pre_wp_mail',[__CLASS__,'mail_shortcircuit'],PHP_INT_MAX);
            remove_action('wp_mail_succeeded',[__CLASS__,'mail_accepted']);remove_action('wp_mail_failed',[__CLASS__,'mail_failed']);remove_action('phpmailer_init',[__CLASS__,'mail_transport'],PHP_INT_MAX);self::$mail=[];
        }
        $reason=$mail['transport']!=='not_observed'?$mail['transport']:(is_wp_error($result)?'request_failed':(($mail['allowed']??true)===false?'suppressed_by_policy':(!empty($mail['message_empty'])?'message_suppressed':'request_completed')));
        CTWPML_Auth_Flow::event('RESET_MAIL_RESULT',['reason'=>$reason,'result'=>$reuse?'resend':'first_request','mailTransport'=>$mail['mailTransport'],
            'attempt'=>$attempts,'duration'=>(int)round((hrtime(true)-$mailStarted)/1000000)],null,!is_wp_error($result));
        wp_send_json_success($answer+['statusNonce'=>$status_nonce,'attempt'=>$attempts,'retryAfter'=>$wait]);
    }
    public static function mail_policy($send,$login,$user) {
        if ((int)($user->ID??0)===(int)(self::$mail['user']??0)) self::$mail['allowed']=(bool)$send;
        return $send;
    }
    private static function own_mail($data): bool {
        return !empty(self::$mail['flow'])&&is_array($data)&&is_string($data['message']??null)&&strpos($data['message'],self::$mail['flow'])!==false;
    }
    public static function mail_transport($mailer): void {
        // Observe only this reset message. Never log host, recipient, credentials or message content.
        if(!is_object($mailer)||!self::own_mail(['message'=>$mailer->Body??null]))return;
        $method=$mailer->Mailer??'';
        self::$mail['mailTransport']=in_array($method,['smtp','mail','sendmail','qmail'],true)?$method:'unknown';
    }
    public static function mail_shortcircuit($result,$data) {
        if ($result!==null&&self::own_mail($data)) self::$mail['transport']=$result===true?'delegated_accepted':($result===false?'delegated_failed':'delegated_unknown');
        return $result;
    }
    public static function mail_accepted($data): void { if (self::own_mail($data)) self::$mail['transport']='transport_accepted'; }
    public static function mail_failed($error): void {
        if (is_wp_error($error)&&method_exists($error,'get_error_data')&&self::own_mail($error->get_error_data())) self::$mail['transport']='transport_failed';
    }
    public static function notification_email($data,$key,$login,$user) {
        if (is_array($data)&&isset($data['message'])) $data['message']=self::mail_message($data['message'],$key,$login,$user);
        return $data;
    }
    public static function mail_message($message,$key,$login,$user) {
        if (!self::$mail || !self::$mail['user'] || (int)$user->ID!==self::$mail['user']) return $message;
        if (!is_string($message)||$message==='') { self::$mail['message_empty']=true;return $message; }
        $url=add_query_arg(['ctwpml_password'=>'reset','ctwpml_reset_key'=>$key,'ctwpml_reset_login'=>$login,'ctwpml_reset_flow'=>self::$mail['flow']],wc_get_checkout_url());
        $native=wp_parse_url(network_site_url('wp-login.php','login'));$replaced=false;
        // Compare the actual URL/query, not a particular parameter order. Core includes wp_lang.
        $message=preg_replace_callback('~https?://[^\s<>"\']+~',static function($match)use($native,$url,$key,$login,&$replaced){
            $parts=wp_parse_url(html_entity_decode($match[0],ENT_QUOTES,'UTF-8'));$query=[];
            if (!is_array($parts)) return $match[0];
            parse_str($parts['query']??'',$query);
            if (strtolower($parts['host']??'')!==strtolower($native['host']??'')||($parts['path']??'')!==($native['path']??'')||
                !in_array($query['action']??'',['rp','resetpass'],true)||($query['key']??null)!==$key||($query['login']??null)!==$login) return $match[0];
            $replaced=true;return strpos($match[0],'&amp;')!==false?htmlspecialchars($url,ENT_QUOTES,'UTF-8'):esc_url_raw($url);
        },$message);
        if ($replaced) CTWPML_Auth_Flow::event('RESET_MAIL_LINK_BUILT',['reason'=>'checkout_link']);
        if ($replaced||strpos($message,'ctwpml_reset_flow=')!==false) return $message;
        return $message."\n\nDefina sua senha e retome sua compra:\n".esc_url_raw($url)."\n";
    }
    public static function bridge_native_link(): void {
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='GET'||!in_array($_GET['action']??'',['rp','resetpass'],true)) return;
        $flow=self::clean_cookie(self::FLOW);$record=$flow?get_transient(self::flow_key($flow)):false;
        $key=is_string($_GET['key']??null)?wp_unslash($_GET['key']):'';$login=is_string($_GET['login']??null)?wp_unslash($_GET['login']):'';
        if (!$record||($record['status']??'')!=='waiting'||!self::clean_cookie(self::BROWSER)||!hash_equals($record['browser'],self::binding(self::clean_cookie(self::BROWSER)))) return;
        $user=check_password_reset_key($key,$login);
        if (is_wp_error($user)||(int)$user->ID!==(int)$record['user']) return;
        CTWPML_Password_Purchase::forget();
        nocache_headers();header('Referrer-Policy: no-referrer');
        CTWPML_Auth_Flow::event('RESET_NATIVE_BRIDGED',['navigation'=>'checkout'],$record['context']??[]);
        self::cookie(self::COOKIE,self::pack(['key'=>$key,'login'=>$login,'flow'=>$flow,'at'=>time()]));
        wp_safe_redirect(add_query_arg('ctwpml_password','reset',wc_get_checkout_url()));exit;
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
        $handoff=CTWPML_Password_Purchase::context();if ($handoff) return $handoff;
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
            if ($valid) CTWPML_Password_Purchase::forget();
            $context=is_array($record)?($record['context']??[]):[];
            CTWPML_Auth_Flow::event('RESET_LINK_RESULT',['reason'=>$valid?'valid':'expired_or_invalid'],$context,$valid);
            self::cookie(self::COOKIE,self::pack($valid?['key'=>$key,'login'=>$login,'flow'=>$flow,'at'=>time()]:['at'=>time()]));
            // Strip reset credentials before any theme/analytics resource is rendered, as wp-login does.
            wp_safe_redirect(add_query_arg('ctwpml_password','reset',wc_get_checkout_url()));exit;
        }
        $handoff=CTWPML_Password_Purchase::available();
        $data=self::unpack();$valid=false;$reset_user=null;
        if (!empty($data['key'])&&!empty($data['login'])) { $candidate=check_password_reset_key($data['key'],$data['login']);$valid=!is_wp_error($candidate);if ($valid) $reset_user=$candidate; }
        self::assets(true);
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="referrer" content="no-referrer"><title>Definir senha · '.esc_html(get_bloginfo('name')).'</title>';
        $logo=esc_url_raw((string)get_option('ctwpml_thankyou_logo',''));$height=max(20,min(44,(int)get_option('ctwpml_logo_height',28)));
        wp_head();echo '</head><body class="ctwpml-password-document"><main class="ctwpml-password-page"><div class="ctwpml-password-shell"><header class="ctwpml-password-brand" style="--ctwpml-password-logo-height:'.$height.'px"><a href="'.esc_url(home_url('/')).'">'.($logo?'<img src="'.esc_url($logo).'" alt="'.esc_attr(get_bloginfo('name')).'" height="'.$height.'">':esc_html(get_bloginfo('name'))).'</a><span><img src="'.esc_url(CHECKOUT_TABS_WP_ML_URL.'assets/shield-lock.svg').'" width="18" height="18" alt=""> Compra segura</span></header><section class="ctwpml-password-card"><h1 data-password-title>'.($handoff?'Retomando sua compra':($valid?'Defina sua nova senha':'Vamos recuperar seu acesso')).'</h1>';
        if ($valid) echo '<p data-password-intro>Falta pouco para concluir sua compra. Seus dados continuam salvos na aba do checkout.</p><form data-password-finish><div class="ctwpml-password-fields" data-password-scroll>'.self::password_field('Nova senha','password','new-password','ctwpml-password-new').self::password_field('Repita a nova senha','confirm','new-password','ctwpml-password-confirm').'<p id="ctwpml-password-match-note" data-password-match role="status" hidden></p></div><div class="ctwpml-password-actions"><button type="submit">Salvar senha e continuar compra</button></div></form>';
        elseif ($handoff) echo '<p data-password-intro>Senha definida. Estamos recuperando sua compra e conferindo suas escolhas.</p><button type="button" data-password-resume>Tentar retomar a compra</button>';
        else echo '<p>O link expirou, já foi utilizado ou não é válido. Peça um novo link.</p><button type="button" data-ctwpml-password-recovery>Enviar novo link</button>';
        echo '<p role="status" data-password-feedback></p><div id="ctwpml-view-auth" hidden><form id="ctwpml-auth-form" data-ctwpml-auth-mode="login"><label>E-mail<input type="email" id="ctwpml-login-email" autocomplete="username" value="'.esc_attr($reset_user?(string)$reset_user->user_email:'').'" readonly required></label>'.self::password_field('Sua nova senha','login-password','current-password','ctwpml-login-password');
        if (ctwpml_recaptcha_enabled()) { $keys=ctwpml_recaptcha_keys();echo '<div id="ctwpml-recaptcha-container"><div id="g-recaptcha" data-sitekey="'.esc_attr($keys['site_key']).'"></div><button type="button" id="ctwpml-recaptcha-retry" hidden>Tentar carregar a verificação</button></div>'; }
        echo '<button type="submit" id="ctwpml-auth-submit">Entrar e concluir pedido</button><p id="ctwpml-auth-msg" role="alert"></p></form></div><a href="'.esc_url(wc_get_checkout_url()).'" data-password-return>Voltar à compra</a></section></div></main>';
        if ($handoff) echo self::processing_markup();
        self::dialog(true);wp_footer();echo '</body></html>';exit;
    }
    private static function processing_markup(): string {
        return '<div id="ctwpml-preparing-overlay" class="ctwpml-preparing-overlay is-visible is-auth-recovery" role="status" aria-live="polite" aria-busy="true"><div class="ctwpml-preparing-center"><div class="ctwpml-preparing-title">Recuperando sua compra…</div>'.
            '<div class="ctwpml-preparing-spinner" role="progressbar" aria-label="Etapas da compra concluídas" aria-valuemin="0" aria-valuemax="4" aria-valuenow="1" aria-valuetext="1 de 4 etapas concluídas. Recuperando suas escolhas." style="--ctwpml-energy-start:-18;--ctwpml-energy-end:-23">'.
            '<svg class="ctwpml-auth-meter" viewBox="0 0 88 88" aria-hidden="true"><g transform="rotate(-90 44 44)"><circle class="ctwpml-auth-track" cx="44" cy="44" r="36" pathLength="100"/><circle class="ctwpml-auth-fill" cx="44" cy="44" r="36" pathLength="100" style="stroke-dashoffset:75!important"/><circle class="ctwpml-auth-energy" cx="44" cy="44" r="36" pathLength="100"/></g><g class="ctwpml-auth-tip-position" style="transform:rotate(90deg)"><circle class="ctwpml-auth-tip" cx="44" cy="8" r="2.5"/></g></svg></div>'.
            '<div class="ctwpml-preparing-detail">Recuperando suas escolhas.</div></div></div><noscript><style>#ctwpml-preparing-overlay{display:none!important}</style></noscript>';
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
                    $record['status']='done';$record['resume_allowed']=self::checkout_matches((int)$user->ID);set_transient(self::flow_key($flow),$record,900);
                    self::cookie(self::COOKIE,'',-3600);
                    // Reuse native sign-on/policies. A refused sign-on never becomes a fabricated session.
                    $signed=wp_signon(['user_login'=>$user->user_login,'user_password'=>$password,'remember'=>true],is_ssl());
                    $logged=!is_wp_error($signed)&&(int)$signed->ID===(int)$user->ID;
                    if ($logged) wp_set_current_user((int)$user->ID);
                    if ($logged&&$same&&$record['resume_allowed']&&function_exists('ctwpml_migrate_guest_data_to_user')) ctwpml_migrate_guest_data_to_user((int)$user->ID);
                }
            }
        } catch (Throwable $failure) {
            $logged=false;
            if (!$reset_done) $error='Não foi possível concluir agora. Tente novamente ou solicite outro link.';
            CTWPML_Auth_Flow::event('RESET_HANDLER_ERROR',['reason'=>'native_handler_failed'],$context,false);
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
        if ($error) { CTWPML_Auth_Flow::event('RESET_SAVE_REJECTED',['reason'=>'invalid_reset'],$context,false);wp_send_json_error(['message'=>$error],400); }
        CTWPML_Auth_Flow::event('RESET_SAVE_RESULT',['isLoggedIn'=>$logged,'sameBrowser'=>$same],$context);
        $purchase=$reset_done&&!empty($record['resume_allowed'])&&CTWPML_Password_Purchase::verified($flow,(int)$record['user'],$same);
        if ($purchase) { $record['purchase_elsewhere']=true;set_transient(self::flow_key($flow),$record,900); }
        wp_send_json_success(['loggedIn'=>$logged,'sameBrowser'=>$same,'redirect'=>add_query_arg('ctwpml_session_refresh',time(),wc_get_checkout_url()),
            'purchasePending'=>$purchase,
            'message'=>$logged?'Senha salva. Retomando sua compra…':'Senha salva. Entre com sua nova senha para continuar.']);
    }
    public static function status(): void {
        nocache_headers();self::origin_guard();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_send_json_error(['message'=>'Método inválido.'],405);
        $flow=self::clean_cookie(self::FLOW);$browser=self::clean_cookie(self::BROWSER);
        $record=$flow&&$browser?get_transient(self::flow_key($flow)):false;
        $nonce=$_POST['status_nonce']??'';
        if (!is_string($nonce)||!is_array($record)||!in_array(hash('sha256',$nonce),(array)($record['watchers']??[$record['status_nonce']??'']),true)) wp_send_json_error(['message'=>'Abra a recuperação novamente para conferir.'],403);
        $bucket='ctwpml_reset_status_'.hash('sha256',$flow.'|'.floor(time()/60));$count=(int)get_transient($bucket);
        if ($count>=30) wp_send_json_error(['message'=>'Aguarde um minuto para conferir novamente.'],429);
        set_transient($bucket,$count+1,60);
        $matches=($record['status']??'')!=='done'||(self::checkout_matches((int)$record['user'])&&($record['resume_allowed']??true));
        $elsewhere=!empty($record['purchase_elsewhere'])||CTWPML_Password_Purchase::pending($flow);
        $done=!$elsewhere&&is_array($record)&&$matches&&hash_equals($record['browser'],self::binding($browser))&&($record['status']??'')==='done'&&is_user_logged_in()&&(int)$record['user']===get_current_user_id();
        if ($done && empty($record['observed'])) { CTWPML_Auth_Flow::event('RESET_RESUME_READY',['isLoggedIn'=>true],$record['context']??[]);$record['observed']=true;set_transient(self::flow_key($flow),$record,900); }
        $state=!$matches?'checkout_changed':($elsewhere?'resume_elsewhere':($done?'ready':(hash_equals($record['browser'],self::binding($browser))&&($record['status']??'')==='done'?'login_required':'waiting')));
        wp_send_json_success(['ready'=>$done,'state'=>$state]);
    }
    public static function assets(bool $force=false): void {
        if ($force!==true && (!ctwpml_is_checkout_ui_request()||ctwpml_is_visual_editor())) return;
        if (self::is_page()) {
            wp_enqueue_style('checkout-tabs-wp-ml-preparing-checkout',CHECKOUT_TABS_WP_ML_URL.'assets/css/preparing-checkout.css',[],checkout_tabs_wp_ml_get_version());
            wp_enqueue_script('checkout-tabs-wp-ml-preparing-checkout',CHECKOUT_TABS_WP_ML_URL.'assets/js/preparing-checkout.js',['jquery'],checkout_tabs_wp_ml_get_version(),true);
        }
        wp_enqueue_style('ctwpml-password',CHECKOUT_TABS_WP_ML_URL.'assets/css/password-recovery.css',[],checkout_tabs_wp_ml_get_version());
        wp_enqueue_style('ctwpml-email-domains',CHECKOUT_TABS_WP_ML_URL.'assets/css/email-domains.css',[],checkout_tabs_wp_ml_get_version());
        wp_enqueue_script('ctwpml-email-domains',CHECKOUT_TABS_WP_ML_URL.'assets/js/email-domains.js',[],checkout_tabs_wp_ml_get_version(),true);
        wp_enqueue_script('ctwpml-password',CHECKOUT_TABS_WP_ML_URL.'assets/js/password-recovery.js',self::is_page()?['checkout-tabs-wp-ml-preparing-checkout']:[],checkout_tabs_wp_ml_get_version(),true);
        wp_localize_script('ctwpml-password','ctwpmlPasswordConfig',['ajax'=>admin_url('admin-ajax.php'),'checkout'=>wc_get_checkout_url(),
            'requestNonce'=>wp_create_nonce('ctwpml_password_request'),'finishNonce'=>wp_create_nonce('ctwpml_password_finish'),'resetPage'=>self::is_page(),
            'purchaseReady'=>CTWPML_Password_Purchase::available(),'purchasePending'=>CTWPML_Password_Purchase::has_cookie(),
            'purchaseNonce'=>wp_create_nonce('ctwpml_password_purchase')]);
        if (self::is_page()) {
            wp_enqueue_script('checkout-tabs-wp-ml-auth',CHECKOUT_TABS_WP_ML_URL.'assets/js/login-auth-v2.js',['jquery'],checkout_tabs_wp_ml_get_version(),true);
            $keys=ctwpml_recaptcha_keys();
            wp_localize_script('checkout-tabs-wp-ml-auth','cc_params',['ajax_url'=>admin_url('admin-ajax.php'),'login_nonce'=>wp_create_nonce('ctwpml_login'),'recaptcha_enabled'=>ctwpml_recaptcha_enabled()?1:0,'recaptcha_site_key'=>$keys['site_key']]);
        }
    }
    private static function password_field(string $label,string $name,string $autocomplete,string $id): string {
        return '<label for="'.esc_attr($id).'">'.esc_html($label).'<span class="ctwpml-password-input"><input id="'.esc_attr($id).'" name="'.esc_attr($name).'" type="password" autocomplete="'.esc_attr($autocomplete).'" '.($name==='confirm'?'aria-describedby="ctwpml-password-match-note" ':'').'required '.($autocomplete==='new-password'?'minlength="8" ':'').'maxlength="4096"><button type="button" class="ctwpml-password-visibility" data-password-visibility aria-controls="'.esc_attr($id).'" aria-label="Mostrar senha" aria-pressed="false"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 4.5C7 4.5 2.7 7.6 1 12c1.7 4.4 6 7.5 11 7.5s9.3-3.1 11-7.5C21.3 7.6 17 4.5 12 4.5Zm0 12a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9Zm0-7.2a2.7 2.7 0 1 0 0 5.4 2.7 2.7 0 0 0 0-5.4Z"/></svg></button></span></label>';
    }
    public static function dialog(bool $force=false): void {
        if ($force!==true && (!ctwpml_is_checkout_ui_request()||ctwpml_is_visual_editor())) return;
        echo '<dialog id="ctwpml-password-dialog" class="ctwpml-password-card" aria-labelledby="ctwpml-password-title"><form data-password-request><div class="ctwpml-password-request-content" data-password-scroll><h2 id="ctwpml-password-title">Recupere sua senha</h2><p>Enviaremos um link para você definir uma nova senha e continuar sua compra.</p><label>Seu e-mail<input type="email" name="email" autocomplete="email" required maxlength="254"></label><p data-password-feedback role="status"></p></div><div class="ctwpml-password-actions"><button type="submit">Enviar link de recuperação</button><button type="button" class="ctwpml-password-secondary" data-password-check hidden>Já defini minha senha</button><button type="button" class="ctwpml-password-secondary" data-password-close>Voltar à compra</button></div></form></dialog>';
    }
}
CTWPML_Password_Recovery::init();
