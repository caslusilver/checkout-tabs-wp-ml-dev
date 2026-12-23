<?php
/** Renders the actual generic production template for local browser QA only. */
if (PHP_SAPI !== 'cli' || !getenv('DRIVER_QA_BASE')) exit;
define('ABSPATH', __DIR__ . '/');
define('CHECKOUT_TABS_WP_ML_URL', getenv('DRIVER_QA_BASE') . '/');
function checkout_tabs_wp_ml_get_version() { return '3.4.61'; }
function get_option($name, $default = []) { return ['page'=>7]; }
function home_url($path = '/') { return getenv('DRIVER_QA_BASE') . $path; }
function admin_url($path) { return home_url('/ajax'); }
function get_post_status($id) { return 'publish'; }
function get_permalink($id) { return home_url('/entregas/'); }
function esc_url($value) { return htmlspecialchars($value, ENT_QUOTES); }
function esc_attr($value) { return htmlspecialchars($value, ENT_QUOTES); }
function add_query_arg($key, $value, $url) { return $url . '?' . $key . '=' . $value; }
require dirname(__DIR__) . '/inc/driver/class-driver-panel.php';
require dirname(__DIR__) . '/inc/driver/template.php';
