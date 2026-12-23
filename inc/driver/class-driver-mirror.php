<?php
if (!defined('ABSPATH')) exit;

/** Private read projection. Delivery events always travel to the authoritative shop. */
final class CTWPML_Driver_Mirror {
    public const LEASE = 86400;
    public const RETENTION = 86400;
    private static $dirty_orders = [];
    private static $queued = [];
    private static $delivery_due = false;
    public static function operation(int $id, int $revision): string { return hash('sha256', 'ctdrv|' . (CTWPML_Driver_Panel::config()['connection'] ?? '') . '|' . $id . '|' . $revision); }

    private static function table(string $kind): string { global $wpdb; return $wpdb->prefix . 'ctdrv_' . $kind; }
    private static function scope(): string {
        $cfg = CTWPML_Driver_Panel::config();
        return hash('sha256', ($cfg['connection'] ?? '') . '|' . strtolower($cfg['peer_host'] ?? '') . '|' . ($cfg['origin'] ?? ''));
    }
    public static function init(): void {
        add_action('init', [__CLASS__, 'install'], 20);
        add_action('ctdrv_mirror_flush', [__CLASS__, 'flush']);
        add_action('ctdrv_mirror_refresh', [__CLASS__, 'refresh'], 10, 2);
        add_action('ctwpml_driver_cleanup', [__CLASS__, 'sweep']);
        add_action('admin_post_ctdrv_download_log', [__CLASS__, 'download_log']);
        add_action('rest_api_init', static function () {
            register_rest_route('ctwpml-driver/v1', '/mirror', ['methods' => 'POST', 'permission_callback' => [__CLASS__, 'permission'], 'callback' => [__CLASS__, 'receive']]);
        });
        // Order edits outside the route service must invalidate the projection too.
        add_action('woocommerce_after_order_object_save', static function ($order) {
            if (CTWPML_Driver_Panel::enabled() && !CTWPML_Driver_Panel::remote() && $order instanceof WC_Order) self::$dirty_orders[$order->get_id()] = true;
        });
        add_action('shutdown', [__CLASS__, 'changed_orders'], 5);
        add_action('shutdown', static function () { if (self::$delivery_due) self::deliver_now(0); }, 10);
    }
    public static function ready(): bool { return get_option('ctdrv_mirror_schema') === '1'; }
    public static function install(): void {
        if (!CTWPML_Driver_Panel::enabled()) return;
        if (!self::ready()) {
            global $wpdb;
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $outbox = self::table('outbox'); $cache = self::table('mirror'); $collation = $wpdb->get_charset_collate();
            dbDelta("CREATE TABLE $outbox (
                route_id bigint unsigned NOT NULL,
                revision bigint unsigned NOT NULL,
                attempts int unsigned NOT NULL DEFAULT 0,
                due bigint unsigned NOT NULL,
                tombstone longtext DEFAULT NULL,
                PRIMARY KEY  (route_id),
                KEY due (due)
            ) ENGINE=InnoDB $collation;");
            dbDelta("CREATE TABLE $cache (
                scope char(64) NOT NULL,
                route_id bigint unsigned NOT NULL,
                revision bigint unsigned NOT NULL,
                access_hash char(64) NOT NULL,
                closed tinyint unsigned NOT NULL DEFAULT 0,
                payload longtext NOT NULL,
                accepted bigint unsigned NOT NULL,
                lease_until bigint unsigned NOT NULL,
                expires bigint unsigned NOT NULL,
                PRIMARY KEY  (scope,route_id),
                KEY expires (expires)
            ) ENGINE=InnoDB $collation;");
            foreach ([$outbox, $cache] as $table) {
                $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table), ARRAY_A);
                if (!$status || strcasecmp($status['Engine'], 'InnoDB') !== 0) { self::log('storage_unavailable'); return; }
            }
            update_option('ctdrv_mirror_schema', '1', false);
        }
        if (!CTWPML_Driver_Panel::remote() && class_exists('PPWOO_Routes_Store') && PPWOO_Routes_Store::ready() && get_option('ctdrv_mirror_seed_scope') !== self::scope()) {
            foreach (PPWOO_Routes_Store::listing('active') as $route) PPWOO_Routes_Store::transaction(static function () use ($route) {
                $fresh = PPWOO_Routes_Store::route($route['id'], true); if ($fresh) self::enqueue($fresh);
            });
            update_option('ctdrv_mirror_seed_scope', self::scope(), false);
        }
        self::kick();
    }
    /** Only SQL here: called on the same connection INSIDE the route transaction. */
    public static function enqueue(array $route): void {
        if (!self::ready() || !CTWPML_Driver_Panel::enabled() || CTWPML_Driver_Panel::remote() || empty(CTWPML_Driver_Panel::config()['remote_page']) || empty($route['details']['driver_access'])) return;
        global $wpdb; $table = self::table('outbox');
        $ok = $wpdb->query($wpdb->prepare("INSERT INTO $table (route_id,revision,attempts,due) VALUES (%d,%d,0,%d)
            ON DUPLICATE KEY UPDATE revision=GREATEST(revision,VALUES(revision)),attempts=0,due=VALUES(due),tombstone=NULL", $route['id'], $route['revision'], time()));
        if ($ok === false) throw new RuntimeException('Não foi possível preparar a sincronização da rota. Tente novamente.');
        self::$queued[$route['id']] = (int) $route['revision'];
    }
    /** Deleted empty drafts still need an authenticated purge after their source row disappears. */
    public static function remove_route(array $route): void {
        $route['revision']++; self::enqueue($route);
        if (!isset(self::$queued[$route['id']])) return;
        $message = ['route_id' => $route['id'], 'revision' => $route['revision'], 'access_hash' => CTWPML_Driver_Panel::access_hash($route),
            'snapshot' => ['route_id' => $route['id'], 'route_revision' => $route['revision'], 'closed' => true,
                'driver' => ['version' => (int) ($route['details']['driver']['version'] ?? 0) + 1, 'current' => 0, 'status' => 'completed', 'stops' => [], 'devices' => []]]];
        global $wpdb; $table = self::table('outbox');
        if ($wpdb->query($wpdb->prepare("UPDATE $table SET tombstone=%s WHERE route_id=%d AND revision=%d", wp_json_encode($message, JSON_THROW_ON_ERROR), $route['id'], $route['revision'])) === false) throw new RuntimeException('Não foi possível preparar a remoção remota.');
    }
    /** Scheduling happens only AFTER COMMIT; the durable row survives process termination. */
    public static function kick(): void {
        if (!self::ready() || !CTWPML_Driver_Panel::enabled()) return;
        $urgent = (bool) self::$queued;
        if ($urgent) self::$delivery_due = true;
        foreach (self::$queued as $id => $revision) self::log('queued', ['revision' => $revision, 'operation' => self::operation((int) $id, $revision)]);
        self::$queued = [];
        self::schedule('ctdrv_mirror_flush', [], time() + 1, false, $urgent);
    }
    public static function rolled_back(): void { self::$queued = []; }
    private static function schedule(string $hook, array $args, int $at, bool $continuation = false, bool $urgent = false): void {
        try {
            if (function_exists('as_schedule_single_action')) {
                if ($urgent) {
                    $next = as_next_scheduled_action($hook, $args, 'ctdrv');
                    if (is_int($next) && $next > $at + 1) as_unschedule_action($hook, $args, 'ctdrv');
                }
                if ($continuation) {
                    // The currently running action counts as unique; schedule its successor explicitly.
                    if (!as_get_scheduled_actions(['hook' => $hook, 'args' => $args, 'group' => 'ctdrv', 'status' => 'pending', 'per_page' => 1], 'ids')) as_schedule_single_action($at, $hook, $args, 'ctdrv', false);
                } elseif (!as_has_scheduled_action($hook, $args, 'ctdrv')) as_schedule_single_action($at, $hook, $args, 'ctdrv', true);
            } else {
                $next = wp_next_scheduled($hook, $args);
                if ($urgent && $next && $next > $at + 1) { wp_unschedule_event($next, $hook, $args); $next = false; }
                if (!$next) wp_schedule_single_event($at, $hook, $args);
            }
        } catch (Throwable $error) { self::log('schedule_retry'); }
    }
    public static function permission($request) { return CTWPML_Driver_Panel::verify_peer($request, true, 1048576); }
    public static function receive($request) {
        try {
            $result = self::accept($request->get_json_params());
            return new WP_REST_Response($result, 200, ['Cache-Control' => 'private, no-store']);
        } catch (DomainException $error) { return new WP_Error('ctdrv_mirror', $error->getMessage(), ['status' => $error->getCode() ?: 422]); }
        catch (Throwable $error) { self::log('receive_failed'); return new WP_Error('ctdrv_mirror', 'Cópia indisponível.', ['status' => 503]); }
    }
    public static function accept($message): array {
        $started = microtime(true);
        if (!self::ready() || !is_array($message) || !is_int($message['route_id'] ?? null) || $message['route_id'] < 1 ||
            !is_int($message['revision'] ?? null) || $message['revision'] < 1 || !is_string($message['access_hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $message['access_hash']) ||
            !is_int($message['issued'] ?? null) || abs(time() - $message['issued']) > 300 || !is_array($message['snapshot'] ?? null)) throw new DomainException('Cópia inválida.', 422);
        $data = $message['snapshot']; $id = $message['route_id']; $revision = $message['revision'];
        if (($data['route_id'] ?? null) !== $id || !is_array($data['driver'] ?? null) || !is_int($data['driver']['version'] ?? null)) throw new DomainException('Rota inválida.', 422);
        $closed = !empty($data['closed']);
        if ($closed) $data = ['route_id' => $id, 'route_revision' => $revision, 'closed' => true, 'driver' => $data['driver']];
        else {
            if (($data['route_revision'] ?? null) !== $revision || !is_array($data['stops'] ?? null) || count($data['stops']) > 200) throw new DomainException('Paradas inválidas.', 422);
            // Only the public driver projection can be persisted; no order, receipt or key-vault payload.
            $data = array_intersect_key($data, array_flip(['route_id','route_revision','slot','pending_dispatch','driver','stops','map','origin_version','origin_issued_at','data_expires_at','access_context']));
            $allowed = array_flip(['id','number','position','name','address','detail','neighborhood','city','region','postcode','complement','phone','whatsapp','waze','maps','confirmed']);
            foreach ($data['stops'] as &$stop) {
                if (!is_array($stop) || !is_int($stop['id'] ?? null)) throw new DomainException('Parada inválida.', 422);
                $stop = array_intersect_key($stop, $allowed);
                foreach ($stop as $field => $value) if (!is_scalar($value) || is_string($value) && strlen($value) > 4096) throw new DomainException('Campo inválido.', 422);
            }
            unset($stop);
        }
        unset($data['driver']['receipts']);
        $payload = wp_json_encode($data, JSON_THROW_ON_ERROR);
        if (strlen($payload) > 1000000) throw new DomainException('Rota muito grande.', 422);
        global $wpdb; $table = self::table('mirror'); $scope = self::scope();
        if ($wpdb->query('START TRANSACTION') === false) throw new RuntimeException('storage');
        try {
            $old = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE scope=%s AND route_id=%d FOR UPDATE", $scope, $id), ARRAY_A);
            // An older delivery can neither overwrite a newer route nor revive a tombstone.
            if ($old && ((int) $old['revision'] > $revision || (int) $old['revision'] === $revision && (bool) $old['closed'] !== $closed)) {
                $wpdb->query('COMMIT'); self::log('revision_ignored', ['revision' => $revision, 'operation' => self::operation($id, $revision)]);
                return ['route_id' => $id, 'revision' => (int) $old['revision'], 'ignored' => true];
            }
            if ($old && (int) $old['revision'] === $revision && !hash_equals($old['access_hash'], $message['access_hash'])) throw new DomainException('Revisão divergente.', 409);
            $issued = $message['issued'];
            $expiry = isset($message['expires']) ? min((int) $message['expires'], $issued + self::RETENTION) : $issued + 900;
            if (!$closed && $expiry <= time()) throw new DomainException('Cópia expirada.', 410);
            // Never extend a lease from a delayed retry. Refresh requires a newly issued source projection.
            $written = !$old || $revision > (int) $old['revision'] || $issued > (int) $old['accepted'] || ($old['payload'] === '' && $issued >= (int) $old['accepted']);
            if ($written) {
                $ok = $wpdb->replace($table, ['scope' => $scope, 'route_id' => $id, 'revision' => $revision, 'access_hash' => $message['access_hash'],
                    'closed' => (int) $closed, 'payload' => $payload, 'accepted' => $issued, 'lease_until' => isset($message['expires']) ? $expiry : min($expiry, $issued + 120), 'expires' => $expiry], ['%s','%d','%d','%s','%d','%s','%d','%d','%d']);
                if ($ok === false) throw new RuntimeException('storage');
            }
            if ($wpdb->query('COMMIT') === false) throw new RuntimeException('storage');
        } catch (Throwable $error) { $wpdb->query('ROLLBACK'); throw $error; }
        self::log($written ? ($closed ? 'purged' : 'accepted') : 'duplicate', ['revision' => $revision, 'stops' => count($data['stops'] ?? []), 'duration_ms' => (int)((microtime(true)-$started)*1000), 'bytes' => strlen($payload), 'source_version' => $message['version'] ?? 'unknown', 'operation' => self::operation($id, $revision)]);
        return ['route_id' => $id, 'revision' => $revision];
    }
    public static function read(array $input): ?array {
        if (!self::ready() || !empty($input['events'])) return null;
        global $wpdb; $table = self::table('mirror'); $id = $input['route_id'];
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE scope=%s AND route_id=%d", self::scope(), $id), ARRAY_A);
        if ($row && (int) $row['expires'] < time() && $row['payload'] !== '') $wpdb->query($wpdb->prepare("UPDATE $table SET payload='' WHERE scope=%s AND route_id=%d AND expires<%d", self::scope(), $id, time()));
        if (!$row || (int) $row['lease_until'] < time() || $row['payload'] === '') {
            $reason = !$row ? 'absent' : ($row['payload'] === '' ? 'empty' : ((int) $row['expires'] < time() ? 'expired' : 'legacy_lease'));
            self::log('cache_miss', ['reason' => $reason]); return null;
        }
        if (!hash_equals($row['access_hash'], hash('sha256', $input['token']))) { self::log('access_recheck'); return null; }
        $data = json_decode($row['payload'], true, 32, JSON_THROW_ON_ERROR);
        $data['data_expires_at'] = (int) $row['expires']; $data['access_context'] = $row['access_hash'];
        if ((int) $row['accepted'] < time() - 900 && !get_transient('ctdrv_refresh_' . self::scope() . $id)) self::schedule('ctdrv_mirror_refresh', [$id, $row['access_hash']], time() + 1);
        self::log('cache_hit', ['revision' => (int) $row['revision'], 'operation' => self::operation($id, (int) $row['revision'])]);
        if (empty($data['closed']) && ($input['view'] ?? '') !== 'map' && ($input['known_revision'] ?? null) === (int) $row['revision']) return ['route_id' => $id, 'route_revision' => (int) $row['revision'], 'unchanged' => true, 'data_expires_at' => (int) $row['expires'], 'access_context' => $row['access_hash'], 'read_source' => 'mirror'];
        $data['maps_key'] = CTWPML_Driver_Panel::remote_map_key(); $data['read_source'] = 'mirror';
        return $data;
    }
    public static function refresh(int $id, string $hash): void {
        if (!CTWPML_Driver_Panel::enabled() || !CTWPML_Driver_Panel::remote()) return;
        set_transient('ctdrv_refresh_' . self::scope() . $id, 1, 60);
        global $wpdb; $table = self::table('mirror');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE scope=%s AND route_id=%d", self::scope(), $id), ARRAY_A);
        if (!$row || !hash_equals($row['access_hash'], $hash)) return;
        try {
            $data = CTWPML_Driver_Panel::remote_request(['mirror_refresh' => $id, 'access_hash' => $hash, 'known_revision' => $row['payload'] !== '' ? (int) $row['revision'] : 0]);
            if (!empty($data['unchanged'])) self::renew($id, $hash, $data);
            else self::accept(['route_id' => $id, 'revision' => $data['route_revision'], 'access_hash' => $hash, 'issued' => $data['origin_issued_at'] ?? time(), 'expires' => $data['data_expires_at'] ?? time()+900, 'version' => $data['origin_version'] ?? 'unknown', 'snapshot' => $data]);
        }
        catch (Throwable $error) {
            if (in_array($error->getCode(), [403,410], true)) {
                $wpdb->query($wpdb->prepare("UPDATE $table SET payload='',lease_until=0,closed=1 WHERE scope=%s AND route_id=%d AND revision=%d AND access_hash=%s", self::scope(), $id, $row['revision'], $hash));
                self::log('access_purged', ['revision' => (int) $row['revision']]);
            } else self::log('refresh_retry');
        }
    }
    public static function renew(int $id, string $hash, array $data): void {
        if (($data['access_context'] ?? '') !== $hash || !is_int($data['route_revision'] ?? null) || !is_int($data['data_expires_at'] ?? null)) return;
        global $wpdb; $table = self::table('mirror'); $expiry = min($data['data_expires_at'], time()+self::RETENTION);
        $issued = (int) ($data['origin_issued_at'] ?? time());
        $written = $wpdb->query($wpdb->prepare("UPDATE $table SET accepted=%d,lease_until=%d,expires=%d WHERE scope=%s AND route_id=%d AND revision=%d AND access_hash=%s AND accepted<=%d AND closed=0 AND payload<>''", $issued, $expiry, $expiry, self::scope(), $id, $data['route_revision'], $hash, $issued));
        if ($written) self::log('renewed', ['revision' => $data['route_revision'], 'operation' => self::operation($id,$data['route_revision'])]);
    }
    public static function request_refresh(array $input): array {
        $id = $input['mirror_refresh'] ?? 0; $hash = $input['access_hash'] ?? '';
        if (!is_int($id) || $id < 1 || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) throw new DomainException('Solicitação inválida.', 422);
        return PPWOO_Routes_Store::transaction(static function () use ($id, $hash, $input) {
            $route = PPWOO_Routes_Store::route($id, true);
            if (!$route || empty($route['details']['driver_access']) || !hash_equals(CTWPML_Driver_Panel::access_hash($route), $hash)) throw new DomainException('Acesso revogado.', 403);
            $route = CTWPML_Driver_Panel::anchor_expiry($route);
            if ($route['state'] !== 'closed' && (int) ($route['details']['driver_expires_at'] ?? PHP_INT_MAX) <= time()) throw new DomainException('Acesso expirado.', 410);
            if ($route['state'] !== 'closed' && ($input['known_revision'] ?? null) === $route['revision']) return ['route_id' => $id, 'route_revision' => $route['revision'], 'unchanged' => true, 'access_context' => $hash, 'data_expires_at' => (int) ($route['details']['driver_expires_at'] ?? time()+86400), 'origin_issued_at' => time(), 'origin_version' => checkout_tabs_wp_ml_get_version()];
            return CTWPML_Driver_Panel::mirror_projection($route);
        });
    }
    /** A signed peer can advertise its exact REST URL (including WordPress subdirectories). */
    public static function learn_endpoint($url): void {
        if (is_string($url) && self::valid_endpoint($url)) update_option('ctdrv_mirror_endpoint', ['scope' => self::scope(), 'url' => $url], false);
    }
    private static function valid_endpoint(string $url): bool {
        $cfg = CTWPML_Driver_Panel::config();
        return strlen($url) < 2048 && wp_parse_url($url, PHP_URL_SCHEME) === 'https' && !wp_parse_url($url, PHP_URL_USER) && !wp_parse_url($url, PHP_URL_FRAGMENT) &&
            in_array(wp_parse_url($url, PHP_URL_PORT), [null, 443], true) && strtolower((string) wp_parse_url($url, PHP_URL_HOST)) === strtolower($cfg['peer_host'] ?? '') && (bool) wp_http_validate_url($url);
    }
    private static function endpoint(float $timeout = 8): string {
        $known = get_option('ctdrv_mirror_endpoint', []);
        if (($known['scope'] ?? '') === self::scope() && self::valid_endpoint($known['url'] ?? '')) return $known['url'];
        $page = (string) (CTWPML_Driver_Panel::config()['remote_page'] ?? '');
        if (!self::valid_endpoint($page)) throw new DomainException('Confira a página remota.', 503);
        // WordPress advertises its REST root in Link, also on nested page URLs.
        $response = wp_safe_remote_get($page, ['timeout' => $timeout, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 1024]);
        $root = '';
        if (!is_wp_error($response)) {
            $link = wp_remote_retrieve_header($response, 'link');
            if (is_string($link) && preg_match('~<([^>]+)>;\s*rel=["\']https://api\.w\.org/["\']~', $link, $match) && self::valid_endpoint($match[1])) $root = $match[1];
        }
        if (!$root) $root = 'https://' . wp_parse_url($page, PHP_URL_HOST) . '/wp-json/';
        $url = rtrim($root, '/') . '/ctwpml-driver/v1/mirror'; self::learn_endpoint($url); return $url;
    }
    public static function flush(): void {
        self::deliver(0, 8);
    }
    public static function deliver_now(int $route_id): string {
        if (CTWPML_Driver_Panel::remote() || empty(CTWPML_Driver_Panel::config()['remote_page'])) return 'local';
        if (!self::ready()) return 'pending';
        self::$delivery_due = false;
        try { self::deliver($route_id, 2); }
        catch (Throwable $error) { self::log('send_retry'); return 'pending'; }
        global $wpdb; $table = self::table('outbox');
        return $wpdb->get_var($route_id ? $wpdb->prepare("SELECT route_id FROM $table WHERE route_id=%d", $route_id) : "SELECT route_id FROM $table LIMIT 1") ? 'pending' : 'confirmed';
    }
    private static function deliver(int $route_id, float $budget): void {
        if (!self::ready() || !CTWPML_Driver_Panel::enabled()) return;
        self::sweep(false);
        if (CTWPML_Driver_Panel::remote()) { self::schedule('ctdrv_mirror_flush', [], time() + 60, true); return; }
        global $wpdb; $table = self::table('outbox');
        $lock = 'ctdrv_outbox_' . substr(hash('sha256', $wpdb->prefix . home_url('/')), 0, 36);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) return;
        $deadline = microtime(true) + $budget; $rows = [];
        try {
            $filter = $route_id ? $wpdb->prepare(' AND route_id=%d', $route_id) : '';
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE due<=%d $filter ORDER BY due LIMIT 2", time()), ARRAY_A);
            foreach ($rows as $row) {
                if (microtime(true) >= $deadline) break;
                $started = microtime(true); $sent = (int) $row['revision'];
                try {
                    // Consistent source snapshot; COMMIT occurs before any HTTP request.
                    $message = PPWOO_Routes_Store::transaction(static function () use ($row) {
                        $route = PPWOO_Routes_Store::route((int) $row['route_id'], true);
                        if (!$route) {
                            $deleted = !empty($row['tombstone']) ? json_decode($row['tombstone'], true, 16, JSON_THROW_ON_ERROR) : null;
                            return $deleted ? $deleted + ['issued' => time(), 'version' => checkout_tabs_wp_ml_get_version()] : null;
                        }
                        if (empty($route['details']['driver_access'])) return null;
                        if ($route['state'] !== 'closed' && isset($route['details']['driver_expires_at']) && $route['details']['driver_expires_at'] <= time()) return null;
                        $projection = CTWPML_Driver_Panel::mirror_projection($route);
                        return ['route_id' => $route['id'], 'revision' => $projection['route_revision'], 'access_hash' => CTWPML_Driver_Panel::access_hash($route), 'expires' => $projection['data_expires_at'] ?? time()+86400,
                            'issued' => time(), 'version' => checkout_tabs_wp_ml_get_version(), 'snapshot' => $projection];
                    });
                    if ($message) {
                        self::log('queue_due_wait', ['duration_ms' => max(0, (time() - (int) $row['due']) * 1000), 'revision' => $message['revision'], 'operation' => self::operation($message['route_id'], $message['revision'])]);
                        $sent = $message['revision']; self::log('send', ['revision' => $sent, 'operation' => self::operation($message['route_id'], $sent)]);
                        $url = self::endpoint(max(.1, min($budget <= 2 ? 1 : 4, $deadline-microtime(true))));
                        $ack = CTWPML_Driver_Panel::peer_request($url, $message, max(.1, $deadline-microtime(true)));
                        if (($ack['route_id'] ?? null) !== $message['route_id'] || !is_int($ack['revision'] ?? null) || $ack['revision'] < $sent) throw new DomainException('Confirmação inválida.', 503);
                        self::log('ack', ['revision' => $sent, 'duration_ms' => (int) ((microtime(true) - $started) * 1000), 'operation' => self::operation($message['route_id'], $sent)]);
                    }
                    $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE route_id=%d AND revision<=%d", $row['route_id'], $sent));
                } catch (Throwable $error) {
                    $attempt = min(12, (int) $row['attempts'] + 1); $delay = min(1800, 5 * (2 ** min($attempt, 8)));
                    $wpdb->query($wpdb->prepare("UPDATE $table SET attempts=%d,due=%d WHERE route_id=%d AND revision<=%d", $attempt, time() + $delay, $row['route_id'], $sent));
                    self::log('send_retry', ['revision' => $sent, 'attempt' => $attempt, 'status' => (int) $error->getCode(), 'operation' => self::operation((int) $row['route_id'], $sent)]);
                }
            }
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); self::schedule('ctdrv_mirror_flush', [], time() + ($rows ? 5 : 60), true); }
    }
    public static function sweep(bool $kick = true): void {
        if (!self::ready()) return;
        global $wpdb; $table = self::table('mirror');
        // Keep revision/hash tombstones; drop all personal data even if a close push was lost.
        $count = $wpdb->query($wpdb->prepare("UPDATE $table SET payload='' WHERE expires<%d AND payload<>''", time()));
        if ($count) self::log('expiry_purged', ['count' => (int) $count]);
        if ($kick) self::kick();
    }
    public static function changed_orders(): void {
        if (!self::$dirty_orders || !self::ready() || !class_exists('PPWOO_Routes_Store') || !PPWOO_Routes_Store::ready()) return;
        $ids = array_keys(self::$dirty_orders); self::$dirty_orders = []; $routes = [];
        try {
            foreach ($ids as $id) { $stop = PPWOO_Routes_Store::stop((int) $id); if ($stop) $routes[$stop['route_id']] = true; }
            foreach (array_keys($routes) as $id) PPWOO_Routes_Store::transaction(static function () use ($id) {
                $route = PPWOO_Routes_Store::route((int) $id, true);
                if ($route) PPWOO_Routes_Store::save_route($route);
            });
        } catch (Throwable $error) { self::log('order_refresh_retry'); }
    }
    public static function log(string $event, array $data = []): void {
        try {
            if (CTWPML_Driver_Panel::remote() && empty(CTWPML_Driver_Panel::config()['debug'])) return;
            if (!function_exists('ctwpml_write_isolated_debug_log')) return;
            $safe = ['event' => $event, 'server_version' => checkout_tabs_wp_ml_get_version(), 'mode' => CTWPML_Driver_Panel::remote() ? 'remote' : 'origin'];
            foreach (['revision','stops','duration_ms','count','attempt','status','bytes'] as $field) if (isset($data[$field])) $safe[$field] = (int) $data[$field];
            foreach (['source_version','operation','route_operation','reason'] as $field) if (isset($data[$field]) && is_string($data[$field]) && preg_match('/^[a-zA-Z0-9_.-]{1,64}$/D', $data[$field])) $safe[$field] = $data[$field];
            ctwpml_write_isolated_debug_log('info', 'CTDRV ' . wp_json_encode($safe));
        } catch (Throwable $error) { /* Logging never controls route availability. */ }
    }
    public static function download_log(): void {
        if (!current_user_can('manage_options')) wp_die('Permissão negada.');
        check_admin_referer('ctdrv_download_log');
        $content = function_exists('ctwpml_read_isolated_debug_log') ? ctwpml_read_isolated_debug_log() : '';
        nocache_headers(); header('Content-Type: text/plain; charset=utf-8'); header('Content-Disposition: attachment; filename="checkout-flow.log"');
        echo $content; exit;
    }
}
