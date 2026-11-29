(function (window) {
  'use strict';

  window.CCCheckoutTabs = window.CCCheckoutTabs || {};

  window.CCCheckoutTabs.setupWooEvents = function setupWooEvents(state) {
    var $ = state.$;

    // Detecta ML-only (body class ou params)
    var mlOnly = false;
    try {
      mlOnly = document.body.classList.contains('ctwpml-ml-only') ||
               (state.params && (state.params.ml_only === 1 || state.params.ml_only === '1'));
    } catch (e) {}

    state.recalcViaFrete = false;
    
    // Variáveis para debounce e controle de update_checkout
    var updateCheckoutTimer = null;
    var updateCheckoutInProgress = false;
    var lastUpdateCheckoutTime = 0;
    var UPDATE_CHECKOUT_DEBOUNCE = 300; // 300ms
    var UPDATE_CHECKOUT_MIN_INTERVAL = 500; // Mínimo 500ms entre chamadas
    var reviewXhr = null, reviewRetryTimer = null, reviewRetries = 0;
    var reviewFailed = false, leaving = false;

    function reviewCheckpoint(name, ok, detail) {
      if (typeof state.checkpoint === 'function') state.checkpoint(name, ok, detail);
    }

    function isReviewRequest(settings) {
      try {
        var url = new URL(settings.url, window.location.href);
        return url.origin === window.location.origin &&
          (url.searchParams.get('wc-ajax') === 'update_order_review' || /\/wc-ajax\/update_order_review\/?$/.test(url.pathname));
      } catch (_) { return false; }
    }

    function clearReviewRetry() {
      if (reviewRetryTimer) clearTimeout(reviewRetryTimer);
      reviewRetryTimer = null;
    }

    // Retry only the totals calculation, never wc-ajax=checkout (order/payment).
    function retryReview() {
      reviewRetryTimer = null;
      if (leaving || reviewXhr) return;
      if (document.hidden) return; // visibilitychange resumes the same attempt.
      if ($('form.checkout, form.woocommerce-checkout').is('.processing')) return;
      reviewCheckpoint('CHK_WOO_REVIEW_RETRY', true, { attempt: reviewRetries });
      $(document.body).trigger('update_checkout');
    }

    $(document).on('ajaxSend.ctwpmlWooReview', function (_event, xhr, settings) {
      if (!isReviewRequest(settings)) return;
      clearReviewRetry();
      reviewXhr = xhr;
      updateCheckoutInProgress = true;
    }).on('ajaxError.ctwpmlWooReview', function (_event, xhr, settings, thrown) {
      if (!isReviewRequest(settings) || xhr !== reviewXhr || leaving) return;
      reviewXhr = null;
      var status = Number(xhr.status) || 0;
      var cancelled = xhr.statusText === 'abort' || thrown === 'abort';
      var transient = status === 0 || status === 408 || status === 429 || status >= 500;
      reviewCheckpoint('CHK_WOO_REVIEW_FAILED', false, { status: status, cancelled: cancelled, attempt: reviewRetries });
      if (transient && reviewRetries < 2) {
        reviewRetries += 1;
        // A newer native request cancels this timer. An old aborted XHR cannot clear it.
        reviewRetryTimer = setTimeout(retryReview, reviewRetries * 750);
        return;
      }
      updateCheckoutInProgress = false;
      reviewFailed = true;
      if (!mlOnly && typeof state.setProcessingState === 'function') state.setProcessingState(false, 'update_checkout_failed');
      reviewCheckpoint('CHK_WOO_REVIEW_RETRY_EXHAUSTED', false, { status: status, attempts: reviewRetries });
      $(document.body).trigger('ctwpml_woo_update_failed');
    });

    $(document).on('visibilitychange.ctwpmlWooReview', function () {
      if (!document.hidden && updateCheckoutInProgress && !reviewXhr && !reviewRetryTimer && reviewRetries) retryReview();
    });
    $(document.body).on('checkout_error.ctwpmlWooReview', function () {
      if (updateCheckoutInProgress && !reviewXhr && !reviewRetryTimer && reviewRetries) retryReview();
    });
    $(window).on('pagehide.ctwpmlWooReview', function () { leaving = true; clearReviewRetry(); });
    $(window).on('pageshow.ctwpmlWooReview', function (event) {
      leaving = false;
      if (event.originalEvent && event.originalEvent.persisted && updateCheckoutInProgress) {
        reviewXhr = null;
        updateCheckoutInProgress = false;
        $(document.body).trigger('update_checkout');
      }
    });
    state.hasCheckoutUpdateFailed = function () { return reviewFailed; };

    /**
     * Triggera update_checkout de forma segura (com debounce)
     */
    state.triggerUpdateCheckoutSafe = function (source) {
      source = source || 'unknown';

      // Se já está em progresso, aguarda
      if (updateCheckoutInProgress) {
        state.log('DEBUG     update_checkout já em progresso, ignorando chamadas extras (' + source + ')', null, 'DEBUG');
        return;
      }

      // Verifica intervalo mínimo desde última chamada
      var now = Date.now();
      var timeSinceLastUpdate = now - lastUpdateCheckoutTime;

      if (timeSinceLastUpdate < UPDATE_CHECKOUT_MIN_INTERVAL) {
        state.log('DEBUG     update_checkout muito recente, agendando para logo mais... (' + source + ')', null, 'DEBUG');

        // Agenda para depois
        if (updateCheckoutTimer) clearTimeout(updateCheckoutTimer);
        updateCheckoutTimer = setTimeout(function () {
          state.triggerUpdateCheckoutSafe(source);
        }, UPDATE_CHECKOUT_MIN_INTERVAL - timeSinceLastUpdate);
        return;
      }

      // Debounce padrão
      if (updateCheckoutTimer) {
        clearTimeout(updateCheckoutTimer);
      }

      updateCheckoutTimer = setTimeout(function () {
        state.log('ACTION    Disparando update_checkout (' + source + ')', null, 'ACTION');
        lastUpdateCheckoutTime = Date.now();
        // O evento real será capturado pelo listener abaixo que seta updateCheckoutInProgress = true
        $(document.body).trigger('update_checkout');
      }, UPDATE_CHECKOUT_DEBOUNCE);
    };

    // =========================================================
    // FUNÇÕES DE ABAS (só rodam se NÃO for ML-only)
    // =========================================================
    function updateShippingSelectionUI() {
      // No ML-only, não existe #tab-resumo-frete
      if (mlOnly) return;

      var $shippingContainer = $(
        '#tab-resumo-frete #order_review ul.shipping_method, #tab-resumo-frete #order_review ul[data-shipping-methods]'
      ).first();
      if (!$shippingContainer.length) return;

      var checked = $shippingContainer.find('input[name^="shipping_method"]:checked').val();
      $shippingContainer.find('li').removeClass('active selected');
      $shippingContainer.find('input[value="' + checked + '"]').closest('li').addClass('active selected');

      var $selected = $shippingContainer.find('li.active, li.selected');
      if ($selected.length) {
        var $amount = $selected.find('.amount').first();
        if ($amount.length) {
          $('#tab-resumo-frete #order_review .shipping-totals .amount').text($amount.text());
        }
      }
    }

    // seleção de frete -> recálculo (só para modo abas)
    if (!mlOnly) {
      $(document).on('change', '#tab-resumo-frete #order_review input[name^="shipping_method"]', function () {
        state.recalcViaFrete = true;
        state.actionStartTime = performance.now();
        state.triggerUpdateCheckoutSafe('shipping_method_change');
      });
    }

    // update_checkout (antes do AJAX do WC)
    $(document.body).on('update_checkout', function () {
      if (!updateCheckoutInProgress || reviewFailed) reviewRetries = 0;
      reviewFailed = false;
      // Marcar que update_checkout está em progresso
      updateCheckoutInProgress = true;
      
      // No ML-only: não mostra overlay global, só marca progresso
      if (mlOnly) {
        state.ajaxWCStartTime = performance.now();
        $(document.body).trigger('ctwpml_woo_updating');
        return;
      }

      if ($('#tab-cep').hasClass('active') && !state.clickedAvancarCep && !state.recalcViaFrete) {
        state.log(
          'WC_OUT    update_checkout na aba CEP por digitação (sem Avançar/sem recálculo via frete). Ocultando overlay.',
          null,
          'WC_OUT'
        );
        return;
      }
      state.currentPhase = 'WC_OUT';
      state.log('WC_OUT    update_checkout válido (Avançar do CEP ou recálculo de frete). Mostrando overlay...', null, 'WC_OUT');
      state.ajaxWCStartTime = performance.now();
      state.setProcessingState(true, 'update_checkout');
    });

    // updated_checkout (depois do AJAX do WC / depois de aplicar fragments)
    $(document.body).on('updated_checkout', function () {
      clearReviewRetry();
      reviewXhr = null;
      reviewFailed = false;
      if (reviewRetries) reviewCheckpoint('CHK_WOO_REVIEW_RECOVERED', true, { attempts: reviewRetries });
      reviewRetries = 0;
      // Marcar que update_checkout completou
      updateCheckoutInProgress = false;
      
      state.ajaxWCEndTime = performance.now();

      // No ML-only: não executa lógica de abas
      if (mlOnly) {
        // Dispara evento customizado para o modal saber que o Woo atualizou
        $(document.body).trigger('ctwpml_woo_updated');
        return;
      }

      state.log('UI        Evento updated_checkout detectado.', null, 'UI');

      if ($('#tab-cep').hasClass('active') && $('#btn-avancar-para-endereco').hasClass('btn-processing')) {
        state.log('DEBUG     Aba CEP ativa com botão processando. Limpeza de estado será feita pelo listener .one().', null, 'DEBUG');
      } else {
        state.setProcessingState(false, 'updated_checkout_general');
      }

      updateShippingSelectionUI();
      state.updatePlaceOrderButtonState();
      state.renderDuplicateTotal();

      state.recalcViaFrete = false;
    });

    // init no load
    $(window).on('load', function () {
      // No ML-only: log limpo, sem iniciar abas
      if (mlOnly) {
        state.log('INIT      Modo ML-only ativo. Eventos WooCommerce prontos.', null, 'INIT');
        return;
      }

      state.currentPhase = 'INIT';
      state.log('DEBUG     Página carregada. Iniciando script de abas.', null, 'DEBUG');
      updateShippingSelectionUI();
      state.currentPhase = 'UI';
      state.updatePlaceOrderButtonState();
      state.renderDuplicateTotal();
    });

    // Expor helper para leitura do estado de update_checkout.
    state.isUpdateCheckoutInProgress = function () {
      return !!updateCheckoutInProgress;
    };
  };
})(window);


