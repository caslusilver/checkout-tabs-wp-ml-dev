<?php

if (!defined('ABSPATH')) {
	exit;
}

add_action('wp_ajax_nopriv_ctwpml_login', 'checkout_tabs_wp_ml_ajax_login');

function checkout_tabs_wp_ml_ajax_login(): void {
	if (class_exists('CTWPML_Auth_Flow')) CTWPML_Auth_Flow::event('PASSWORD_START', CTWPML_Auth_Flow::facts());
	$is_debug_enabled = function_exists('checkout_tabs_wp_ml_is_debug_enabled') ? checkout_tabs_wp_ml_is_debug_enabled() : false;

	if ($is_debug_enabled) {
		error_log('[CTWPML] ajax_login - INICIANDO');
	}

	$guard = ctwpml_auth_request_guard('ctwpml_login');
	if (is_wp_error($guard)) {
		if (class_exists('CTWPML_Auth_Flow')) CTWPML_Auth_Flow::event('PASSWORD_REJECTED',['reason'=>$guard->get_error_code()],null,false);
		wp_send_json_error(['message'=>$guard->get_error_message()], $guard->get_error_code() === 'rate_limited' ? 429 : 400);
		return;
	}

	$email = isset($_POST['email']) && is_string($_POST['email']) ? sanitize_email((string) wp_unslash($_POST['email'])) : '';
	$password = isset($_POST['password']) && is_string($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
	$recaptcha_response = isset($_POST['recaptcha_response']) && is_string($_POST['recaptcha_response']) ? (string) wp_unslash($_POST['recaptcha_response']) : '';

	if ($email === '' || $password === '') {
		wp_send_json_error(['message' => 'Preencha e-mail e senha.']);
		return;
	}

	$captcha = ctwpml_verify_checkout_recaptcha($recaptcha_response);
	if (is_wp_error($captcha)) {
		if (class_exists('CTWPML_Auth_Flow')) CTWPML_Auth_Flow::event('PASSWORD_REJECTED',['reason'=>$captcha->get_error_code()],null,false);
		wp_send_json_error(['message'=>$captcha->get_error_message()]);
		return;
	}

	$creds = [
		'user_login' => $email,
		'user_password' => $password,
		'remember' => true,
	];
	$context=is_string($_POST['ctwpml_context']??null)?$_POST['ctwpml_context']:'';
	if ($context==='checkout-early') {
		$expected=class_exists('CTWPML_Early_Login')?CTWPML_Early_Login::ticket_user($_POST['ctwpml_early_ticket']??''):0;
		$candidate=get_user_by('email',$email);
		if (!$expected || !$candidate instanceof WP_User || (int)$candidate->ID!==$expected) {
			wp_send_json_error(['message'=>'Confira o e-mail desta compra e tente novamente.']);return;
		}
	}

	if (function_exists('ctwpml_preserve_auth_coupons')) ctwpml_preserve_auth_coupons();
	$user = wp_signon($creds, is_ssl());
	if (is_wp_error($user)) {
		if (class_exists('CTWPML_Auth_Flow')) CTWPML_Auth_Flow::event('PASSWORD_REJECTED',['reason'=>'credentials_or_policy'],null,false);
		ctwpml_auth_diagnostic('password_rejected');
		wp_send_json_error(['message' => 'Não foi possível entrar. Confira e-mail e senha ou recupere seu acesso.']);
		return;
	}

	wp_set_current_user((int)$user->ID);
	if (function_exists('ctwpml_finish_auth_session')) ctwpml_finish_auth_session((int)$user->ID);
	if (!in_array($context,['entry','checkout-early'],true) && $user instanceof WP_User && function_exists('ctwpml_migrate_guest_data_to_user')) {
		ctwpml_migrate_guest_data_to_user((int) $user->ID);
	}

	if (class_exists('CTWPML_Auth_Flow')) CTWPML_Auth_Flow::event('PASSWORD_RESULT', CTWPML_Auth_Flow::facts());
	wp_send_json_success([
		'checkout_url' => class_exists('CTWPML_Auth_Flow') ? CTWPML_Auth_Flow::checkout_return((int)$user->ID) : '',
		'message' => 'Login realizado com sucesso.',
		'user_email' => $user->user_email,
	]);
}



