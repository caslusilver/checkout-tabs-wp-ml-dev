<?php

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Menu admin (top-level) do Checkout Tabs WP ML.
 */

add_action('admin_menu', function () {
	if (!function_exists('add_menu_page')) {
		return;
	}

	add_menu_page(
		'Checkout Tabs ML',
		'Checkout Tabs ML',
		'manage_woocommerce',
		CHECKOUT_TABS_WP_ML_SETTINGS_PAGE,
		'checkout_tabs_wp_ml_render_admin_page',
		'dashicons-admin-generic',
		30
	);
	// Keep the top-level link on Settings, even when extensions register submenus.
	add_submenu_page(
		CHECKOUT_TABS_WP_ML_SETTINGS_PAGE,
		'Configurações do Checkout Tabs ML',
		'Configurações',
		'manage_woocommerce',
		CHECKOUT_TABS_WP_ML_SETTINGS_PAGE,
		'checkout_tabs_wp_ml_render_admin_page'
	);
});

add_action('admin_enqueue_scripts', function ($hook_suffix) {
	// Para menu top-level, o hook segue o padrão "toplevel_page_{slug}"
	if ($hook_suffix !== 'toplevel_page_' . CHECKOUT_TABS_WP_ML_SETTINGS_PAGE) {
		return;
	}
	wp_enqueue_style('ctwpml-dispatch', CHECKOUT_TABS_WP_ML_URL . 'assets/css/dispatch-controls.css', [], checkout_tabs_wp_ml_get_version());

	wp_enqueue_script(
		'checkout-tabs-wp-ml-admin-tabs',
		CHECKOUT_TABS_WP_ML_URL . 'assets/js/admin-tabs.js',
		['jquery'],
		checkout_tabs_wp_ml_get_version(),
		true
	);

	wp_enqueue_script(
		'checkout-tabs-wp-ml-admin-debug',
		CHECKOUT_TABS_WP_ML_URL . 'assets/js/admin-debug.js',
		['jquery', 'checkout-tabs-wp-ml-admin-tabs'],
		checkout_tabs_wp_ml_get_version(),
		true
	);

	wp_localize_script('checkout-tabs-wp-ml-admin-tabs', 'CTWPMLAdminTabs', [
		'page' => CHECKOUT_TABS_WP_ML_SETTINGS_PAGE,
		'debug_log_nonce' => wp_create_nonce('ctwpml_debug_log'),
		'isolated_log_download_url' => wp_nonce_url(
			admin_url('admin-post.php?action=ctwpml_download_isolated_log'),
			'ctwpml_download_isolated_log'
		),
	]);
	
	// JavaScript para controlar checkboxes "Transparente"
	wp_add_inline_script('checkout-tabs-wp-ml-admin-tabs', '
		jQuery(document).ready(function($) {
			$(".ctwpml-transparent-checkbox").on("change", function() {
				var colorInput = $(this).closest("td").find("input[type=color]");
				if ($(this).is(":checked")) {
					colorInput.prop("disabled", true);
				} else {
					colorInput.prop("disabled", false);
				}
			});
		});
	');
});

function checkout_tabs_wp_ml_render_admin_page(): void {
	if (!current_user_can('manage_woocommerce')) {
		return;
	}

	$tab = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'integracoes';
	if (!in_array($tab, ['integracoes', 'horarios', 'campos', 'styles', 'debug', 'obrigado', 'chat'], true)) {
		$tab = 'integracoes';
	}

	$webhook_value = esc_url((string) get_option('checkout_tabs_wp_ml_webhook_url', checkout_tabs_wp_ml_get_webhook_url()));
	$geo_webhook_value = esc_url((string) get_option('checkout_tabs_wp_ml_geolocation_webhook_url', function_exists('checkout_tabs_wp_ml_get_geolocation_webhook_url') ? checkout_tabs_wp_ml_get_geolocation_webhook_url() : ''));
	$packing_panel_webhook_value = esc_url((string) get_option('checkout_tabs_wp_ml_packing_panel_webhook_url', function_exists('checkout_tabs_wp_ml_get_packing_panel_webhook_url') ? checkout_tabs_wp_ml_get_packing_panel_webhook_url() : ''));
	$debug_enabled = ((int) get_option('checkout_tabs_wp_ml_debug', 0) === 1);
	$packing_panel_debug_enabled = ((int) get_option('checkout_tabs_wp_ml_packing_panel_debug', 0) === 1);
	$geo_enabled = ((int) get_option('checkout_tabs_wp_ml_geolocation_enabled', 1) === 1);
	$google_login_enabled = function_exists('checkout_tabs_wp_ml_is_google_login_enabled') ? checkout_tabs_wp_ml_is_google_login_enabled() : false;
	$allow_fake_cpf = ((int) get_option('checkout_tabs_wp_ml_allow_fake_cpf', 0) === 1);
	$ui_primary = sanitize_hex_color((string) get_option('checkout_tabs_wp_ml_ui_primary', '#0075ff')) ?: '#0075ff';
	$ui_login_bg = sanitize_hex_color((string) get_option('checkout_tabs_wp_ml_ui_login_bg', '#f5f5f5')) ?: '#f5f5f5';
	$ui_text = sanitize_hex_color((string) get_option('checkout_tabs_wp_ml_ui_text', '#111111')) ?: '#111111';
	$recaptcha_site_key = sanitize_text_field((string) get_option('checkout_tabs_wp_ml_recaptcha_site_key', ''));
	$recaptcha_enabled = ctwpml_recaptcha_enabled();
	$recaptcha_secret_key = sanitize_text_field((string) get_option('checkout_tabs_wp_ml_recaptcha_secret_key', ''));
	$privacy_policy_url = esc_url((string) get_option('checkout_tabs_wp_ml_privacy_policy_url', ''));

	$ml_header_bg = sanitize_hex_color((string) get_option('checkout_tabs_wp_ml_ml_header_bg', '#ff8500')) ?: '#ff8500';
	$ml_header_title_color = sanitize_hex_color((string) get_option('checkout_tabs_wp_ml_ml_header_title_color', '#0c0829')) ?: '#0c0829';
	$ml_header_icon_color = sanitize_hex_color((string) get_option('checkout_tabs_wp_ml_ml_header_icon_color', '#ffffff')) ?: '#ffffff';

	$splash_enabled = ((int) get_option('checkout_tabs_wp_ml_splash_enabled', 0) === 1);
	$splash_bg = sanitize_hex_color((string) get_option('checkout_tabs_wp_ml_splash_bg', '#ffdb15')) ?: '#ffdb15';
	$splash_image_url = esc_url((string) get_option('checkout_tabs_wp_ml_splash_image_url', ''));
	$splash_duration_ms = absint(get_option('checkout_tabs_wp_ml_splash_duration_ms', 1200));
	$splash_text_enabled = ((int) get_option('checkout_tabs_wp_ml_splash_text_enabled', 0) === 1);
	$splash_text = sanitize_text_field((string) get_option('checkout_tabs_wp_ml_splash_text', ''));
	$splash_text_color = sanitize_hex_color((string) get_option('checkout_tabs_wp_ml_splash_text_color', '#111111')) ?: '#111111';
	$splash_text_font = sanitize_text_field((string) get_option('checkout_tabs_wp_ml_splash_text_font', 'Arial')) ?: 'Arial';
	$splash_text_gap_px = max(10, absint(get_option('checkout_tabs_wp_ml_splash_text_gap_px', 12)));
	$splash_text_typing = ((int) get_option('checkout_tabs_wp_ml_splash_text_typing', 0) === 1);

	echo '<div class="wrap">';
	echo '<h1>Checkout Tabs ML</h1>';
	settings_errors('checkout_tabs_wp_ml_dispatch_grace');

	echo '<nav class="nav-tab-wrapper">';
	echo '<a href="' .
		esc_url(admin_url('admin.php?page=' . CHECKOUT_TABS_WP_ML_SETTINGS_PAGE . '&tab=integracoes')) .
		'" class="nav-tab ctwpml-admin-tab ' .
		($tab === 'integracoes' ? 'nav-tab-active' : '') .
		'" data-tab="integracoes">Integrações</a>';
	echo '<a href="' .
		esc_url(admin_url('admin.php?page=' . CHECKOUT_TABS_WP_ML_SETTINGS_PAGE . '&tab=styles')) .
		'" class="nav-tab ctwpml-admin-tab ' .
		($tab === 'styles' ? 'nav-tab-active' : '') .
		'" data-tab="styles">Estilos</a>';
	echo '<a href="' .
		esc_url(admin_url('admin.php?page=' . CHECKOUT_TABS_WP_ML_SETTINGS_PAGE . '&tab=horarios')) .
		'" class="nav-tab ctwpml-admin-tab ' .
		($tab === 'horarios' ? 'nav-tab-active' : '') .
		'" data-tab="horarios">Horários</a>';
	echo '<a href="' .
		esc_url(admin_url('admin.php?page=' . CHECKOUT_TABS_WP_ML_SETTINGS_PAGE . '&tab=campos')) .
		'" class="nav-tab ctwpml-admin-tab ' .
		($tab === 'campos' ? 'nav-tab-active' : '') .
		'" data-tab="campos">Campos do checkout</a>';
	echo '<a href="' .
		esc_url(admin_url('admin.php?page=' . CHECKOUT_TABS_WP_ML_SETTINGS_PAGE . '&tab=debug')) .
		'" class="nav-tab ctwpml-admin-tab ' .
		($tab === 'debug' ? 'nav-tab-active' : '') .
		'" data-tab="debug">Debug</a>';
	echo '<a class="nav-tab ctwpml-admin-tab ' . ($tab === 'obrigado' ? 'nav-tab-active' : '') . '" data-tab="obrigado" href="' . esc_url(admin_url('admin.php?page=' . CHECKOUT_TABS_WP_ML_SETTINGS_PAGE . '&tab=obrigado')) . '">Página de obrigado</a>';
	echo '<a class="nav-tab ctwpml-admin-tab ' . ($tab === 'chat' ? 'nav-tab-active' : '') . '" data-tab="chat" href="' . esc_url(admin_url('admin.php?page=' . CHECKOUT_TABS_WP_ML_SETTINGS_PAGE . '&tab=chat')) . '">Chat</a>';
	echo '</nav>';

	echo '<form method="post" action="options.php" style="margin-top: 16px;">';
	settings_fields(CHECKOUT_TABS_WP_ML_SETTINGS_GROUP);
	echo '<p><label for="ctwpml-logo-height">Tamanho do logo no checkout e obrigado: </label><input id="ctwpml-logo-height" name="ctwpml_logo_height" type="range" min="20" max="44" value="'.esc_attr(get_option('ctwpml_logo_height',28)).'" oninput="this.nextElementSibling.value=this.value+\' px\'"><output>'.esc_html(get_option('ctwpml_logo_height',28)).' px</output><small> — Salve e recarregue a página para conferir.</small></p>';

	echo '<div id="ctwpml-admin-tabs-content">';
	CTWPML_Thankyou::admin($tab);
	echo '<div class="ctwpml-admin-tab-panel" data-tab="chat" style="'.($tab==='chat'?'':'display:none;').'"><h2>Chat durante a compra</h2><p>Libere os campos e botões que o balão de atendimento pode cobrir no celular.</p><input type="hidden" name="ctwpml_hide_chatwoot_checkout" value="0"><label><input type="checkbox" name="ctwpml_hide_chatwoot_checkout" value="1" '.checked(1,(int)get_option('ctwpml_hide_chatwoot_checkout',0),false).'> Ocultar Chatwoot durante o checkout e a recuperação de senha</label><p class="description">Atua no SDK já instalado. Home, página de obrigado e demais páginas mantêm a configuração atual. Salve e recarregue o checkout para aplicar.</p></div>';

	$style_integracoes = ($tab === 'integracoes') ? '' : 'display:none;';
	echo '<div class="ctwpml-admin-tab-panel" data-tab="integracoes" style="' . esc_attr($style_integracoes) . '">';
		echo '<h2 class="title">Integrações</h2>';
		echo '<table class="form-table" role="presentation">';
		echo '<tr>';
		echo '<th scope="row"><label for="checkout_tabs_wp_ml_webhook_url">URL do Webhook</label></th>';
		echo '<td>';
		echo '<input type="url" class="regular-text" id="checkout_tabs_wp_ml_webhook_url" name="checkout_tabs_wp_ml_webhook_url" value="' .
			$webhook_value .
			'" placeholder="https://..." />';
		echo '<p class="description">Endpoint externo para consulta de CEP/frete.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row"><label for="checkout_tabs_wp_ml_geolocation_webhook_url">URL do Webhook (Geolocalização)</label></th>';
		echo '<td>';
		echo '<input type="url" class="regular-text" id="checkout_tabs_wp_ml_geolocation_webhook_url" name="checkout_tabs_wp_ml_geolocation_webhook_url" value="' .
			$geo_webhook_value .
			'" placeholder="https://..." />';
		echo '<p class="description">Endpoint externo para geolocalização (latitude/longitude → endereço/CEP/cidade). Usado pelo proxy REST <code>/wp-json/geolocation/v1/send</code>.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row"><label for="checkout_tabs_wp_ml_packing_panel_webhook_url">URL do Webhook (Packing Panel)</label></th>';
		echo '<td>';
		echo '<input type="url" class="regular-text" id="checkout_tabs_wp_ml_packing_panel_webhook_url" name="checkout_tabs_wp_ml_packing_panel_webhook_url" value="' .
			$packing_panel_webhook_value .
			'" placeholder="https://..." />';
		echo '<p class="description">Endpoint externo para eventos do painel de empacotamento (aceite/envio).</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row">Geolocalização automática</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="checkout_tabs_wp_ml_geolocation_enabled" value="1" ' . ($geo_enabled ? 'checked' : '') . ' />';
		echo ' Ativar popup de maioridade + geolocalização';
		echo '</label>';
		echo '<p class="description">Quando desativado, o site não solicita localização e o fluxo depende apenas do formulário de CEP.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row">Login antecipado (experimental)</th><td>';
		echo '<input type="hidden" name="checkout_tabs_wp_ml_early_login_enabled" value="0" />';
		echo '<label><input type="checkbox" name="checkout_tabs_wp_ml_early_login_enabled" value="1" '.(CTWPML_Early_Login::enabled()?'checked':'').' /> Perguntar se já comprou e oferecer recuperação dos dados por e-mail</label>';
		echo '<p class="description">Desligado por padrão. Desmarque para voltar à ordem Endereço → Dados pessoais, mantendo o login final e as chaves. O shortcode dos menus funciona independentemente desta opção.</p></td></tr><tr>';
		echo '<th scope="row">Tamanho do fingerprint</th><td><input type="range" min="18" max="48" step="1" name="checkout_tabs_wp_ml_login_icon_size" value="'.max(18,min(48,(int)get_option('checkout_tabs_wp_ml_login_icon_size',28))).'" oninput="this.nextElementSibling.value=this.value" /> <output>'.max(18,min(48,(int)get_option('checkout_tabs_wp_ml_login_icon_size',28))).'</output> px';
		echo '<p class="description">Tamanho padrão do ícone em [checkout_ml_login]. Salve e recarregue para conferir; size="32" no shortcode ajusta uma instância.</p></td></tr><tr>';
		echo '<th scope="row">Login com Google</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="checkout_tabs_wp_ml_google_login_enabled" value="1" ' . ($google_login_enabled ? 'checked' : '') . ' />';
		echo ' Exibir login com Google/Nextend no checkout';
		echo '</label>';
		echo '<p class="description">Desative enquanto o OAuth/ModSecurity estiver instável para deixar o checkout mais limpo.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row">Permitir CPF fictício</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="checkout_tabs_wp_ml_allow_fake_cpf" value="1" ' . ($allow_fake_cpf ? 'checked' : '') . ' />';
		echo ' Exibir opção “Gerar CPF fictício” no popup de cadastro (checkout)';
		echo '</label>';
		echo '<p class="description">Use para reduzir objeção de privacidade. O CPF será matematicamente válido e definitivo no perfil.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row">Debug do Packing Panel</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="checkout_tabs_wp_ml_packing_panel_debug" value="1" ' . ($packing_panel_debug_enabled ? 'checked' : '') . ' />';
		echo ' Ativar painel de debug do packing panel';
		echo '</label>';
		echo '<p class="description">Exibe o painel de debug do packing panel no front quando o shortcode estiver presente.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row">UI (cores do popup)</th>';
		echo '<td>';
		echo '<div style="display:flex; gap: 16px; flex-wrap: wrap; align-items: center;">';
		echo '<label style="display:flex; gap:8px; align-items:center;">Azul (primário) <input type="color" name="checkout_tabs_wp_ml_ui_primary" value="' . esc_attr($ui_primary) . '" /></label>';
		echo '<label style="display:flex; gap:8px; align-items:center;">Cinza (login) <input type="color" name="checkout_tabs_wp_ml_ui_login_bg" value="' . esc_attr($ui_login_bg) . '" /></label>';
		echo '<label style="display:flex; gap:8px; align-items:center;">Texto <input type="color" name="checkout_tabs_wp_ml_ui_text" value="' . esc_attr($ui_text) . '" /></label>';
		echo '</div>';
		echo '<p class="description">Controla contraste e cores das abas e botões no popup de login/cadastro.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row">Verificação reCAPTCHA</th><td>';
		echo '<input type="hidden" name="checkout_tabs_wp_ml_recaptcha_enabled" value="0" />';
		echo '<label><input type="checkbox" name="checkout_tabs_wp_ml_recaptcha_enabled" value="1" ' . ($recaptcha_enabled ? 'checked' : '') . ' /> Exigir reCAPTCHA no login e na criação de conta do checkout</label>';
		echo '<p class="description">Desmarque e salve para testar sem o desafio. As chaves ficam preservadas para reativar depois. Senha, nonces e limite de tentativas continuam ativos. Não altera a proteção de outros plugins.</p></td></tr><tr>';
		echo '<th scope="row"><label for="checkout_tabs_wp_ml_recaptcha_site_key">reCAPTCHA v2 (Site Key)</label></th>';
		echo '<td>';
		echo '<input type="text" class="regular-text" id="checkout_tabs_wp_ml_recaptcha_site_key" name="checkout_tabs_wp_ml_recaptcha_site_key" value="' . esc_attr($recaptcha_site_key) . '" placeholder="6Le..." />';
		echo '<p class="description">Chave pública do Google reCAPTCHA v2. <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener noreferrer">Obter chaves</a>. Para reutilizar o par do plugin "Login No Captcha reCAPTCHA", deixe as duas chaves vazias.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row"><label for="checkout_tabs_wp_ml_recaptcha_secret_key">reCAPTCHA v2 (Secret Key)</label></th>';
		echo '<td>';
		echo '<input type="text" class="regular-text" id="checkout_tabs_wp_ml_recaptcha_secret_key" name="checkout_tabs_wp_ml_recaptcha_secret_key" value="' . esc_attr($recaptcha_secret_key) . '" placeholder="6Le..." />';
		echo '<p class="description">Chave secreta do mesmo cadastro da chave pública (não compartilhe). Ambas precisam pertencer ao reCAPTCHA v2 e ao domínio da loja.</p>';
		echo '</td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row"><label for="checkout_tabs_wp_ml_privacy_policy_url">URL da Política de Privacidade</label></th>';
		echo '<td>';
		echo '<input type="url" class="regular-text" id="checkout_tabs_wp_ml_privacy_policy_url" name="checkout_tabs_wp_ml_privacy_policy_url" value="' . esc_attr($privacy_policy_url) . '" placeholder="https://..." />';
		echo '<p class="description">Se preenchido, o texto “política de privacidade” no Review vira link clicável (sem hardcode).</p>';
		echo '</td>';
		echo '</tr>';

		echo '<tr><th colspan="2"><h3 style="margin:18px 0 8px;">Header do Modal (ML)</h3></th></tr>';
		echo '<tr>';
		echo '<th scope="row">Cores do Header</th>';
		echo '<td>';
		echo '<div style="display:flex; gap: 16px; flex-wrap: wrap; align-items: center;">';
		echo '<label style="display:flex; gap:8px; align-items:center;">Fundo <input type="color" name="checkout_tabs_wp_ml_ml_header_bg" value="' . esc_attr($ml_header_bg) . '" /></label>';
		echo '<label style="display:flex; gap:8px; align-items:center;">Título <input type="color" name="checkout_tabs_wp_ml_ml_header_title_color" value="' . esc_attr($ml_header_title_color) . '" /></label>';
		echo '<label style="display:flex; gap:8px; align-items:center;">Ícone <input type="color" name="checkout_tabs_wp_ml_ml_header_icon_color" value="' . esc_attr($ml_header_icon_color) . '" /></label>';
		echo '</div>';
		echo '<p class="description">Personaliza apenas cores do header do modal (fundo/título/ícone voltar).</p>';
		echo '</td>';
		echo '</tr>';

		echo '<tr><th colspan="2"><h3 style="margin:18px 0 8px;">Splash Screen (Identidade Visual)</h3></th></tr>';
		echo '<tr>';
		echo '<th scope="row">Ativar Splash</th>';
		echo '<td><label><input type="checkbox" name="checkout_tabs_wp_ml_splash_enabled" value="1" ' . ($splash_enabled ? 'checked' : '') . ' /> Exibir no primeiro carregamento do site</label></td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row">Fundo</th>';
		echo '<td><input type="color" name="checkout_tabs_wp_ml_splash_bg" value="' . esc_attr($splash_bg) . '" /></td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row"><label for="checkout_tabs_wp_ml_splash_image_url">URL da imagem (logo/GIF)</label></th>';
		echo '<td><input type="url" class="regular-text" id="checkout_tabs_wp_ml_splash_image_url" name="checkout_tabs_wp_ml_splash_image_url" value="' . esc_attr($splash_image_url) . '" placeholder="https://..." /></td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row"><label for="checkout_tabs_wp_ml_splash_duration_ms">Tempo (ms)</label></th>';
		echo '<td><input type="number" id="checkout_tabs_wp_ml_splash_duration_ms" name="checkout_tabs_wp_ml_splash_duration_ms" value="' . esc_attr((string) $splash_duration_ms) . '" min="0" step="50" style="width:120px;" /> <span class="description">Corte seco (sem transição).</span></td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row">Texto abaixo da imagem</th>';
		echo '<td>';
		echo '<label><input type="checkbox" name="checkout_tabs_wp_ml_splash_text_enabled" value="1" ' . ($splash_text_enabled ? 'checked' : '') . ' /> Exibir texto</label>';
		echo '<div style="margin-top:10px; display:flex; gap: 16px; flex-wrap: wrap; align-items: center;">';
		echo '<label style="display:flex; gap:8px; align-items:center;">Cor <input type="color" name="checkout_tabs_wp_ml_splash_text_color" value="' . esc_attr($splash_text_color) . '" /></label>';
		echo '<label style="display:flex; gap:8px; align-items:center;">Fonte <input type="text" name="checkout_tabs_wp_ml_splash_text_font" value="' . esc_attr($splash_text_font) . '" class="regular-text" style="width:180px;" /></label>';
		echo '<label style="display:flex; gap:8px; align-items:center;">Gap (px) <input type="number" name="checkout_tabs_wp_ml_splash_text_gap_px" value="' . esc_attr((string) $splash_text_gap_px) . '" min="10" step="1" style="width:80px;" /></label>';
		echo '<label style="display:flex; gap:8px; align-items:center;"><input type="checkbox" name="checkout_tabs_wp_ml_splash_text_typing" value="1" ' . ($splash_text_typing ? 'checked' : '') . ' /> Animação (digitação)</label>';
		echo '</div>';
		echo '<div style="margin-top:10px;">';
		echo '<input type="text" class="regular-text" name="checkout_tabs_wp_ml_splash_text" value="' . esc_attr($splash_text) . '" placeholder="Texto da splash..." />';
		echo '</div>';
		echo '</td>';
		echo '</tr>';
		echo '</table>';
	echo '</div>';

	// Aba Horários
	$style_horarios = ($tab === 'horarios') ? '' : 'display:none;';
	echo '<div class="ctwpml-admin-tab-panel" data-tab="horarios" style="' . esc_attr($style_horarios) . '">';
	echo '<h2 class="title">Horários de saída da loja</h2>';
	echo '<p>Informe uma ou várias saídas por dia no formato 15:00, 18:00. Deixe o dia vazio se não houver despacho. A configuração começa vazia; o prazo de entrega do frete não é alterado.</p>';
	echo '<p>Fuso horário do WordPress: <strong>' . esc_html(wp_timezone_string()) . '</strong>.</p>';
	$dispatch_clock = current_datetime();
	$dispatch_next = ctwpml_next_dispatch($dispatch_clock);
	echo '<p>Hora atual da loja: <strong>' . esc_html($dispatch_clock->format('d/m/Y H:i')) . '</strong>. Próxima saída: <strong>' . esc_html($dispatch_next ? $dispatch_next->format('d/m/Y H:i') : 'Não configurada') . '</strong>.</p>';
	echo '<p class="description">Checkout e Central seguem este fuso. Para alterar, use <a href="' . esc_url(admin_url('options-general.php')) . '">Configurações → Geral</a>. Previsões válidas já salvas permanecem fixas; mudanças de fuso são revisadas antes do despacho.</p>';
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th scope="row"><label for="ctwpml-dispatch-grace">Tolerância após a saída (minutos)</label></th><td>';
	echo '<input type="number" id="ctwpml-dispatch-grace" name="checkout_tabs_wp_ml_dispatch_grace" value="' . esc_attr((string) get_option('checkout_tabs_wp_ml_dispatch_grace', 5)) . '" min="0" step="1" />';
	echo '<p class="description">Use 0 para encerrar a janela no horário da saída. Com 5 minutos, um pedido às 18h04 entra na saída das 18h e às 18h05 passa para a próxima.</p></td></tr>';
	$dispatch_schedule = get_option('checkout_tabs_wp_ml_dispatch_schedule', []);
	foreach (ctwpml_dispatch_days() as $day => $label) {
		$times = is_array($dispatch_schedule) && isset($dispatch_schedule[$day]) && is_array($dispatch_schedule[$day]) ? $dispatch_schedule[$day] : [];
		echo '<tr><th scope="row"><label for="ctwpml-dispatch-' . esc_attr($day) . '">' . esc_html($label) . '</label></th><td>';
		echo '<input type="text" class="regular-text" id="ctwpml-dispatch-' . esc_attr($day) . '" name="checkout_tabs_wp_ml_dispatch_schedule[' . esc_attr($day) . ']" value="' . esc_attr(implode(', ', $times)) . '" placeholder="15:00, 18:00" />';
		echo '</td></tr>';
	}
	echo '</table></div>';

	$style_campos = ($tab === 'campos') ? '' : 'display:none;';
	echo '<div class="ctwpml-admin-tab-panel" data-tab="campos" style="' . esc_attr($style_campos) . '">';
	echo '<h2 class="title">Campos do formulário de endereço</h2>';
	echo '<table class="form-table" role="presentation">';
	foreach (['extra_info' => 'Informações adicionais', 'label' => 'Este é o seu trabalho ou sua casa?'] as $field => $label) {
		$option = 'checkout_tabs_wp_ml_show_address_' . $field;
		echo '<tr><th scope="row"><label for="' . esc_attr($option) . '">' . esc_html($label) . '</label></th><td>';
		echo '<input type="hidden" name="' . esc_attr($option) . '" value="0" />';
		echo '<label><input type="checkbox" role="switch" id="' . esc_attr($option) . '" name="' . esc_attr($option) . '" value="1" ' . checked(ctwpml_address_field_enabled($field), true, false) . ' /> Exibir no formulário</label></td></tr>';
	}
	echo '</table></div>';

	// Aba Styles
	$style_styles = ($tab === 'styles') ? '' : 'display:none;';
	echo '<div class="ctwpml-admin-tab-panel" data-tab="styles" style="' . esc_attr($style_styles) . '">';
		echo '<h2 class="title">Aviso de próximo envio no header</h2>';
		echo '<p class="description">Ajuste o espaçamento interno do shortcode [ppwoo_aviso_envio], em pixels. A prévia abaixo acompanha a edição; salve e recarregue o site para conferir. Margens, padding ou altura extra do contêiner Elementor são configurados no próprio Elementor.</p>';
		echo '<table class="form-table" role="presentation">';
		foreach (['top'=>'Superior','bottom'=>'Inferior','left'=>'Esquerdo','right'=>'Direito'] as $side=>$label) {
			$value=CTWPML_Dispatch_Controls::banner_padding()[$side];
			$id='ctwpml-dispatch-padding-'.$side;
			echo '<tr><th scope="row"><label for="'.esc_attr($id).'">Padding '.esc_html($label).'</label></th><td><input type="number" id="'.esc_attr($id).'" data-dispatch-padding-side="'.esc_attr($side).'" name="checkout_tabs_wp_ml_dispatch_banner_padding['.esc_attr($side).']" value="'.esc_attr((string)$value).'" min="0" max="80" step="1" style="width:85px" /> px</td></tr>';
		}
		echo '</table><div class="ctwpml-dispatch-banner" data-ctwpml-dispatch-preview aria-label="Prévia do espaçamento do aviso"><span class="dispatch-dot" aria-hidden="true"></span><span>Próximo envio por motoboy · prévia de espaçamento</span></div>';
		echo '<h2 class="title">Styles do Popup</h2>';
		echo '<p class="description">Configure os estilos visuais do popup de login/cadastro por hierarquia de texto. Essas configurações sobrescrevem as cores globais do site.</p>';
		
		// H1 - Títulos principais
		echo '<h3 style="margin-top:24px; border-bottom:1px solid #ccc; padding-bottom:8px;">H1 - Títulos Principais</h3>';
		echo '<table class="form-table" role="presentation">';
		checkout_tabs_wp_ml_render_style_fields('h1');
		echo '</table>';
		
		// H2 - Subtítulos/Descrições
		echo '<h3 style="margin-top:24px; border-bottom:1px solid #ccc; padding-bottom:8px;">H2 - Subtítulos e Descrições</h3>';
		echo '<table class="form-table" role="presentation">';
		checkout_tabs_wp_ml_render_style_fields('h2');
		echo '</table>';
		
		// H3 - Labels e textos auxiliares
		echo '<h3 style="margin-top:24px; border-bottom:1px solid #ccc; padding-bottom:8px;">H3 - Labels e Textos Auxiliares</h3>';
		echo '<table class="form-table" role="presentation">';
		checkout_tabs_wp_ml_render_style_fields('h3');
		echo '</table>';
	echo '</div>';

	$style_debug = ($tab === 'debug') ? '' : 'display:none;';
	echo '<div class="ctwpml-admin-tab-panel" data-tab="debug" style="' . esc_attr($style_debug) . '">';
		echo '<h2 class="title">Debug</h2>';
		echo '<table class="form-table" role="presentation">';
		echo '<tr>';
		echo '<th scope="row">Ativar Debug</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="checkout_tabs_wp_ml_debug" value="1" ' . ($debug_enabled ? 'checked' : '') . ' />';
		echo ' Ativar logs no console e painel de debug no checkout';
		echo '</label>';
		echo '<p class="description">Use em dev/test. Em produção, mantenha desligado.</p>';
		echo '</td>';
		echo '</tr>';
		echo '</table>';
		
		// Seção de Logs em Tempo Real
		echo '<h3 style="margin-top:24px; border-bottom:1px solid #ccc; padding-bottom:8px;">Logs do Checkout (Tempo Real)</h3>';
		echo '<p class="description">Logs capturados do frontend (apenas eventos do checkout). Atualiza automaticamente a cada 5 segundos.</p>';
		
		// Carregar logs do transient
		$logs = get_transient('ctwpml_debug_logs');
		if (!is_array($logs)) {
			$logs = [];
		}
		
		$formatted_logs = [];
		foreach ($logs as $log) {
			$time = isset($log['time']) ? date('H:i:s', intval($log['time'] / 1000)) : '00:00:00';
			$level = strtoupper(isset($log['level']) ? $log['level'] : 'INFO');
			$msg = isset($log['msg']) ? $log['msg'] : '';
			$formatted_logs[] = "[{$time}] [{$level}] {$msg}";
		}
		
		$log_content = implode("\n", $formatted_logs);
		
		echo '<textarea id="ctwpml-debug-logs-textarea" readonly style="width:100%; height:400px; font-family:monospace; font-size:12px; background:#0b0b0b; color:#d1d5db; border:1px solid #ccc; border-radius:4px; padding:10px; box-sizing:border-box; resize:vertical;">' . esc_textarea($log_content) . '</textarea>';
		
		echo '<div style="margin-top:10px; display:flex; gap:10px;">';
		echo '<button type="button" id="ctwpml-copy-logs-btn" class="button">Copiar Logs</button>';
		echo '<button type="button" id="ctwpml-clear-logs-btn" class="button">Limpar Logs</button>';
		echo '<span id="ctwpml-logs-status" style="line-height:28px; color:#666;"></span>';
		echo '</div>';

		// Arquivo persistente e isolado da tentativa, separado do transient e do debug.log do site.
		echo '<h3 style="margin-top:30px; border-bottom:1px solid #ccc; padding-bottom:8px;">Arquivo isolado da tentativa</h3>';
		echo '<p class="description">Este arquivo contém somente eventos enviados pelo Checkout Tabs ML. Dados pessoais são mascarados antes do armazenamento. Use-o depois de reproduzir o problema para copiar ou baixar o contexto completo.</p>';
		echo '<p><code>wp-content/uploads/checkout-tabs-wp-ml-logs/checkout-flow.log</code></p>';
		$isolated_log_content = ctwpml_read_isolated_debug_log();
		echo '<textarea id="ctwpml-isolated-log-textarea" readonly style="width:100%; height:400px; font-family:monospace; font-size:12px; background:#07111a; color:#d9f5ff; border:1px solid #2271b1; border-radius:4px; padding:10px; box-sizing:border-box; resize:vertical;">' . esc_textarea($isolated_log_content) . '</textarea>';
		echo '<div style="margin-top:10px; display:flex; gap:10px; flex-wrap:wrap; align-items:center;">';
		echo '<button type="button" id="ctwpml-copy-isolated-log-btn" class="button button-primary">Copiar arquivo isolado</button>';
		echo '<button type="button" id="ctwpml-download-isolated-log-btn" class="button">Baixar arquivo isolado</button>';
		echo '<button type="button" id="ctwpml-clear-isolated-log-btn" class="button">Limpar arquivo isolado</button>';
		echo '<span id="ctwpml-isolated-log-status" style="line-height:28px; color:#666;"></span>';
		echo '</div>';
	echo '</div>';

	echo '</div>';

	submit_button('Salvar');
	echo '</form>';
	echo '</div>';
}

/**
 * Helper para renderizar campos de estilo por hierarquia
 */
function checkout_tabs_wp_ml_render_style_fields(string $level): void {
	$defaults = [
		'h1' => ['color' => '#000000', 'bg' => 'transparent', 'font' => 'Arial', 'weight' => '800', 'size' => '24', 'padding' => '0 0 12px 0', 'margin' => '0', 'align' => 'left'],
		'h2' => ['color' => '#333333', 'bg' => 'transparent', 'font' => 'Arial', 'weight' => '400', 'size' => '16', 'padding' => '0', 'margin' => '0 0 18px 0', 'align' => 'left'],
		'h3' => ['color' => '#666666', 'bg' => 'transparent', 'font' => 'Arial', 'weight' => '600', 'size' => '14', 'padding' => '0', 'margin' => '0 0 6px 0', 'align' => 'left'],
	];
	
	$fonts = ['Arial', 'Helvetica', 'Verdana', 'Georgia', 'Times New Roman', 'Courier New', 'Roboto', 'Open Sans', 'Lato', 'Montserrat'];
	$weights = ['300' => 'Light (300)', '400' => 'Normal (400)', '600' => 'Semi-Bold (600)', '700' => 'Bold (700)', '800' => 'Extra-Bold (800)'];
	$aligns = ['left' => 'Esquerda', 'center' => 'Centro', 'right' => 'Direita'];
	
	$color = sanitize_hex_color((string) get_option("checkout_tabs_wp_ml_style_{$level}_color", $defaults[$level]['color'])) ?: $defaults[$level]['color'];
	$color_transparent = ((int) get_option("checkout_tabs_wp_ml_style_{$level}_color_transparent", 0) === 1);
	$bg = get_option("checkout_tabs_wp_ml_style_{$level}_bg", $defaults[$level]['bg']);
	$bg_transparent = ((int) get_option("checkout_tabs_wp_ml_style_{$level}_bg_transparent", 0) === 1);
	if (!$bg_transparent && $bg !== 'transparent') {
		$bg = sanitize_hex_color((string) $bg) ?: $defaults[$level]['bg'];
	}
	$font = sanitize_text_field((string) get_option("checkout_tabs_wp_ml_style_{$level}_font", $defaults[$level]['font']));
	$weight = sanitize_text_field((string) get_option("checkout_tabs_wp_ml_style_{$level}_weight", $defaults[$level]['weight']));
	$size = absint(get_option("checkout_tabs_wp_ml_style_{$level}_size", $defaults[$level]['size']));
	$padding = sanitize_text_field((string) get_option("checkout_tabs_wp_ml_style_{$level}_padding", $defaults[$level]['padding']));
	$margin = sanitize_text_field((string) get_option("checkout_tabs_wp_ml_style_{$level}_margin", $defaults[$level]['margin']));
	$align = sanitize_text_field((string) get_option("checkout_tabs_wp_ml_style_{$level}_align", $defaults[$level]['align']));
	
	// Cor do texto
	echo '<tr>';
	echo '<th scope="row"><label for="checkout_tabs_wp_ml_style_' . $level . '_color">Cor do Texto</label></th>';
	echo '<td>';
	echo '<input type="color" id="checkout_tabs_wp_ml_style_' . $level . '_color" name="checkout_tabs_wp_ml_style_' . $level . '_color" value="' . esc_attr($color) . '" ' . ($color_transparent ? 'disabled' : '') . ' />';
	echo ' <label style="margin-left:10px;"><input type="checkbox" name="checkout_tabs_wp_ml_style_' . $level . '_color_transparent" value="1" ' . ($color_transparent ? 'checked' : '') . ' class="ctwpml-transparent-checkbox" /> Transparente</label>';
	echo '</td>';
	echo '</tr>';
	
	// Cor de fundo
	echo '<tr>';
	echo '<th scope="row"><label for="checkout_tabs_wp_ml_style_' . $level . '_bg">Cor de Fundo</label></th>';
	echo '<td>';
	echo '<input type="color" id="checkout_tabs_wp_ml_style_' . $level . '_bg" name="checkout_tabs_wp_ml_style_' . $level . '_bg" value="' . esc_attr($bg === 'transparent' ? '#ffffff' : $bg) . '" ' . ($bg_transparent ? 'disabled' : '') . ' />';
	echo ' <label style="margin-left:10px;"><input type="checkbox" name="checkout_tabs_wp_ml_style_' . $level . '_bg_transparent" value="1" ' . ($bg_transparent ? 'checked' : '') . ' class="ctwpml-transparent-checkbox" /> Transparente</label>';
	echo '</td>';
	echo '</tr>';
	
	// Fonte
	echo '<tr>';
	echo '<th scope="row"><label for="checkout_tabs_wp_ml_style_' . $level . '_font">Fonte</label></th>';
	echo '<td>';
	echo '<select id="checkout_tabs_wp_ml_style_' . $level . '_font" name="checkout_tabs_wp_ml_style_' . $level . '_font">';
	foreach ($fonts as $f) {
		echo '<option value="' . esc_attr($f) . '" ' . selected($font, $f, false) . '>' . esc_html($f) . '</option>';
	}
	echo '</select>';
	echo '</td>';
	echo '</tr>';
	
	// Peso
	echo '<tr>';
	echo '<th scope="row"><label for="checkout_tabs_wp_ml_style_' . $level . '_weight">Peso (Grossura)</label></th>';
	echo '<td>';
	echo '<select id="checkout_tabs_wp_ml_style_' . $level . '_weight" name="checkout_tabs_wp_ml_style_' . $level . '_weight">';
	foreach ($weights as $val => $label) {
		echo '<option value="' . esc_attr($val) . '" ' . selected($weight, $val, false) . '>' . esc_html($label) . '</option>';
	}
	echo '</select>';
	echo '</td>';
	echo '</tr>';
	
	// Tamanho
	echo '<tr>';
	echo '<th scope="row"><label for="checkout_tabs_wp_ml_style_' . $level . '_size">Tamanho (px)</label></th>';
	echo '<td>';
	echo '<input type="number" id="checkout_tabs_wp_ml_style_' . $level . '_size" name="checkout_tabs_wp_ml_style_' . $level . '_size" value="' . esc_attr($size) . '" min="8" max="72" step="1" style="width:80px;" />';
	echo '</td>';
	echo '</tr>';
	
	// Padding
	echo '<tr>';
	echo '<th scope="row"><label for="checkout_tabs_wp_ml_style_' . $level . '_padding">Espaçamento Interno (padding)</label></th>';
	echo '<td>';
	echo '<input type="text" id="checkout_tabs_wp_ml_style_' . $level . '_padding" name="checkout_tabs_wp_ml_style_' . $level . '_padding" value="' . esc_attr($padding) . '" class="regular-text" placeholder="Ex: 10px 20px" />';
	echo '<p class="description">Formato CSS: top right bottom left (ex: "10px 20px" ou "5px 10px 5px 10px").</p>';
	echo '</td>';
	echo '</tr>';
	
	// Margin
	echo '<tr>';
	echo '<th scope="row"><label for="checkout_tabs_wp_ml_style_' . $level . '_margin">Espaçamento Externo (margin)</label></th>';
	echo '<td>';
	echo '<input type="text" id="checkout_tabs_wp_ml_style_' . $level . '_margin" name="checkout_tabs_wp_ml_style_' . $level . '_margin" value="' . esc_attr($margin) . '" class="regular-text" placeholder="Ex: 0 0 12px 0" />';
	echo '<p class="description">Formato CSS: top right bottom left.</p>';
	echo '</td>';
	echo '</tr>';
	
	// Alinhamento
	echo '<tr>';
	echo '<th scope="row"><label for="checkout_tabs_wp_ml_style_' . $level . '_align">Alinhamento</label></th>';
	echo '<td>';
	echo '<select id="checkout_tabs_wp_ml_style_' . $level . '_align" name="checkout_tabs_wp_ml_style_' . $level . '_align">';
	foreach ($aligns as $val => $label) {
		echo '<option value="' . esc_attr($val) . '" ' . selected($align, $val, false) . '>' . esc_html($label) . '</option>';
	}
	echo '</select>';
	echo '</td>';
	echo '</tr>';
}


