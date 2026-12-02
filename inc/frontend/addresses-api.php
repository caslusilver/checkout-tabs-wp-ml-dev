<?php

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Persistência simples de múltiplos endereços em user meta.
 *
 * Meta key: ctwpml_saved_addresses
 * Estrutura: array de itens com chaves sanitizadas.
 */

const CTWPML_ADDRESSES_META_KEY = 'ctwpml_saved_addresses';
const CTWPML_ADDRESS_PAYLOAD_META_KEY = 'ctwpml_address_payload';
const CTWPML_SELECTED_ADDRESS_ID_META_KEY = 'ctwpml_selected_address_id';
const CTWPML_ADDRESS_PAYLOAD_BY_ADDRESS_META_KEY = 'ctwpml_address_payload_by_address';
const CTWPML_GUEST_ADDRESSES_SESSION_KEY = 'ctwpml_guest_addresses';
const CTWPML_GUEST_SELECTED_ADDRESS_ID_SESSION_KEY = 'ctwpml_guest_selected_address_id';
const CTWPML_GUEST_ADDRESS_PAYLOAD_MAP_SESSION_KEY = 'ctwpml_guest_address_payload_by_address';
const CTWPML_GUEST_CONTACT_META_SESSION_KEY = 'ctwpml_guest_contact_meta';

/**
 * Normaliza o payload do webhook:
 * - Se vier como array (ex.: [ { ... } ]), pega o primeiro item.
 * - Garante retorno array associativo (ou [] se inválido).
 */
function ctwpml_normalize_webhook_payload_to_assoc($raw): array {
	if (is_array($raw) && !empty($raw)) {
		// array indexado
		if (array_keys($raw) === range(0, count($raw) - 1)) {
			$first = $raw[0] ?? [];
			return is_array($first) ? $first : [];
		}
		// já é associativo
		return $raw;
	}
	return [];
}

function ctwpml_address_payload_map_get(int $user_id): array {
	$raw = get_user_meta($user_id, CTWPML_ADDRESS_PAYLOAD_BY_ADDRESS_META_KEY, true);
	return is_array($raw) ? $raw : [];
}

function ctwpml_address_payload_map_set(int $user_id, array $map): void {
	update_user_meta($user_id, CTWPML_ADDRESS_PAYLOAD_BY_ADDRESS_META_KEY, $map);
}

function ctwpml_get_wc_session() {
	if (!function_exists('WC') || !WC()) {
		return null;
	}
	return WC()->session ?: null;
}

function ctwpml_ensure_wc_customer_session_cookie(): void {
	if (!function_exists('WC') || !WC()) {
		return;
	}
	try {
		if (function_exists('wc_load_cart')) {
			wc_load_cart();
		}
		if (!WC()->session && method_exists(WC(), 'initialize_session')) {
			WC()->initialize_session();
		}
		if (WC()->session && method_exists(WC()->session, 'set_customer_session_cookie')) {
			WC()->session->set_customer_session_cookie(true);
		}
	} catch (\Throwable $e) {
		return;
	}
}

function ctwpml_guest_session_get(string $key, $default = null) {
	$session = ctwpml_get_wc_session();
	if (!$session) {
		return $default;
	}
	$val = $session->get($key);
	return $val !== null ? $val : $default;
}

function ctwpml_guest_session_set(string $key, $value): void {
	ctwpml_ensure_wc_customer_session_cookie();
	$session = ctwpml_get_wc_session();
	if (!$session) {
		return;
	}
	$session->set($key, $value);
}

function ctwpml_guest_addresses_get_all(): array {
	$raw = ctwpml_guest_session_get(CTWPML_GUEST_ADDRESSES_SESSION_KEY, []);
	return is_array($raw) ? $raw : [];
}

function ctwpml_guest_addresses_save_all(array $items): void {
	$items = array_slice($items, 0, 30);
	ctwpml_guest_session_set(CTWPML_GUEST_ADDRESSES_SESSION_KEY, $items);
}

function ctwpml_guest_get_selected_id(): string {
	$raw = ctwpml_guest_session_get(CTWPML_GUEST_SELECTED_ADDRESS_ID_SESSION_KEY, '');
	return is_string($raw) ? $raw : '';
}

function ctwpml_guest_set_selected_id(string $address_id): void {
	ctwpml_guest_session_set(CTWPML_GUEST_SELECTED_ADDRESS_ID_SESSION_KEY, $address_id);
}

function ctwpml_guest_address_payload_map_get(): array {
	$raw = ctwpml_guest_session_get(CTWPML_GUEST_ADDRESS_PAYLOAD_MAP_SESSION_KEY, []);
	return is_array($raw) ? $raw : [];
}

function ctwpml_guest_address_payload_map_set(array $map): void {
	ctwpml_guest_session_set(CTWPML_GUEST_ADDRESS_PAYLOAD_MAP_SESSION_KEY, $map);
}

function ctwpml_guest_contact_meta_get(): array {
	$raw = ctwpml_guest_session_get(CTWPML_GUEST_CONTACT_META_SESSION_KEY, []);
	if (!is_array($raw)) {
		return [];
	}
	$shape = ctwpml_contact_phone_for_woo(
		(string) ($raw['whatsapp'] ?? ''),
		(string) ($raw['phone_full'] ?? ''),
		(string) ($raw['country_code'] ?? ''),
		(string) ($raw['dial_code'] ?? '')
	);
	if ($shape['valid']) {
		$raw['whatsapp'] = $shape['woo_digits'];
	}
	return $raw;
}

function ctwpml_guest_contact_meta_set(array $meta): void {
	ctwpml_guest_session_set(CTWPML_GUEST_CONTACT_META_SESSION_KEY, $meta);
}

function ctwpml_guest_clear_session(): void {
	ctwpml_guest_session_set(CTWPML_GUEST_ADDRESSES_SESSION_KEY, []);
	ctwpml_guest_session_set(CTWPML_GUEST_SELECTED_ADDRESS_ID_SESSION_KEY, '');
	ctwpml_guest_session_set(CTWPML_GUEST_ADDRESS_PAYLOAD_MAP_SESSION_KEY, []);
	ctwpml_guest_session_set(CTWPML_GUEST_CONTACT_META_SESSION_KEY, []);
}

/** Consistency fingerprint only; never an authentication or payment proof. */
function ctwpml_auth_cart_signature(?array $items=null): string {
    if($items===null)$items=function_exists('WC')&&WC()->cart?(array)WC()->cart->get_cart():[];
    if(!$items)return '';
    foreach($items as &$item){unset($item['data'],$item['data_hash']);foreach(array_keys($item)as $key)if(strpos($key,'line_')===0)unset($item[$key]);ksort($item);}unset($item);
    ksort($items);return hash('sha256',wp_json_encode($items));
}

/** Migrate via Woo's public initializer, rather than changing protected session IDs. */
function ctwpml_finish_auth_session(int $user): void {
    if(!is_user_logged_in()||get_current_user_id()!==$user||!function_exists('WC')||!WC()->session||!WC()->cart)return;
    try{
        $session=WC()->session;$cart=WC()->cart;$before=ctwpml_auth_cart_signature();
        if(is_callable([$cart,'set_session']))$cart->set_session();
        if(is_callable([$session,'save_data']))$session->save_data();
        $migrate=is_callable([$session,'get_customer_id'])&&(string)$session->get_customer_id()!==(string)$user&&is_callable([$session,'init_session_cookie']);
        if($migrate)$session->init_session_cookie();
        if(is_callable([$cart,'set_session']))$cart->set_session();
        if(is_callable([$session,'set_customer_session_cookie']))$session->set_customer_session_cookie(true);
        if(is_callable([$session,'save_data']))$session->save_data();
        $owned=is_callable([$session,'get_customer_id'])&&(string)$session->get_customer_id()===(string)$user;
        if(class_exists('CTWPML_Auth_Flow'))CTWPML_Auth_Flow::event('SESSION_MIGRATION_RESULT',['reason'=>$owned?($migrate?'native_migration':'session_retained'):'session_owner_unconfirmed','migrationVerified'=>$owned,'sameCart'=>$before===ctwpml_auth_cart_signature(),'cartItems'=>count($cart->get_cart())],null,$owned);
    }catch(Throwable $error){if(class_exists('CTWPML_Auth_Flow'))CTWPML_Auth_Flow::event('SESSION_MIGRATION_RESULT',['reason'=>'session_migration_failed'],null,false);}
}

function ctwpml_preserve_auth_coupons(): void {
	if (!function_exists('WC') || !WC()->session) return;
	WC()->session->set('ctwpml_pk_login_user',0);
	WC()->session->set('ctwpml_pk_enroll_user',0);
	if (!WC()->cart) return;
	WC()->session->set('ctwpml_auth_coupons', array_slice(WC()->cart->get_applied_coupons(), 0, 10));
	// Persist the current cart before WordPress changes the authentication cookie.
	if (is_callable([WC()->cart,'set_session'])) WC()->cart->set_session();
	if (is_callable([WC()->session,'set_customer_session_cookie'])) WC()->session->set_customer_session_cookie(true);
	if (is_callable([WC()->session,'save_data'])) WC()->session->save_data();
	if (class_exists('CTWPML_Auth_Flow')) CTWPML_Auth_Flow::event('SESSION_PERSISTED',CTWPML_Auth_Flow::facts());
}
add_action('woocommerce_cart_loaded_from_session', static function ($cart) {
	if (!is_user_logged_in() || !function_exists('WC') || !WC()->session) return;
	$codes = WC()->session->get('ctwpml_auth_coupons', null);
	if (!is_array($codes)) return;
	WC()->session->__unset('ctwpml_auth_coupons');
	foreach ($codes as $code) {
		// Revalidar no WooCommerce; nunca restaurar valor/desconto vindo do navegador.
		$code = wc_format_coupon_code((string)$code);
		if ($code && !$cart->has_discount($code)) $cart->apply_coupon($code);
	}
}, 20);

function ctwpml_migrate_guest_data_to_user(int $user_id): void {
	if ($user_id <= 0) {
		return;
	}
	$guest_items = ctwpml_guest_addresses_get_all();
	$guest_selected = ctwpml_guest_get_selected_id();
	$guest_payload_map = ctwpml_guest_address_payload_map_get();
	$guest_contact = ctwpml_guest_contact_meta_get();
	$cpf_before = (string)get_user_meta($user_id, '_ctwpml_cpf', true);
	$cpf_locked_before = (bool)get_user_meta($user_id, '_ctwpml_cpf_locked', true);
	if (class_exists('CTWPML_Auth_Flow')) CTWPML_Auth_Flow::event('MIGRATION_START',CTWPML_Auth_Flow::facts());

	if (!empty($guest_items)) {
		$existing = ctwpml_addresses_get_all($user_id);
		$seen = [];
		foreach ($existing as $it) {
			if (!is_array($it)) {
				continue;
			}
			$seen[ctwpml_addresses_fingerprint($it)] = true;
		}
		foreach ($guest_items as $it) {
			if (!is_array($it)) {
				continue;
			}
			$fp = ctwpml_addresses_fingerprint($it);
			if (isset($seen[$fp])) {
				continue;
			}
			$existing[] = $it;
			$seen[$fp] = true;
		}
		ctwpml_addresses_save_all($user_id, $existing);
		if ($guest_selected !== '') {
			ctwpml_addresses_set_selected_id($user_id, $guest_selected);
		}
	}

	if (!empty($guest_payload_map)) {
		$map = ctwpml_address_payload_map_get($user_id);
		foreach ($guest_payload_map as $address_id => $payload) {
			if (!isset($map[$address_id]) && is_array($payload)) {
				$map[$address_id] = $payload;
			}
		}
		ctwpml_address_payload_map_set($user_id, $map);
	}

	if (!empty($guest_contact)) {
		$is_admin = current_user_can('manage_woocommerce');
		ctwpml_apply_contact_meta_to_user($user_id, $guest_contact, $is_admin);
	}

	// A failed meta write must not discard the only remaining checkout draft.
	$verified = true;
	$saved_items = ctwpml_addresses_get_all($user_id);
	$saved_fingerprints = array_map('ctwpml_addresses_fingerprint', $saved_items);
	foreach ($guest_items as $item) {
		if (is_array($item) && !in_array(ctwpml_addresses_fingerprint($item), $saved_fingerprints, true)) $verified = false;
	}
	$saved_map = ctwpml_address_payload_map_get($user_id);
	foreach ($guest_payload_map as $address_id => $payload) {
		if (is_array($payload) && !isset($saved_map[$address_id])) $verified = false;
	}
	if (!empty($guest_contact['whatsapp']) || !empty($guest_contact['phone_full'])) {
		$expected_phone = ctwpml_contact_phone_for_woo((string)($guest_contact['whatsapp']??''),(string)($guest_contact['phone_full']??''),(string)($guest_contact['country_code']??''),(string)($guest_contact['dial_code']??''));
		if (!$expected_phone['valid'] || (string)get_user_meta($user_id, '_ctwpml_whatsapp', true)!==$expected_phone['woo_digits']) $verified = false;
	}
	if (!empty($guest_contact['cpf'])) {
		$expected_cpf = $cpf_locked_before && !current_user_can('manage_woocommerce') ? $cpf_before : preg_replace('/\D/', '', (string)$guest_contact['cpf']);
		if (!$expected_cpf || (string)get_user_meta($user_id, '_ctwpml_cpf', true)!==$expected_cpf) $verified = false;
	}
	if ($verified) ctwpml_guest_clear_session();
	if (class_exists('CTWPML_Auth_Flow')) CTWPML_Auth_Flow::event('MIGRATION_RESULT', ['migrationVerified'=>$verified,'hasPhone'=>(bool)get_user_meta($user_id,'_ctwpml_whatsapp',true),'hasCpf'=>(bool)get_user_meta($user_id,'_ctwpml_cpf',true)],null,$verified);
}

function ctwpml_addresses_get_all(int $user_id): array {
	$raw = get_user_meta($user_id, CTWPML_ADDRESSES_META_KEY, true);
	if (!is_array($raw)) {
		return [];
	}

	// Normaliza: só arrays e limita tamanho.
	$out = [];
	foreach ($raw as $item) {
		if (!is_array($item)) {
			continue;
		}
		$out[] = $item;
		if (count($out) >= 30) {
			break;
		}
	}
	return $out;
}

function ctwpml_addresses_get_selected_id(int $user_id): string {
	$raw = get_user_meta($user_id, CTWPML_SELECTED_ADDRESS_ID_META_KEY, true);
	return is_string($raw) ? $raw : '';
}

function ctwpml_addresses_set_selected_id(int $user_id, string $address_id): void {
	update_user_meta($user_id, CTWPML_SELECTED_ADDRESS_ID_META_KEY, $address_id);
}

function ctwpml_addresses_resolve_selected_id(int $user_id, array $items): string {
	$selected = $user_id > 0 ? ctwpml_addresses_get_selected_id($user_id) : ctwpml_guest_get_selected_id();
	if ($selected !== '') {
		foreach ($items as $it) {
			if (is_array($it) && isset($it['id']) && (string) $it['id'] === $selected) {
				return $selected;
			}
		}
	}
	// Fallback: primeiro endereço (mais recente) se existir
	foreach ($items as $it) {
		if (is_array($it) && isset($it['id']) && (string) $it['id'] !== '') {
			return (string) $it['id'];
		}
	}
	return '';
}

function ctwpml_addresses_save_all(int $user_id, array $items): void {
	// Limita tamanho para evitar meta gigantesco.
	$items = array_slice($items, 0, 30);
	update_user_meta($user_id, CTWPML_ADDRESSES_META_KEY, $items);
}

function ctwpml_addresses_sanitize_item(array $in): array {
	$cep_digits = preg_replace('/\D+/', '', (string) ($in['cep'] ?? ''));
	$cep_digits = substr($cep_digits, 0, 8);

	$item = [
		'id'           => sanitize_text_field((string) ($in['id'] ?? '')),
		'label'        => sanitize_text_field((string) ($in['label'] ?? '')),
		'receiver_name' => sanitize_text_field((string) ($in['receiver_name'] ?? '')),
		'cep'          => $cep_digits,
		'address_1'    => sanitize_text_field((string) ($in['address_1'] ?? '')),
		'number'       => sanitize_text_field((string) ($in['number'] ?? '')),
		'complement'   => sanitize_text_field((string) ($in['complement'] ?? '')),
		'neighborhood' => sanitize_text_field((string) ($in['neighborhood'] ?? '')),
		'city'         => sanitize_text_field((string) ($in['city'] ?? '')),
		'state'        => sanitize_text_field((string) ($in['state'] ?? '')),
		'extra_info'   => sanitize_textarea_field((string) ($in['extra_info'] ?? '')),
	];

	// Truncar campos para evitar abusos.
	foreach (['label', 'receiver_name', 'address_1', 'number', 'neighborhood', 'city', 'state'] as $k) {
		$item[$k] = mb_substr($item[$k], 0, 120);
	}
	// Complemento limitado a 13 caracteres
	$item['complement'] = mb_substr($item['complement'], 0, 13);
	$item['extra_info'] = mb_substr($item['extra_info'], 0, 300);

	return $item;
}

function ctwpml_addresses_norm_key(string $value): string {
	$value = trim(mb_strtolower($value));
	$value = remove_accents($value);
	$value = preg_replace('/\s+/', ' ', $value);
	$value = preg_replace('/[^\p{L}\p{N}\s-]+/u', '', $value);
	return trim($value);
}

function ctwpml_addresses_fingerprint(array $item): string {
	return implode('|', [
		ctwpml_addresses_norm_key((string) ($item['label'] ?? '')),
		ctwpml_addresses_norm_key((string) ($item['cep'] ?? '')),
		ctwpml_addresses_norm_key((string) ($item['address_1'] ?? '')),
		ctwpml_addresses_norm_key((string) ($item['number'] ?? '')),
		ctwpml_addresses_norm_key((string) ($item['complement'] ?? '')),
		ctwpml_addresses_norm_key((string) ($item['neighborhood'] ?? '')),
		ctwpml_addresses_norm_key((string) ($item['city'] ?? '')),
		ctwpml_addresses_norm_key((string) ($item['state'] ?? '')),
	]);
}

function ctwpml_addresses_generate_id(): string {
	if (function_exists('wp_generate_uuid4')) {
		return wp_generate_uuid4();
	}
	return 'ctwpml_' . time() . '_' . wp_rand(1000, 9999);
}

/**
 * Parse defensivo de preço (aceita "R$ 23,20", "23.20", 23.2).
 */
function ctwpml_parse_price_to_float($value): float {
	if (is_numeric($value)) {
		return (float) $value;
	}
	$s = is_string($value) ? $value : (is_null($value) ? '' : (string) $value);
	$s = trim($s);
	if ($s === '') {
		return 0.0;
	}
	// Remove moeda e espaços, mantém dígitos, vírgula e ponto.
	$s = preg_replace('/[^\d,\.]+/', '', $s);
	// Converte vírgula para ponto (pt-BR).
	$s = str_replace(',', '.', $s);
	return is_numeric($s) ? (float) $s : 0.0;
}

/**
 * Limpa o cache de shipping do WooCommerce para forçar recálculo de rates/totals.
 * (Woo usa chaves shipping_for_package_* na sessão e pode reutilizar custos antigos)
 */
function ctwpml_clear_wc_shipping_cache(int $max_packages = 5, bool $is_debug = false): array {
	$out = [
		'ok' => false,
		'unset_keys' => [],
		'reset_shipping_called' => false,
		'has_session' => false,
		'has_shipping' => false,
	];

	if (!function_exists('WC') || !WC()) {
		return $out;
	}

	$out['has_session'] = (bool) (WC()->session);
	$out['has_shipping'] = (bool) (WC()->shipping);

	if (WC()->session) {
		for ($i = 0; $i < $max_packages; $i++) {
			$key = 'shipping_for_package_' . $i;
			$out['unset_keys'][] = $key;
			if (method_exists(WC()->session, '__unset')) {
				WC()->session->__unset($key);
			} else {
				WC()->session->set($key, null);
			}
		}
	}

	if (WC()->shipping && method_exists(WC()->shipping, 'reset_shipping')) {
		WC()->shipping->reset_shipping();
		$out['reset_shipping_called'] = true;
	}

	$out['ok'] = true;
	if ($is_debug) {
		error_log('[CTWPML] clear_wc_shipping_cache: ' . wp_json_encode($out));
	}
	return $out;
}

/**
 * Sincroniza WC()->session['webhook_shipping'] a partir do payload salvo por address_id.
 * Isso evita que o filtro woocommerce_package_rates remova SEDEX/Motoboy durante update_checkout.
 *
 * Retorna array com:
 * - ok: bool
 * - reason: string
 * - values: array (valores usados)
 */
function ctwpml_sync_webhook_shipping_session_from_address_payload(int $user_id, string $address_id, bool $is_debug = false): array {
	// WooCommerce expõe a função WC() (a classe principal não é "WC").
	if (!function_exists('WC') || !WC()) {
		return ['ok' => false, 'reason' => 'no_wc', 'values' => []];
	}

	// Em admin-ajax, WC()->session pode vir null. Tentar bootar antes de desistir.
	try {
		if (function_exists('wc_load_cart')) {
			wc_load_cart();
		}
		if (function_exists('WC') && WC()) {
			if (!WC()->session && method_exists(WC(), 'initialize_session')) {
				WC()->initialize_session();
			}
			if (!WC()->cart && method_exists(WC(), 'initialize_cart')) {
				WC()->initialize_cart();
			}
			// Ajuda a garantir cookie de sessão em contexto AJAX (quando aplicável)
			if (WC()->session && method_exists(WC()->session, 'set_customer_session_cookie')) {
				WC()->session->set_customer_session_cookie(true);
			}
		}
	} catch (\Throwable $e) {
		if ($is_debug) {
			error_log('[CTWPML] webhook_shipping sync - EXCEPTION boot session: ' . $e->getMessage());
		}
	}

	if (!function_exists('WC') || !WC() || !WC()->session) {
		return ['ok' => false, 'reason' => 'no_wc_session', 'values' => []];
	}
	if ($address_id === '') {
		return ['ok' => false, 'reason' => 'no_address_id', 'values' => []];
	}

	$map = $user_id > 0 ? ctwpml_address_payload_map_get($user_id) : ctwpml_guest_address_payload_map_get();
	$payload = isset($map[$address_id]) && is_array($map[$address_id]) ? $map[$address_id] : null;

	// Fallback: payload global (legado)
	if (($user_id > 0) && (empty($payload) || !is_array($payload))) {
		$legacy = get_user_meta($user_id, CTWPML_ADDRESS_PAYLOAD_META_KEY, true);
		if (is_array($legacy) && !empty($legacy)) {
			$payload = $legacy;
		}
	}

	if (empty($payload) || !is_array($payload)) {
		return ['ok' => false, 'reason' => 'no_payload', 'values' => []];
	}

	$raw = $payload['raw'] ?? $payload;
	$raw = ctwpml_normalize_webhook_payload_to_assoc($raw);

	$preco_pac = ctwpml_parse_price_to_float($raw['preco_pac'] ?? ($raw['preco_pacmini'] ?? ''));
	$preco_sedex = ctwpml_parse_price_to_float($raw['preco_sedex'] ?? '');
	$preco_motoboy = ctwpml_parse_price_to_float($raw['preco_motoboy'] ?? '');

	// Estrutura esperada por inc/shipping-rates-override.php
	$web = [
		'fretePACMini' => ['valor' => $preco_pac],
		'freteSedex'   => ['valor' => $preco_sedex],
		'freteMotoboy' => ['valor' => $preco_motoboy],
	];

	WC()->session->set('webhook_shipping', $web);
	// Importante: forçar recálculo de shipping rates (cache shipping_for_package_* pode manter custo 0 antigo).
	ctwpml_clear_wc_shipping_cache(5, $is_debug);

	if ($is_debug) {
		error_log('[CTWPML] webhook_shipping synced from address payload. address_id=' . $address_id . ' values=' . wp_json_encode($web));
	}

	return [
		'ok' => true,
		'reason' => 'synced',
		'values' => $web,
	];
}

function ctwpml_handle_get_addresses(): void {
	check_ajax_referer('ctwpml_addresses', '_ajax_nonce');

	if (is_user_logged_in()) {
		$user_id = get_current_user_id();
		$items = ctwpml_addresses_get_all($user_id);
		$selected_id = ctwpml_addresses_resolve_selected_id($user_id, $items);
		if ($selected_id !== '') {
			ctwpml_addresses_set_selected_id($user_id, $selected_id);
		}
		wp_send_json_success([
			'items' => $items,
			'selected_address_id' => $selected_id,
		]);
		return;
	}

	$items = ctwpml_guest_addresses_get_all();
	$selected_id = ctwpml_addresses_resolve_selected_id(0, $items);
	if ($selected_id !== '') {
		ctwpml_guest_set_selected_id($selected_id);
	}
	wp_send_json_success([
		'items' => $items,
		'selected_address_id' => $selected_id,
	]);
}

add_action('wp_ajax_ctwpml_get_addresses', 'ctwpml_handle_get_addresses');
add_action('wp_ajax_nopriv_ctwpml_get_addresses', 'ctwpml_handle_get_addresses');

function ctwpml_handle_set_selected_address(): void {
	check_ajax_referer('ctwpml_addresses', '_ajax_nonce');

	$id = isset($_POST['id']) ? sanitize_text_field((string) wp_unslash($_POST['id'])) : '';
	if ($id === '') {
		wp_send_json_error('ID inválido.');
	}

	if (is_user_logged_in()) {
		$user_id = get_current_user_id();
		$items = ctwpml_addresses_get_all($user_id);
		$found = false;
		foreach ($items as $it) {
			if (is_array($it) && isset($it['id']) && (string) $it['id'] === $id) {
				$found = true;
				break;
			}
		}
		if (!$found) {
			wp_send_json_error('Endereço não encontrado.');
		}
		ctwpml_addresses_set_selected_id($user_id, $id);
		wp_send_json_success([
			'selected_address_id' => $id,
		]);
		return;
	}

	$items = ctwpml_guest_addresses_get_all();
	$found = false;
	foreach ($items as $it) {
		if (is_array($it) && isset($it['id']) && (string) $it['id'] === $id) {
			$found = true;
			break;
		}
	}
	if (!$found) {
		wp_send_json_error('Endereço não encontrado.');
	}
	ctwpml_guest_set_selected_id($id);
	wp_send_json_success([
		'selected_address_id' => $id,
	]);
}

add_action('wp_ajax_ctwpml_set_selected_address', 'ctwpml_handle_set_selected_address');
add_action('wp_ajax_nopriv_ctwpml_set_selected_address', 'ctwpml_handle_set_selected_address');

add_action('wp_ajax_ctwpml_save_address', function () {
	check_ajax_referer('ctwpml_addresses', '_ajax_nonce');

	$user_id = is_user_logged_in() ? get_current_user_id() : 0;

	$payload = isset($_POST['address']) && is_array($_POST['address']) ? (array) $_POST['address'] : [];
	$item = ctwpml_addresses_sanitize_item($payload);
	$hidden_fields = [];
	foreach (['extra_info', 'label'] as $field) {
		if (!ctwpml_address_field_enabled($field)) {
			$item[$field] = '';
			$hidden_fields[] = $field;
		}
	}

	if ($item['cep'] === '' || strlen($item['cep']) !== 8) {
		wp_send_json_error('CEP inválido. Informe 8 dígitos.');
	}
	if ($item['address_1'] === '') {
		wp_send_json_error('Rua/Avenida é obrigatório.');
	}
	if ($item['city'] === '' || $item['state'] === '') {
		wp_send_json_error('Cidade e UF são obrigatórios.');
	}

	$items = $user_id > 0 ? ctwpml_addresses_get_all($user_id) : ctwpml_guest_addresses_get_all();

	$is_update = false;
	if ($item['id'] !== '') {
		foreach ($items as $idx => $existing) {
			if (is_array($existing) && isset($existing['id']) && (string) $existing['id'] === $item['id']) {
				foreach ($hidden_fields as $field) {
					$item[$field] = (string) ($existing[$field] ?? '');
				}
				$items[$idx] = array_merge($existing, $item, [
					'updated_at' => current_time('mysql'),
				]);
				$is_update = true;
				break;
			}
		}
	}

	// Dedup/idempotência: se já existe um endereço com a mesma assinatura, trata como update.
	if (!$is_update) {
		$fp = ctwpml_addresses_fingerprint($item);
		foreach ($items as $idx => $existing) {
			if (!is_array($existing)) {
				continue;
			}
			if (ctwpml_addresses_fingerprint($existing) === $fp) {
				$item['id'] = (string) ($existing['id'] ?? '');
				foreach ($hidden_fields as $field) {
					$item[$field] = (string) ($existing[$field] ?? '');
				}
				$items[$idx] = array_merge($existing, $item, [
					'updated_at' => current_time('mysql'),
				]);
				$is_update = true;
				break;
			}
		}
	}

	if (!$is_update) {
		$item['id'] = ctwpml_addresses_generate_id();
		$item['created_at'] = current_time('mysql');
		$item['updated_at'] = current_time('mysql');
		array_unshift($items, $item);
	}

	if ($user_id > 0) {
		ctwpml_addresses_save_all($user_id, $items);
		// Após salvar (criar/atualizar), este endereço vira o selecionado.
		if (!empty($item['id'])) {
			ctwpml_addresses_set_selected_id($user_id, (string) $item['id']);
		}
	} else {
		ctwpml_guest_addresses_save_all($items);
		if (!empty($item['id'])) {
			ctwpml_guest_set_selected_id((string) $item['id']);
		}
	}

	wp_send_json_success([
		'item'  => $item,
		'items' => $user_id > 0 ? ctwpml_addresses_get_all($user_id) : ctwpml_guest_addresses_get_all(),
		'selected_address_id' => (string) ($item['id'] ?? ''),
	]);
});

add_action('wp_ajax_nopriv_ctwpml_save_address', function () {
	do_action('wp_ajax_ctwpml_save_address');
});

add_action('wp_ajax_ctwpml_delete_address', function () {
	check_ajax_referer('ctwpml_addresses', '_ajax_nonce');

	$user_id = is_user_logged_in() ? get_current_user_id() : 0;
	$id = isset($_POST['id']) ? sanitize_text_field((string) wp_unslash($_POST['id'])) : '';
	if ($id === '') {
		wp_send_json_error('ID inválido.');
	}

	$items = $user_id > 0 ? ctwpml_addresses_get_all($user_id) : ctwpml_guest_addresses_get_all();
	$out = [];
	$deleted = false;
	foreach ($items as $it) {
		if (is_array($it) && isset($it['id']) && (string) $it['id'] === $id) {
			$deleted = true;
			continue;
		}
		$out[] = $it;
	}
	if ($user_id > 0) {
		ctwpml_addresses_save_all($user_id, $out);
		// Se deletou o selecionado, move seleção para o primeiro restante (ou limpa)
		$current_selected = ctwpml_addresses_get_selected_id($user_id);
		if ($deleted && $current_selected !== '' && $current_selected === $id) {
			$new_selected = ctwpml_addresses_resolve_selected_id($user_id, $out);
			ctwpml_addresses_set_selected_id($user_id, $new_selected);
		}
		wp_send_json_success([
			'deleted' => $deleted,
			'items'   => ctwpml_addresses_get_all($user_id),
			'selected_address_id' => ctwpml_addresses_get_selected_id($user_id),
		]);
		return;
	}

	ctwpml_guest_addresses_save_all($out);
	$current_selected = ctwpml_guest_get_selected_id();
	if ($deleted && $current_selected !== '' && $current_selected === $id) {
		$new_selected = ctwpml_addresses_resolve_selected_id(0, $out);
		ctwpml_guest_set_selected_id($new_selected);
	}

	wp_send_json_success([
		'deleted' => $deleted,
		'items'   => ctwpml_guest_addresses_get_all(),
		'selected_address_id' => ctwpml_guest_get_selected_id(),
	]);
});

add_action('wp_ajax_nopriv_ctwpml_delete_address', function () {
	do_action('wp_ajax_ctwpml_delete_address');
});

/**
 * Salva o payload completo retornado pelo webhook (para reutilizar em etapas futuras
 * sem precisar consultar novamente).
 *
 * Meta key: ctwpml_address_payload
 * Estrutura: ['raw' => mixed, 'normalized' => mixed, 'captured_at' => string]
 */
add_action('wp_ajax_ctwpml_save_address_payload', function () {
	$is_debug = function_exists('checkout_tabs_wp_ml_is_debug_enabled') && checkout_tabs_wp_ml_is_debug_enabled();

	if ($is_debug) {
		error_log('[CTWPML] save_address_payload - INICIANDO');
	}

	check_ajax_referer('ctwpml_address_payload', '_ajax_nonce');

	$user_id = is_user_logged_in() ? get_current_user_id() : 0;

	if ($is_debug) {
		error_log('[CTWPML] save_address_payload - User ID: ' . $user_id);
	}

	$address_id = isset($_POST['address_id']) ? sanitize_text_field((string) wp_unslash($_POST['address_id'])) : '';
	if ($address_id === '') {
		if ($is_debug) {
			error_log('[CTWPML] save_address_payload - ERRO: address_id ausente');
		}
		wp_send_json_error('address_id é obrigatório.');
		return;
	}

	$raw_json = isset($_POST['raw_json']) ? (string) wp_unslash($_POST['raw_json']) : '';
	$normalized_json = isset($_POST['normalized_json']) ? (string) wp_unslash($_POST['normalized_json']) : '';

	if ($is_debug) {
		error_log('[CTWPML] save_address_payload - Address ID: ' . $address_id);
		error_log('[CTWPML] save_address_payload - raw_json length: ' . strlen($raw_json));
		error_log('[CTWPML] save_address_payload - normalized_json length: ' . strlen($normalized_json));
		// Log primeiros 500 chars do raw_json para debug
		error_log('[CTWPML] save_address_payload - raw_json (primeiros 500 chars): ' . substr($raw_json, 0, 500));
	}

	$raw = null;
	if ($raw_json !== '') {
		$raw = json_decode($raw_json, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			if ($is_debug) {
				error_log('[CTWPML] save_address_payload - ERRO: raw_json JSON inválido: ' . json_last_error_msg());
			}
			wp_send_json_error('Payload raw_json inválido (JSON).');
		}
	}

	$normalized = null;
	if ($normalized_json !== '') {
		$normalized = json_decode($normalized_json, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			if ($is_debug) {
				error_log('[CTWPML] save_address_payload - ERRO: normalized_json JSON inválido: ' . json_last_error_msg());
			}
			wp_send_json_error('Payload normalized_json inválido (JSON).');
		}
	}

	// Normalizar o payload do webhook para array associativo (corrige retorno do webhook em array).
	$raw_assoc = ctwpml_normalize_webhook_payload_to_assoc($raw);

	// DEBUG: Logar campos de frete especificamente
	if ($is_debug && is_array($raw_assoc)) {
		error_log('[CTWPML] save_address_payload - CAMPOS DE FRETE NO RAW:');
		error_log('[CTWPML]   motoboy_pr: ' . ($raw_assoc['motoboy_pr'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML]   motoboy_pro: ' . ($raw_assoc['motoboy_pro'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML]   sedex_pr: ' . ($raw_assoc['sedex_pr'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML]   sedex_pro: ' . ($raw_assoc['sedex_pro'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML]   pacmini_pr: ' . ($raw_assoc['pacmini_pr'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML]   pacmini_pro: ' . ($raw_assoc['pacmini_pro'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML] save_address_payload - RAW_ASSOC KEYS: ' . print_r(array_keys($raw_assoc), true));
	}

	// Limite de segurança: evita meta gigantesco.
	// Se o payload vier muito grande, preferimos truncar e ainda assim salvar algo auditável.
	$blob = [
		'raw'         => $raw_assoc,
		'normalized'  => $normalized,
		'captured_at' => current_time('mysql'),
	];

	// Salva por endereço
	if ($user_id > 0) {
		$map = ctwpml_address_payload_map_get($user_id);
		$map[$address_id] = $blob;
		ctwpml_address_payload_map_set($user_id, $map);

		// Compatibilidade: mantém último payload global também (para fallback/migração)
		$result = update_user_meta($user_id, CTWPML_ADDRESS_PAYLOAD_META_KEY, $blob);
	} else {
		$map = ctwpml_guest_address_payload_map_get();
		$map[$address_id] = $blob;
		ctwpml_guest_address_payload_map_set($map);
		$result = true;
	}

	if ($is_debug) {
		error_log('[CTWPML] save_address_payload - update_user_meta(last) result: ' . ($result ? 'OK' : 'FALHOU'));
		error_log('[CTWPML] save_address_payload - Meta key: ' . CTWPML_ADDRESS_PAYLOAD_META_KEY);
		error_log('[CTWPML] save_address_payload - Meta key (by address): ' . CTWPML_ADDRESS_PAYLOAD_BY_ADDRESS_META_KEY);
		
		// Verificar se foi salvo corretamente
		if ($user_id > 0) {
			$saved = get_user_meta($user_id, CTWPML_ADDRESS_PAYLOAD_META_KEY, true);
			error_log('[CTWPML] save_address_payload - Verificação pós-save: ' . (is_array($saved) ? 'ARRAY com ' . count($saved) . ' keys' : 'NAO_ARRAY'));
			if (is_array($saved) && isset($saved['raw']) && is_array($saved['raw'])) {
				error_log('[CTWPML] save_address_payload - raw keys salvos: ' . print_r(array_keys($saved['raw']), true));
			}
			$saved_map = get_user_meta($user_id, CTWPML_ADDRESS_PAYLOAD_BY_ADDRESS_META_KEY, true);
			error_log('[CTWPML] save_address_payload - Verificação pós-save (map): ' . (is_array($saved_map) ? 'OK keys=' . count($saved_map) : 'NAO_ARRAY'));
			if (is_array($saved_map) && isset($saved_map[$address_id])) {
				error_log('[CTWPML] save_address_payload - Map contém address_id=' . $address_id);
			}
		}
	}

	wp_send_json_success([
		'meta_key' => CTWPML_ADDRESS_PAYLOAD_META_KEY,
		'meta_key_by_address' => CTWPML_ADDRESS_PAYLOAD_BY_ADDRESS_META_KEY,
		'address_id' => $address_id,
		'saved'    => true,
	]);
});

add_action('wp_ajax_nopriv_ctwpml_save_address_payload', function () {
	do_action('wp_ajax_ctwpml_save_address_payload');
});

/**
 * Endpoint AJAX para recuperar opções de frete do payload salvo.
 * Usado pela tela "Escolha quando sua compra chegará".
 */
function ctwpml_handle_get_shipping_options() {
	$is_debug = function_exists('checkout_tabs_wp_ml_is_debug_enabled') && checkout_tabs_wp_ml_is_debug_enabled();

	if ($is_debug) {
		error_log('[CTWPML] get_shipping_options - INICIANDO');
	}

	check_ajax_referer('ctwpml_shipping_options', '_ajax_nonce');

	$user_id = is_user_logged_in() ? get_current_user_id() : 0;

	$address_id = isset($_POST['address_id']) ? sanitize_text_field((string) wp_unslash($_POST['address_id'])) : '';
	if ($address_id === '') {
		if ($is_debug) {
			error_log('[CTWPML] get_shipping_options - ERRO: address_id ausente');
		}
		wp_send_json_error(['message' => 'address_id é obrigatório.']);
		return;
	}

	if ($is_debug) {
		error_log('[CTWPML] get_shipping_options - User ID: ' . $user_id);
		error_log('[CTWPML] get_shipping_options - Address ID: ' . $address_id);
	}

	$map = $user_id > 0 ? ctwpml_address_payload_map_get($user_id) : ctwpml_guest_address_payload_map_get();
	$payload = isset($map[$address_id]) && is_array($map[$address_id]) ? $map[$address_id] : null;

	// Migração/fallback: se não existe para este address_id mas existe o antigo global, copia uma vez.
	if (($user_id > 0) && (empty($payload) || !is_array($payload))) {
		$legacy = get_user_meta($user_id, CTWPML_ADDRESS_PAYLOAD_META_KEY, true);
		if (is_array($legacy) && !empty($legacy)) {
			$map[$address_id] = $legacy;
			ctwpml_address_payload_map_set($user_id, $map);
			$payload = $legacy;
			if ($is_debug) {
				error_log('[CTWPML] get_shipping_options - MIGRACAO: payload antigo copiado para address_id=' . $address_id);
			}
		}
	}

	if ($is_debug) {
		error_log('[CTWPML] get_shipping_options - Payload encontrado: ' . (empty($payload) ? 'NAO' : 'SIM'));
		if (!empty($payload)) {
			error_log('[CTWPML] get_shipping_options - Payload keys: ' . print_r(array_keys($payload), true));
		}
	}

	if (empty($payload) || !is_array($payload)) {
		if ($is_debug) {
			error_log('[CTWPML] get_shipping_options - ERRO: Payload vazio ou não é array');
		}
		wp_send_json_error(['message' => 'Nenhum dado de frete disponível. Salve um endereço primeiro.']);
		return;
	}

	// Extrair dados normalizados ou raw
	$raw = $payload['raw'] ?? $payload;
	$normalized = $payload['normalized'] ?? [];

	// Normalizar caso ainda venha como array indexado (defensivo)
	if (is_array($raw)) {
		$raw = ctwpml_normalize_webhook_payload_to_assoc($raw);
	}

	if ($is_debug) {
		error_log('[CTWPML] get_shipping_options - Payload completo: ' . substr(print_r($payload, true), 0, 1000));
		error_log('[CTWPML] get_shipping_options - Raw type: ' . gettype($raw));
		error_log('[CTWPML] get_shipping_options - Raw data keys: ' . print_r(is_array($raw) ? array_keys($raw) : 'NAO_ARRAY', true));
		// Labels: *_ch
		error_log('[CTWPML] get_shipping_options - motoboy_ch: ' . ($raw['motoboy_ch'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML] get_shipping_options - sedex_ch: ' . ($raw['sedex_ch'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML] get_shipping_options - pacmini_ch: ' . ($raw['pacmini_ch'] ?? 'NAO_DEFINIDO'));
		// Preços: preco_*
		error_log('[CTWPML] get_shipping_options - preco_motoboy: ' . ($raw['preco_motoboy'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML] get_shipping_options - preco_sedex: ' . ($raw['preco_sedex'] ?? 'NAO_DEFINIDO'));
		error_log('[CTWPML] get_shipping_options - preco_pac: ' . ($raw['preco_pac'] ?? 'NAO_DEFINIDO'));
		// Mostrar RAW completo truncado para debug
		error_log('[CTWPML] get_shipping_options - RAW (primeiros 500 chars): ' . substr(json_encode($raw), 0, 500));
	}

	// Construir lista de opções disponíveis
	// Labels: *_ch (ex: motoboy_ch, sedex_ch, pacmini_ch)
	// Preços: preco_* (ex: preco_motoboy, preco_sedex, preco_pac)
	// Se o label (*_ch) estiver vazio, a modalidade é ocultada
	$options = [];

	// Motoboy (flat_rate:3) - label: motoboy_ch, preço: preco_motoboy
	$motoboy_ch = is_array($raw) ? trim((string) ($raw['motoboy_ch'] ?? '')) : '';
	if (!empty($motoboy_ch)) {
		$preco_motoboy = is_array($raw) ? ($raw['preco_motoboy'] ?? '') : '';
		$options[] = [
			'id'          => 'flat_rate:3',
			'method_id'   => 'flat_rate',
			'instance_id' => '3',
			'label'       => $motoboy_ch,
			'price_text'  => is_numeric($preco_motoboy) ? 'R$ ' . number_format((float) $preco_motoboy, 2, ',', '.') : (string) $preco_motoboy,
			'price_raw'   => $preco_motoboy,
			'type'        => 'motoboy',
		];
		if ($is_debug) {
			error_log('[CTWPML] get_shipping_options - Adicionado Motoboy: ' . $motoboy_ch . ' | Preço: ' . $preco_motoboy);
		}
	}

	// SEDEX (flat_rate:5) - label: sedex_ch, preço: preco_sedex
	$sedex_ch = is_array($raw) ? trim((string) ($raw['sedex_ch'] ?? '')) : '';
	if (!empty($sedex_ch)) {
		$preco_sedex = is_array($raw) ? ($raw['preco_sedex'] ?? '') : '';
		$options[] = [
			'id'          => 'flat_rate:5',
			'method_id'   => 'flat_rate',
			'instance_id' => '5',
			'label'       => $sedex_ch,
			'price_text'  => is_numeric($preco_sedex) ? 'R$ ' . number_format((float) $preco_sedex, 2, ',', '.') : (string) $preco_sedex,
			'price_raw'   => $preco_sedex,
			'type'        => 'sedex',
		];
		if ($is_debug) {
			error_log('[CTWPML] get_shipping_options - Adicionado SEDEX: ' . $sedex_ch . ' | Preço: ' . $preco_sedex);
		}
	}

	// PAC Mini (flat_rate:1) - label: pacmini_ch, preço: preco_pac
	$pacmini_ch = is_array($raw) ? trim((string) ($raw['pacmini_ch'] ?? '')) : '';
	if (!empty($pacmini_ch)) {
		$preco_pac = is_array($raw) ? ($raw['preco_pac'] ?? '') : '';
		$options[] = [
			'id'          => 'flat_rate:1',
			'method_id'   => 'flat_rate',
			'instance_id' => '1',
			'label'       => $pacmini_ch,
			'price_text'  => is_numeric($preco_pac) ? 'R$ ' . number_format((float) $preco_pac, 2, ',', '.') : (string) $preco_pac,
			'price_raw'   => $preco_pac,
			'type'        => 'pacmini',
		];
		if ($is_debug) {
			error_log('[CTWPML] get_shipping_options - Adicionado PAC Mini: ' . $pacmini_ch . ' | Preço: ' . $preco_pac);
		}
	}

	if ($is_debug) {
		error_log('[CTWPML] get_shipping_options - Total de opções: ' . count($options));
	}

	wp_send_json_success(array_merge([
		'options'     => $options,
		'captured_at' => $payload['captured_at'] ?? '',
		'address_id'  => $address_id,
	], ctwpml_dispatch_notice()));
}

add_action('wp_ajax_ctwpml_get_shipping_options', 'ctwpml_handle_get_shipping_options');
add_action('wp_ajax_nopriv_ctwpml_get_shipping_options', 'ctwpml_handle_get_shipping_options');

/**
 * Endpoint AJAX para definir o método de frete selecionado.
 * Salva na sessão do WooCommerce e força recálculo.
 */
function ctwpml_handle_set_shipping_method() {
	$is_debug = function_exists('checkout_tabs_wp_ml_is_debug_enabled') && checkout_tabs_wp_ml_is_debug_enabled();

	if ($is_debug) {
		error_log('[CTWPML] set_shipping_method - INICIANDO');
	}

	check_ajax_referer('ctwpml_set_shipping', '_ajax_nonce');

	// =========================================================
	// Garantir sessão/carrinho do Woo no contexto admin-ajax
	// (em alguns cenários WC()->session vem null e o frete fica 0)
	// =========================================================
	$wc_boot = [
		'has_wc' => (function_exists('WC') && WC()),
		'wc_load_cart_called' => false,
		'init_session_called' => false,
		'init_cart_called' => false,
		'set_customer_cookie_called' => false,
		'session_before' => null,
		'session_after' => null,
		'cart_before' => null,
		'cart_after' => null,
	];
	try {
		$wc_boot['session_before'] = (function_exists('WC') && WC() && WC()->session) ? get_class(WC()->session) : null;
		$wc_boot['cart_before'] = (function_exists('WC') && WC() && WC()->cart) ? 'yes' : 'no';

		if (function_exists('wc_load_cart')) {
			$wc_boot['wc_load_cart_called'] = true;
			wc_load_cart();
		}
		// Alguns ambientes não inicializam a sessão no admin-ajax: tenta inicializar explicitamente.
		if (function_exists('WC') && WC()) {
			if (!WC()->session && method_exists(WC(), 'initialize_session')) {
				$wc_boot['init_session_called'] = true;
				WC()->initialize_session();
			}
			if (!WC()->cart && method_exists(WC(), 'initialize_cart')) {
				$wc_boot['init_cart_called'] = true;
				WC()->initialize_cart();
			}
			// Ajuda a estabilizar a sessão em AJAX (quando aplicável)
			if (WC()->session && method_exists(WC()->session, 'set_customer_session_cookie')) {
				WC()->session->set_customer_session_cookie(true);
				$wc_boot['set_customer_cookie_called'] = true;
			}
		}

		$wc_boot['session_after'] = (function_exists('WC') && WC() && WC()->session) ? get_class(WC()->session) : null;
		$wc_boot['cart_after'] = (function_exists('WC') && WC() && WC()->cart) ? 'yes' : 'no';
	} catch (\Throwable $e) {
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - EXCEPTION no boot WC: ' . $e->getMessage());
		}
	}
	if ($is_debug) {
		error_log('[CTWPML] set_shipping_method - wc_boot: ' . wp_json_encode($wc_boot));
	}

	$method_id = isset($_POST['method_id']) ? sanitize_text_field(wp_unslash($_POST['method_id'])) : '';
	$address_id = isset($_POST['address_id']) ? sanitize_text_field((string) wp_unslash($_POST['address_id'])) : '';

	if ($is_debug) {
		error_log('[CTWPML] set_shipping_method - Method ID recebido: ' . $method_id);
		error_log('[CTWPML] set_shipping_method - Address ID recebido: ' . ($address_id !== '' ? $address_id : 'VAZIO'));
	}

	if (empty($method_id)) {
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - ERRO: Method ID vazio');
		}
		wp_send_json_error(['message' => 'Método de frete não informado.']);
		return;
	}

	$user_id = is_user_logged_in() ? get_current_user_id() : 0;
	if ($address_id === '') {
		// Fallback: usa o endereço selecionado persistido no user_meta.
		$address_id = $user_id > 0 ? ctwpml_addresses_get_selected_id($user_id) : ctwpml_guest_get_selected_id();
	}

	// 0) Sincroniza webhook_shipping na sessão ANTES do cálculo de rates/totals.
	$sync_attempts = [];
	$sync = ctwpml_sync_webhook_shipping_session_from_address_payload($user_id, $address_id, $is_debug);
	$sync_attempts[] = [
		'at' => time(),
		'ok' => (bool) ($sync['ok'] ?? false),
		'reason' => (string) ($sync['reason'] ?? ''),
	];
	if ($is_debug) {
		error_log('[CTWPML] set_shipping_method - webhook_shipping sync: ' . ($sync['ok'] ? 'OK' : 'FAIL') . ' reason=' . ($sync['reason'] ?? ''));
	}

	// =========================================================
	// Diagnóstico definitivo: validar se o rate existe no Woo AGORA
	// (evita fallback silencioso para flat_rate:1 e similares)
	// =========================================================
	$available_rate_ids = [];
	$available_rates_snapshot = [];
	try {
		if (function_exists('WC') && WC() && WC()->cart && WC()->shipping) {
			// Força cálculo para popular rates (em admin-ajax, get_packages() pode vir vazio).
			WC()->cart->calculate_shipping();
			WC()->cart->calculate_totals();

			$packages = WC()->shipping->get_packages();
			if (!is_array($packages) || empty($packages)) {
				// Fallback: calcula via shipping packages do cart.
				$cart_packages = WC()->cart->get_shipping_packages();
				if (is_array($cart_packages) && !empty($cart_packages)) {
					WC()->shipping->calculate_shipping($cart_packages);
					$packages = WC()->shipping->get_packages();
				}
			}

			foreach ((array) $packages as $pIndex => $pkg) {
				if (empty($pkg['rates']) || !is_array($pkg['rates'])) {
					continue;
				}
				foreach ($pkg['rates'] as $rate_id => $rate) {
					$rid = (string) $rate_id;
					$available_rate_ids[] = $rid;
					$available_rates_snapshot[] = [
						'package' => (int) $pIndex,
						'id'      => $rid,
						'label'   => is_object($rate) && method_exists($rate, 'get_label') ? (string) $rate->get_label() : '',
						'cost'    => is_object($rate) && method_exists($rate, 'get_cost') ? $rate->get_cost() : '',
					];
				}
			}

			// Fallback extra: rates em sessão (shipping_for_package_0...)
			if (empty($available_rate_ids) && WC()->session) {
				for ($i = 0; $i < 5; $i++) {
					$k = 'shipping_for_package_' . $i;
					$session_pkg = WC()->session->get($k);
					if (!is_array($session_pkg) || empty($session_pkg['rates']) || !is_array($session_pkg['rates'])) {
						continue;
					}
					foreach ($session_pkg['rates'] as $rate_id => $rate) {
						$rid = (string) $rate_id;
						$available_rate_ids[] = $rid;
						$available_rates_snapshot[] = [
							'package' => (int) $i,
							'id'      => $rid,
							'label'   => is_object($rate) && method_exists($rate, 'get_label') ? (string) $rate->get_label() : '',
							'cost'    => is_object($rate) && method_exists($rate, 'get_cost') ? $rate->get_cost() : '',
						];
					}
				}
			}
		}
	} catch (\Throwable $e) {
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - EXCEPTION ao ler rates: ' . $e->getMessage());
		}
	}

	$available_rate_ids = array_values(array_unique(array_filter($available_rate_ids)));
	$requested_exists = in_array($method_id, $available_rate_ids, true);
	$validation_skipped = empty($available_rate_ids);

	if ($is_debug) {
		error_log('[CTWPML] set_shipping_method - Available rate ids: ' . implode(', ', $available_rate_ids));
		error_log('[CTWPML] set_shipping_method - Requested exists? ' . ($requested_exists ? 'YES' : 'NO') . ' | requested=' . $method_id);
		error_log('[CTWPML] set_shipping_method - Available rates snapshot (first 15): ' . substr(print_r(array_slice($available_rates_snapshot, 0, 15), true), 0, 2000));
	}

	// Só bloquear se conseguimos validar (lista não vazia).
	if (!$validation_skipped && !$requested_exists) {
		wp_send_json_error([
			'message' => 'Método de frete solicitado não existe no WooCommerce neste momento (provável mismatch de instance_id).',
			'requested' => $method_id,
			'available_rate_ids' => $available_rate_ids,
			'available_rates' => $is_debug ? $available_rates_snapshot : [],
		]);
		return;
	}

	// Salvar na sessão do WooCommerce
	if (WC()->session) {
		WC()->session->set('chosen_shipping_methods', [$method_id]);
		WC()->session->set('ctwpml_selected_shipping_method', $method_id);
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - Salvo em chosen_shipping_methods: ' . $method_id);
		}
	} else {
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - AVISO: WC()->session não disponível');
		}
	}

	// Forçar recálculo do carrinho
	$cart_set_session_called = false;
	if (WC()->cart) {
		// Evita reuse de cache de rates no admin-ajax (shipping_for_package_*).
		$cache_clear = ctwpml_clear_wc_shipping_cache(5, $is_debug);
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - shipping cache cleared before totals: ' . wp_json_encode($cache_clear));
		}
		WC()->cart->calculate_shipping();
		WC()->cart->calculate_totals();
		// CRÍTICO: persistir em sessão, senão shipping_total pode voltar 0 em requisições subsequentes.
		if (method_exists(WC()->cart, 'set_session')) {
			WC()->cart->set_session();
			$cart_set_session_called = true;
		}
		// Reafirma o método escolhido após recálculo (evita overwrite por hooks/temas).
		if (WC()->session) {
			WC()->session->set('chosen_shipping_methods', [$method_id]);
			WC()->session->set('ctwpml_selected_shipping_method', $method_id);
		}
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - Carrinho recalculado');
			error_log('[CTWPML] set_shipping_method - Novo total: ' . WC()->cart->get_total());
			error_log('[CTWPML] set_shipping_method - cart_set_session_called: ' . ($cart_set_session_called ? 'yes' : 'no'));
		}
	} else {
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - AVISO: WC()->cart não disponível');
		}
	}

	// =========================================================
	// Retry do sync: em alguns ambientes, a sessão só fica disponível APÓS wc_load_cart/cálculo.
	// Se falhou por no_wc_session, tenta de novo e recalcula para aplicar os custos do override.
	// =========================================================
	$did_retry_sync = false;
	if (!(bool) ($sync['ok'] ?? false) && (string) ($sync['reason'] ?? '') === 'no_wc_session' && WC()->session) {
		$did_retry_sync = true;
		$sync2 = ctwpml_sync_webhook_shipping_session_from_address_payload($user_id, $address_id, $is_debug);
		$sync_attempts[] = [
			'at' => time(),
			'ok' => (bool) ($sync2['ok'] ?? false),
			'reason' => (string) ($sync2['reason'] ?? ''),
		];
		if ($is_debug) {
			error_log('[CTWPML] set_shipping_method - webhook_shipping sync RETRY: ' . ($sync2['ok'] ? 'OK' : 'FAIL') . ' reason=' . ($sync2['reason'] ?? ''));
		}
		if ((bool) ($sync2['ok'] ?? false)) {
			$sync = $sync2;
			// Recalcula novamente agora que webhook_shipping foi setado
			if (WC()->cart) {
				$cache_clear2 = ctwpml_clear_wc_shipping_cache(5, $is_debug);
				if ($is_debug) {
					error_log('[CTWPML] set_shipping_method - shipping cache cleared before totals (retry): ' . wp_json_encode($cache_clear2));
				}
				WC()->cart->calculate_shipping();
				WC()->cart->calculate_totals();
				if (method_exists(WC()->cart, 'set_session')) {
					WC()->cart->set_session();
					$cart_set_session_called = true;
				}
			}
		}
	}

	$chosen_methods_raw = (WC()->session) ? WC()->session->get('chosen_shipping_methods') : null;
	$applied_method = '';
	if (is_array($chosen_methods_raw) && !empty($chosen_methods_raw)) {
		$applied_method = (string) $chosen_methods_raw[0];
	}
	$web_session = (WC()->session) ? WC()->session->get('webhook_shipping') : null;

	$response = [
		'chosen_method'       => $method_id,
		'applied_method'      => $applied_method,
		'cart_total'          => WC()->cart ? WC()->cart->get_total() : '',
		'cart_shipping_total' => WC()->cart ? WC()->cart->get_shipping_total() : '',
	];
	$response['wc_boot'] = $is_debug ? $wc_boot : null;
	$response['cart_set_session_called'] = $cart_set_session_called;
	$response['chosen_shipping_methods'] = $chosen_methods_raw;
	$response['has_wc_session'] = (bool) (WC()->session);
	$response['has_wc_cart'] = (bool) (WC()->cart);
	$response['did_retry_webhook_sync'] = $did_retry_sync;
	$response['webhook_sync_attempts'] = $is_debug ? $sync_attempts : null;
	$response['requested_exists'] = $requested_exists;
	$response['validation_skipped'] = $validation_skipped;
	$response['webhook_synced'] = (bool) ($sync['ok'] ?? false);
	$response['webhook_sync_reason'] = (string) ($sync['reason'] ?? '');
	if ($is_debug && !empty($sync['values'])) {
		$response['webhook_values'] = $sync['values'];
	}
	if ($is_debug) {
		$response['available_rate_ids'] = $available_rate_ids;
		// Snapshot do webhook_shipping que está na sessão (pra validar se o override tem dados)
		$response['webhook_shipping_session'] = is_array($web_session) ? $web_session : $web_session;
	}

	if ($is_debug) {
		error_log('[CTWPML] set_shipping_method - Resposta: ' . print_r($response, true));
	}

	// Read-only observers receive the successful server selection; never hold up checkout.
	try { do_action('ctwpml_shipping_selected', $address_id, $applied_method, $available_rates_snapshot, $response); } catch (\Throwable $error) {}
	wp_send_json_success($response);
}

add_action('wp_ajax_ctwpml_set_shipping_method', 'ctwpml_handle_set_shipping_method');
add_action('wp_ajax_nopriv_ctwpml_set_shipping_method', 'ctwpml_handle_set_shipping_method');

function ctwpml_contact_phone_for_woo(string $whatsapp, string $phone_full, string $country_code, string $dial_code = ''): array {
	$source = trim($phone_full) !== '' ? trim($phone_full) : trim($whatsapp);
	$digits = preg_replace('/\D+/', '', $source);
	$country = strtoupper(trim($country_code));
	$explicit_international = strpos($source, '+') === 0;
	$brazil = $explicit_international
		? strpos($digits, '55') === 0
		: ($country === 'BR' || ($country === '' && in_array(strlen($digits), [12, 13], true) && strpos($digits, '55') === 0));
	$ddi_count = 0;
	if ($brazil && (($explicit_international && strpos($digits, '55') === 0) || (in_array(strlen($digits), [12, 13], true) && strpos($digits, '55') === 0))) {
		$ddi_count = 1;
	}
	if ($brazil && in_array(strlen($digits), [14, 15], true) && strpos($digits, '5555') === 0) {
		$ddi_count = 2;
	}
	$prefix = $explicit_international ? ctwpml_contact_dial_code($dial_code, $source) : '';
	$prefix_length = $ddi_count ? $ddi_count * 2 : ($prefix !== '' ? strlen($prefix) - 1 : 0);
	$woo_digits = substr($digits, $prefix_length);
	$valid = $brazil
		? in_array(strlen($woo_digits), [10, 11], true) && (strlen($digits) <= 11 || $ddi_count > 0)
		: $woo_digits !== '' && strlen($digits) >= 8 && strlen($digits) <= 15;
	if ($explicit_international && $dial_code !== '' && $prefix === '') {
		$valid = false;
	}
	if (!$valid && trim($phone_full) !== '' && trim($whatsapp) !== '') {
		$fallback = ctwpml_contact_phone_for_woo($whatsapp, '', $country_code);
		if ($fallback['valid']) {
			return $fallback;
		}
	}

	return [
		'country' => $brazil ? 'BR' : ($explicit_international && $country === 'BR' ? 'XX' : $country),
		'source_length' => strlen($digits),
		'woo_digits' => $valid ? $woo_digits : '',
		'woo_length' => $valid ? strlen($woo_digits) : 0,
		'removed_ddi' => $prefix_length > 0,
		'ddi_count' => $ddi_count ?: ($prefix_length > 0 ? 1 : 0),
		'valid' => $valid,
		'reason' => $valid ? '' : ($brazil ? 'invalid_br_length' : 'invalid_international_length'),
	];
}

function ctwpml_contact_dial_code(string $dial_code, string $phone_full): string {
	$dial_code = trim($dial_code);
	if (!preg_match('/^\+[1-9][0-9]{0,3}$/D', $dial_code)) {
		return '';
	}
	$digits = preg_replace('/\D+/', '', $phone_full);
	$prefix = substr($dial_code, 1);
	return strpos($digits, $prefix) === 0 && strlen($digits) > strlen($prefix) ? $dial_code : '';
}

function ctwpml_log_contact_phone_shape(string $stage, array $shape): void {
	if (!function_exists('ctwpml_write_isolated_debug_log')) {
		return;
	}
	ctwpml_write_isolated_debug_log('info', '[CTWPML_PHONE] ' . wp_json_encode([
		'stage' => $stage,
		'country' => $shape['country'],
		'source_length' => $shape['source_length'],
		'woo_length' => $shape['woo_length'],
		'removed_ddi' => $shape['removed_ddi'],
		'ddi_count' => $shape['ddi_count'],
		'valid' => $shape['valid'],
		'reason' => $shape['reason'],
	]));
}

function ctwpml_apply_contact_meta_to_user(int $user_id, array $input, bool $is_admin = false): array {
	$whatsapp = isset($input['whatsapp']) ? sanitize_text_field((string) $input['whatsapp']) : '';
	$phone_full = isset($input['phone_full']) ? sanitize_text_field((string) $input['phone_full']) : '';
	$country_code = isset($input['country_code']) ? sanitize_text_field((string) $input['country_code']) : '';
	$dial_code = isset($input['dial_code']) ? sanitize_text_field((string) $input['dial_code']) : '';
	$cpf = isset($input['cpf']) ? sanitize_text_field((string) $input['cpf']) : '';

	$updated = false;

	if ($whatsapp !== '' || $phone_full !== '') {
		$phone_shape = ctwpml_contact_phone_for_woo($whatsapp, $phone_full, $country_code, $dial_code);
		ctwpml_log_contact_phone_shape('user_meta_save', $phone_shape);
		if ($phone_shape['valid']) {
			update_user_meta($user_id, '_ctwpml_whatsapp', $phone_shape['woo_digits']);
			update_user_meta($user_id, 'billing_cellphone', $phone_shape['woo_digits']);
			$updated = true;
		}
	}

	if (!empty($phone_full)) {
		$full_shape = ctwpml_contact_phone_for_woo('', $phone_full, $country_code, $dial_code);
		$pf = trim((string) $phone_full);
		$pf = preg_replace('/[^\d\+]+/', '', $pf);
		$pf_digits = preg_replace('/\D+/', '', $pf);
		if ($full_shape['valid']) {
			$pf = $full_shape['country'] === 'BR' ? '+55' . $full_shape['woo_digits'] : '+' . $pf_digits;
			update_user_meta($user_id, '_ctwpml_phone_full', $pf);
			$updated = true;
		}
	}
	if (!empty($country_code)) {
		$cc = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $country_code));
		if ($cc !== '' && strlen($cc) <= 3) {
			update_user_meta($user_id, '_ctwpml_country_code', $cc);
			$updated = true;
		}
	}
	if (!empty($full_shape['valid'])) {
		$valid_dial_code = ctwpml_contact_dial_code($dial_code, $pf);
		if ($valid_dial_code === '') {
			delete_user_meta($user_id, '_ctwpml_dial_code');
		} else {
			update_user_meta($user_id, '_ctwpml_dial_code', $valid_dial_code);
		}
	}

	$cpf_locked = get_user_meta($user_id, '_ctwpml_cpf_locked', true);
	if (!empty($cpf) && (!$cpf_locked || $is_admin)) {
		$cpf_digits = preg_replace('/\D/', '', $cpf);
		if (strlen($cpf_digits) === 11) {
			update_user_meta($user_id, '_ctwpml_cpf', $cpf_digits);
			update_user_meta($user_id, 'billing_cpf', $cpf_digits);
			if (!$cpf_locked) {
				update_user_meta($user_id, '_ctwpml_cpf_locked', '1');
				$cpf_locked = '1';
			}
			$updated = true;
		}
	}

	return [
		'updated' => $updated,
		'cpf_locked' => (bool) $cpf_locked,
	];
}

// Obter dados de contato (WhatsApp e CPF) do usuário
add_action('wp_ajax_ctwpml_get_contact_meta', function (): void {
	error_log('[CTWPML] get_contact_meta - INICIANDO');

	if (!is_user_logged_in()) {
		$guest = ctwpml_guest_contact_meta_get();
		wp_send_json_success([
			'whatsapp' => $guest['whatsapp'] ?? '',
			'phone_full' => $guest['phone_full'] ?? '',
			'country_code' => $guest['country_code'] ?? '',
			'dial_code' => $guest['dial_code'] ?? '',
			'cpf' => $guest['cpf'] ?? '',
			'email' => $guest['email'] ?? '',
			'cpf_locked' => false,
		]);
		return;
	}

	$user_id = get_current_user_id();
	
	// Tentamos ler dos nossos metas e fallback para billing_cpf do Woo
	$whatsapp = get_user_meta($user_id, '_ctwpml_whatsapp', true);
	if (empty($whatsapp)) {
		$whatsapp = get_user_meta($user_id, 'billing_cellphone', true);
	}

	// v2.0 [2.3] Telefone internacional (E.164 + metadados)
	$phone_full = get_user_meta($user_id, '_ctwpml_phone_full', true);
	$country_code = get_user_meta($user_id, '_ctwpml_country_code', true);
	$dial_code = get_user_meta($user_id, '_ctwpml_dial_code', true);
	$phone_shape = ctwpml_contact_phone_for_woo((string) $whatsapp, (string) $phone_full, (string) $country_code, (string) $dial_code);
	if ($phone_shape['valid']) {
		$whatsapp = $phone_shape['woo_digits'];
	}
	$billing_country = strtoupper((string) get_user_meta($user_id, 'billing_country', true));
	if (empty($phone_full) && !empty($whatsapp) && ($country_code === 'BR' || ($country_code === '' && $billing_country === 'BR'))) {
		// Fallback BR: monta +55 + dígitos nacionais se parecer celular BR
		$digits = preg_replace('/\D+/', '', (string) $whatsapp);
		if (strlen($digits) === 10 || strlen($digits) === 11) {
			$phone_full = '+55' . $digits;
			if (empty($country_code)) {
				$country_code = 'BR';
			}
			if (empty($dial_code)) {
				$dial_code = '+55';
			}
		}
	}
	
	$cpf = get_user_meta($user_id, '_ctwpml_cpf', true);
	if (empty($cpf)) {
		$cpf = get_user_meta($user_id, 'billing_cpf', true);
	}
	
	$cpf_locked = get_user_meta($user_id, '_ctwpml_cpf_locked', true);
	$email = get_user_meta($user_id, 'billing_email', true);
	if (empty($email)) {
		$user = get_userdata($user_id);
		if ($user && !empty($user->user_email)) {
			$email = (string) $user->user_email;
		}
	}

	// Diagnóstico sem dados pessoais: o arquivo padrão do PHP é compartilhado pelo site.
	error_log('[CTWPML] get_contact_meta - summary: has_phone=' . (!empty($phone_full) || !empty($whatsapp) ? 'yes' : 'no') . ' has_cpf=' . (!empty($cpf) ? 'yes' : 'no') . ' has_email=' . (!empty($email) ? 'yes' : 'no') . ' cpf_locked=' . ($cpf_locked ? 'yes' : 'no') . ' country=' . ($country_code !== '' ? 'set' : 'empty'));

	wp_send_json_success([
		'whatsapp' => $whatsapp ?: '',
		'phone_full' => $phone_full ?: '',
		'country_code' => $country_code ?: '',
		'dial_code' => $dial_code ?: '',
		'cpf' => $cpf ?: '',
		'email' => $email ? sanitize_email((string) $email) : '',
		'cpf_locked' => (bool) $cpf_locked,
	]);
});

// Salvar dados de contato (WhatsApp e CPF)
add_action('wp_ajax_ctwpml_save_contact_meta', function (): void {
	error_log('[CTWPML] save_contact_meta - INICIANDO');

	if (!is_user_logged_in()) {
		$email = isset($_POST['email']) ? sanitize_email((string) $_POST['email']) : '';
		if (!empty($email) && !is_email($email)) {
			$email = '';
		}
		$guest = [
			'whatsapp' => isset($_POST['whatsapp']) ? sanitize_text_field((string) $_POST['whatsapp']) : '',
			'phone_full' => isset($_POST['phone_full']) ? sanitize_text_field((string) $_POST['phone_full']) : '',
			'country_code' => isset($_POST['country_code']) ? sanitize_text_field((string) $_POST['country_code']) : '',
			'dial_code' => isset($_POST['dial_code']) ? sanitize_text_field((string) $_POST['dial_code']) : '',
			'cpf' => isset($_POST['cpf']) ? sanitize_text_field((string) $_POST['cpf']) : '',
			'email' => $email,
		];
		$phone_shape = ctwpml_contact_phone_for_woo((string) $guest['whatsapp'], (string) $guest['phone_full'], (string) $guest['country_code'], (string) $guest['dial_code']);
		ctwpml_log_contact_phone_shape('guest_session_save', $phone_shape);
		if ($phone_shape['valid']) {
			$guest['whatsapp'] = $phone_shape['woo_digits'];
		}
		if ($guest['phone_full'] !== '') {
			$full_shape = ctwpml_contact_phone_for_woo('', (string) $guest['phone_full'], (string) $guest['country_code'], (string) $guest['dial_code']);
			$guest['phone_full'] = $full_shape['valid']
				? ($full_shape['country'] === 'BR' ? '+55' . $full_shape['woo_digits'] : '+' . preg_replace('/\D+/', '', (string) $guest['phone_full']))
				: '';
		}
		$guest['dial_code'] = ctwpml_contact_dial_code($guest['dial_code'], $guest['phone_full']);
		ctwpml_guest_contact_meta_set($guest);
		wp_send_json_success([
			'message' => 'Dados processados',
			'updated' => true,
			'cpf_locked' => false,
		]);
		return;
	}

	$user_id = get_current_user_id();
	error_log('[CTWPML] save_contact_meta - User ID: ' . $user_id);

	$payload = [
		'whatsapp' => isset($_POST['whatsapp']) ? sanitize_text_field((string) $_POST['whatsapp']) : '',
		'phone_full' => isset($_POST['phone_full']) ? sanitize_text_field((string) $_POST['phone_full']) : '',
		'country_code' => isset($_POST['country_code']) ? sanitize_text_field((string) $_POST['country_code']) : '',
		'dial_code' => isset($_POST['dial_code']) ? sanitize_text_field((string) $_POST['dial_code']) : '',
		'cpf' => isset($_POST['cpf']) ? sanitize_text_field((string) $_POST['cpf']) : '',
	];
	$is_admin = current_user_can('manage_woocommerce');
	$res = ctwpml_apply_contact_meta_to_user($user_id, $payload, $is_admin);

	wp_send_json_success([
		'message' => 'Dados processados',
		'updated' => (bool) $res['updated'],
		'cpf_locked' => (bool) $res['cpf_locked'],
	]);
});

add_action('wp_ajax_nopriv_ctwpml_get_contact_meta', function () {
	do_action('wp_ajax_ctwpml_get_contact_meta');
});

add_action('wp_ajax_nopriv_ctwpml_save_contact_meta', function () {
	do_action('wp_ajax_ctwpml_save_contact_meta');
});


