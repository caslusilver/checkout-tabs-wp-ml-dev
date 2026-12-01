(function (window) {
  'use strict';

  function hasJQ() {
    return typeof window.jQuery === 'function';
  }

  function isDebug() {
    return !!(window.cc_params && window.cc_params.debug);
  }

  function log(msg, data) {
    try {
      // Preferir logger do plugin (vai para painel + backend), se existir.
      var st = window.CCCheckoutTabsState;
      if (st && typeof st.log === 'function' && isDebug()) {
        st.log('PREPARE   ' + msg, data || {}, 'UI');
        return;
      }
      if (!isDebug()) return;
      console.log('[CTWPML][PREPARE] ' + msg, data || '');
    } catch (e) {}
  }

  function isCheckout() {
    return !!(document && document.body && document.body.classList && document.body.classList.contains('woocommerce-checkout'));
  }

  function isProductOrCart() {
    if (!document || !document.body || !document.body.classList) return false;
    return (
      document.body.classList.contains('single-product') ||
      document.body.classList.contains('woocommerce-cart')
    );
  }

  var SS_KEY_ENTER = 'ctwpml_prepare_on_checkout';
  var SS_KEY_DONE = 'ctwpml_prepare_done_for_checkout_entry';
  var SS_KEY_LAST_ADDR = 'ctwpml_prepare_last_address_id';
  var SS_KEY_AUTH_RESUME = 'ctwpml_auth_resume_v1';
  var checkoutOwnsOverlay = false;

  function hasAuthResumeSnapshot() {
    try {
      return !!(window.sessionStorage && window.sessionStorage.getItem(SS_KEY_AUTH_RESUME));
    } catch (e) {
      return false;
    }
  }

  function setPrepareFlag() {
    try {
      window.sessionStorage.setItem(SS_KEY_ENTER, '1');
      window.sessionStorage.removeItem(SS_KEY_DONE);
      log('Prepare flag set (will show overlay on checkout).');
    } catch (e) {}
  }

  function hasPrepareFlag() {
    try {
      return window.sessionStorage.getItem(SS_KEY_ENTER) === '1' && window.sessionStorage.getItem(SS_KEY_DONE) !== '1';
    } catch (e) {
      return false;
    }
  }

  function markPrepareDone() {
    try {
      window.sessionStorage.setItem(SS_KEY_DONE, '1');
      window.sessionStorage.removeItem(SS_KEY_ENTER);
    } catch (e) {}
  }

  function getLastPreparedAddressId() {
    try {
      return window.sessionStorage.getItem(SS_KEY_LAST_ADDR) || '';
    } catch (e) {
      return '';
    }
  }

  function setLastPreparedAddressId(id) {
    try {
      window.sessionStorage.setItem(SS_KEY_LAST_ADDR, String(id || ''));
    } catch (e) {}
  }

  function ensureOverlay() {
    var el = document.getElementById('ctwpml-preparing-overlay');
    if (el) return el;

    el = document.createElement('div');
    el.id = 'ctwpml-preparing-overlay';
    el.className = 'ctwpml-preparing-overlay';
    el.innerHTML =
      '' +
      '<div class="ctwpml-preparing-center">' +
      '  <div class="ctwpml-preparing-title">Preparando tudo para sua compra</div>' +
      '  <div class="ctwpml-preparing-spinner" aria-hidden="true"></div>' +
      '</div>';
    document.body.appendChild(el);
    return el;
  }

  var authOwnsOverlay = false, authTimer = null, authInert = [], authProgress = -1;
  var authStages = ['saving', 'authenticated', 'restored', 'review', 'ordered'];
  var authDescriptions = ['Seu preenchimento continua salvo.', 'Recuperando suas escolhas.', 'Conferindo endereço, entrega e pagamento.', 'Só mais um instante.', 'Seu pedido foi criado com sucesso.'];
  function renderAuthProgress(el) {
    var spinner = el.querySelector('.ctwpml-preparing-spinner'); if (!spinner) return;
    if (!spinner.querySelector('.ctwpml-auth-meter')) spinner.innerHTML = '<svg class="ctwpml-auth-meter" viewBox="0 0 88 88" aria-hidden="true"><g transform="rotate(-90 44 44)"><circle class="ctwpml-auth-track" cx="44" cy="44" r="36" pathLength="100"/><circle class="ctwpml-auth-fill" cx="44" cy="44" r="36" pathLength="100"/><circle class="ctwpml-auth-energy" cx="44" cy="44" r="36" pathLength="100"/></g><g class="ctwpml-auth-tip-position"><circle class="ctwpml-auth-tip" cx="44" cy="8" r="2.5"/></g></svg>';
    var step = Math.max(0, authProgress), value = step * 25;
    spinner.removeAttribute('aria-hidden'); spinner.setAttribute('role', 'progressbar'); spinner.setAttribute('aria-label', 'Etapas da compra concluídas');
    spinner.setAttribute('aria-valuemin', '0'); spinner.setAttribute('aria-valuemax', '4'); spinner.setAttribute('aria-valuenow', String(step));
    spinner.setAttribute('aria-valuetext', step + ' de 4 etapas concluídas. ' + authDescriptions[step]);
    spinner.querySelector('.ctwpml-auth-fill').style.setProperty('stroke-dashoffset', String(100 - value), 'important');
    var tip = spinner.querySelector('.ctwpml-auth-tip-position'); tip.style.transform = 'rotate(' + value * 3.6 + 'deg)'; tip.toggleAttribute('hidden', step === 4);
    var energy = spinner.querySelector('.ctwpml-auth-energy'); energy.toggleAttribute('hidden', !step || step === 4);
    spinner.style.setProperty('--ctwpml-energy-start', String(-Math.max(0, value - 7))); spinner.style.setProperty('--ctwpml-energy-end', String(-Math.max(0, value - 2)));
    var detail = el.querySelector('.ctwpml-preparing-detail');
    if (!detail) { detail = document.createElement('div'); detail.className = 'ctwpml-preparing-detail'; spinner.insertAdjacentElement('afterend', detail); }
    detail.textContent = authDescriptions[step]; el.classList.toggle('is-auth-complete', step === 4);
  }
  function authTrace(name, reason) {
    var logger = window.CCCheckoutTabsState || window.CTWPMLRecovery;
    logger?.checkpoint?.('CHK_AUTH_PROCESSING_' + name, name !== 'TIMEOUT', { reason: reason });
  }
  function releaseAuthControls() {
    clearTimeout(authTimer); authTimer = null; authOwnsOverlay = false;
    authInert.forEach(function (item) { if (item.node.isConnected) item.node.inert = item.inert; }); authInert = [];
  }
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Tab' && (authOwnsOverlay || (checkoutOwnsOverlay && window.CCCheckoutTabsState?.__ctwpmlPasswordRecovery))) {
      event.preventDefault(); document.getElementById('ctwpml-preparing-overlay')?.focus({ preventScroll: true });
    }
  });

  function showOverlay() {
    var el = ensureOverlay();
    el.classList.add('is-visible');
    if (!document.body.classList.contains('ctwpml-preparing-busy')) window.CCCheckoutTabsState?.checkpoint?.('CHK_LOADING_SHOWN', true, {reason:'preparing_overlay'});
    document.body.classList.add('ctwpml-preparing-busy');
  }

  function hideOverlay() {
    // Prefetch/endereço em paralelo não podem apagar o indicador do envio final.
    if (checkoutOwnsOverlay || authOwnsOverlay) return;
    var el = ensureOverlay();
    el.classList.remove('is-visible');
    if (document.body.classList.contains('ctwpml-preparing-busy')) window.CCCheckoutTabsState?.checkpoint?.('CHK_LOADING_HIDDEN', true, {reason:'preparing_overlay'});
    document.body.classList.remove('ctwpml-preparing-busy');
  }

  // =========================================================
  // v2.0 [2.2] API pública: overlay e intenção de compra
  // - Usado pelo modal ML (address-ml-modal.js) e por futuras integrações.
  // =========================================================
  window.CTWPMLPrepare = window.CTWPMLPrepare || {};

  window.CTWPMLPrepare.setAuthProgress = function (stage, response) {
    var next = authStages.indexOf(stage); if (next < 0) return;
    // Completion is emitted only by the existing native success callback, never by a timer.
    if (next === 4 && (!response || response.result !== 'success' || typeof response.redirect !== 'string' || !response.redirect)) return;
    if (stage !== 'saving' && next <= authProgress) return;
    authProgress = next; renderAuthProgress(ensureOverlay()); authTrace('STAGE', stage);
  };

  window.CTWPMLPrepare.showPreparingOverlay = function (message, owner) {
    try {
      if (owner === 'checkout') { releaseAuthControls(); checkoutOwnsOverlay = true; }
      else if (checkoutOwnsOverlay || (authOwnsOverlay && owner !== 'auth')) return;
      var el = ensureOverlay();
      var authMode = owner === 'auth' || (checkoutOwnsOverlay && window.CCCheckoutTabsState?.__ctwpmlPasswordRecovery === true);
      if (owner === 'auth' && !authOwnsOverlay) {
        authOwnsOverlay = true;
        authTimer = setTimeout(function () {
          var state = window.CCCheckoutTabsState;
          if (state) { state.__ctwpmlAuthReviewContinuation = null; state.__ctwpmlAuthProcessingExpired = true; }
          authTrace('TIMEOUT', 'manual_review'); window.CTWPMLPrepare.hidePreparingOverlay('auth');
        }, 60000);
        authTrace('SHOWN', 'password_recovery');
      }
      if (authMode && !authInert.length) authInert = Array.from(document.body.children).filter(function (node) { return node !== el && !/^(SCRIPT|STYLE|LINK)$/.test(node.tagName); }).map(function (node) { var item = { node: node, inert: node.inert }; node.inert = true; return item; });
      el.classList.toggle('is-finalizing', checkoutOwnsOverlay);
      el.classList.toggle('is-auth-recovery', authMode);
      if (authMode) renderAuthProgress(el);
      el.setAttribute('role', 'status');
      el.setAttribute('aria-live', 'polite');
      el.setAttribute('aria-busy', 'true');
      try {
        var titleEl = el.querySelector('.ctwpml-preparing-title');
        if (titleEl && message) titleEl.textContent = String(message);
      } catch (e1) {}
      showOverlay();
      if (authMode) { el.tabIndex = -1; el.focus({ preventScroll: true }); }
      log('Overlay exibido', { message: message || '' });
    } catch (e0) {}
  };

  window.CTWPMLPrepare.hidePreparingOverlay = function (owner) {
    try {
      if (checkoutOwnsOverlay && owner === 'auth') return;
      if (authOwnsOverlay && owner !== 'auth') return;
      if (authOwnsOverlay) authTrace('RELEASED', 'password_recovery');
      releaseAuthControls();
      checkoutOwnsOverlay = false;
      var el = ensureOverlay();
      el.classList.remove('is-finalizing', 'is-auth-recovery');
      el.setAttribute('aria-busy', 'false');
      hideOverlay();
      log('Overlay ocultado');
    } catch (e0) {}
  };

  // A protected server snapshot controls purchase authorization; this flag only covers its UI.
  try {
    var recoverySnapshot = JSON.parse(sessionStorage.getItem('ctwpml_password_purchase_snapshot_v1') || 'null');
    if (!document.body.classList.contains('ctwpml-password-document') && recoverySnapshot?.passwordRecovery && recoverySnapshot.resumeAfterAuth && recoverySnapshot.termsChecked && (recoverySnapshot.autoSubmit || recoverySnapshot.verifyAutoSubmit)) {
      window.CTWPMLPrepare.setAuthProgress('restored');
      window.CTWPMLPrepare.showPreparingOverlay('Conferindo os dados da sua compra…', 'auth');
    }
  } catch (_) {}

  // Preparar checkout quando usuário demonstra intenção de compra.
  // Não abre login (apenas informa needsLogin) e nunca deve “quebrar” o fluxo.
  window.CTWPMLPrepare.prepareForPurchaseIntent = function () {
    return new Promise(function (resolve, reject) {
      try {
        if (!isCheckout()) {
          log('prepareForPurchaseIntent: não é checkout (skip)');
          resolve({ ok: false, skipped: true, reason: 'not_checkout' });
          return;
        }
        if (!isLoggedIn()) {
          log('prepareForPurchaseIntent: usuário não logado (seguindo)');
        }
        if (!window.cc_params || !window.cc_params.ajax_url) {
          log('prepareForPurchaseIntent: cc_params indisponível', { hasCcParams: !!window.cc_params });
          resolve({ ok: false, reason: 'no_cc_params' });
          return;
        }

        window.CTWPMLPrepare.showPreparingOverlay('Preparando tudo para sua compra');

        ajaxPost({ action: 'ctwpml_get_addresses', _ajax_nonce: window.cc_params.addresses_nonce })
          .then(function (resp) {
            var items = resp && resp.success && resp.data && Array.isArray(resp.data.items) ? resp.data.items : [];
            var first = items[0] || null;
            if (!first) {
              log('prepareForPurchaseIntent: nenhum endereço cadastrado');
              resolve({ ok: false, noAddress: true });
              return null;
            }
            log('prepareForPurchaseIntent: preparando primeiro endereço', { id: first.id });
            setLastPreparedAddressId(first.id);
            return prepareForAddress(first);
          })
          .then(function (result) {
            if (!result) return;
            log('prepareForPurchaseIntent: concluído', result);
            resolve({ ok: true, result: result });
          })
          .catch(function (err) {
            log('prepareForPurchaseIntent: falhou', err);
            reject(err);
          })
          .finally(function () {
            hideOverlay();
          });
      } catch (e0) {
        reject(e0);
      }
    });
  };

  function ajaxPost(data) {
    return new Promise(function (resolve, reject) {
      if (!hasJQ()) return reject(new Error('jQuery indisponível'));
      if (!window.cc_params || !window.cc_params.ajax_url) return reject(new Error('cc_params.ajax_url indisponível'));
      window.jQuery.ajax({
        url: window.cc_params.ajax_url,
        type: 'POST',
        dataType: 'json',
        data: data,
        success: function (resp) {
          resolve(resp);
        },
        error: function (jqXHR, textStatus, errorThrown) {
          reject({ jqXHR: jqXHR, textStatus: textStatus, errorThrown: errorThrown });
        },
      });
    });
  }

  function callWebhookConsultaEnderecoFrete(address, contact) {
    return new Promise(function (resolve, reject) {
      if (!hasJQ()) return reject(new Error('jQuery indisponível'));
      var url = window.cc_params && window.cc_params.webhook_url ? window.cc_params.webhook_url : '';
      if (!url) return reject(new Error('cc_params.webhook_url indisponível'));

      var payload = {
        cep: (address && address.cep) ? String(address.cep).replace(/\D/g, '') : '',
        evento: 'consultaEnderecoFrete',
        whatsapp: (contact && contact.whatsapp) ? String(contact.whatsapp) : '',
        cpf: (contact && contact.cpf) ? String(contact.cpf) : '',
        nome: (address && address.receiver_name) ? String(address.receiver_name) : '',
      };
      if (contact && contact.dial_code) payload.dial_code = String(contact.dial_code);

      log('Chamando webhook consultaEnderecoFrete', { hasPhone: !!payload.whatsapp, hasDialCode: !!payload.dial_code });

      window.jQuery.ajax({
        url: url,
        type: 'POST',
        contentType: 'application/json',
        dataType: 'json',
        timeout: 20000,
        crossDomain: true,
        xhrFields: { withCredentials: false },
        data: JSON.stringify(payload),
        success: function (resp) {
          resolve(resp);
        },
        error: function (jqXHR, textStatus, errorThrown) {
          reject({ jqXHR: jqXHR, textStatus: textStatus, errorThrown: errorThrown });
        },
      });
    });
  }

  function normalizeWebhookPayload(raw) {
    try {
      if (Array.isArray(raw) && raw.length) return raw[0] || null;
    } catch (e) {}
    return raw;
  }

  function extractShippingOptionsCount(resp) {
    try {
      if (resp && resp.success && resp.data && Array.isArray(resp.data.options)) return resp.data.options.length;
    } catch (e) {}
    return 0;
  }

  // Prepara um endereço específico: garante que exista payload (se não existir, chama webhook e salva),
  // e que ctwpml_get_shipping_options retorne opções.
  function prepareForAddress(address) {
    var addressId = address && address.id ? String(address.id) : '';
    if (!addressId) return Promise.reject(new Error('address.id ausente'));

    log('Preparando para address_id=' + addressId);

    return ajaxPost({
      action: 'ctwpml_get_shipping_options',
      _ajax_nonce: window.cc_params.shipping_options_nonce,
      address_id: addressId,
    }).then(function (resp) {
      var count = extractShippingOptionsCount(resp);
      log('get_shipping_options (antes) count=' + count, resp);
      if (count > 0) return { ok: true, addressId: addressId, options: resp.data.options };

      // Sem opções: tentar chamar webhook e salvar payload por address_id
      return ajaxPost({
        action: 'ctwpml_get_contact_meta',
        _ajax_nonce: window.cc_params.addresses_nonce,
      })
        .then(function (contactResp) {
          var contact = (contactResp && contactResp.success && contactResp.data) ? contactResp.data : {};
          return callWebhookConsultaEnderecoFrete(address, contact);
        })
        .then(function (webhookRaw) {
          var normalized = normalizeWebhookPayload(webhookRaw);
          log('Webhook retorno (normalizado)', normalized);
          return ajaxPost({
            action: 'ctwpml_save_address_payload',
            _ajax_nonce: window.cc_params.address_payload_nonce,
            address_id: addressId,
            raw_json: JSON.stringify(webhookRaw),
            normalized_json: JSON.stringify(normalized),
          });
        })
        .then(function (saveResp) {
          log('save_address_payload resp', saveResp);
          return ajaxPost({
            action: 'ctwpml_get_shipping_options',
            _ajax_nonce: window.cc_params.shipping_options_nonce,
            address_id: addressId,
          });
        })
        .then(function (resp2) {
          var count2 = extractShippingOptionsCount(resp2);
          log('get_shipping_options (depois) count=' + count2, resp2);
          return { ok: count2 > 0, addressId: addressId, options: (resp2.data && resp2.data.options) ? resp2.data.options : [] };
        });
    });
  }

  function autoOpenAddressModal() {
    try {
      if (hasAuthResumeSnapshot()) {
        log('Auto-abrir modal ignorado (auth resume pendente)');
        return false;
      }
      if (window.CCCheckoutTabsState && typeof window.CCCheckoutTabsState.openAddressModal === 'function') {
        log('Auto-abrindo modal via CCCheckoutTabsState.openAddressModal()');
        window.CCCheckoutTabsState.openAddressModal();
        return true;
      }
    } catch (e) {}
    return false;
  }

  function isLoggedIn() {
    return !!(window.cc_params && window.cc_params.is_logged_in);
  }

  function initCheckoutPreparation() {
    if (!isCheckout()) return;
    if (!window.cc_params || !window.cc_params.ajax_url) return;

    // Só roda automaticamente se veio do Produto/Carrinho nesta entrada do checkout.
    if (!hasPrepareFlag()) return;

    // Usuário pode estar logado ou não: mostrar overlay e preparar endereço.
    log('Iniciando preparação do checkout');
    showOverlay();

    ajaxPost({ action: 'ctwpml_get_addresses', _ajax_nonce: window.cc_params.addresses_nonce })
      .then(function (resp) {
        var items = resp && resp.success && resp.data && Array.isArray(resp.data.items) ? resp.data.items : [];
        var selectedId = (resp && resp.data && resp.data.selected_address_id) ? String(resp.data.selected_address_id || '') : '';
        var lastId = getLastPreparedAddressId();

        function findById(id) {
          if (!id) return null;
          for (var i = 0; i < items.length; i++) {
            var it = items[i] || {};
            if (String(it.id || '') === String(id)) return it;
          }
          return null;
        }

        var chosen = null;
        var origin = '';

        if (selectedId) {
          chosen = findById(selectedId);
          origin = chosen ? 'selected_address_id' : 'selected_address_id_not_found';
        }
        if (!chosen && lastId) {
          chosen = findById(lastId);
          origin = chosen ? 'last_prepared' : origin;
        }
        if (!chosen) {
          chosen = items[0] || null;
          origin = chosen ? 'first_fallback' : origin;
        }

        if (!chosen) throw new Error('Nenhum endereço cadastrado para preparar');

        log('CHK_PREPARE_ENTRY_SELECTED_ADDRESS', {
          selectedId: selectedId,
          lastId: lastId,
          chosenId: String(chosen.id || ''),
          origin: origin,
          itemsLength: items.length,
        });

        setLastPreparedAddressId(chosen.id);

        // Política ALWAYS-REFRESH: sempre chama webhook e salva payload antes de prefetch do frete.
        return forceRefreshPayloadForAddress(chosen)
          .then(function (refreshRes) {
            log('CHK_PREPARE_ENTRY_REFRESH_DONE', refreshRes || {});

            // Prefetch de frete (sem bloquear o fluxo)
            if (!window.cc_params || !window.cc_params.shipping_options_nonce) {
              log('CHK_PREPARE_ENTRY_SHIPPING_PREFETCH_DONE', { ok: false, reason: 'no_shipping_options_nonce' });
              return { ok: true, refresh: refreshRes, shippingPrefetch: { ok: false, reason: 'no_nonce' } };
            }

            return ajaxPost({
              action: 'ctwpml_get_shipping_options',
              _ajax_nonce: window.cc_params.shipping_options_nonce,
              address_id: String(chosen.id || ''),
            }).then(function (shipResp) {
              var count = extractShippingOptionsCount(shipResp);
              log('CHK_PREPARE_ENTRY_SHIPPING_PREFETCH_DONE', { ok: true, addressId: String(chosen.id || ''), count: count });
              return { ok: true, refresh: refreshRes, shippingPrefetch: { ok: true, count: count } };
            });
          });
      })
      .then(function (result) {
        log('Preparação inicial concluída', result);
      })
      .catch(function (err) {
        log('Preparação inicial falhou (seguindo sem bloquear)', err);
      })
      .finally(function () {
        hideOverlay();
        markPrepareDone();
        // Auto-abrir modal após terminar a preparação (mesmo que tenha falhado, para usuário agir)
        autoOpenAddressModal();
      });
  }

  function bindPrepareOnBuyRedirect() {
    if (!isProductOrCart()) return;
    if (!hasJQ()) return;

    // Cart: botão padrão do WooCommerce
    window.jQuery(document).on('click', 'a.checkout-button, .checkout-button', function () {
      setPrepareFlag();
    });

    // Product: se o tema redireciona ao checkout via botão custom, tentamos capturar links que apontem para checkout
    window.jQuery(document).on('click', 'a[href*="/checkout"], a[href*="checkout"]', function () {
      setPrepareFlag();
    });

    // Elementor: botão custom para checkout (/finalizar-compra/)
    // - Capturar por classe e por slug, porque o botão pode existir em múltiplas páginas.
    window.jQuery(document).on('click', 'a.elementor-button--checkout, a[href*="finalizar-compra"]', function () {
      setPrepareFlag();
      log('CHK_PREPARE_INTENT_ELEMENTOR_CLICK', { href: String(this && this.getAttribute ? this.getAttribute('href') : '') });
    });
  }

  // Força chamada ao webhook para um endereço (sempre, para garantir dados atualizados).
  // Similar ao que acontece quando o usuário salva um endereço.
  function forceRefreshPayloadForAddress(address) {
    var addressId = address && address.id ? String(address.id) : '';
    if (!addressId) return Promise.reject(new Error('address.id ausente'));

    log('Forçando atualização de payload para address_id=' + addressId);

    // Sempre chama webhook e salva (não verifica se já existe payload)
    return ajaxPost({
      action: 'ctwpml_get_contact_meta',
      _ajax_nonce: window.cc_params.addresses_nonce,
    })
      .then(function (contactResp) {
        var contact = (contactResp && contactResp.success && contactResp.data) ? contactResp.data : {};
        log('Contact meta obtido', contact);
        return callWebhookConsultaEnderecoFrete(address, contact);
      })
      .then(function (webhookRaw) {
        var normalized = normalizeWebhookPayload(webhookRaw);
        log('Webhook retorno (normalizado) para troca de endereço', normalized);
        return ajaxPost({
          action: 'ctwpml_save_address_payload',
          _ajax_nonce: window.cc_params.address_payload_nonce,
          address_id: addressId,
          raw_json: JSON.stringify(webhookRaw),
          normalized_json: JSON.stringify(normalized),
        });
      })
      .then(function (saveResp) {
        log('Payload salvo após troca de endereço', saveResp);
        return { ok: true, addressId: addressId };
      });
  }

  // Quando usuário troca endereço selecionado no modal, prepara novamente (spinner reaparece só durante a troca).
  // SEMPRE chama o webhook ao trocar, como se estivesse salvando o endereço.
  function bindReprepareOnAddressChange() {
    if (!isCheckout()) return;
    if (!hasJQ()) return;

    window.jQuery(document).on('ctwpml_address_selected', function (e, addressId) {
      var newId = String(addressId || '');
      var lastId = getLastPreparedAddressId();
      if (!newId || newId === lastId) return;

      log('Endereço trocado: ' + lastId + ' -> ' + newId + ' - chamando webhook para atualizar payload');
      showOverlay();

      ajaxPost({ action: 'ctwpml_get_addresses', _ajax_nonce: window.cc_params.addresses_nonce })
        .then(function (resp) {
          var items = resp && resp.success && resp.data && Array.isArray(resp.data.items) ? resp.data.items : [];
          var found = null;
          for (var i = 0; i < items.length; i++) {
            if (String(items[i].id || '') === newId) {
              found = items[i];
              break;
            }
          }
          if (!found) throw new Error('Endereço selecionado não encontrado na lista');
          
          // Sempre força atualização do payload (como se estivesse salvando)
          return forceRefreshPayloadForAddress(found);
        })
        .then(function (result) {
          log('Re-preparação concluída (payload atualizado)', result);
          setLastPreparedAddressId(newId);
        })
        .catch(function (err) {
          log('Re-preparação falhou', err);
        })
        .finally(function () {
          hideOverlay();
        });
    });
  }

  // Boot
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      bindPrepareOnBuyRedirect();
      bindReprepareOnAddressChange();
      initCheckoutPreparation();
    });
  } else {
    bindPrepareOnBuyRedirect();
    bindReprepareOnAddressChange();
    initCheckoutPreparation();
  }
})(window);


