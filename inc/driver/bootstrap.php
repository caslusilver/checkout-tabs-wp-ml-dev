<?php
if (!defined('ABSPATH')) exit;
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/security/class-key-vault.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'packing-panel-woo-dev/inc/core/class-driver-state.php';
require_once __DIR__ . '/class-driver-panel.php';
require_once __DIR__ . '/class-driver-admin.php';
require_once __DIR__ . '/class-driver-mirror.php';
CTWPML_Key_Vault::init();
CTWPML_Driver_Panel::init();
CTWPML_Driver_Mirror::init();
// Remote mode stops before checkout modules, but still needs its private diagnostic file.
if (CTWPML_Driver_Panel::remote()) require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/debug-log-file.php';
