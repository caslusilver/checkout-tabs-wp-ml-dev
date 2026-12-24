<?php
/**
 * Template do Painel de Empacotamento
 * 
 * Exibe o painel completo com abas Motoboy e Correios
 */
if (!defined('ABSPATH')) exit;

// Verifica permissões
if (!PPWOO_Security::can_manage_panel()) {
    echo '<p>' . esc_html__('Você não tem permissão para visualizar este painel.', 'painel-empacotamento') . '</p>';
    return;
}

// Busca todos os pedidos com uma única consulta ao webhook externo por ciclo.
$panel_data = PPWOO_Orders::get_panel_data();
$motoboy_orders = $panel_data['motoboy_orders'];
$correios_orders = $panel_data['correios_orders'];
$pending_payment_orders = $panel_data['pending_payment_orders'];
$total_pending_orders = $panel_data['total_pending_orders'];
$routes_enabled = PPWOO_Routes::enabled() && PPWOO_Routes_Store::ready();

// Painel de debug se ativo
if (PPWOO_Config::is_debug()) {
    ?>
    <div id="pp-debug-panel">
        <button id="pp-debug-close">×</button>
        <textarea id="pp-debug-log" readonly placeholder="<?php esc_attr_e('Debug Log', 'painel-empacotamento'); ?>"></textarea>
        <button id="pp-debug-copy"><?php esc_html_e('Copiar Log', 'painel-empacotamento'); ?></button>
    </div>
    <?php
}
?>

<div class="painel-empacotamento">
    <div class="ctwpml-pull-refresh" data-panel-pull aria-live="polite"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span><span data-pull-label>Puxe para recarregar a página</span><progress value="0" max="100" aria-label="Gesto para recarregar"></progress></div>
    <header class="painel-header">
        <h1><?php esc_html_e('PackPanel', 'painel-empacotamento'); ?></h1>
        <span class="ctwpml-header-divider" aria-hidden="true"></span>
        <div class="status-info">
            <span class="pendentes"><?php printf(esc_html__('%d pedidos pendentes', 'painel-empacotamento'), $total_pending_orders); ?></span>
            <button type="button" class="ppwoo-refresh-button" aria-label="<?php esc_attr_e('Atualizar pedidos', 'painel-empacotamento'); ?>" title="<?php esc_attr_e('Atualizar pedidos', 'painel-empacotamento'); ?>">
                <span class="dashicons dashicons-update" aria-hidden="true"></span>
                <span class="screen-reader-text"><?php esc_html_e('Atualizar pedidos', 'painel-empacotamento'); ?></span>
            </button>
            <?php if (current_user_can('manage_options') && class_exists('CTWPML_Dispatch_Controls')) : $dispatch_state = CTWPML_Dispatch_Controls::public_state(); ?>
            <button type="button" class="ctwpml-settings-button" data-dispatch-settings aria-label="Configurações de envio"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span></button>
            <button type="button" class="ctwpml-motoboy-toggle" role="switch" aria-checked="<?php echo $dispatch_state['closed'] ? 'false' : 'true'; ?>" data-dispatch-toggle aria-label="Envios por motoboy hoje"><span>Motoboy<small data-dispatch-status><?php echo $dispatch_state['closed'] ? 'Fechado hoje' : 'Programado'; ?></small></span><i aria-hidden="true"></i></button>
            <?php endif; ?>
            <a class="ppwoo-logout-button" data-panel-logout href="<?php echo esc_url(wp_logout_url(get_permalink())); ?>"><span class="dashicons dashicons-exit" aria-hidden="true"></span> Sair</a>
            <span class="ppwoo-refresh-status" aria-live="polite"></span>
        </div>
    </header>

    <div class="painel-tabs">
        <button class="tab-button" data-tab="motoboy"><?php esc_html_e('Motoboy', 'painel-empacotamento'); ?> (<?php echo count($motoboy_orders); ?>)</button>
        <?php if ($routes_enabled) : ?>
            <button class="tab-button" data-tab="rotas">Rotas</button>
            <button class="tab-button" data-tab="em-rota">Pedidos em rota</button>
        <?php endif; ?>
        <button class="tab-button" data-tab="correios"><?php esc_html_e('Correios', 'painel-empacotamento'); ?> (<?php echo count($correios_orders); ?>)</button>
        <button class="tab-button" data-tab="pagamentos"><?php esc_html_e('Pagamentos Pendentes', 'painel-empacotamento'); ?> (<?php echo count($pending_payment_orders); ?>)</button>
    </div>

    <!-- Aba Motoboy -->
    <div id="tab-motoboy" class="tab-content">
        <?php if ($routes_enabled && $motoboy_orders) : ?>
            <div class="ppwoo-route-select-tools" aria-label="Seleção para cálculo">
                <button type="button" class="ppwoo-routes-button" data-fold-all>Recolher todos</button>
                <label><input type="checkbox" data-select-motoboy-all> Selecionar todos</label>
                <button type="button" class="ppwoo-routes-button ppwoo-routes-primary" data-calculate-selected disabled>Calcular rotas</button>
            </div>
            <p class="ppwoo-route-feedback" aria-live="polite" data-route-feedback></p>
        <?php endif; ?>
        <?php if (!empty($motoboy_orders)) : ?>
            <div class="motoboy-orders">
                <?php
                foreach ($motoboy_orders as $order) :
                    $is_external = PPWOO_Utils::is_external_order($order);
                    $order_id = PPWOO_Utils::get_order_id($order);
                    $workflow_step = PPWOO_Utils::get_workflow_step($order);
                    if ('step1' === $workflow_step || !$workflow_step) {
                        $workflow_style = 'transform: translateX(0);';
                    } elseif ('step2' === $workflow_step) {
                        $workflow_style = 'transform: translateX(-50%);';
                    } else {
                        $workflow_style = 'transform: translateX(0);';
                    }

                    // Meta campos do workflow (apenas para pedidos WooCommerce)
                    $tracking_link = $is_external ? (isset($order['tracking_link']) ? $order['tracking_link'] : '') : ($order instanceof WC_Order ? $order->get_meta('_packing_panel_tracking_link') : '');
                    $delivery_deadline = $is_external ? (isset($order['delivery_deadline']) ? $order['delivery_deadline'] : '') : ($order instanceof WC_Order ? $order->get_meta('_packing_panel_delivery_deadline') : '');
                    $shipping_paid_cost = $is_external ? (isset($order['shipping_paid_cost']) ? $order['shipping_paid_cost'] : '') : ($order instanceof WC_Order ? $order->get_meta('_packing_panel_shipping_paid_cost') : '');
                    $motoboy_whatsapp = $is_external ? (isset($order['motoboy_whatsapp']) ? $order['motoboy_whatsapp'] : '') : ($order instanceof WC_Order ? $order->get_meta('_packing_panel_motoboy_whatsapp') : '');
                    $used_coupons = PPWOO_Utils::get_coupon_codes($order);
                    $customer_name = trim(PPWOO_Utils::get_billing_first_name($order) . ' ' . PPWOO_Utils::get_billing_last_name($order));
                    $customer_phone = PPWOO_Utils::get_customer_phone_display($order);
                    $customer_whatsapp_url = PPWOO_Utils::get_customer_whatsapp_url($order);
                    $delivery = PPWOO_Utils::get_delivery_address_parts($order);
                    $address = $delivery['address']; $number = $delivery['number']; $neighborhood = $delivery['neighborhood'];
                    $city = $delivery['city']; $state = $delivery['state']; $postcode = $delivery['postcode']; $complement = $delivery['complement'];
                    $address_for_search = $address . ($number ? ', ' . $number : '') . ($neighborhood ? ', ' . $neighborhood : '') . ($city ? ', ' . $city : '');
                    $address_for_delivery = $address . ($number ? ' nº ' . $number : '') . ($neighborhood ? ', ' . $neighborhood : '') . ($city ? ', ' . $city : '');
                    $maps_destination = '';
                    if ($address && ($city || $postcode)) {
                        $maps_destination = $address_for_search . ($state ? ', ' . $state : '') . ($postcode ? ', ' . $postcode : '');
                    }
                    $delivery_message = PPWOO_Utils::delivery_message($customer_name, $customer_whatsapp_url ?: $customer_phone,
                        $address_for_search, $postcode, $complement, $maps_destination);
                    $items = PPWOO_Utils::get_order_items($order);
                    $grams_markup = PPWOO_Utils::order_grams_markup($items);
                    ?>
                    <div class="motoboy-order" data-order-id="<?php echo esc_attr($order_id); ?>" data-workflow-step="<?php echo esc_attr($workflow_step ? $workflow_step : 'step1'); ?>">
                        <?php if ($routes_enabled) : ?>
                            <div class="ppwoo-fold-head">
                                <?php if (!$is_external) : ?>
                                    <input type="checkbox" class="ppwoo-route-pick" aria-label="<?php echo esc_attr('Selecionar pedido ' . $order_id); ?>">
                                <?php endif; ?>
                                <div class="ppwoo-fold-summary">
                                    <strong>#<?php echo esc_html($order_id); ?> · <?php echo esc_html($customer_name); ?></strong>
                                    <small><?php echo esc_html($address_for_delivery); ?></small>
                                </div>
                                <?php echo $grams_markup; // Escaped by the helper. ?>
                                <button type="button" class="ppwoo-routes-button ppwoo-fold-button" aria-expanded="true">Recolher</button>
                            </div>
                        <?php endif; ?>
                        <div class="order-header">
                            <h3>Pedido #<?php echo esc_html($order_id); ?></h3>
                            <?php if ($order instanceof WC_Order && PPWOO_Security::can_manage_panel()) : ?><button type="button" data-customer-edit="<?php echo esc_attr($order_id); ?>">Editar dados do pedido</button><?php endif; ?>
                            <span class="metodo-envio motoboy"><?php esc_html_e('Motoboy', 'painel-empacotamento'); ?></span>
                        </div>
                        <?php if (!$routes_enabled) echo $grams_markup; ?>
                        <?php if ($routes_enabled && !$is_external) : ?>
                            <button type="button" class="ppwoo-routes-button" data-customer-access="<?php echo esc_attr($order_id); ?>">Acompanhamento do cliente ↗</button>
                        <?php endif; ?>

                        <div class="order-client-info">
                            <h4><?php esc_html_e('Cliente', 'painel-empacotamento'); ?>:</h4>
                            <p class="client-name-to-copy">
                                <?php echo esc_html($customer_name); ?>
                                <button class="copy-button copy-name" title="<?php esc_attr_e('Copiar Nome', 'painel-empacotamento'); ?>">
                                    <span class="dashicons dashicons-admin-page"></span>
                                </button>
                            </p>
                            <h4><?php esc_html_e('WhatsApp', 'painel-empacotamento'); ?>:</h4>
                            <p class="whatsapp-to-copy">
                                <?php if ($customer_whatsapp_url) : ?>
                                    <a class="ppwoo-whatsapp-link" href="<?php echo esc_url($customer_whatsapp_url); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e('Abrir conversa no WhatsApp', 'painel-empacotamento'); ?>"><?php echo esc_html($customer_phone); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html($customer_phone); ?>
                                <?php endif; ?>
                                <button class="copy-button copy-whatsapp" title="<?php esc_attr_e('Copiar WhatsApp', 'painel-empacotamento'); ?>">
                                    <span class="dashicons dashicons-admin-page"></span>
                                </button>
                            </p>
                        </div>

                        <div class="order-address">
                            <h4><?php esc_html_e('Endereço', 'painel-empacotamento'); ?>:</h4>
                            <p class="address-to-copy">
                                <?php echo esc_html($address_for_delivery); ?>
                                <button type="button" class="copy-button copy-address" data-copy-address="<?php echo esc_attr($address_for_search); ?>" title="<?php esc_attr_e('Copiar endereço para busca', 'painel-empacotamento'); ?>">
                                    <span class="dashicons dashicons-admin-page"></span>
                                </button>
                            </p>
                            <p class="cep">CEP: <?php echo esc_html($postcode); ?></p>
                            <p class="billing-complemento"><?php echo esc_html($complement); ?></p>
                            <textarea class="ppwoo-delivery-message" readonly tabindex="-1" aria-hidden="true"><?php echo esc_textarea($delivery_message); ?></textarea>
                            <button type="button" class="ppwoo-copy-delivery" title="<?php esc_attr_e('Copiar dados para o motoboy', 'painel-empacotamento'); ?>">
                                <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
                                <?php esc_html_e('Copiar dados para motoboy', 'painel-empacotamento'); ?>
                            </button>
                            <?php if (PPWOO_Utils::get_customer_note($order)) : ?>
                                <p class="woocommerce-additional-fields__field-wrapper">
                                    <strong><?php esc_html_e('Nota do Cliente:', 'painel-empacotamento'); ?></strong><br>
                                    <?php echo esc_html(PPWOO_Utils::get_customer_note($order)); ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <div class="order-products">
                            <h4><?php esc_html_e('Produtos', 'painel-empacotamento'); ?>:</h4>
                            <ul class="product-list">
                                <?php
                                foreach ($items as $item) :
                                    $image_url = isset($item['image_url']) ? $item['image_url'] : wc_placeholder_img_url();
                                    ?>
                                    <li>
                                        <img src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($item['name']); ?>" width="48" height="48">
                                        <span><?php echo esc_html($item['name']); ?> (x<?php echo esc_html($item['quantity']); ?>)</span>
                                    </li>
                                    <?php
                                endforeach;
                                ?>
                            </ul>
                        </div>

                        <?php if (!empty($used_coupons)) : ?>
                            <div class="order-coupons">
                                <h4><?php esc_html_e('Cupom(ns) Usado(s)', 'painel-empacotamento'); ?>:</h4>
                                <p><?php echo esc_html(implode(', ', $used_coupons)); ?></p>
                            </div>
                        <?php endif; ?>

                        <div class="order-values">
                            <p><strong><?php esc_html_e('Total Pedido', 'painel-empacotamento'); ?>:</strong> <?php echo wc_price(PPWOO_Utils::get_order_total($order)); ?></p>
                            <p><strong><?php esc_html_e('Total Frete', 'painel-empacotamento'); ?>:</strong> <?php echo wc_price(PPWOO_Utils::get_shipping_total($order)); ?></p>
                        </div>

                        <div class="workflow-area">
                            <?php if ($is_external) : ?>
                                <p class="description" style="padding: 15px; background: #f0f0f0; border-radius: 4px;">
                                    <?php esc_html_e('Pedido externo (somente leitura). Ações de workflow não disponíveis.', 'painel-empacotamento'); ?>
                                </p>
                            <?php else : ?>
                            <div class="workflow-slides" style="<?php echo esc_attr($workflow_style); ?>">
                                <div class="workflow-step step-1">
                                    <button type="button" class="slide-button ppwoo-swipe-action btn-accept-order" data-swipe-label="<?php esc_attr_e('Deslize para aceitar', 'painel-empacotamento'); ?>" data-swipe-complete-label="<?php esc_attr_e('Solte para aceitar', 'painel-empacotamento'); ?>">
                                        <span class="ppwoo-swipe-label"><?php esc_html_e('Deslize para aceitar', 'painel-empacotamento'); ?></span>
                                        <span class="ppwoo-swipe-thumb" aria-hidden="true"><span class="dashicons dashicons-arrow-right-alt2"></span></span>
                                    </button>
                                </div>
                                <div class="workflow-step step-2">
                                    <h4><?php esc_html_e('Detalhes do Envio', 'painel-empacotamento'); ?>:</h4>

                                    <label><?php esc_html_e('Link Rastreio:', 'painel-empacotamento'); ?></label>
                                    <input type="text" class="tracking-link" value="<?php echo esc_attr($tracking_link); ?>">

                                    <label><?php esc_html_e('Prazo:', 'painel-empacotamento'); ?></label>
                                    <input
                                        type="text"
                                        class="delivery-deadline"
                                        value="<?php echo esc_attr($delivery_deadline); ?>"
                                        placeholder="Ex: Hoje até 18h"
                                    >

                                    <label><?php esc_html_e('Custo Frete Pago (R$):', 'painel-empacotamento'); ?></label>
                                    <input
                                        type="number"
                                        class="shipping-cost"
                                        value="<?php echo esc_attr(str_replace('.', ',', $shipping_paid_cost)); ?>"
                                        placeholder="Ex: 15,50"
                                        step="0.01"
                                        inputmode="decimal"
                                    >

                                    <label><?php esc_html_e('Código de Finalização:', 'painel-empacotamento'); ?></label>
                                    <input
                                        type="number"
                                        class="finalization-code"
                                        inputmode="numeric"
                                    >

                                    <label><?php esc_html_e('WhatsApp Motoboy:', 'painel-empacotamento'); ?></label>
                                    <input
                                        type="tel"
                                        class="motoboy-whatsapp"
                                        placeholder="(99) 99999-9999"
                                        value="<?php echo esc_attr($motoboy_whatsapp); ?>"
                                    >

                                    <button type="button" class="slide-button ppwoo-swipe-action btn-conclude-shipment" data-swipe-label="<?php esc_attr_e('Deslize para concluir', 'painel-empacotamento'); ?>" data-swipe-complete-label="<?php esc_attr_e('Solte para concluir', 'painel-empacotamento'); ?>">
                                        <span class="ppwoo-swipe-label"><?php esc_html_e('Deslize para concluir', 'painel-empacotamento'); ?></span>
                                        <span class="ppwoo-swipe-thumb" aria-hidden="true"><span class="dashicons dashicons-yes"></span></span>
                                    </button>
                                </div>
                            </div>
                            <div class="loading-indicator" style="display: none;">
                                <span class="dashicons dashicons-update spin"></span>
                                <?php esc_html_e('Processando...', 'painel-empacotamento'); ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php
                endforeach;
                ?>
            </div>
        <?php else : ?>
            <p class="sem-pedidos"><?php esc_html_e('Nenhum pedido de Motoboy pendente para empacotamento.', 'painel-empacotamento'); ?></p>
        <?php endif; ?>
    </div>

    <?php if ($routes_enabled) : ?>
        <section id="tab-rotas" class="tab-content">
            <div class="ppwoo-routes-toolbar">
                <h2>Rotas em preparação</h2>
                <button type="button" class="ppwoo-routes-button" data-reload-routes>Atualizar painel</button>
            </div>
            <p class="ppwoo-route-feedback" aria-live="polite" data-route-feedback></p>
            <div data-routes-preview></div>
            <div data-routes-drafts></div>
        </section>
        <section id="tab-em-rota" class="tab-content">
            <div class="ppwoo-routes-toolbar">
                <h2>Pedidos em rota</h2>
                <button type="button" class="ppwoo-routes-button" data-reload-routes>Atualizar painel</button>
            </div>
            <p class="ppwoo-route-feedback" aria-live="polite" data-route-feedback></p>
            <div data-routes-active></div>
            <button type="button" class="ppwoo-routes-button" data-routes-history>Ver histórico</button>
            <div data-routes-history-list></div>
        </section>
    <?php endif; ?>

    <!-- Aba Correios -->
    <div id="tab-correios" class="tab-content">
        <?php if (!empty($correios_orders)) : ?>
            <div class="pedidos-carousel-wrapper">
                <div class="pedidos-carousel">
                    <?php
                    foreach ($correios_orders as $index => $order) :
                        $order_id = PPWOO_Utils::get_order_id($order);
                        $shipping_methods = PPWOO_Utils::get_shipping_methods($order);
                        ?>
                        <div class="pedido-container carousel-item" data-order-id="<?php echo esc_attr($order_id); ?>">
                            <div class="order-header">
                                <h3>Pedido #<?php echo esc_html($order_id); ?></h3>
                                <?php if ($order instanceof WC_Order && PPWOO_Security::can_manage_panel()) : ?><button type="button" data-customer-edit="<?php echo esc_attr($order_id); ?>">Editar dados do pedido</button><?php endif; ?>
                                <div style="display: flex; gap: 8px; align-items: center;">
                                    <span class="metodo-envio correios">
                                        <?php
                                        if (!empty($shipping_methods)) {
                                            $first_method = reset($shipping_methods);
                                            echo esc_html($first_method['method_title']);
                                        } else {
                                            esc_html_e('Frete não especificado', 'painel-empacotamento');
                                        }
                                        ?>
                                    </span>
                                    <?php if (PPWOO_Utils::is_whatsapp_order($order)) : ?>
                                        <span class="ppwoo-whatsapp-badge"><?php esc_html_e('WhatsApp', 'painel-empacotamento'); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="order-client-info">
                                <h4><?php esc_html_e('Cliente', 'painel-empacotamento'); ?>:</h4>
                                <p><?php echo esc_html(PPWOO_Utils::get_billing_first_name($order) . ' ' . PPWOO_Utils::get_billing_last_name($order)); ?></p>
                                <h4><?php esc_html_e('WhatsApp', 'painel-empacotamento'); ?>:</h4>
                                <?php
                                $correios_phone = PPWOO_Utils::get_customer_phone_display($order);
                                $correios_whatsapp_url = PPWOO_Utils::get_customer_whatsapp_url($order);
                                ?>
                                <p>
                                    <?php if ($correios_whatsapp_url) : ?>
                                        <a class="ppwoo-whatsapp-link" href="<?php echo esc_url($correios_whatsapp_url); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e('Abrir conversa no WhatsApp', 'painel-empacotamento'); ?>"><?php echo esc_html($correios_phone); ?></a>
                                    <?php else : ?>
                                        <?php echo esc_html($correios_phone); ?>
                                    <?php endif; ?>
                                </p>
                            </div>

                            <div class="order-address">
                                <h4><?php esc_html_e('Endereço', 'painel-empacotamento'); ?>:</h4>
                                <p>
                                    <?php
                                    $delivery = PPWOO_Utils::get_delivery_address_parts($order);
                                    $address = $delivery['address']; $number = $delivery['number']; $bairro = $delivery['neighborhood'];
                                    $city = $delivery['city']; $state = $delivery['state'];

                                    $full_address = trim($address . ($number ? ' nº ' . $number : ''));
                                    if (!empty($bairro)) {
                                        $full_address .= ', ' . esc_html($bairro);
                                    }
                                    if (!empty($city)) {
                                        $full_address .= ', ' . esc_html($city);
                                    }
                                    if (!empty($state)) {
                                        $full_address .= ' - ' . esc_html($state);
                                    }
                                    echo esc_html($full_address);
                                    ?>
                                </p>
                                <p class="cep">CEP: <?php echo esc_html($delivery['postcode']); ?></p>
                                <p class="billing-complemento"><?php echo esc_html($delivery['complement']); ?></p>
                                <?php if (PPWOO_Utils::get_customer_note($order)) : ?>
                                    <p class="woocommerce-additional-fields__field-wrapper">
                                        <strong><?php esc_html_e('Nota do Cliente:', 'painel-empacotamento'); ?></strong><br>
                                        <?php echo esc_html(PPWOO_Utils::get_customer_note($order)); ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div class="order-products">
                                <h4><?php esc_html_e('Produtos', 'painel-empacotamento'); ?>:</h4>
                                <ul class="product-list">
                                    <?php
                                    $items = PPWOO_Utils::get_order_items($order);
                                    foreach ($items as $item) :
                                        $image_url = isset($item['image_url']) ? $item['image_url'] : wc_placeholder_img_url();
                                        ?>
                                        <li>
                                            <img src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($item['name']); ?>" width="48" height="48">
                                            <span><?php echo esc_html($item['name']); ?> (x<?php echo esc_html($item['quantity']); ?>)</span>
                                        </li>
                                        <?php
                                    endforeach;
                                    ?>
                                </ul>
                            </div>

                            <?php
                            $used_coupons = PPWOO_Utils::get_coupon_codes($order);
                            if (!empty($used_coupons)) :
                                ?>
                                <div class="order-coupons">
                                    <h4><?php esc_html_e('Cupom(ns) Usado(s)', 'painel-empacotamento'); ?>:</h4>
                                    <p><?php echo esc_html(implode(', ', $used_coupons)); ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="order-values">
                                <p><strong><?php esc_html_e('Total Pedido', 'painel-empacotamento'); ?>:</strong> <?php echo wc_price(PPWOO_Utils::get_order_total($order)); ?></p>
                                <p><strong><?php esc_html_e('Total Frete', 'painel-empacotamento'); ?>:</strong> <?php echo wc_price(PPWOO_Utils::get_shipping_total($order)); ?></p>
                            </div>

                            <div class="order-actions">
                                <?php if (PPWOO_Utils::is_external_order($order)) : ?>
                                    <p class="description" style="padding: 15px; background: #f0f0f0; border-radius: 4px;">
                                        <?php esc_html_e('Pedido externo (somente leitura). Ações de workflow não disponíveis.', 'painel-empacotamento'); ?>
                                    </p>
                                <?php else : ?>
                                <button type="button" class="slide-button ppwoo-swipe-action btn-conclude-shipment-correios" data-swipe-label="<?php esc_attr_e('Deslize para concluir', 'painel-empacotamento'); ?>" data-swipe-complete-label="<?php esc_attr_e('Solte para concluir', 'painel-empacotamento'); ?>">
                                    <span class="ppwoo-swipe-label"><?php esc_html_e('Deslize para concluir', 'painel-empacotamento'); ?></span>
                                    <span class="ppwoo-swipe-thumb" aria-hidden="true"><span class="dashicons dashicons-yes"></span></span>
                                </button>
                                <div class="loading-indicator" style="display: none;">
                                    <span class="dashicons dashicons-update spin"></span>
                                    <?php esc_html_e('Processando...', 'painel-empacotamento'); ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php
                    endforeach;
                    ?>
                </div>
                <?php if (count($correios_orders) > 1) : ?>
                    <div class="carousel-navigation">
                        <button class="nav-prev"><?php esc_html_e('Anterior', 'painel-empacotamento'); ?></button>
                        <button class="nav-next"><?php esc_html_e('Próximo', 'painel-empacotamento'); ?></button>
                    </div>
                <?php endif; ?>
            </div>
        <?php else : ?>
            <p class="sem-pedidos"><?php esc_html_e('Nenhum pedido de Correios pendente para empacotamento.', 'painel-empacotamento'); ?></p>
        <?php endif; ?>
    </div>

    <!-- Aba Pagamentos Pendentes -->
    <div id="tab-pagamentos" class="tab-content">
        <?php if (!empty($pending_payment_orders)) : ?>
            <div class="pagamentos-carousel-wrapper">
                <div class="pagamentos-carousel">
                    <?php foreach ($pending_payment_orders as $order) : ?>
                        <?php
                        $order_id = $order->get_id();
                        $created = $order->get_date_created();
                        $created_display = $created ? $created->date_i18n('d/m/Y H:i') : '';
                        $client_name = trim(PPWOO_Utils::get_billing_first_name($order) . ' ' . PPWOO_Utils::get_billing_last_name($order));
                        $pix_identifier = PPWOO_Utils::get_pix_identifier($order);
                        $shipping_title = PPWOO_Utils::get_first_shipping_method_title($order);
                        $is_motoboy = PPWOO_Utils::is_motoboy_shipping($order);
                        $customer_phone = PPWOO_Utils::get_customer_phone_display($order);
                        $customer_whatsapp_url = PPWOO_Utils::get_customer_whatsapp_url($order);
                        ?>
                        <div class="pedido-container carousel-item" data-order-id="<?php echo esc_attr($order_id); ?>">
                            <div class="order-header">
                                <h3>Pedido #<?php echo esc_html($order_id); ?></h3>
                                <?php if ($order instanceof WC_Order && PPWOO_Security::can_manage_panel()) : ?><button type="button" data-customer-edit="<?php echo esc_attr($order_id); ?>">Editar dados do pedido</button><?php endif; ?>
                                <div class="ppwoo-pending-badges">
                                    <span class="metodo-envio pagamentos"><?php esc_html_e('Pagamento Pendente', 'painel-empacotamento'); ?></span>
                                    <span class="metodo-envio <?php echo $is_motoboy ? 'motoboy' : 'correios'; ?>"><?php
                                        if ($is_motoboy) {
                                            esc_html_e('Motoboy', 'painel-empacotamento');
                                        } elseif ($shipping_title !== '') {
                                            echo esc_html($shipping_title);
                                        } else {
                                            esc_html_e('Frete não especificado', 'painel-empacotamento');
                                        }
                                    ?></span>
                                </div>
                            </div>

                            <div class="order-client-info">
                                <h4><?php esc_html_e('Cliente', 'painel-empacotamento'); ?>:</h4>
                                <p><?php echo esc_html($client_name); ?></p>
                                <?php if ($customer_phone) : ?>
                                    <h4><?php esc_html_e('WhatsApp', 'painel-empacotamento'); ?>:</h4>
                                    <p>
                                        <?php if ($customer_whatsapp_url) : ?>
                                            <a class="ppwoo-whatsapp-link" href="<?php echo esc_url($customer_whatsapp_url); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e('Abrir conversa no WhatsApp', 'painel-empacotamento'); ?>"><?php echo esc_html($customer_phone); ?></a>
                                        <?php else : ?>
                                            <?php echo esc_html($customer_phone); ?>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                                <h4><?php esc_html_e('Data/Hora', 'painel-empacotamento'); ?>:</h4>
                                <p><?php echo esc_html($created_display); ?></p>
                            </div>

                            <div class="order-values">
                                <p><strong><?php esc_html_e('Total Pedido', 'painel-empacotamento'); ?>:</strong> <?php echo wc_price($order->get_total()); ?></p>
                                <p><strong><?php esc_html_e('Total Frete', 'painel-empacotamento'); ?>:</strong> <?php echo wc_price($order->get_shipping_total()); ?></p>
                            </div>

                            <div class="order-address ppwoo-pix-copy">
                                <h4><?php esc_html_e('Pix copia e cola', 'painel-empacotamento'); ?></h4>
                                <div class="ppwoo-pix-copy-row">
                                    <p class="pix-to-copy"><?php echo esc_html($pix_identifier !== '' ? $pix_identifier : __('Pix ainda não disponível neste pedido.', 'painel-empacotamento')); ?></p>
                                    <button type="button" class="copy-button ppwoo-copy-value ppwoo-copy-pix" data-copy-value="<?php echo esc_attr($pix_identifier); ?>" title="<?php esc_attr_e('Copiar Pix', 'painel-empacotamento'); ?>" aria-label="<?php esc_attr_e('Copiar Pix', 'painel-empacotamento'); ?>"<?php echo $pix_identifier === '' ? ' disabled' : ''; ?>>
                                        <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
                                        <span><?php esc_html_e('Copiar Pix', 'painel-empacotamento'); ?></span>
                                    </button>
                                </div>
                            </div>

                            <div class="order-actions">
                                <?php $local_payment_mode = get_option('ppwoo_payment_action_mode', 'external') === 'local'; ?>
                                <button type="button" class="slide-button ppwoo-swipe-action ppwoo-btn-confirm-payment" data-swipe-label="<?php esc_attr_e('Deslize para confirmar pagamento', 'painel-empacotamento'); ?>" data-swipe-complete-label="<?php esc_attr_e('Solte para confirmar', 'painel-empacotamento'); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                    <span class="ppwoo-swipe-label"><?php esc_html_e('Deslize para confirmar pagamento', 'painel-empacotamento'); ?></span>
                                    <span class="ppwoo-swipe-thumb" aria-hidden="true"><span class="dashicons dashicons-arrow-right-alt2"></span></span>
                                </button>
                                <button type="button" class="slide-button ppwoo-swipe-action ppwoo-btn-deny-payment" data-swipe-direction="left" data-swipe-label="<?php echo esc_attr($local_payment_mode ? 'Deslize para cancelar pedido' : 'Deslize para negar pagamento'); ?>" data-swipe-complete-label="<?php echo esc_attr($local_payment_mode ? 'Solte para cancelar' : 'Solte para negar'); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                    <span class="ppwoo-swipe-label"><?php echo esc_html($local_payment_mode ? 'Deslize para cancelar pedido' : 'Deslize para negar pagamento'); ?></span>
                                    <span class="ppwoo-swipe-thumb" aria-hidden="true"><span class="dashicons dashicons-arrow-left-alt2"></span></span>
                                </button>
                                <div class="loading-indicator" style="display: none;">
                                    <span class="dashicons dashicons-update spin"></span>
                                    <?php esc_html_e('Processando...', 'painel-empacotamento'); ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (count($pending_payment_orders) > 1) : ?>
                    <div class="carousel-navigation">
                        <button class="nav-prev"><?php esc_html_e('Anterior', 'painel-empacotamento'); ?></button>
                        <button class="nav-next"><?php esc_html_e('Próximo', 'painel-empacotamento'); ?></button>
                    </div>
                <?php endif; ?>
            </div>
        <?php else : ?>
            <p class="sem-pedidos"><?php esc_html_e('Nenhum pagamento pendente encontrado.', 'painel-empacotamento'); ?></p>
        <?php endif; ?>
    </div>

    <div class="sem-pedidos-global" style="display: none;">
        <!-- Exibido quando ambas as abas não têm pedidos pendentes -->
    </div>
</div>
