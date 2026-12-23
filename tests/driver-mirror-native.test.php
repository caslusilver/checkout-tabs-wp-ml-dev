<?php
/** Native SQL + two isolated site namespaces; HTTP transport is a signed in-process fixture. */
if (getenv('CTDRV_NATIVE_QA') !== '1') { echo "Set CTDRV_NATIVE_QA=1 with disposable MariaDB on loopback:33460.\n"; exit; }
define('ARRAY_A', 'ARRAY_A');
$fixture_dir = sys_get_temp_dir() . '/ctdrv-upgrade-fixture';
@mkdir($fixture_dir . '/wp-admin/includes', 0777, true);
file_put_contents($fixture_dir . '/wp-admin/includes/upgrade.php', '<?php // fixture');
define('ABSPATH', $fixture_dir . '/');
$role = 'origin'; $options = ['origin' => [], 'remote' => []]; $logs = []; $scheduled = []; $http = []; $failure = ''; $concurrent = null;
function check($value, $message) { if (!$value) throw new RuntimeException($message); }
function add_action($hook, $callback, ...$args) { $GLOBALS['registered'][$hook][] = $callback; }
function get_option($key, $default = false) { return $GLOBALS['options'][$GLOBALS['role']][$key] ?? $default; }
function update_option($key, $value, ...$unused) { $GLOBALS['options'][$GLOBALS['role']][$key] = $value; return true; }
function add_option($key, $value, ...$unused) { if (get_option($key) !== false) return false; return update_option($key, $value); }
function get_transient($key) { return 0; } function set_transient(...$args) {}
function is_ssl() { return true; } function wp_salt($scheme) { return 'fixture-only-shop-salt'; }
function wp_generate_uuid4() { return '11111111-1111-4111-8111-' . bin2hex(random_bytes(6)); }
function home_url($path = '/') { return ($GLOBALS['role'] === 'origin' ? 'https://shop.example.test' : 'https://driver.example.test') . $path; }
function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
function wp_http_validate_url($url) { return (bool) filter_var($url, FILTER_VALIDATE_URL); }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function nocache_headers() {} function wp_unslash($value) { return $value; }
class DriverJSON extends RuntimeException { function __construct(public $ok, public $payload, public $status = 200) {} }
function wp_send_json_success($value) { throw new DriverJSON(true, $value); }
function wp_send_json_error($value, $status = 400) { throw new DriverJSON(false, $value, $status); }
function ajax_driver($input) {
    $_SERVER['REQUEST_METHOD'] = 'POST'; $_SERVER['HTTP_X_CTDRV'] = '1'; $_SERVER['HTTP_ORIGIN'] = home_url('');
    $_POST['payload'] = json_encode($input);
    try { CTWPML_Driver_Panel::ajax(); } catch (DriverJSON $reply) { return $reply; }
    throw new RuntimeException('AJAX did not answer');
}
function checkout_tabs_wp_ml_get_version() { return '3.4.60'; }
function ctwpml_write_isolated_debug_log($level, $line) { $GLOBALS['logs'][] = $line; }
function wp_next_scheduled($hook, $args = []) { return $GLOBALS['scheduled'][$GLOBALS['role']][$hook . json_encode($args)] ?? false; }
function wp_schedule_single_event($at, $hook, $args) { check((int) $GLOBALS['wpdb']->get_var('SELECT @@in_transaction') === 0, 'Scheduler called inside source transaction'); $GLOBALS['scheduled'][$GLOBALS['role']][$hook . json_encode($args)] = $at; }
function wp_unschedule_event($at, $hook, $args) { unset($GLOBALS['scheduled'][$GLOBALS['role']][$hook . json_encode($args)]); }
function dbDelta($sql) { check($GLOBALS['wpdb']->query($sql) !== false, 'Schema: ' . $GLOBALS['wpdb']->last_error); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code($response) { return $response['status']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
function wp_remote_retrieve_header($response, $header) { return $response['headers'][$header] ?? ''; }
function wp_safe_remote_get($url, $options) { check(!$GLOBALS['wpdb']->get_var('SELECT @@in_transaction'), 'Discovery inside transaction'); return ['headers' => ['link' => '<https://driver.example.test/sub/wp-json/>; rel="https://api.w.org/"']]; }
class WP_Error { function __construct(public $code, public $message, public $data) {} }
class WP_REST_Response { function __construct(public $data, public $status = 200, public $headers = []) {} }
class CTWPML_Key_Vault { static function get($name) { return $name === 'connection' ? str_repeat('fixture-key-', 4) : ''; } }
class WC_Order {
    function __construct(private int $id) {}
    function get_id() { return $this->id; } function get_order_number() { return (string) $this->id; }
    function get_shipping_first_name() { return 'Pessoa fictícia'; } function get_shipping_last_name() { return (string) $this->id; }
}
function wc_get_order($id) { return new WC_Order($id); }
class PPWOO_Route_Calculation {
    static function route_plan($route) { return []; }
    static function address($order) { return ['street' => 'Rua fictícia', 'number' => (string) $order->get_id(), 'neighborhood' => 'Bairro teste', 'city' => 'Cidade teste', 'state' => 'SP', 'postcode' => '00000-000']; }
    static function maps_browser_key() { return 'browser-key-must-not-be-pushed'; }
}
class PPWOO_Utils {
    static function get_delivery_complement($order) { return $GLOBALS['complements'][$order->get_id()] ?? 'Apto fictício'; }
    static function get_customer_phone_parts($order) { return ['national' => '11900000000']; }
    static function get_customer_whatsapp_url($order) { return 'https://wa.me/5511900000000'; }
}
function wp_safe_remote_post($url, $request) {
    global $wpdb, $role, $http, $failure, $concurrent;
    check((int) $wpdb->get_var('SELECT @@in_transaction') === 0, 'HTTP must happen after COMMIT');
    check($request['redirection'] === 0 && $request['sslverify'] === true, 'Transport validation preserved');
    $http[] = ['url' => $url, 'body' => json_decode($request['body'], true)];
    if ($failure === 'offline') return ['status' => 503, 'body' => '{}'];
    $saved = $role; $role = $role === 'origin' ? 'remote' : 'origin'; $wpdb->prefix = $role === 'origin' ? 'o_' : 'r_';
    try {
        $req = new class($request) {
            function __construct(private array $request) {}
            function get_body() { return $this->request['body']; }
            function get_json_params() { return json_decode($this->get_body(), true); }
            function get_header($key) { foreach ($this->request['headers'] as $name => $value) if (strtolower($name) === $key) return $value; return ''; }
        };
        $push = str_ends_with($url, '/mirror');
        $permission = $push ? CTWPML_Driver_Mirror::permission($req) : CTWPML_Driver_Panel::permission($req);
        if ($permission instanceof WP_Error) return ['status' => $permission->data['status'], 'body' => json_encode(['message' => $permission->message])];
        $result = $push ? CTWPML_Driver_Mirror::receive($req) : CTWPML_Driver_Panel::rest($req);
        $response = $result instanceof WP_Error ? ['status' => $result->data['status'], 'body' => '{}'] : ['status' => 200, 'body' => json_encode($result->data)];
    } finally { $role = $saved; $wpdb->prefix = $role === 'origin' ? 'o_' : 'r_'; }
    if ($concurrent) { $callback = $concurrent; $concurrent = null; $callback(); }
    return $failure === 'lost_ack' ? ['status' => 503, 'body' => '{}'] : $response;
}
class DriverNativeDB {
    public $prefix = 'o_', $last_error = '', $insert_id = 0, $fail = ''; private $process; private $pipes;
    function __construct() { $this->process = proc_open(['python','-u',__DIR__ . '/driver-mirror-db.py'], [['pipe','r'],['pipe','w'],['pipe','w']], $this->pipes); }
    function run($sql) {
        if ($this->fail && str_starts_with($sql, $this->fail)) { $this->fail = ''; return false; }
        fwrite($this->pipes[0], json_encode(['sql' => $sql]) . "\n"); $response = json_decode(fgets($this->pipes[1]) ?: '', true);
        if (!$response) throw new RuntimeException('Disposable DB bridge failed: ' . stream_get_contents($this->pipes[2]));
        if (!$response['ok']) { $this->last_error = $response['error']; return false; }
        $this->insert_id = $response['insert_id'] ?? 0; return $response;
    }
    function get_charset_collate() { return 'DEFAULT CHARSET=utf8mb4'; }
    function prepare($sql, ...$values) { foreach ($values as $value) $sql = preg_replace_callback('/%[ds]/', fn($m) => $m[0] === '%d' ? (string) (int) $value : "'" . str_replace(["\\", "'"], ["\\\\", "''"], (string) $value) . "'", $sql, 1); return $sql; }
    function query($sql) { $result = $this->run($sql); return $result === false ? false : $result['count']; }
    function get_results($sql, $type = null) { $result = $this->run($sql); if ($result === false) throw new RuntimeException($this->last_error); return $result['rows']; }
    function get_row($sql, $type = null) { return $this->get_results($sql)[0] ?? null; }
    function get_var($sql) { return array_values($this->get_row($sql) ?? [null])[0]; }
    function get_col($sql) { return array_map(fn($row) => array_values($row)[0], $this->get_results($sql)); }
    function replace($table, $data, $formats = []) { return $this->write('REPLACE', $table, $data); }
    function insert($table, $data, $formats = []) { return $this->write('INSERT', $table, $data); }
    function write($verb, $table, $data) { $columns = implode(',', array_keys($data)); $values = implode(',', array_map(fn($value) => $value === null ? 'NULL' : $this->prepare('%s', $value), $data)); return $this->query("$verb INTO $table ($columns) VALUES ($values)"); }
    function update($table, $data, $where, ...$formats) { $set = implode(',', array_map(fn($key) => $key . '=' . ($data[$key] === null ? 'NULL' : $this->prepare('%s', $data[$key])), array_keys($data))); $conditions = implode(' AND ', array_map(fn($key) => $this->prepare("$key=%s", $where[$key]), array_keys($where))); return $this->query("UPDATE $table SET $set WHERE $conditions"); }
    function delete($table, $where, $formats = []) { $conditions = implode(' AND ', array_map(fn($key) => $this->prepare("$key=%s", $where[$key]), array_keys($where))); return $this->query("DELETE FROM $table WHERE $conditions"); }
    function close() { foreach ($this->pipes as $pipe) fclose($pipe); proc_close($this->process); }
}
require dirname(__DIR__) . '/packing-panel-woo-dev/inc/core/class-routes-store.php';
require dirname(__DIR__) . '/packing-panel-woo-dev/inc/core/class-driver-state.php';
require dirname(__DIR__) . '/inc/driver/class-driver-panel.php';
require dirname(__DIR__) . '/inc/driver/class-driver-mirror.php';
$options['origin'][CTWPML_Driver_Panel::CONFIG] = ['enabled' => true, 'mode' => 'local', 'remote_page' => 'https://driver.example.test/sub/entregas/', 'peer_host' => 'driver.example.test', 'connection' => 'fixture', 'key_name' => 'connection'];
$options['remote'][CTWPML_Driver_Panel::CONFIG] = ['enabled' => true, 'debug' => true, 'mode' => 'remote', 'origin' => 'https://shop.example.test', 'peer_host' => 'shop.example.test', 'connection' => 'fixture', 'key_name' => 'connection'];
$wpdb = new DriverNativeDB(); $database = 'driver_fixture_' . bin2hex(random_bytes(5)); $created = false;
try {
    check($wpdb->query("CREATE DATABASE $database") !== false, 'Create disposable database'); $created = true; $wpdb->query("USE $database");
    PPWOO_Routes_Store::install(); CTWPML_Driver_Mirror::install();
    $role = 'remote'; $wpdb->prefix = 'r_'; CTWPML_Driver_Mirror::install(); $role = 'origin'; $wpdb->prefix = 'o_';
    $id = PPWOO_Routes_Store::transaction(static function () {
        $id = PPWOO_Routes_Store::create_route(2); $route = PPWOO_Routes_Store::route($id, true);
        $route['details']['driver_access'] = str_repeat('b', 64); $route['state'] = 'dispatched';
        $route['details']['driver'] = PPWOO_Driver_State::depart([201,202], gmdate('c'));
        foreach ([201,202] as $i => $order) PPWOO_Routes_Store::save_stop(['new' => true, 'order_id' => $order, 'route_id' => $id, 'position' => $i+1, 'delivery_state' => 'on_route', 'event_state' => 'waiting', 'attempt' => 0, 'details' => []]);
        PPWOO_Routes_Store::save_route($route); return $id;
    });
    $route = PPWOO_Routes_Store::route($id); check($route['revision'] === 2, 'Initial revision');
    check((int) $wpdb->get_var('SELECT revision FROM o_ctdrv_outbox') === 2, 'Outbox committed atomically');
    try { PPWOO_Routes_Store::transaction(static function () use ($id) { $route = PPWOO_Routes_Store::route($id, true); PPWOO_Routes_Store::save_route($route); throw new RuntimeException('rollback-fixture'); }); } catch (RuntimeException $error) {}
    check(PPWOO_Routes_Store::route($id)['revision'] === 2 && (int) $wpdb->get_var('SELECT revision FROM o_ctdrv_outbox') === 2, 'Route AND outbox rollback');
    $wpdb->fail = 'INSERT INTO o_ctdrv_outbox';
    try { PPWOO_Routes_Store::transaction(static function () use ($id) { PPWOO_Routes_Store::save_route(PPWOO_Routes_Store::route($id,true)); }); throw new RuntimeException('Expected outbox write failure'); } catch (RuntimeException $error) { check($error->getMessage() !== 'Expected outbox write failure', 'Failure was exercised'); }
    check(PPWOO_Routes_Store::route($id)['revision'] === 2, 'Outbox SQL failure does not leave an unmirrored committed route revision');
    $failure = 'lost_ack'; CTWPML_Driver_Mirror::flush();
    check((int) $wpdb->get_var('SELECT COUNT(*) FROM o_ctdrv_outbox') === 1 && (int) $wpdb->get_var('SELECT revision FROM r_ctdrv_mirror') === 2, 'Lost ACK retains durable retry');
    check(str_contains($http[0]['url'], '/sub/wp-json/'), 'REST discovery supports WordPress subdirectory');
    $message = $http[0]['body']; $failure = ''; $wpdb->query('UPDATE o_ctdrv_outbox SET due=0'); CTWPML_Driver_Mirror::flush();
    check((int) $wpdb->get_var('SELECT COUNT(*) FROM o_ctdrv_outbox') === 0, 'Repeated push acknowledged once');
    $role = 'remote'; $wpdb->prefix = 'r_';
    $token = hash_hmac('sha256', 'driver:' . $id . ':' . str_repeat('b', 64), wp_salt('auth'));
    $before = count($http); $read = CTWPML_Driver_Mirror::read(['route_id' => $id, 'token' => $token, 'events' => []]);
    check($read['read_source'] === 'mirror' && count($read['stops']) === 2 && count($http) === $before, 'First remote read does no origin HTTP');
    $ajax = ajax_driver(['route_id' => $id, 'token' => $token, 'events' => [], 'operation' => '11111111-1111-4111-8111-111111111111', 'page_version' => '3.4.59',
        'telemetry' => [['event' => 'first_text_mirror','elapsed' => 25,'version' => '3.4.59','operation' => '11111111-1111-4111-8111-111111111111','phone' => '11900000000']]]);
    check($ajax->ok && $ajax->payload['read_source'] === 'mirror' && count($http) === $before, 'Actual browser AJAX serves mirror without shop request');
    check($read['stops'][0]['complement'] === 'Apto fictício' && str_contains($read['stops'][1]['maps'], 'destination='), 'Structured data and viewed-stop navigation projected');
    check(!str_contains($wpdb->get_var('SELECT payload FROM r_ctdrv_mirror'), 'browser-key-must-not-be-pushed'), 'Origin browser key never stored remotely');
    check(CTWPML_Driver_Mirror::read(['route_id' => $id, 'token' => str_repeat('c',64), 'events' => []]) === null, 'Wrong token falls through for authoritative rejection');
    check(CTWPML_Driver_Mirror::read(['route_id' => $id, 'token' => $token, 'events' => [['id' => 'event']]]) === null, 'Delivery event cannot be ACKed by mirror');
    $role = 'origin'; $wpdb->prefix = 'o_';
    PPWOO_Routes_Store::transaction(static function () use ($id) { $route = PPWOO_Routes_Store::route($id, true); $route['details']['driver']['status'] = 'completed'; $route['details']['driver']['version']++; PPWOO_Routes_Store::save_route($route); });
    $concurrent = static function () use ($id) { PPWOO_Routes_Store::transaction(static function () use ($id) { $route = PPWOO_Routes_Store::route($id, true); $route['slot'] = 2; PPWOO_Routes_Store::save_route($route); }); };
    CTWPML_Driver_Mirror::flush();
    check((int) $wpdb->get_var('SELECT revision FROM o_ctdrv_outbox') === 4, 'Concurrent newer update survives ACK of revision 3');
    check(str_contains($wpdb->get_var('SELECT payload FROM r_ctdrv_mirror'), 'Pessoa fict'), 'Driver completion alone retains administrative route data');
    CTWPML_Driver_Mirror::flush();
    PPWOO_Routes_Store::transaction(static function () use ($id) { $route = PPWOO_Routes_Store::route($id, true); $route['details']['driver_access'] = str_repeat('d',64); PPWOO_Routes_Store::remove_stop(202); PPWOO_Routes_Store::save_route($route); });
    CTWPML_Driver_Mirror::flush();
    $role = 'remote'; $wpdb->prefix = 'r_';
    check(CTWPML_Driver_Mirror::read(['route_id' => $id, 'token' => $token, 'events' => []]) === null, 'Rotated token invalidates old mirror access');
    $newtoken = hash_hmac('sha256', 'driver:' . $id . ':' . str_repeat('d',64), wp_salt('auth'));
    check(count(CTWPML_Driver_Mirror::read(['route_id' => $id, 'token' => $newtoken, 'events' => []])['stops']) === 1, 'Removed stop purged from newer projection');
    CTWPML_Driver_Mirror::accept($message); check((int) $wpdb->get_var('SELECT revision FROM r_ctdrv_mirror') === 5, 'Delayed old revision ignored');
    $role = 'origin'; $wpdb->prefix = 'o_';
    PPWOO_Routes_Store::transaction(static function () use ($id) { $route = PPWOO_Routes_Store::route($id,true); $route['state'] = 'closed'; PPWOO_Routes_Store::save_route($route); }); CTWPML_Driver_Mirror::flush();
    $role = 'remote'; $wpdb->prefix = 'r_';
    $purged = $wpdb->get_var('SELECT payload FROM r_ctdrv_mirror');
    check(!str_contains($purged,'Pessoa') && !str_contains($purged,'11900000000') && !str_contains($purged,'Apto') && json_decode($purged,true)['closed'], 'Whole administrative closure purges contacts/addresses');
    CTWPML_Driver_Mirror::accept($message); check($wpdb->get_var('SELECT payload FROM r_ctdrv_mirror') === $purged, 'Tombstone prevents resurrection');
    $wpdb->query('UPDATE r_ctdrv_mirror SET lease_until=0,expires=0');
    check(CTWPML_Driver_Mirror::read(['route_id' => $id,'token' => $newtoken,'events' => []]) === null, 'Expired lease forces origin check');
    check($wpdb->get_var('SELECT payload FROM r_ctdrv_mirror') === '' && (int) $wpdb->get_var('SELECT revision FROM r_ctdrv_mirror') === 6, 'Expiry removes payload but keeps revision tombstone');
    $before = count($http); $ajax = ajax_driver(['route_id' => $id, 'token' => $newtoken, 'events' => []]);
    check($ajax->ok && $ajax->payload['closed'] && $ajax->payload['read_source'] === 'origin' && count($http) === $before+1, 'Expired copy falls back to authenticated origin and restores minimal closed state');
    $before = count($http); $ajax = ajax_driver(['route_id' => $id, 'token' => $token, 'events' => []]);
    check(!$ajax->ok && $ajax->status === 403 && count($http) === $before+1, 'Revoked old token rejected by source after mirror miss');
    $role = 'origin'; $wpdb->prefix = 'o_';
    $create = static function (string $state, int $order) {
        return PPWOO_Routes_Store::transaction(static function () use ($state, $order) {
            $id = PPWOO_Routes_Store::create_route($order); $route = PPWOO_Routes_Store::route($id, true);
            $route['state'] = $state; $route['details']['driver_access'] = str_repeat('e',64);
            if ($state === 'dispatched') $route['details']['departed_at'] = gmdate('c', time()-60);
            PPWOO_Routes_Store::save_stop(['new'=>true,'order_id'=>$order,'route_id'=>$id,'position'=>1,'delivery_state'=>'on_route','event_state'=>'waiting','attempt'=>0,'details'=>[]]);
            PPWOO_Routes_Store::save_route($route); return $id;
        });
    };
    $legacy = $create('dispatched',401); CTWPML_Driver_Mirror::flush();
    $legacy_copy = json_decode($wpdb->get_var("SELECT payload FROM r_ctdrv_mirror WHERE route_id=$legacy"), true);
    check(PPWOO_Routes_Store::route($legacy)['revision'] === 3 && $legacy_copy['route_revision'] === 3 && $legacy_copy['driver']['status'] === 'started', 'Legacy departed route is prepared authoritatively before mirror opens');
    CTWPML_Driver_Mirror::init(); $GLOBALS['complements'][401] = 'Portaria de teste atualizada';
    foreach ($GLOBALS['registered']['woocommerce_after_order_object_save'] as $callback) $callback(new WC_Order(401));
    CTWPML_Driver_Mirror::changed_orders(); CTWPML_Driver_Mirror::flush();
    $edited = json_decode($wpdb->get_var("SELECT payload FROM r_ctdrv_mirror WHERE route_id=$legacy"),true);
    check($edited['route_revision'] === 4 && $edited['stops'][0]['complement'] === 'Portaria de teste atualizada', 'Native Woo order edit refreshes current route data after hooks');
    $draft = $create('draft',501); CTWPML_Driver_Mirror::flush();
    PPWOO_Routes_Store::transaction(static function () use ($draft) { PPWOO_Routes_Store::remove_stop(501); PPWOO_Routes_Store::remove_empty_draft($draft); });
    check(PPWOO_Routes_Store::route($draft) === null && str_contains($wpdb->get_var("SELECT tombstone FROM o_ctdrv_outbox WHERE route_id=$draft"),'closed'), 'Deleted draft leaves a durable private purge receipt');
    CTWPML_Driver_Mirror::flush();
    $draft_copy = json_decode($wpdb->get_var("SELECT payload FROM r_ctdrv_mirror WHERE route_id=$draft"), true);
    check($draft_copy['closed'] && !isset($draft_copy['stops']) && !str_contains(json_encode($draft_copy), 'Pessoa'), 'Empty deleted draft purged immediately without source row');
    $joined = implode("\n", $logs); check(str_contains($joined, '"event":"ack"') && str_contains($joined, '"event":"purged"') && str_contains($joined, '"operation":') && str_contains($joined, '"server_version":"3.4.60"'), 'Versioned correlated diagnostics reach existing log writer');
    check(str_contains($joined,'"event":"first_text_mirror"') && str_contains($joined,'"source_version":"3.4.59"') && str_contains($joined,'"route_operation":'), 'Browser emission version survives collector independently of receiver version');
    foreach ([$token,$newtoken,'11900000000','Apto fictício','Rua fictícia'] as $private) check(!str_contains($joined,$private), 'No personal values/tokens in logs');
    $role = 'remote'; $wpdb->prefix = 'r_';
    $copy = $message; $copy['route_id'] = 9001; $copy['snapshot']['route_id'] = 9001;
    $copy['revision'] = $copy['snapshot']['route_revision'] = 20; $copy['issued'] = time(); $copy['expires'] = time()+86400;
    CTWPML_Driver_Mirror::accept($copy);
    $copy['revision'] = $copy['snapshot']['route_revision'] = 21; $copy['issued']--;
    $ack = CTWPML_Driver_Mirror::accept($copy);
    check($ack['revision'] === 21 && (int)$wpdb->get_var('SELECT revision FROM r_ctdrv_mirror WHERE route_id=9001') === 21, 'Higher revision persists even when issued clock is earlier');
    $wpdb->query('UPDATE r_ctdrv_mirror SET accepted=accepted-901 WHERE route_id=9001');
    $before = count($http); $fresh = CTWPML_Driver_Mirror::read(['route_id'=>9001,'token'=>$token,'events'=>[],'known_revision'=>21]);
    check($fresh['unchanged'] && $fresh['data_expires_at'] > time()+86000 && count($http)===$before, 'Unchanged route remains local after legacy two-minute/fifteen-minute windows');
    $basic = ajax_driver(['route_id'=>9001,'token'=>$token,'events'=>[],'view'=>'basic']);
    $geometry = ajax_driver(['route_id'=>9001,'token'=>$token,'events'=>[],'view'=>'map']);
    check($basic->ok && isset($basic->payload['stops'],$basic->payload['map_revision']) && !isset($basic->payload['map'],$basic->payload['maps_key']), 'Basic first read omits heavy geometry');
    check($geometry->ok && $geometry->payload['map_only'] && !isset($geometry->payload['stops']), 'Geometry uses separate typed response');
    $legacyrow = $wpdb->get_row("SELECT * FROM r_ctdrv_mirror WHERE route_id=$legacy", ARRAY_A);
    $bad = ajax_driver(['route_id'=>$legacy,'token'=>str_repeat('0',64),'events'=>[], 'mirror_refresh'=>$legacy,'access_hash'=>$legacyrow['access_hash'],'diagnostic'=>true]);
    check(!$bad->ok && $bad->status===403, 'Browser cannot inject signed internal mirror commands');
    $role='origin';$wpdb->prefix='o_';
    PPWOO_Routes_Store::transaction(static function () use ($legacy) { $route=PPWOO_Routes_Store::route($legacy,true);$route['details']['driver_access']=str_repeat('f',64);PPWOO_Routes_Store::save_route($route); });
    $role='remote';$wpdb->prefix='r_';CTWPML_Driver_Mirror::refresh($legacy,$legacyrow['access_hash']);
    check($wpdb->get_var("SELECT payload FROM r_ctdrv_mirror WHERE route_id=$legacy")==='', 'Definitive source revocation purges matching cached context');
    $delayed=['route_id'=>$legacy,'revision'=>(int)$legacyrow['revision'],'access_hash'=>$legacyrow['access_hash'],'issued'=>time(),'expires'=>time()+86400,'snapshot'=>json_decode($legacyrow['payload'],true)];
    $ignored=CTWPML_Driver_Mirror::accept($delayed);
    check($ignored['ignored'] && $wpdb->get_var("SELECT payload FROM r_ctdrv_mirror WHERE route_id=$legacy")==='', 'Revocation tombstone blocks a concurrent delayed full read from reviving the old context');
    $role='origin';$wpdb->prefix='o_';
    check(CTWPML_Driver_Mirror::deliver_now($legacy)==='confirmed', 'Immediate committed delivery receives durable ACK without waiting for cron');
    echo "Native MariaDB: two-site delivery, atomicity, ACK/retry, revisions, TTL24h, compact/local reads, internal command isolation, revocation, closure and diagnostics passed.\n";
} finally { if ($created) $wpdb->query("DROP DATABASE $database"); $wpdb->close(); }
