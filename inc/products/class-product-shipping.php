<?php
if (!defined('ABSPATH')) exit;
require_once dirname(__DIR__).'/geolocation/cep-service.php';

/** Regional product estimates. Never writes WC customer, shipping or cart state. */
final class CTWPML_Product_Shipping {
    public const TTL = 1800;

    public static function init(): void {
        add_action('wp_ajax_ctwpml_product_quote', [__CLASS__, 'ajax']);
        add_action('wp_ajax_nopriv_ctwpml_product_quote', [__CLASS__, 'ajax']);
    }

    /** Reuse the same short DB mutex pattern as dispatch controls; counters expire. */
    public static function limit(string $scope, int $maximum): bool {
        global $wpdb;
        $key='ctwpml_pq_'.substr(hash_hmac('sha256',$scope,wp_salt('nonce')),0,40);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)',$key))!==1) return false;
        try {
            $counter=get_transient($key);
            if (!is_array($counter)||($counter['until']??0)<=time()) $counter=['count'=>0,'until'=>time()+60];
            if ($counter['count'] >= $maximum) return false;
            $counter['count']++;
            set_transient($key,$counter,max(1,$counter['until']-time()));
            return true;
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key)); }
    }

    public static function guard(): void {
        // REMOTE_ADDR only: public forwarding headers are not trusted identities.
        if (!self::limit('cep:'.($_SERVER['REMOTE_ADDR']??'unknown'),12)||!self::limit('cep:global',120))
            throw new DomainException('Muitas consultas. Aguarde um minuto ou continue sem informar o CEP.',429);
    }

    public static function price($value): ?float {
        if (!is_scalar($value)||is_bool($value)) return null;
        $text=trim(str_replace(['R$',' '], '', (string)$value));
        if (str_contains($text,',')) $text=str_replace(',','.',str_replace('.','',$text));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,4})?$/D',$text)) return null;
        $number=(float)$text;
        // Matches the existing checkout's positive-price eligibility for these methods.
        return is_finite($number)&&$number>0&&$number<=100000 ? round($number,2) : null;
    }

    public static function methods($data, string $operation=''): array {
        if (is_array($data)&&isset($data['data'])) $data=$data['data'];
        if (is_array($data)&&isset($data[0])) $data=$data[0];
        if (!is_array($data)) throw new DomainException('Não foi possível consultar o frete agora.',502);
        $layers=isset($data['raw'])&&is_array($data['raw'])?[$data['raw'],$data]:[$data];
        $known=['motoboy_ch','sedex_ch','pacmini_ch','freteMotoboy','freteSedex','fretePACMini','preco_motoboy','preco_sedex','preco_pac','preco_pacmini','motoboy_pro','sedex_pro','pacmini_pro'];
        if (!array_filter($layers,static fn($layer)=>array_intersect($known,array_keys($layer)))) throw new DomainException('O serviço de frete retornou uma resposta incompleta. Tente novamente.',502);
        $result=[];
        foreach ([['motoboy','motoboy_ch','preco_motoboy','motoboy_pro','freteMotoboy','prazo_motoboy'],['sedex','sedex_ch','preco_sedex','sedex_pro','freteSedex','prazo_sedex'],['pacmini','pacmini_ch','preco_pac','pacmini_pro','fretePACMini','prazo_pacmini']] as [$id,$label,$price,$legacy,$nested,$deadline]) {
            $amount=null;$days='';$disabled=false;$present=false;$hasLabel=false;
            foreach($layers as $layer) {
                $entry=is_array($layer[$nested]??null)?$layer[$nested]:[];
                $disabled=$disabled||($entry['available']??true)===false;
                $hasLabel=$hasLabel||(is_scalar($layer[$label]??null)&&trim((string)$layer[$label])!=='');
                foreach([$layer[$price]??null,$entry['valor']??null,$layer[$legacy]??null,$id==='pacmini'?($layer['preco_pacmini']??null):null] as $candidate) {
                    $present=$present||($candidate!==null&&$candidate!=='');
                    if($amount===null)$amount=self::price($candidate);
                }
                foreach([$entry['prazo']??null,$layer[$deadline]??null,$id==='pacmini'?($layer['prazo_pac']??null):null]as $candidate) {
                    if($days===''&&is_scalar($candidate))$days=trim(wp_strip_all_tags((string)$candidate));
                }
            }
            $reason=$disabled?'unavailable':($amount===null?($present?'invalid_price':'absent'):'accepted');
            self::record(['name'=>'METHOD_NORMALIZED','operation'=>$operation,'source'=>'server','method'=>$id,'reason'=>$reason,'label_present'=>$hasLabel,'price_present'=>$present]);
            if ($reason!=='accepted') continue;
            // Motoboy minutes are measured from the query, not dispatch. Never publish them.
            $days=$id==='motoboy'?'':$days;
            $days=is_scalar($days)?trim(wp_strip_all_tags((string)$days)):'';
            if (preg_match('/^\d+$/D',$days)) $days.=(int)$days===1?' dia útil':' dias úteis';
            preg_match('/^.{0,60}/us',$days,$short);
            $result[]=['id'=>$id,'label'=>$id==='motoboy'?'Flash':($id==='sedex'?'Sedex':'PAC Mini'),'price'=>$amount,'deadline'=>$short[0]??''];
        }
        return $result;
    }

    public static function dispatch(): array {
        if (!function_exists('ctwpml_next_dispatch')) return ['today'=>false,'next_at'=>0,'label'=>'Horário de envio a confirmar','refresh_at'=>time()+60];
        $now=current_datetime();$next=ctwpml_next_dispatch($now);
        $today=$next&&$next->format('Y-m-d')===$now->format('Y-m-d');
        $day=$today?'hoje':($next&&$next->format('Y-m-d')===$now->modify('tomorrow')->format('Y-m-d')?'amanhã':($next?$next->format('d/m'):''));
        $notice=function_exists('ctwpml_dispatch_notice')?ctwpml_dispatch_notice():[];
        return ['today'=>(bool)$today,'next_at'=>$next?$next->getTimestamp():0,'label'=>$next?$day.', às '.$next->format('H:i'):'Horário de envio a confirmar','refresh_at'=>time()+max(5,(int)($notice['dispatch_refresh_after']??60))];
    }

    public static function quote(string $cep, string $operation=''): array {
        if (!preg_match('/^\d{8}$/D',$cep)) throw new DomainException('Informe um CEP com 8 dígitos.',422);
        $url=checkout_tabs_wp_ml_get_webhook_url();
        $key='ctwpml_pq_cache_'.substr(hash_hmac('sha256',$cep.'|'.$url.'|v2',wp_salt('nonce')),0,40);
        $cached=get_transient($key);
        if (is_array($cached)&&($cached['expires_at']??0)>time()) return array_merge($cached,['cache'=>'server','now'=>time(),'dispatch'=>self::dispatch()]);
        $started=microtime(true);
        // Common transport preserves the established CEP webhook payload and error handling.
        $data=checkout_tabs_wp_ml_request_cep(['cep'=>$cep,'event'=>'cep','version'=>'1.0']);
        if (is_wp_error($data)) throw new DomainException($data->get_error_message(),(int)($data->get_error_data()['status']??502));
        $cached=['methods'=>self::methods($data,$operation),'expires_at'=>time()+self::TTL];
        set_transient($key,$cached,self::TTL);
        return array_merge($cached,['cache'=>'provider','duration'=>(int)round((microtime(true)-$started)*1000),'now'=>time(),'dispatch'=>self::dispatch()]);
    }

    public static function record(array $event): void {
        if (!function_exists('ctwpml_write_isolated_debug_log')) return;
        $safe=['serverVersion'=>checkout_tabs_wp_ml_get_version()];
        $names=['REQUEST_START','REQUEST_RESULT','REQUEST_FAILED','METHOD_NORMALIZED','MODAL_OPEN','MODAL_DISMISSED','INPUT_INVALID','CACHE_HIT','CACHE_EXPIRED','REQUEST_TIMEOUT','REQUEST_CANCELLED','FLASH_SHOWN','DISPATCH_REFRESH','DISPATCH_UNKNOWN','PAGE_EXIT'];
        if (!in_array($event['name']??null,$names,true)) return;
        $safe['name']=$event['name'];
        if(is_string($event['operation']??null)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$event['operation']))$safe['operation']=$event['operation'];
        if(is_string($event['version']??null)&&preg_match('/^\d+\.\d+\.\d+$/D',$event['version']))$safe['version']=$event['version'];
        if(in_array($event['result']??null,['provider','server','browser'],true))$safe['result']=$event['result'];
        if(in_array($event['source']??null,['browser','server'],true))$safe['source']=$event['source'];
        if(in_array($event['method']??null,['motoboy','sedex','pacmini'],true))$safe['method']=$event['method'];
        if(in_array($event['reason']??null,['accepted','unavailable','invalid_price','absent'],true))$safe['reason']=$event['reason'];
        foreach(['label_present','price_present']as $key)if(is_bool($event[$key]??null))$safe[$key]=$event[$key];
        foreach (['duration','count','sequence','status'] as $key) if (isset($event[$key])&&is_numeric($event[$key])) $safe[$key]=max(0,min(86400000,(int)$event[$key]));
        try { ctwpml_write_isolated_debug_log('info','PRODUCT_QUOTE '.wp_json_encode($safe)); } catch (Throwable $e) { /* Diagnostics never block product browsing. */ }
    }

    public static function ajax(): void {
        nocache_headers();$operation=is_string($_POST['operation']??null)?wp_unslash($_POST['operation']):'';
        try {
            if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!check_ajax_referer('ctwpml_product_quote','nonce',false)) throw new DomainException('Atualize a página para consultar o frete.',403);
            $origin=$_SERVER['HTTP_ORIGIN']??'';
            if ($origin && wp_parse_url($origin,PHP_URL_HOST)!==wp_parse_url(home_url('/'),PHP_URL_HOST)) throw new DomainException('Solicitação inválida.',403);
            if (($_POST['command']??'quote')==='events') {
                $raw=$_POST['events']??'';
                if (!is_string($raw)||strlen($raw)>8000||!self::limit('events:'.($_SERVER['REMOTE_ADDR']??'unknown'),60)) throw new DomainException('Aguarde para enviar o diagnóstico.',429);
                $events=json_decode(wp_unslash($raw),true);
                foreach (array_slice(is_array($events)?$events:[],0,15) as $event) if (is_array($event)) self::record(array_merge($event,['operation'=>$operation,'source'=>'browser']));
                $data=['recorded'=>true];
            } else {
                $id=$_POST['product']??'';$cep=$_POST['cep']??'';
                if (!is_string($id)||!preg_match('/^[1-9]\d{0,9}$/D',$id)||!is_string($cep)) throw new DomainException('Solicitação inválida.',422);
                $p=wc_get_product((int)$id);$c=CTWPML_Grammage::config($p);
                if (!$p||!$p->is_type('grouped')||!$c['enabled']||!$c['shipping_preview']||($p->get_status()!=='publish'&&!current_user_can('edit_post',$p->get_id()))) throw new DomainException('A consulta não está disponível para este produto.',404);
                if (($_POST['command']??'quote')==='dispatch') {
                    if(!self::limit('schedule:'.($_SERVER['REMOTE_ADDR']??'unknown'),60)) throw new DomainException('Aguarde para consultar novamente.',429);
                    $data=['dispatch'=>self::dispatch(),'now'=>time()];
                } else {
                    self::record(['name'=>'REQUEST_START','operation'=>$operation,'source'=>'server']);
                    $data=self::quote(wp_unslash($cep),$operation);
                    self::record(['name'=>'REQUEST_RESULT','operation'=>$operation,'source'=>'server','result'=>$data['cache'],'count'=>count($data['methods']),'duration'=>$data['duration']??0]);
                }
            }
        } catch (DomainException $e) {
            $status=$e->getCode()?:502;
            self::record(['name'=>'REQUEST_FAILED','operation'=>$operation,'source'=>'server','status'=>$status]);
            if ($status===429&&!headers_sent()) header('Retry-After: 60');
            wp_send_json_error(['message'=>$e->getMessage(),'retry_after'=>$status===429?60:0],$status);
        } catch (Throwable $e) { self::record(['name'=>'REQUEST_FAILED','operation'=>$operation,'source'=>'server','status'=>503]);wp_send_json_error(['message'=>'Não foi possível consultar agora. Você pode continuar sem informar o CEP.'],503); }
        wp_send_json_success($data);
    }
}
CTWPML_Product_Shipping::init();
