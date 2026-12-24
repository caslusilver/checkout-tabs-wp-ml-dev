<?php
if (!defined('ABSPATH')) exit;

/** One order is the source of truth for the panel, Woo REST/webhooks and driver projection. */
final class PPWOO_Customer_Editor {
    private static $admin = [];
    private static $locks = [];
    private static $admin_before = [];
    public static function init(): void {
        add_action('wp_ajax_ppwoo_customer_edit', [__CLASS__, 'ajax']);
        add_filter('woocommerce_admin_billing_fields', [__CLASS__, 'admin_field'], 30, 3);
        add_action('woocommerce_admin_order_data_after_billing_address', [__CLASS__, 'admin_nonce']);
        add_action('woocommerce_process_shop_order_meta', [__CLASS__, 'admin_prepare'], 1);
        add_action('woocommerce_process_shop_order_meta', [__CLASS__, 'admin_done'], 99);
        add_action('woocommerce_before_order_object_save', static function ($order) {
            if ($order instanceof WC_Order && isset(self::$admin[$order->get_id()])) self::apply_phone($order,self::$admin[$order->get_id()]);
        }, 999);
        add_action('shutdown', static function () { foreach (array_keys(self::$locks) as $id) self::unlock($id); }, 99);
    }
    private static function order(int $id): WC_Order {
        if (!PPWOO_Security::can_manage_panel() || !current_user_can('edit_shop_order', $id)) throw new DomainException('Sem permissão para editar este pedido.', 403);
        $order = wc_get_order($id);
        if (!$order instanceof WC_Order || $order->get_type() !== 'shop_order') throw new DomainException('Pedido local indisponível.', 404);
        return $order;
    }
    private static function lock(int $id): void {
        global $wpdb;
        if (isset(self::$locks[$id])) return;
        $name = 'ppwoo_customer_' . substr(hash('sha256', $wpdb->prefix . ':' . $id), 0, 40);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $name)) !== 1) throw new DomainException('Pedido em edição. Aguarde e tente novamente.', 409);
        self::$locks[$id] = $name;
    }
    private static function unlock(int $id): void {
        global $wpdb;
        if (isset(self::$locks[$id])) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::$locks[$id])); unset(self::$locks[$id]); }
    }
    public static function snapshot(WC_Order $order): array {
        $billing = $order->get_address('billing'); $shipping = $order->get_address('shipping');
        $type = trim((string)($shipping['address_1'] ?? '')) !== '' ? 'shipping' : 'billing';
        $address = $type === 'shipping' ? $shipping : $billing;
        $phone = PPWOO_Utils::get_customer_phone_parts($order);
        $fields = ['first_name'=>(string)($billing['first_name']??''), 'last_name'=>(string)($billing['last_name']??''),
            'recipient_first_name'=>(string)($shipping['first_name']??$billing['first_name']??''), 'recipient_last_name'=>(string)($shipping['last_name']??$billing['last_name']??''),
            'dial_code'=>$phone['dial_code'], 'phone'=>$phone['national'], 'address_1'=>(string)($address['address_1']??''),
            'number'=>(string)$order->get_meta('_'.$type.'_number'), 'neighborhood'=>(string)$order->get_meta('_'.$type.'_neighborhood'),
            'city'=>(string)($address['city']??''), 'state'=>(string)($address['state']??''), 'complement'=>PPWOO_Utils::get_delivery_complement($order)];
        $revision = hash('sha256', wp_json_encode([$fields,$billing,$shipping,$order->get_billing_phone(),$order->get_meta('_billing_cellphone')]));
        return ['order_id'=>$order->get_id(), 'number'=>$order->get_order_number(), 'revision'=>$revision, 'fields'=>$fields, 'postcode'=>(string)($address['postcode']??''), 'address_type'=>$type];
    }
    public static function phone($dial, $number): array {
        if (!is_string($dial) || !is_string($number)) throw new DomainException('Confira o DDI e o WhatsApp.', 422);
        $dial = trim($dial); if ($dial !== '' && $dial[0] !== '+') $dial = '+'.$dial;
        if (!preg_match('/^\+[1-9][0-9]{0,2}$/D', $dial) || !preg_match('/^\+?[0-9\s().-]+$/D', trim($number))) throw new DomainException('Informe o DDI (ex.: +55) e o número, sem letras.', 422);
        $digits = preg_replace('/\D+/', '', $number); $prefix = substr($dial,1);
        if (strpos(trim($number), '+') === 0) {
            if (strpos($digits, $prefix) !== 0) throw new DomainException('O DDI não corresponde ao número internacional informado.', 422);
            $digits = substr($digits, strlen($prefix));
        }
        if (strlen($digits)<4 || strlen($digits)>14 || strlen($prefix.$digits)<8 || strlen($prefix.$digits)>15 || ($dial==='+55' && !in_array(strlen($digits),[10,11],true))) throw new DomainException('Confira a quantidade de dígitos do WhatsApp e seu DDI.', 422);
        return ['dial_code'=>$dial,'national'=>$digits,'full'=>$dial.$digits];
    }
    private static function apply_phone(WC_Order $order, array $phone): void {
        $order->set_billing_phone($phone['national']); $order->update_meta_data('_billing_cellphone',$phone['national']);
        $order->update_meta_data('_ctwpml_dial_code',$phone['dial_code']); $order->update_meta_data('_ctwpml_phone_is_national','yes');
        $order->update_meta_data('_ctwpml_phone_full',$phone['full']);
        if ($phone['dial_code']==='+55') $order->update_meta_data('_ctwpml_phone_country','BR');
        else $order->delete_meta_data('_ctwpml_phone_country'); // A DDI may cover multiple countries; do not keep a stale BR flag.
    }
    public static function save(int $id, array $input): array {
        self::order($id);
        self::lock($id);
        try {
            $order = self::order($id); $before = self::snapshot($order);
            if (!is_string($input['revision']??null) || !hash_equals($before['revision'],$input['revision'])) throw new DomainException('O pedido mudou em outra tela. Seus dados continuam no formulário; feche e reabra para conferir.',409);
            $fields = $input['fields']??null;
            if (!is_array($fields)) throw new DomainException('Dados inválidos.',422);
            $clean = [];
            foreach ($before['fields'] as $key=>$unused) {
                if (!isset($fields[$key]) || !is_string($fields[$key]) || strlen($fields[$key])>500) throw new DomainException('Confira os campos do formulário.',422);
                $clean[$key] = sanitize_text_field($fields[$key]);
            }
            if ($clean['first_name']==='') throw new DomainException('Informe o nome do cliente.',422);
            $phone = self::phone($clean['dial_code'],$clean['phone']);
            foreach (['first_name','last_name'] as $name) {
                $recipient='recipient_'.$name;
                if (($before['fields'][$recipient]==='' || $before['fields'][$recipient]===$before['fields'][$name]) && $clean[$recipient]===$before['fields'][$recipient]) $clean[$recipient]=$clean[$name];
            }
            $billing = $order->get_address('billing'); $shipping = $order->get_address('shipping');
            $type = $before['address_type']; $mirror = $type==='billing';
            if ($type==='shipping') {
                $mirror = true;
                foreach (['address_1','city','state','postcode','country'] as $key) if (trim((string)($billing[$key]??''))!==trim((string)($shipping[$key]??''))) $mirror=false;
                foreach (['number','neighborhood'] as $key) if ((string)$order->get_meta('_billing_'.$key)!==(string)$order->get_meta('_shipping_'.$key)) $mirror=false;
                if (PPWOO_Utils::get_billing_complemento($order)!==PPWOO_Utils::get_delivery_complement($order)) $mirror=false;
            }
            self::apply_phone($order,$phone);
            $order->set_billing_first_name($clean['first_name']); $order->set_billing_last_name($clean['last_name']);
            $order->set_shipping_first_name($clean['recipient_first_name']); $order->set_shipping_last_name($clean['recipient_last_name']);
            foreach (['address_1','city','state'] as $key) {
                $order->{'set_'.$type.'_'.$key}($clean[$key]);
                if ($mirror && $type==='shipping') $order->{'set_billing_'.$key}($clean[$key]);
            }
            $order->{'set_'.$type.'_address_2'}($clean['complement']);
            if ($mirror && $type==='shipping') $order->set_billing_address_2($clean['complement']);
            foreach (['number','neighborhood'] as $key) {
                $order->update_meta_data('_'.$type.'_'.$key,$clean[$key]);
                if ($mirror && $type==='shipping') $order->update_meta_data('_billing_'.$key,$clean[$key]);
            }
            if ($type==='billing' || $mirror) $order->update_meta_data('_billing_complemento',$clean['complement']);
            if (!$order->save()) throw new RuntimeException('storage');
            $addressChanged=self::invalidate_address($order,$before);
            self::log('saved',$id);
            delete_transient('ppwoo_routes_list_'.get_current_user_id());
            return self::snapshot($order)+['address_changed'=>$addressChanged];
        } finally { self::unlock($id); }
    }
    public static function ajax(): void {
        nocache_headers();
        try {
            if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !PPWOO_Security::can_manage_panel() || !is_string($_POST['nonce']??null) || !PPWOO_Security::verify_ajax_nonce($_POST['nonce'])) throw new DomainException('Sessão inválida ou sem permissão. Reabra o painel.',403);
            $id = $_POST['order_id']??'';
            if (!is_scalar($id) || !ctype_digit((string)$id) || (int)$id<1) throw new DomainException('Pedido inválido.',422);
            $order = self::order((int)$id); $command = $_POST['command']??'read';
            if ($command==='read') $result = self::snapshot($order);
            elseif ($command==='save') {
                $raw = $_POST['payload']??'';
                if (!is_string($raw) || strlen($raw)>12000) throw new DomainException('Formulário inválido.',422);
                $input = json_decode(wp_unslash($raw),true);
                if (!is_array($input)) throw new DomainException('Formulário inválido.',422);
                $result = self::save((int)$id,$input);
                self::sync_route((int)$id);
            } else throw new DomainException('Ação inválida.',422);
        } catch (DomainException $error) { self::log('rejected',(int)($_POST['order_id']??0)); wp_send_json_error(['message'=>$error->getMessage()],$error->getCode()); return; }
        catch (Throwable $error) { self::log('failed',0); wp_send_json_error(['message'=>'Não foi possível salvar. Confira o pedido antes de tentar novamente.'],500); return; }
        wp_send_json_success($result);
    }
    public static function admin_field(array $fields, $order=false, $context='edit'): array {
        // Older Woo versions pass only the fields; the classic editor exposes its current order.
        if (!$order instanceof WC_Order && ($GLOBALS['theorder']??null) instanceof WC_Order) $order=$GLOBALS['theorder'];
        if (!$order instanceof WC_Order) return $fields;
        $phone = PPWOO_Utils::get_customer_phone_parts($order);
        $fields['ctwpml_dial_code'] = ['id'=>'_ctwpml_dial_code','label'=>'DDI do WhatsApp','value'=>$phone['dial_code'],'show'=>true,
            'description'=>'Ex.: +55 (Brasil), +33 (França). O número fica nos campos Telefone/Celular, sem repetir o DDI.',
            'update_callback'=>static function ($key,$value,$saved) { if (isset(self::$admin[$saved->get_id()])) self::apply_phone($saved,self::$admin[$saved->get_id()]); }];
        return $fields;
    }
    public static function admin_nonce($order): void {
        if (!$order instanceof WC_Order) return;
        wp_nonce_field('ppwoo_customer_admin_'.$order->get_id(),'ppwoo_customer_admin_nonce');
        echo '<input type="hidden" name="ppwoo_customer_admin_revision" value="'.esc_attr(self::snapshot($order)['revision']).'">';
    }
    public static function admin_prepare($id): void {
        if (!isset($_POST['_ctwpml_dial_code'])) return;
        if (!is_string($_POST['ppwoo_customer_admin_nonce']??null) || !wp_verify_nonce($_POST['ppwoo_customer_admin_nonce'],'ppwoo_customer_admin_'.$id)) throw new DomainException('Reabra o pedido para editar o DDI.',403);
        self::lock((int)$id); $order=self::order((int)$id); $parts=PPWOO_Utils::get_customer_phone_parts($order);
        self::$admin_before[(int)$id]=self::snapshot($order);
        $revision=$_POST['ppwoo_customer_admin_revision']??'';
        if (!is_string($revision) || !hash_equals(self::snapshot($order)['revision'],$revision)) throw new DomainException('Os dados do pedido mudaram em outra tela. Reabra o pedido antes de salvar.',409);
        $cell=$_POST['_billing_cellphone']??$order->get_meta('_billing_cellphone'); $tel=$_POST['_billing_phone']??$order->get_billing_phone();
        if (!is_string($cell) || !is_string($tel) || !is_string($_POST['_ctwpml_dial_code'])) throw new DomainException('Confira o telefone e o DDI.',422);
        $changedCell=$cell!==$order->get_meta('_billing_cellphone'); $changedTel=$tel!==$order->get_billing_phone();
        if ($_POST['_ctwpml_dial_code']==='' && !$changedCell && !$changedTel) return;
        if ($changedCell && $changedTel && preg_replace('/\D/','',(string)$cell)!==preg_replace('/\D/','',(string)$tel)) throw new DomainException('Telefone e celular divergem. Informe o mesmo WhatsApp nos dois campos.',422);
        $phone=self::phone(wp_unslash($_POST['_ctwpml_dial_code']),wp_unslash($changedCell?$cell:($changedTel?$tel:$parts['national'])));
        self::$admin[(int)$id]=$phone;
        $_POST['_billing_phone']=$_POST['_billing_cellphone']=$phone['national'];
        $_POST['_ctwpml_dial_code']=$phone['dial_code'];
    }
    public static function admin_done($id): void {
        try {
            if (isset(self::$admin_before[(int)$id])) { $order=wc_get_order($id); if ($order instanceof WC_Order) self::invalidate_address($order,self::$admin_before[(int)$id]); }
            if (isset(self::$admin[(int)$id])) self::log('saved',(int)$id);
            if (isset(self::$admin_before[(int)$id])) self::sync_route((int)$id);
        } finally { unset(self::$admin[(int)$id],self::$admin_before[(int)$id]); self::unlock((int)$id); }
    }
    private static function sync_route(int $id): void {
        try {
            if (!class_exists('CTWPML_Driver_Mirror') || !class_exists('PPWOO_Routes_Store') || !PPWOO_Routes_Store::ready()) return;
            CTWPML_Driver_Mirror::changed_orders();
            $stop=PPWOO_Routes_Store::stop($id);
            if ($stop) CTWPML_Driver_Mirror::deliver_now((int)$stop['route_id']);
        } catch (Throwable $error) { self::log('mirror_pending',$id); }
    }
    private static function invalidate_address(WC_Order $order,array $before): bool {
        $after=self::snapshot($order); $changed=false;
        foreach (['address_1','number','neighborhood','city','state'] as $key) if ($before['fields'][$key]!==$after['fields'][$key]) $changed=true;
        if ($before['postcode']!==$after['postcode']) $changed=true;
        if (!$changed || !class_exists('PPWOO_Routes_Store') || !PPWOO_Routes_Store::ready()) return $changed;
        PPWOO_Routes_Store::transaction(static function () use ($order) {
            $stop=PPWOO_Routes_Store::stop($order->get_id()); if (!$stop) return;
            $route=PPWOO_Routes_Store::route($stop['route_id'],true); if (!$route) return;
            unset($stop['details']['eta_at']); PPWOO_Routes_Store::save_stop($stop);
            if ($route['state']==='draft') unset($route['details']['calc'],$route['details']['calculation_plan']);
            if (isset($route['details']['dispatched_calculation'])) {
                $route['details']['dispatched_calculation']['path']=[];
                unset($route['details']['dispatched_calculation']['duration_seconds'],$route['details']['dispatched_calculation']['distance_meters']);
                foreach ($route['details']['dispatched_calculation']['stops'] as &$point) if ($point['order_id']===$order->get_id()) unset($point['location'],$point['eta_seconds']);
                unset($point);
            }
            $route['details']['route_changed']=true; PPWOO_Routes_Store::save_route($route);
        });
        return true;
    }
    private static function log(string $state,int $id): void {
        try { if (function_exists('ctwpml_write_isolated_debug_log')) ctwpml_write_isolated_debug_log('info','PPWOO_CUSTOMER_EDIT '.wp_json_encode(['state'=>$state,'order_id'=>$id,'version'=>function_exists('checkout_tabs_wp_ml_get_version')?checkout_tabs_wp_ml_get_version():'unknown'])); } catch (Throwable $error) {}
    }
}
