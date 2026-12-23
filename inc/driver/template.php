<?php
if (!defined('ABSPATH')) exit;
$assets = CHECKOUT_TABS_WP_ML_URL . 'assets/driver/';
$version = checkout_tabs_wp_ml_get_version();
$scope = hash('sha256', home_url('/') . '|' . (CTWPML_Driver_Panel::config()['origin'] ?? '') . '|' . (CTWPML_Driver_Panel::config()['connection'] ?? 'local'));
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="referrer" content="no-referrer"><title>Sua rota de entrega</title>
<style>html,body{margin:0;background:#fff;color:#17242d;font:16px system-ui}#ctwpml-driver .driver-loading{display:flex;gap:12px;align-items:center;padding:24px;color:#17242d!important}#ctwpml-driver .driver-spinner{display:inline-block;width:22px;height:22px;flex:none;border:3px solid #dce5ed;border-top-color:#1765d8;border-radius:50%;animation:ctdrv-spin .8s linear infinite}#ctwpml-driver .driver-early{padding:24px} @keyframes ctdrv-spin{to{transform:rotate(360deg)}}</style>
<link rel="stylesheet" media="print" onload="this.media='all'" href="<?php echo esc_url($assets . 'driver.css?ver=' . rawurlencode($version)); ?>"></head><body>
<?php echo CTWPML_Driver_Panel::shortcode(); ?>
<script data-scope="<?php echo esc_attr($scope); ?>" data-version="<?php echo esc_attr($version); ?>" data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"><?php readfile(__DIR__ . '/../../assets/driver/boot.js'); ?></script>
<noscript>Ative o JavaScript para consultar a rota. Se precisar, peça os dados ao responsável pelo envio.</noscript>
<script src="<?php echo esc_url($assets . 'state.js?ver=' . rawurlencode($version)); ?>" defer></script>
<script id="ctdrv-script" src="<?php echo esc_url($assets . 'app.js?ver=' . rawurlencode($version)); ?>" data-version="<?php echo esc_attr($version); ?>" data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-worker="<?php echo esc_url(add_query_arg('ctdrv_worker', '1', CTWPML_Driver_Panel::page_url())); ?>" data-scope="<?php echo esc_attr($scope); ?>" defer></script>
</body></html>
