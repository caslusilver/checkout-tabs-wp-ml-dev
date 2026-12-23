<?php

if (!defined('ABSPATH')) exit;

final class PPWOO_Routes {
    public const WORKER = 'ppwoo_send_route_order';
    private const STALE_SECONDS = 180;

    public static function enabled(): bool {
        return get_option('ppwoo_routes_enabled', 'no') === 'yes';
    }

    public static function init(): void {
        add_action('wp_ajax_ppwoo_routes', [__CLASS__, 'ajax']);
        add_action(self::WORKER, [__CLASS__, 'work'], 10, 1);
    }

    private static function conflict(string $message = 'A rota mudou em outra aba. Atualize o painel e tente novamente.'): void {
        throw new DomainException($message, 409);
    }

    private static function order(int $id): WC_Order {
        $order = wc_get_order($id);
        if (!$order instanceof WC_Order || $order->get_status() !== 'processing' || !PPWOO_Utils::is_motoboy_shipping($order)) {
            throw new DomainException('Um pedido deixou de estar disponível para Motoboy. Atualize a seleção.', 409);
        }
        return $order;
    }

    private static function ids($values): array {
        if (!is_array($values) || !$values || count($values) > PPWOO_Route_Calculation::LIMIT) {
            throw new DomainException('Selecione de 1 a ' . PPWOO_Route_Calculation::LIMIT . ' pedidos por cálculo ou ação.', 422);
        }
        $ids = array_map([__CLASS__, 'id'], $values);
        if (count(array_unique($ids)) !== count($ids)) throw new DomainException('A seleção contém pedidos repetidos.', 422);
        return $ids;
    }

    private static function id($value): int {
        if (!is_int($value) || $value <= 0) throw new DomainException('Identificador inválido.', 422);
        return $value;
    }

    private static function route(array $input, bool $lock = false, ?string $state = null): array {
        $route = PPWOO_Routes_Store::route(self::id($input['route_id'] ?? null), $lock);
        if (!$route || ($state !== null && $route['state'] !== $state) ||
            ($lock && $route['revision'] !== ($input['revision'] ?? null))) self::conflict();
        return $route;
    }

    private static function summary(int $id): array {
        $order = wc_get_order($id);
        if (!$order instanceof WC_Order) return ['id' => $id, 'number' => (string) $id, 'missing' => true];
        $address = PPWOO_Route_Calculation::address($order);
        $name = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name()) ?:
            trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        $destination = implode(', ', array_filter($address, 'strlen'));
        $street_address = implode(', ', array_filter([
            $address['street'], $address['number'], $address['neighborhood'], $address['city'],
        ], 'strlen'));
        $complement = PPWOO_Utils::get_delivery_complement($order);
        $phone = (string) PPWOO_Utils::get_billing_cellphone($order);
        $contact = PPWOO_Utils::get_customer_phone_parts($order);
        $whatsapp = PPWOO_Utils::get_customer_whatsapp_url($order);
        return [
            'id' => $id, 'number' => $order->get_order_number(),
            'name' => $name, 'address' => $destination, 'address_copy' => $street_address,
            'address_route_copy' => implode(', ', array_filter([$address['street'], $address['number'], $address['neighborhood'], $address['city'], $address['state']], 'strlen')),
            'address_display' => $address['street'] . ($address['number'] !== '' ? ' nº ' . $address['number'] : '') .
                ($address['neighborhood'] !== '' ? ', ' . $address['neighborhood'] : '') . ($address['city'] !== '' ? ', ' . $address['city'] : ''),
            'postcode' => $address['postcode'], 'complement' => $complement,
            'phone' => $contact['national'], 'dial_code' => $contact['dial_code'], 'phone_country' => $contact['country'], 'whatsapp' => $whatsapp,
            'delivery_message' => PPWOO_Utils::delivery_message($name, $whatsapp ?: $phone, $street_address, $address['postcode'],
                $complement, $address['street'] && ($address['city'] || $address['postcode']) ? $destination : ''),
            'shipping_paid' => (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(),
            'currency' => $order->get_currency(),
        ];
    }

    private static function dashboard(int $history_before = 0, bool $history = false): array {
        $records = PPWOO_Routes_Store::listing($history ? 'closed' : 'active', $history_before);
        $next = 0;
        if ($history && count($records) > 20) {
            array_pop($records);
            $next = end($records)['id'];
        }
        $routes = [];
        foreach ($records as $route) {
            $stops = [];
            foreach (PPWOO_Routes_Store::route_stops($route['id']) as $stop) {
                $order = self::summary($stop['order_id']);
                $order['position'] = $stop['position'];
                $order['delivery_state'] = $stop['delivery_state'];
                $order['event_state'] = self::stale($stop) ? 'uncertain' : $stop['event_state'];
                $order['code'] = $stop['details']['result_code'] ?? '';
                $order['attempt'] = $stop['attempt'];
                $order['cost'] = $stop['details']['cost'] ?? '';
                $order['deadline'] = $stop['details']['deadline'] ?? '';
                $stops[] = $order;
            }
            $details = $route['details'];
            $routes[] = [
                'id' => $route['id'], 'slot' => $route['slot'], 'state' => $route['state'], 'revision' => $route['revision'],
                'sheet' => ($route['state'] === 'draft' || !empty($details['sheet_pending'])) ? ($details['sheet'] ?? []) : [],
                'quick_handoff' => !empty($details['quick_handoff']), 'sheet_pending' => !empty($details['sheet_pending']),
                'shared_phone' => $details['shared_phone'] ?? '',
                'can_undo_handoff' => self::can_undo_handoff($route, $stops),
                'trip' => $route['state'] !== 'draft' ? self::trip_summary($details['sheet'] ?? []) : null,
                'departed_at' => $details['departed_at'] ?? '',
                'route_changed' => !empty($details['route_changed']),
                'calculation' => $route['state'] === 'draft' ? self::current_calculation($route, $stops) : ($details['dispatched_calculation'] ?? PPWOO_Route_Calculation::public_result(PPWOO_Route_Calculation::get($details['calc'] ?? ''))),
                'stops' => $stops,
            ];
        }
        return ['routes' => $routes, 'history_next' => $next, 'retry_uncertain' => self::can_retry_uncertain(),
            'quick_enabled' => class_exists('CTWPML_Driver_Panel') && CTWPML_Driver_Panel::enabled()];
    }

    /** Leitura administrativa de campos conhecidos, sem devolver detalhes internos da rota. */
    private static function trip_summary(array $sheet): array {
        $phone = PPWOO_Utils::sanitize_phone((string) ($sheet['phone'] ?? ''));
        $international = in_array(strlen($phone), [10, 11], true) ? '55' . $phone : $phone;
        $valid = preg_match('/^55\d{10,11}$/D', $international);
        $code = (string) ($sheet['code'] ?? '');
        return [
            'phone' => $phone, 'whatsapp' => $valid ? 'https://wa.me/' . $international : '',
            'link' => esc_url_raw((string) ($sheet['link'] ?? ''), ['http', 'https']),
            'code' => preg_match('/^[0-9]{1,10}$/D', $code) ? $code : '',
        ];
    }

    private static function plan(array $input): array {
        $ids = self::ids($input['order_ids'] ?? null);
        $orders = [];
        foreach ($ids as $id) {
            $stop = PPWOO_Routes_Store::stop($id);
            if ($stop) {
                $route = PPWOO_Routes_Store::route($stop['route_id']);
                if (!$route || $route['state'] !== 'draft') self::conflict('Um pedido já saiu para entrega.');
            }
            $orders[] = self::order($id);
        }
        $calc = PPWOO_Route_Calculation::calculate($orders, 0);
        return ['calculation' => PPWOO_Route_Calculation::public_result($calc), 'orders' => array_map([__CLASS__, 'summary'], $ids)];
    }

    private static function current_calculation(array $route, array $stops): ?array {
        $calc = PPWOO_Route_Calculation::route_plan($route);
        if (!$calc) return null;
        try {
            $orders = array_map([__CLASS__, 'order'], array_column($stops, 'id'));
            if ($calc['fingerprint'] !== PPWOO_Route_Calculation::fingerprint($orders)) return null;
        } catch (DomainException $error) { return null; }
        return PPWOO_Route_Calculation::public_result($calc);
    }

    private static function change_group(array $input): void {
        $order_id = self::id($input['order_id'] ?? null);
        $slot = $input['slot'] ?? null;
        if (!is_int($slot) || $slot < -1 || $slot > 1000) throw new DomainException('Grupo inválido.', 422);
        self::order($order_id);
        PPWOO_Routes_Store::transaction(static function () use ($input, $order_id, $slot) {
            $stop = PPWOO_Routes_Store::stop($order_id, true);
            $source = $stop ? PPWOO_Routes_Store::route($stop['route_id'], true) : null;
            if ($stop && (!$source || $source['state'] !== 'draft' || $stop['delivery_state'] !== 'draft')) self::conflict();
            if (($source['id'] ?? 0) !== ($input['source_id'] ?? 0) ||
                ($source && $source['revision'] !== ($input['source_revision'] ?? null))) self::conflict();
            if (!$source) {
                $calc = PPWOO_Route_Calculation::get(is_string($input['preview'] ?? null) ? $input['preview'] : '');
                if (!$calc || $calc['owner'] !== get_current_user_id() || !in_array($order_id, $calc['input_ids'], true)) {
                    self::conflict('Calcule novamente para atualizar a prévia.');
                }
            }
            if ($source && $slot === $source['slot']) return;
            if ($slot === 0) {
                if (!$source) return;
                PPWOO_Routes_Store::remove_stop($order_id);
            } else {
                if ($slot === -1) {
                    $slot = 1;
                    while ($slot <= 1000 && PPWOO_Routes_Store::by_slot($slot)) $slot++;
                    if ($slot > 1000) self::conflict('Não há vagas para novas rotas em preparação.');
                }
                $target = PPWOO_Routes_Store::by_slot($slot);
                if (($target['id'] ?? 0) !== ($input['target_id'] ?? 0) ||
                    ($target && $target['revision'] !== ($input['target_revision'] ?? null))) self::conflict();
                if (!$target) $target = PPWOO_Routes_Store::route(PPWOO_Routes_Store::create_route($slot), true);
                $members = PPWOO_Routes_Store::route_stops($target['id']);
                if (count($members) >= PPWOO_Route_Calculation::LIMIT) self::conflict('O grupo atingiu o limite de pedidos.');
                $stop = [
                    'new' => !$source, 'order_id' => $order_id, 'route_id' => $target['id'],
                    'position' => $members ? end($members)['position'] + 1 : 1, 'delivery_state' => 'draft',
                    'event_state' => 'waiting', 'attempt' => 0, 'details' => $source ? ($stop['details'] ?? []) : [],
                ];
                PPWOO_Routes_Store::save_stop($stop);
                unset($target['details']['calc'], $target['details']['calculation_plan']);
                PPWOO_Routes_Store::save_route($target);
            }
            if ($source) {
                if (!PPWOO_Routes_Store::route_stops($source['id'])) {
                    PPWOO_Routes_Store::remove_empty_draft($source['id']);
                } else {
                    unset($source['details']['calc'], $source['details']['calculation_plan']);
                    PPWOO_Routes_Store::save_route($source);
                }
            }
            PPWOO_Debug::info('Rotas: agrupamento atualizado', ['order_id' => $order_id, 'from' => $source['id'] ?? 0, 'to' => $target['id'] ?? 0]);
        });
    }

    /** Administrative correction at any route stage; never cancels a payment or sends a message. */
    private static function detach(array $input): void {
        if (!current_user_can('manage_options')) throw new DomainException('Retirada restrita ao administrador.', 403);
        if (($input['confirmed'] ?? false) !== true) throw new DomainException('Confirme a retirada do pedido.', 422);
        $order_id = self::id($input['order_id'] ?? null);
        PPWOO_Routes_Store::transaction(static function () use ($input, $order_id) {
            $route = self::route($input, true);
            $stop = PPWOO_Routes_Store::stop($order_id, true);
            if (!$stop || $stop['route_id'] !== $route['id']) self::conflict();
            $route['details']['removed_stops'][] = ['at' => gmdate('c'), 'by' => get_current_user_id(), 'stop' => $stop];
            $order = wc_get_order($order_id);
            if ($order instanceof WC_Order && (int)$order->get_meta('_ppwoo_dispatch_route_id') === $route['id']) {
                foreach (['_ppwoo_dispatch_route_id','_packing_panel_tracking_link','_packing_panel_delivery_deadline',
                    '_packing_panel_shipping_paid_cost','_packing_panel_finalization_code','_packing_panel_motoboy_whatsapp'] as $key) $order->delete_meta_data($key);
                $order->save();
                if ($stop['delivery_state'] !== 'closed' && $order->get_status() === 'completed' &&
                    !$order->update_status('processing', 'Retirado da rota pelo administrador para reorganizar a entrega.')) throw new DomainException('Não foi possível devolver o pedido à preparação.', 503);
            }
            PPWOO_Routes_Store::remove_stop($order_id);
            $remaining = PPWOO_Routes_Store::route_stops($route['id']);
            if ($route['state'] !== 'draft') {
                $last_order = $remaining ? end($remaining)['order_id'] : 0;
                foreach ($remaining as $member) { $member['details']['last_stop'] = $member['order_id'] === $last_order; unset($member['details']['eta_at']); PPWOO_Routes_Store::save_stop($member); }
                $route['details']['route_changed'] = true;
                if (isset($route['details']['dispatched_calculation'])) {
                    $calc = &$route['details']['dispatched_calculation'];
                    $calc['stops'] = array_values(array_filter($calc['stops'] ?? [], static fn($item) => $item['order_id'] !== $order_id));
                    $calc['destination_order_id'] = $calc['stops'] ? end($calc['stops'])['order_id'] : 0;
                    // The previous polyline/ETA crosses the removed stop. Keep remaining pins,
                    // but never advertise obsolete geometry as the corrected itinerary.
                    $calc['path'] = []; unset($calc['duration_seconds'], $calc['distance_meters']);
                    unset($calc);
                }
            }
            if (isset($route['details']['driver'])) {
                $driver = $route['details']['driver'];
                $current_id = $driver['stops'][$driver['current']]['id'] ?? 0;
                $driver['stops'] = array_values(array_filter($driver['stops'], static fn($item) => $item['id'] !== $order_id));
                $current = array_search($current_id, array_column($driver['stops'], 'id'), true);
                if ($current === false) {
                    $pending = array_keys(array_filter($driver['stops'], static fn($item) => $item['state'] !== 'delivered'));
                    $current = $pending ? reset($pending) : max(0, count($driver['stops']) - 1);
                    if ($pending && $driver['stops'][$current]['state'] === 'ready') {
                        $driver['stops'][$current]['state'] = 'started';$driver['stops'][$current]['started_at'] = gmdate('c');
                        $driver['status'] = 'started';
                    } elseif (!$pending) $driver['status'] = 'completed';
                }
                $driver['current'] = $current;$driver['version']++;
                unset($driver['operator_start']);$route['details']['driver'] = $driver;
            }
            if ($route['state'] === 'draft') unset($route['details']['calc'], $route['details']['calculation_plan']);
            if (!$remaining) {
                $route['state'] = 'closed';$route['details']['sheet_pending'] = false;
                if (!isset($route['details']['driver'])) $route['details']['driver'] = ['version'=>1,'current'=>0,'status'=>'completed','stops'=>[],'receipts'=>[],'devices'=>[]];
            }
            PPWOO_Routes_Store::save_route($route);
            PPWOO_Debug::info('Rotas: pedido retirado pelo administrador', ['route_id'=>$route['id'],'order_id'=>$order_id]);
        });
    }

    private static function recalculate(array $input): void {
        $route = self::route($input, false, 'draft');
        if ($route['revision'] !== ($input['revision'] ?? null)) self::conflict();
        $members = PPWOO_Routes_Store::route_stops($route['id']);
        if (!$members) self::conflict('Inclua pedidos antes de calcular a rota.');
        $orders = array_map([__CLASS__, 'order'], array_column($members, 'order_id'));
        $preview = empty($route['details']['calc']) && is_string($input['preview'] ?? null)
            ? PPWOO_Route_Calculation::get($input['preview']) : null;
        $calc = $preview && $preview['owner'] === get_current_user_id() &&
            $preview['fingerprint'] === PPWOO_Route_Calculation::fingerprint($orders)
            ? $preview : PPWOO_Route_Calculation::calculate($orders, $route['revision']);
        PPWOO_Routes_Store::transaction(static function () use ($input, $calc) {
            $fresh = self::route($input, true, 'draft');
            $stops = array_column(PPWOO_Routes_Store::route_stops($fresh['id']), null, 'order_id');
            $position = 0;
            foreach (array_merge($calc['stops'], $calc['issues']) as $item) {
                if (!isset($stops[$item['order_id']])) self::conflict();
                $stop = $stops[$item['order_id']];
                $stop['position'] = ++$position;
                PPWOO_Routes_Store::save_stop($stop);
            }
            $fresh['details']['calc'] = $calc['token'];
            $fresh['details']['calculation_plan'] = PPWOO_Route_Calculation::persist_plan($calc);
            PPWOO_Routes_Store::save_route($fresh);
        });
    }

    private static function amount($value): ?string {
        if (!is_string($value) || !preg_match('/^\d{1,7}(?:[.,]\d{1,2})?$/D', trim($value))) return null;
        return wc_format_decimal(str_replace(',', '.', trim($value)), 2);
    }

    private static function can_undo_handoff(array $route, array $stops): bool {
        if ($route['state'] !== 'dispatched' || empty($route['details']['quick_handoff']) || empty($route['details']['sheet_pending'])) return false;
        foreach ($stops as $stop) if ($stop['delivery_state'] !== 'on_route') return false;
        foreach ($route['details']['driver']['receipts'] ?? [] as $receipt) {
            if (in_array($receipt['type'], ['arrive', 'complete'], true)) return false;
        }
        return true;
    }

    /** Retirada física não depende da ficha nem do webhook. O contato não é uma identidade de acesso. */
    private static function handoff(array $input): array {
        $phone = PPWOO_Utils::sanitize_phone(is_string($input['phone'] ?? null) ? $input['phone'] : '');
        if (!preg_match('/^\d{10,11}$/D', $phone)) throw new DomainException('Confira o WhatsApp do motoboy com DDD.', 422);
        $link = CTWPML_Driver_Panel::admin_link(self::id($input['route_id'] ?? null));
        if (($input['revision'] ?? null) === $link['previous_revision']) $input['revision'] = $link['link_revision'];
        PPWOO_Routes_Store::transaction(static function () use ($input, $phone) {
            $route = PPWOO_Routes_Store::route(self::id($input['route_id'] ?? null), true);
            if (!$route) self::conflict();
            if ($route['revision'] !== ($input['revision'] ?? null)) {
                // Resposta perdida após confirmar a mesma retirada: só devolver o acesso existente.
                if ($route['state'] === 'dispatched' && !empty($route['details']['quick_handoff']) && ($route['details']['shared_phone'] ?? '') === $phone) return;
                self::conflict();
            }
            if (!in_array($route['state'], ['draft', 'dispatched'], true)) self::conflict();
            if ($route['state'] === 'dispatched' && empty($route['details']['quick_handoff'])) self::conflict();
            $stops = PPWOO_Routes_Store::route_stops($route['id']);
            if ($route['state'] === 'draft') {
                $calc = PPWOO_Route_Calculation::route_plan($route);
                if (!$calc || $calc['issues'] || count($calc['stops']) !== count($stops) ||
                    $calc['fingerprint'] !== PPWOO_Route_Calculation::fingerprint(array_map([__CLASS__, 'order'], array_column($stops, 'order_id')))) {
                    self::conflict('A composição ou o endereço mudou. Confira o cálculo desta rota.');
                }
                $now = gmdate('c'); $by_id = array_column($calc['stops'], null, 'order_id');
                foreach ($stops as $stop) {
                    if (!isset($by_id[$stop['order_id']])) self::conflict();
                    $stop['delivery_state'] = 'on_route'; $stop['event_state'] = 'waiting';
                    $stop['details']['eta_at'] = gmdate('c', time() + $by_id[$stop['order_id']]['eta_seconds']);
                    $stop['details']['deadline'] = wp_date('d/m/Y \à\s H:i', strtotime($stop['details']['eta_at']));
                    $stop['details']['last_stop'] = $calc['destination_order_id'] === $stop['order_id'];
                    PPWOO_Routes_Store::save_stop($stop);
                }
                $route['details']['driver'] = PPWOO_Driver_State::depart(array_column($calc['stops'], 'order_id'), $now, $route['details']['driver'] ?? []);
                $route['details']['driver_started_at'] = $now;
                $route['details']['departed_at'] = $now; $route['details']['departed_by'] = get_current_user_id();
                $route['details']['origin'] = $calc['origin_postcode'];
                $route['details']['dispatched_calculation'] = PPWOO_Route_Calculation::public_result($calc);
                $route['details']['calculation_plan'] ??= PPWOO_Route_Calculation::persist_plan($calc);
                $route['details']['quick_handoff'] = true; $route['details']['sheet_pending'] = true;
                $route['state'] = 'dispatched';
            }
            $route['details']['sheet'] = array_merge(['link' => '', 'code' => ''], $route['details']['sheet'] ?? [], ['phone' => $phone]);
            $route['details']['shared_phone'] = $phone;
            // This existing confirmation is the physical acceptance of this trip.
            $route['details']['driver_expires_at'] = time() + 86400;
            PPWOO_Routes_Store::save_route($route);
            foreach (PPWOO_Routes_Store::route_stops($route['id']) as $member) PPWOO_Order_Tracking::issue($route, $member);
            PPWOO_Debug::info('Rotas: retirada/contato registrados', ['route_id' => $route['id'], 'sheet_pending' => !empty($route['details']['sheet_pending'])]);
        });
        return ['driver_url' => $link['driver_url']];
    }

    private static function undo_handoff(array $input): void {
        PPWOO_Routes_Store::transaction(static function () use ($input) {
            $route = self::route($input, true); $stops = PPWOO_Routes_Store::route_stops($route['id']);
            if (!self::can_undo_handoff($route, $stops)) self::conflict('A entrega já avançou ou o evento já foi preparado. Use a revisão administrativa.');
            $occupied = PPWOO_Routes_Store::by_slot($route['slot']);
            if ($occupied && $occupied['id'] !== $route['id']) self::conflict('Esse número de rota já está em uso na preparação. Confira as rotas antes de desfazer.');
            $previous = $route['details']['driver'];
            $state = PPWOO_Driver_State::initial(array_column($stops, 'order_id'));
            $state['version'] = $previous['version'] + 1; $state['devices'] = $previous['devices']; $state['receipts'] = $previous['receipts'];
            $route['details']['driver'] = $state;
            $route['details']['handoff_history'][] = ['at' => gmdate('c'), 'by' => get_current_user_id(), 'departed_at' => $route['details']['departed_at']];
            $route['details']['handoff_history'] = array_slice($route['details']['handoff_history'], -20);
            unset($route['details']['departed_at'], $route['details']['driver_started_at']);
            $route['state'] = 'draft';
            foreach ($stops as $stop) {
                $stop['delivery_state'] = 'draft';
                unset($stop['details']['eta_at'], $stop['details']['deadline'], $stop['details']['access']['expires']);
                PPWOO_Routes_Store::save_stop($stop);
            }
            PPWOO_Routes_Store::save_route($route);
            PPWOO_Debug::info('Rotas: retirada desfeita', ['route_id' => $route['id']]);
        });
    }

    private static function correct_sheet(array $input): void {
        if (!current_user_can('manage_options')) throw new DomainException('Correção restrita ao administrador.', 403);
        if (($input['confirmed'] ?? false) !== true) throw new DomainException('Confirme a correção da ficha.', 422);
        $sheet = is_array($input['sheet'] ?? null) ? $input['sheet'] : [];
        $raw = is_string($sheet['link'] ?? null) ? trim($sheet['link']) : '';
        $link = esc_url_raw($raw, ['https','http']);
        $code = is_string($sheet['code'] ?? null) ? $sheet['code'] : '';
        if (strlen($raw)>2048 || !$link || !wp_parse_url($link, PHP_URL_HOST) || !in_array(wp_parse_url($link, PHP_URL_SCHEME), ['https','http'], true)) throw new DomainException('Informe um link de rastreio válido.', 422);
        if (!preg_match('/^[0-9]{1,10}$/D', $code) || (int)$code < 1) throw new DomainException('Confira o código numérico da última parada.', 422);
        $costs = is_array($sheet['costs'] ?? null) ? $sheet['costs'] : [];
        PPWOO_Routes_Store::transaction(static function () use ($input, $link, $code, $costs) {
            $route = self::route($input, true);
            if (!in_array($route['state'], ['dispatched','closed'], true)) self::conflict('Use a ficha de preparação para editar esta rota.');
            $stops = PPWOO_Routes_Store::route_stops($route['id']);
            if (!$stops) self::conflict('Esta rota não possui pedidos.');
            $parsed = [];
            foreach ($stops as $stop) {
                $value = $costs[$stop['order_id']] ?? ($stop['details']['cost'] ?? '');
                $cost = self::amount($value);
                if ($cost === null) throw new DomainException('Confira o custo negociado do pedido #' . $stop['order_id'] . '.', 422);
                $parsed[$stop['order_id']] = $cost;
            }
            $route['details']['sheet_corrections'][] = ['at'=>gmdate('c'),'by'=>get_current_user_id(),
                'sheet'=>$route['details']['sheet'] ?? [],'costs'=>array_column(array_map(static fn($stop)=>['id'=>$stop['order_id'],'cost'=>$stop['details']['cost'] ?? ''], $stops),'cost','id')];
            $route['details']['sheet']['link'] = $link;$route['details']['sheet']['code'] = $code;
            foreach ($stops as $stop) {
                $stop['details']['cost'] = $parsed[$stop['order_id']];PPWOO_Routes_Store::save_stop($stop);
                $order = wc_get_order($stop['order_id']);
                if ($order instanceof WC_Order && (int)$order->get_meta('_ppwoo_dispatch_route_id') === $route['id']) {
                    $order->update_meta_data('_packing_panel_tracking_link',$link);
                    $order->update_meta_data('_packing_panel_shipping_paid_cost',PPWOO_Utils::format_shipping_cost($parsed[$stop['order_id']]));
                    $order->update_meta_data('_packing_panel_finalization_code',!empty($stop['details']['last_stop']) ? (int)$code : 0);
                    $order->save();
                }
            }
            PPWOO_Routes_Store::save_route($route);
            PPWOO_Debug::info('Rotas: ficha corrigida pelo administrador',['route_id'=>$route['id']]);
        });
    }

    private static function save_sheet(array $input, bool $dispatch): void {
        if ($dispatch && !function_exists('as_enqueue_async_action')) {
            throw new DomainException('A fila de tarefas do WooCommerce não está disponível.', 503);
        }
        $sheet = is_array($input['sheet'] ?? null) ? $input['sheet'] : [];
        $link = is_string($sheet['link'] ?? null) ? esc_url_raw($sheet['link'], ['http', 'https']) : '';
        $phone = is_string($sheet['phone'] ?? null) ? PPWOO_Utils::sanitize_phone($sheet['phone']) : '';
        $code = is_string($sheet['code'] ?? null) ? $sheet['code'] : '';
        if (($sheet['link'] ?? '') !== '' && (!$link || !wp_parse_url($link, PHP_URL_HOST))) throw new DomainException('Informe um link de rastreio válido.', 422);
        if (strlen($phone) > 11 || ($code !== '' && !preg_match('/^\d{1,10}$/D', $code))) {
            throw new DomainException('Confira o WhatsApp e o código numérico da rota.', 422);
        }
        if ($dispatch && (!$link || strlen($phone) < 10 || $code === '' || (int) $code < 1 ||
            wp_parse_url(PPWOO_Config::get_webhook_url(), PHP_URL_SCHEME) !== 'https' ||
            !wp_http_validate_url(PPWOO_Config::get_webhook_url()))) {
            throw new DomainException('Preencha link, WhatsApp e código da rota, e confira o webhook HTTPS de despacho.', 422);
        }
        $costs = is_array($sheet['costs'] ?? null) ? $sheet['costs'] : [];
        $id = PPWOO_Routes_Store::transaction(static function () use ($input, $dispatch, $link, $phone, $code, $costs) {
            $route = self::route($input, true);
            $quick = !empty($route['details']['quick_handoff']) && !empty($route['details']['sheet_pending']) && $route['state'] !== 'draft';
            if ($route['state'] !== 'draft' && !$quick) self::conflict();
            if ($quick) {
                $confirmed_phone = $route['details']['shared_phone'] ?? $route['details']['sheet']['phone'] ?? '';
                if ($dispatch && $phone !== $confirmed_phone) self::conflict('Confirme o contato corrigido no slide de reenvio antes de concluir a ficha.');
                $phone = $confirmed_phone; // Digitação parcial nunca substitui o contato já liberado ao cliente.
            }
            $stops = PPWOO_Routes_Store::route_stops($route['id']);
            if (!$stops) self::conflict('Inclua pedidos antes de salvar a ficha.');
            $calc = $quick ? ($route['details']['dispatched_calculation'] ?? null) : PPWOO_Route_Calculation::route_plan($route);
            $by_id = array_column($calc['stops'] ?? [], null, 'order_id');
            if ($dispatch && (!$calc || $calc['issues'] || count($stops) !== count($by_id) ||
                (!$quick && $calc['fingerprint'] !== PPWOO_Route_Calculation::fingerprint(array_map([__CLASS__, 'order'], array_column($stops, 'order_id')))))) {
                self::conflict('Calcule novamente a rota e confira as paradas antes de despachar.');
            }
            $now = time();
            foreach ($stops as $stop) {
                $value = $costs[$stop['order_id']] ?? '';
                $cost = self::amount($value);
                if ($cost === null && ($dispatch || $value !== '')) throw new DomainException('Confira o custo negociado do pedido #' . $stop['order_id'] . '.', 422);
                $stop['details']['cost'] = $cost ?? '';
                if ($dispatch) {
                    $eta = $by_id[$stop['order_id']]['eta_seconds'] ?? null;
                    if ($eta === null) self::conflict('A ordem das paradas mudou. Calcule novamente.');
                    if (!$quick) {
                        $stop['details']['deadline'] = wp_date('d/m/Y \à\s H:i', $now + $eta);
                        $stop['details']['eta_at'] = gmdate('c', $now + $eta);
                    }
                    $stop['details']['last_stop'] = $stop['order_id'] === $calc['destination_order_id'];
                    if (!$quick) $stop['delivery_state'] = 'on_route';
                    $stop['event_state'] = 'queued';
                }
                PPWOO_Routes_Store::save_stop($stop);
            }
            $route['details']['sheet'] = ['link' => $link, 'phone' => $phone, 'code' => $code];
            if ($calc && !$quick && empty($route['details']['calculation_plan'])) $route['details']['calculation_plan'] = PPWOO_Route_Calculation::persist_plan($calc);
            if ($dispatch && !$quick) {
                $route['state'] = 'dispatched';
                $route['details']['departed_at'] = gmdate('c', $now);
                $route['details']['departed_by'] = get_current_user_id();
                $route['details']['origin'] = $calc['origin_postcode'];
                $route['details']['dispatched_calculation'] = PPWOO_Route_Calculation::public_result($calc);
                if (class_exists('CTWPML_Driver_Panel') && CTWPML_Driver_Panel::enabled()) {
                    $route['details']['driver'] = PPWOO_Driver_State::depart(array_column($calc['stops'], 'order_id'), $route['details']['departed_at'], $route['details']['driver'] ?? []);
                    $route['details']['driver_started_at'] = $route['details']['departed_at'];
                }
            }
            if ($dispatch && $quick) {
                $route['details']['sheet_pending'] = false;
                if (!in_array('on_route', array_column($stops, 'delivery_state'), true)) {
                    $route['state'] = 'closed'; $route['details']['closed_at'] = gmdate('c');
                }
            }
            PPWOO_Routes_Store::save_route($route);
            if ($dispatch) {
                foreach (PPWOO_Routes_Store::route_stops($route['id']) as $member) PPWOO_Order_Tracking::issue($route, $member);
            }
            return $route['id'];
        });
        PPWOO_Debug::info($dispatch ? 'Rotas: saída registrada' : 'Rotas: ficha salva', ['route_id' => $id]);
        if ($dispatch) self::enqueue($id);
    }

    private static function close(array $input): void {
        $ids = self::ids($input['order_ids'] ?? null);
        $route_id = PPWOO_Routes_Store::transaction(static function () use ($input, $ids) {
            $route = self::route($input, true, 'dispatched');
            self::close_stops($route, $ids, 'operator');
            return $route['id'];
        });
        PPWOO_Debug::info('Rotas: baixa administrativa', ['route_id' => $route_id, 'order_ids' => $ids]);
    }

    /** Chamadores devem autorizar e bloquear a rota na mesma transação. */
    public static function close_stops(array $route, array $ids, string $source): void {
        if (!in_array($source, ['customer', 'operator'], true) || $route['state'] !== 'dispatched') self::conflict();
        $stops = array_column(PPWOO_Routes_Store::route_stops($route['id']), null, 'order_id');
        foreach ($ids as $id) {
            if (($stops[$id]['delivery_state'] ?? '') !== 'on_route') self::conflict('Só pedidos em rota podem receber baixa.');
            $stops[$id]['delivery_state'] = 'closed';
            $stops[$id]['details']['closed_at'] = gmdate('c');
            $stops[$id]['details']['closed_by'] = $source === 'operator' ? get_current_user_id() : 0;
            $stops[$id]['details']['closed_source'] = $source;
            PPWOO_Routes_Store::save_stop($stops[$id]);
        }
        if (empty($route['details']['sheet_pending']) && !in_array('on_route', array_column($stops, 'delivery_state'), true)) {
            $route['state'] = 'closed';
            $route['details']['closed_at'] = gmdate('c');
        }
        PPWOO_Routes_Store::save_route($route);
        PPWOO_Debug::info('Central/rotas: recebimento registrado', ['route_id' => $route['id'], 'source' => $source, 'count' => count($ids)]);
    }

    private static function can_retry_uncertain(): bool {
        // Preserva somente a autorização explícita registrada na primeira versão.
        return get_option('ppwoo_routes_deduplicated', 'no') === 'yes';
    }

    private static function stale(array $stop): bool {
        return $stop['event_state'] === 'sending' &&
            strtotime($stop['updated_at'] . ' UTC') < time() - self::STALE_SECONDS;
    }

    private static function retry(array $input): void {
        $order_id = self::id($input['order_id'] ?? null);
        $id = PPWOO_Routes_Store::transaction(static function () use ($input, $order_id) {
            $route = self::route($input, true);
            $stop = PPWOO_Routes_Store::stop($order_id, true);
            if (!$stop || $stop['route_id'] !== $route['id'] || $route['state'] === 'draft') self::conflict();
            $state = self::stale($stop) ? 'uncertain' : $stop['event_state'];
            if ($state !== 'failed' && !($state === 'uncertain' && self::can_retry_uncertain())) {
                self::conflict('Este pedido não pode ser reenviado com segurança.');
            }
            $stop['event_state'] = 'queued';
            PPWOO_Routes_Store::save_stop($stop);
            PPWOO_Debug::info('Rotas: reenvio solicitado', ['route_id' => $route['id'], 'order_id' => $order_id]);
            return $route['id'];
        });
        self::enqueue($id);
    }

    private static function enqueue(int $id): void {
        if (function_exists('as_enqueue_async_action')) {
            $action = as_enqueue_async_action(self::WORKER, [$id], 'ppwoo-routes');
            if (!$action) PPWOO_Debug::warn('Rotas: fila não agendada', ['route_id' => $id]);
        }
    }

    public static function work($id): void {
        if (!self::enabled() || !PPWOO_Routes_Store::ready()) return;
        $id = (int) $id;
        try {
            $job = PPWOO_Routes_Store::transaction(static function () use ($id) {
                $route = PPWOO_Routes_Store::route($id, true);
                if (!$route || $route['state'] === 'draft') return null;
                $pending = null;
                foreach (PPWOO_Routes_Store::route_stops($id) as $stop) {
                    if ($stop['event_state'] === 'sending') {
                        if (!self::stale($stop)) return null;
                        $stop['event_state'] = 'uncertain';
                        $stop['details']['result_code'] = 'worker_interrupted';
                        PPWOO_Routes_Store::save_stop($stop);
                    }
                    if ($pending === null && $stop['event_state'] === 'queued') $pending = $stop;
                }
                if (!$pending) return null;
                $pending['event_state'] = 'sending';
                $pending['attempt']++;
                PPWOO_Routes_Store::save_stop($pending);
                return [$route, $pending];
            });
            if (!$job) return;
            [$route, $stop] = $job;
            PPWOO_Debug::info('Rotas: tentativa de despacho', ['route_id' => $id, 'order_id' => $stop['order_id'], 'attempt' => $stop['attempt']]);
            $result = self::send_order($route, $stop);
            $next = PPWOO_Routes_Store::transaction(static function () use ($id, $stop, $result) {
                PPWOO_Routes_Store::route($id, true);
                $current = PPWOO_Routes_Store::stop($stop['order_id'], true);
                if ($current && $current['route_id'] === $id && $current['attempt'] === $stop['attempt'] && $current['event_state'] === 'sending') {
                    $current['event_state'] = $result['state'];
                    $current['details']['result_code'] = $result['code'];
                    PPWOO_Routes_Store::save_stop($current);
                }
                return in_array('queued', array_column(PPWOO_Routes_Store::route_stops($id), 'event_state'), true);
            });
            PPWOO_Debug::info('Rotas: resultado do despacho', [
                'route_id' => $id, 'order_id' => $stop['order_id'], 'attempt' => $stop['attempt'],
                'state' => $result['state'], 'code' => $result['code'],
            ]);
            if ($next && self::enabled()) self::enqueue($id);
        } catch (Throwable $error) {
            PPWOO_Debug::error('Rotas: interrupção no processamento', ['route_id' => $id]);
        }
    }

    private static function send_order(array $route, array $stop): array {
        try {
            $order = PPWOO_Routes_Store::transaction(static function () use (&$route, $stop) {
                $live = PPWOO_Routes_Store::route($route['id'], true);
                $current = PPWOO_Routes_Store::stop($stop['order_id'], true);
                if (!$live || !$current || $current['route_id'] !== $route['id'] || $current['attempt'] !== $stop['attempt'] || $current['event_state'] !== 'sending') return null;
                $route = $live;
                $stop = $current; // Re-read mutable costs after an administrative correction.
                $order = wc_get_order($stop['order_id']);
                if (!$order instanceof WC_Order || !PPWOO_Utils::is_motoboy_shipping($order) ||
                    ($order->get_status() !== 'processing' &&
                        !($order->get_status() === 'completed' && (int) $order->get_meta('_ppwoo_dispatch_route_id') === $route['id']))) {
                    return null;
                }
                $sheet = $route['details']['sheet'];
                PPWOO_Utils::save_tracking_data([
                    'link' => $sheet['link'], 'deadline' => $stop['details']['deadline'], 'cost' => $stop['details']['cost'],
                    'motoboy_whatsapp' => $sheet['phone'],
                    // O formulário atual grava zero quando o campo numérico está vazio.
                    'finalization_code' => $stop['details']['last_stop'] ? $sheet['code'] : '',
                ], $order);
                $order->update_meta_data('_ppwoo_dispatch_route_id', $route['id']);
                $order->delete_meta_data('_packing_panel_workflow_step');
                $order->save();
                if ($order->get_status() === 'processing' && !$order->update_status('completed', 'Pedido despachado pelo Pack Panel.')) {
                    throw new DomainException('Falha ao salvar despacho.', 503);
                }
                return $order;
            });
            if (!$order instanceof WC_Order) return ['state'=>'failed','code'=>'order_unavailable'];
        } catch (Throwable $error) {
            return ['state' => 'failed', 'code' => 'order_save'];
        }
        $key = hash('sha256', home_url('/') . '|ppwoo-route|' . $route['id'] . '|' . $stop['order_id']);
        return PPWOO_Webhook::send_route_dispatch($order, $key, $route['details']['departed_at']);
    }

    public static function ajax(): void {
        if (!check_ajax_referer('packing_panel_nonce', 'nonce', false) || !PPWOO_Security::can_manage_panel()) {
            wp_send_json_error(['message' => 'Acesso negado.'], 403);
        }
        if (!self::enabled() || !PPWOO_Routes_Store::ready()) wp_send_json_error(['message' => 'Rotas estão desativadas.'], 403);
        try {
            $raw = $_POST['payload'] ?? '';
            if (!is_string($raw) || strlen($raw) > 32768) throw new DomainException('Solicitação inválida.', 422);
            $input = json_decode(wp_unslash($raw), true, 16);
            if (!is_array($input)) throw new DomainException('Solicitação inválida.', 422);
            $command = $input['command'] ?? '';
            if (!is_string($command)) throw new DomainException('Ação inválida.', 422);
            $extra = [];
            switch ($command) {
                case 'list':
                    $cached = get_transient('ppwoo_routes_list_' . get_current_user_id());
                    if (is_array($cached)) { wp_send_json_success($cached); return; }
                    break;
                case 'history':
                    $before = $input['before'] ?? 0;
                    if (!is_int($before) || $before < 0) throw new DomainException('Página do histórico inválida.', 422);
                    wp_send_json_success(self::dashboard($before, true));
                    return;
                case 'plan': $extra = self::plan($input); break;
                case 'group': self::change_group($input); break;
                case 'detach': self::detach($input); break;
                case 'recalculate': self::recalculate($input); break;
                case 'save': self::save_sheet($input, false); break;
                case 'correct_sheet': self::correct_sheet($input); break;
                case 'dispatch': self::save_sheet($input, true); break;
                case 'handoff': $extra = self::handoff($input); break;
                case 'undo_handoff': self::undo_handoff($input); break;
                case 'close': self::close($input); break;
                case 'retry': self::retry($input); break;
                case 'tracking_link': $extra = PPWOO_Order_Tracking::admin_link($input); break;
                case 'customer_link':
                    $extra = PPWOO_Order_Tracking::customer_access(self::id($input['order_id'] ?? null)); break;
                case 'driver_link':
                    $extra = CTWPML_Driver_Panel::admin_link(self::id($input['route_id'] ?? null), ($input['rotate'] ?? false) === true); break;
                case 'resume':
                    $route = self::route($input);
                    if ($route['state'] === 'draft') self::conflict();
                    self::enqueue($route['id']);
                    break;
                default: throw new DomainException('Ação inválida.', 422);
            }
            if (class_exists('CTWPML_Driver_Mirror') && !in_array($command, ['list','plan','history','tracking_link','customer_link','resume'], true)) {
                CTWPML_Driver_Mirror::changed_orders();
                $extra['mirror_state'] = CTWPML_Driver_Mirror::deliver_now((int) ($input['route_id'] ?? 0));
            }
            $data = self::dashboard();
            set_transient('ppwoo_routes_list_' . get_current_user_id(), $data, 3);
            wp_send_json_success(array_merge($data, $extra));
        } catch (DomainException $error) {
            wp_send_json_error(['message' => $error->getMessage()], $error->getCode() ?: 422);
        } catch (Throwable $error) {
            PPWOO_Debug::error('Rotas: falha interna da ação');
            wp_send_json_error(['message' => 'Não foi possível processar a ação. Confira o estado antes de tentar novamente.'], 500);
        }
    }
}
