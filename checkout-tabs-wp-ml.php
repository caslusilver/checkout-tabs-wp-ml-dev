<?php
/**
 * Plugin Name: Checkout Tabs WP ML
 * Plugin URI: https://github.com/caslusilver/checkout-tabs-wp-ml-dev
 * Description: Abas no checkout do WooCommerce (checkout clássico) com consulta de frete via webhook e integração em WC_Session.
 * Version: 3.4.53
 * Author: Lucas Andrade / AI
 * Author URI: https://github.com/caslusilver
 * License: GPL2
 * Text Domain: checkout-tabs-wp-ml
 *
 * GitHub Plugin URI: caslusilver/checkout-tabs-wp-ml-dev
 * Primary Branch: develop
 */

if (!defined('ABSPATH')) {
	exit;
}

define('CHECKOUT_TABS_WP_ML_FILE', __FILE__);
define('CHECKOUT_TABS_WP_ML_DIR', plugin_dir_path(__FILE__));
define('CHECKOUT_TABS_WP_ML_URL', plugin_dir_url(__FILE__));
define('CHECKOUT_TABS_WP_ML_PACKING_PANEL_DIR', CHECKOUT_TABS_WP_ML_DIR . 'packing-panel-woo-dev/');
define('CHECKOUT_TABS_WP_ML_PACKING_PANEL_URL', CHECKOUT_TABS_WP_ML_URL . 'packing-panel-woo-dev/');

require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/version.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/driver/bootstrap.php';
// O mesmo pacote pode hospedar só o painel remoto, sem hooks de checkout/WooCommerce.
if (CTWPML_Driver_Panel::remote()) return;
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/context.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/passkeys.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/thankyou-page.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/order-status-strip.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/dispatch-schedule.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/dispatch-controls.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/settings.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/security/recaptcha.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/auth-flow.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/password-recovery.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/chat-control.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/early-login.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/admin/order-pix.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/recovery/class-recovery.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/recovery/class-recovery-offers.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/admin/menu.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/admin/install-debug.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/login-popup.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/addresses-api.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/guest-checkout.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/cart-api.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/products/class-grammage.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/checkout-blocks-api.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/checkout-ml-shortcode.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/frontend/cep-shortcode.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/packing-panel/bootstrap.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/enqueue.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/ajax-signup.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/ajax-login.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/ajax-auth-email.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/ajax-check-email.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/cpf-lock.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/debug-log-file.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/ajax-debug-logs.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/ajax-store-webhook-shipping.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/ajax-coupon.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/shipping-rates-override.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/admin-refresh-cache.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/geolocation/rest-proxy.php';
require_once CHECKOUT_TABS_WP_ML_DIR . 'inc/geolocation/enqueue.php';

/**
 * Defaults do plugin (não sobrescreve valores existentes).
 */
function checkout_tabs_wp_ml_activate(): void {
	$defaults = [
		'webhook_url' => 'https://webhook.cubensisstore.com.br/webhook/consulta-frete',
		'geolocation_webhook_url' => 'https://webhook.cubensisstore.com.br/webhook/geolocalizacao/',
		'debug'       => 0,
		'geolocation_enabled' => 1,
	];

	foreach ($defaults as $key => $value) {
		$opt_name = 'checkout_tabs_wp_ml_' . $key;
		if (get_option($opt_name, null) === null) {
			add_option($opt_name, $value);
		}
	}
}
register_activation_hook(__FILE__, 'checkout_tabs_wp_ml_activate');


