<?php
define('ABSPATH', __DIR__ . '/');
$log_dir = sys_get_temp_dir() . '/ctdrv-log-fixture-' . bin2hex(random_bytes(4)); $allowed = false; $nonce = true;
class CTWPML_Driver_Panel { static function remote() { return true; } static function config() { return ['debug' => true]; } }
function add_action(...$args) {} function wp_upload_dir() { return ['basedir' => $GLOBALS['log_dir']]; }
function wp_mkdir_p($path) { return is_dir($path) || mkdir($path, 0777, true); }
function sanitize_key($text) { return strtolower(preg_replace('/[^a-z0-9_-]/i','',$text)); }
function wp_strip_all_tags($text) { return strip_tags($text); }
function wp_json_encode($data) { return json_encode($data); }
function checkout_tabs_wp_ml_get_version() { return '3.4.60'; }
function current_user_can($capability) { return $capability === 'manage_options' && $GLOBALS['allowed']; }
function wp_die($message) { throw new DomainException($message); }
function check_admin_referer($action) { if (!$GLOBALS['nonce'] || $action !== 'ctdrv_download_log') throw new DomainException('nonce'); }
function nocache_headers() {}
require dirname(__DIR__) . '/inc/debug-log-file.php';
require dirname(__DIR__) . '/inc/driver/class-driver-mirror.php';
CTWPML_Driver_Mirror::log('first_text_mirror', ['source_version' => '3.4.59', 'operation' => '11111111-1111-4111-8111-111111111111', 'duration_ms' => 25, 'phone' => '11900000000', 'token' => 'do-not-copy']);
try { CTWPML_Driver_Mirror::download_log(); throw new RuntimeException('Missing permission'); } catch (DomainException $expected) {}
$allowed = true; $nonce = false;
try { CTWPML_Driver_Mirror::download_log(); throw new RuntimeException('Missing nonce'); } catch (DomainException $expected) {}
$nonce = true; ob_start();
register_shutdown_function(static function () use ($log_dir) {
    $download = ob_get_clean();
    foreach (['"event":"first_text_mirror"','"source_version":"3.4.59"','"server_version":"3.4.60"','"duration_ms":25'] as $expected) if (!str_contains($download,$expected)) throw new RuntimeException('Export lost ' . $expected);
    foreach (['11900000000','do-not-copy'] as $private) if (str_contains($download,$private)) throw new RuntimeException('Export leaked private value');
    foreach (['checkout-flow.log','index.php','.htaccess','web.config'] as $file) { $path = $log_dir . '/checkout-tabs-wp-ml-logs/' . $file; if (is_file($path)) unlink($path); }
    rmdir($log_dir . '/checkout-tabs-wp-ml-logs'); rmdir($log_dir);
    echo "Remote diagnostic: actual private file writer, read/download, capability/nonce, mixed versions and redaction passed.\n";
});
CTWPML_Driver_Mirror::download_log();
