(() => {
    'use strict';
    const root = document.getElementById('ctwpml-driver'), script = document.getElementById('ctdrv-script');
    if (!root || !script) return;
    const hash = new URLSearchParams(location.hash.slice(1)), routeId = Number(hash.get('rota'));
    let token = hash.get('acesso');
    history.replaceState(null, '', location.pathname + location.search + (routeId ? '#rota=' + routeId : ''));
    if (!Number.isSafeInteger(routeId) || routeId < 1) { root.textContent = 'Abra o link da rota recebido do responsável pelo envio.'; return; }
    const key = script.dataset.scope + ':' + routeId;
    let db, record, syncing = false, acting = false, timer, map, mapPromise, mapSignature, markers = [], offlineReady = false, offlineFailed = false, denied = false, suspended = false, dragging = false, notice = '', reviewDone = false;
    const tab = crypto.randomUUID(), channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel('ctdrv-' + key) : null;
    const q = selector => root.querySelector(selector);
    const colors = { ready: '#1765d8', started: '#9a5700', arrived: '#168343', delivered: '#168343' };
    const safeURL = value => /^https:\/\//.test(value || '') ? value : '';
    const icons = {"waze": "<svg class=\"driver-icon\" aria-hidden=\"true\" focusable=\"false\" viewBox=\"0 0 24 24\" xmlns=\"http://www.w3.org/2000/svg\"><path d=\"M13.218 0C9.915 0 6.835 1.49 4.723 4.148c-1.515 1.913-2.31 4.272-2.31 6.706v1.739c0 .894-.62 1.738-1.862 1.813-.298.025-.547.224-.547.522-.05.82.82 2.31 2.012 3.502.82.844 1.788 1.515 2.832 2.036a3 3 0 0 0 2.955 3.528 2.966 2.966 0 0 0 2.931-2.385h2.509c.323 1.689 2.086 2.856 3.974 2.21 1.64-.546 2.36-2.409 1.763-3.924a12.84 12.84 0 0 0 1.838-1.465 10.73 10.73 0 0 0 3.18-7.65c0-2.882-1.118-5.589-3.155-7.625A10.899 10.899 0 0 0 13.218 0zm0 1.217c2.558 0 4.967.994 6.78 2.807a9.525 9.525 0 0 1 2.807 6.78A9.526 9.526 0 0 1 20 17.585a9.647 9.647 0 0 1-6.78 2.807h-2.46a3.008 3.008 0 0 0-2.93-2.41 3.03 3.03 0 0 0-2.534 1.367v.024a8.945 8.945 0 0 1-2.41-1.788c-.844-.844-1.316-1.614-1.515-2.11a2.858 2.858 0 0 0 1.441-.846 2.959 2.959 0 0 0 .795-2.036v-1.789c0-2.11.696-4.197 2.012-5.861 1.863-2.385 4.62-3.726 7.6-3.726zm-2.41 5.986a1.192 1.192 0 0 0-1.191 1.192 1.192 1.192 0 0 0 1.192 1.193A1.192 1.192 0 0 0 12 8.395a1.192 1.192 0 0 0-1.192-1.192zm7.204 0a1.192 1.192 0 0 0-1.192 1.192 1.192 1.192 0 0 0 1.192 1.193 1.192 1.192 0 0 0 1.192-1.193 1.192 1.192 0 0 0-1.192-1.192zm-7.377 4.769a.596.596 0 0 0-.546.845 4.813 4.813 0 0 0 4.346 2.757 4.77 4.77 0 0 0 4.347-2.757.596.596 0 0 0-.547-.845h-.025a.561.561 0 0 0-.521.348 3.59 3.59 0 0 1-3.254 2.061 3.591 3.591 0 0 1-3.254-2.061.64.64 0 0 0-.546-.348z\"/></svg>", "maps": "<svg class=\"driver-icon\" aria-hidden=\"true\" focusable=\"false\" viewBox=\"0 0 24 24\" xmlns=\"http://www.w3.org/2000/svg\"><path d=\"M19.527 4.799c1.212 2.608.937 5.678-.405 8.173-1.101 2.047-2.744 3.74-4.098 5.614-.619.858-1.244 1.75-1.669 2.727-.141.325-.263.658-.383.992-.121.333-.224.673-.34 1.008-.109.314-.236.684-.627.687h-.007c-.466-.001-.579-.53-.695-.887-.284-.874-.581-1.713-1.019-2.525-.51-.944-1.145-1.817-1.79-2.671L19.527 4.799zM8.545 7.705l-3.959 4.707c.724 1.54 1.821 2.863 2.871 4.18.247.31.494.622.737.936l4.984-5.925-.029.01c-1.741.601-3.691-.291-4.392-1.987a3.377 3.377 0 0 1-.209-.716c-.063-.437-.077-.761-.004-1.198l.001-.007zM5.492 3.149l-.003.004c-1.947 2.466-2.281 5.88-1.117 8.77l4.785-5.689-.058-.05-3.607-3.035zM14.661.436l-3.838 4.563a.295.295 0 0 1 .027-.01c1.6-.551 3.403.15 4.22 1.626.176.319.323.683.377 1.045.068.446.085.773.012 1.22l-.003.016 3.836-4.561A8.382 8.382 0 0 0 14.67.439l-.009-.003zM9.466 5.868L14.162.285l-.047-.012A8.31 8.31 0 0 0 11.986 0a8.439 8.439 0 0 0-6.169 2.766l-.016.018 3.665 3.084z\"/></svg>", "whatsapp": "<svg class=\"driver-icon\" aria-hidden=\"true\" focusable=\"false\" viewBox=\"-1.66 0 740.824 740.824\" xmlns=\"http://www.w3.org/2000/svg\"><path fill-rule=\"evenodd\" clip-rule=\"evenodd\" d=\"M630.056 107.658C560.727 38.271 468.525.039 370.294 0 167.891 0 3.16 164.668 3.079 367.072c-.027 64.699 16.883 127.855 49.016 183.523L0 740.824l194.666-51.047c53.634 29.244 114.022 44.656 175.481 44.682h.151c202.382 0 367.128-164.689 367.21-367.094.039-98.088-38.121-190.32-107.452-259.707m-259.758 564.8h-.125c-54.766-.021-108.483-14.729-155.343-42.529l-11.146-6.613-115.516 30.293 30.834-112.592-7.258-11.543c-30.552-48.58-46.689-104.729-46.665-162.379C65.146 198.865 202.065 62 370.419 62c81.521.031 158.154 31.81 215.779 89.482s89.342 134.332 89.311 215.859c-.07 168.242-136.987 305.117-305.211 305.117m167.415-228.514c-9.176-4.591-54.286-26.782-62.697-29.843-8.41-3.061-14.526-4.591-20.644 4.592-6.116 9.182-23.7 29.843-29.054 35.964-5.351 6.122-10.703 6.888-19.879 2.296-9.175-4.591-38.739-14.276-73.786-45.526-27.275-24.32-45.691-54.36-51.043-63.542-5.352-9.183-.569-14.148 4.024-18.72 4.127-4.11 9.175-10.713 13.763-16.07 4.587-5.356 6.116-9.182 9.174-15.303 3.059-6.122 1.53-11.479-.764-16.07-2.294-4.591-20.643-49.739-28.29-68.104-7.447-17.886-15.012-15.466-20.644-15.746-5.346-.266-11.469-.323-17.585-.323-6.117 0-16.057 2.296-24.468 11.478-8.41 9.183-32.112 31.374-32.112 76.521s32.877 88.763 37.465 94.885c4.587 6.122 64.699 98.771 156.741 138.502 21.891 9.45 38.982 15.093 52.307 19.323 21.981 6.979 41.983 5.994 57.793 3.633 17.628-2.633 54.285-22.19 61.932-43.616 7.646-21.426 7.646-39.791 5.352-43.617-2.293-3.826-8.41-6.122-17.585-10.714\"/></svg>", "person": "<svg class=\"driver-icon\" aria-hidden=\"true\" focusable=\"false\" viewBox=\"0 0 24 24\"><circle cx=\"12\" cy=\"7\" r=\"4\"/><path d=\"M4 22v-3a8 8 0 0 1 16 0v3z\"/></svg>", "pin": "<svg class=\"driver-icon\" aria-hidden=\"true\" focusable=\"false\" viewBox=\"0 0 24 24\"><path d=\"M12 0a9 9 0 0 0-9 9c0 6 9 15 9 15s9-9 9-15a9 9 0 0 0-9-9zm0 13a4 4 0 1 1 0-8 4 4 0 0 1 0 8z\"/></svg>", "home": "<svg class=\"driver-icon\" aria-hidden=\"true\" focusable=\"false\" viewBox=\"0 0 24 24\"><path d=\"m12 1 12 10h-3v12h-6v-8H9v8H3V11H0z\"/></svg>"}; // Inline SVG: no extra request and available offline.
    const icon = name => icons[name] || '';
    const startedAt = performance.now(); let firstText = false, cardDragging = false;
    function track(event) {
        if (!db) return;
        const entry = { id: crypto.randomUUID(), event, elapsed: Math.round(performance.now() - startedAt), version: script.dataset.version || 'unknown', operation: tab };
        // Best effort, bounded and without customer data. Survives an offline reload with the route.
        edit(value => { value.telemetry = [...(value.telemetry || []), entry].slice(-20); }, false).catch(() => {});
    }
    async function selectStop(index) {
        if (acting || dragging || !record?.snapshot || index < 0 || index >= record.snapshot.stops.length) return;
        try { await edit(value => { value.selected = index; }); notice = ''; track('view_stop'); render(); }
        catch (error) { notice = error.message; render(); }
    }
    let firstRead = true;
    function openDB() { return new Promise((resolve, reject) => {
        const request = indexedDB.open('ctwpml-driver-v1', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('routes', { keyPath: 'key' });
        request.onsuccess = () => resolve(request.result); request.onerror = () => reject(new Error('Não foi possível salvar a rota neste navegador. Libere o armazenamento antes de iniciar.'));
    }); }
    function edit(change, broadcast = true) { return new Promise((resolve, reject) => {
        const tx = db.transaction('routes', 'readwrite'), store = tx.objectStore('routes'); let value;
        const get = store.get(key);
        get.onsuccess = () => { try {
            value = get.result || { key, routeId, device: crypto.randomUUID(), queue: [], discarded: [], selected: 0, conflict: false };
            change(value); store.put(value);
        } catch (error) { tx.abort(); reject(error); } };
        tx.oncomplete = () => { record = value; if (broadcast) channel?.postMessage({ tab }); resolve(value); };
        tx.onerror = tx.onabort = () => reject(new Error('Não foi possível salvar. A etapa não foi avançada.'));
    }); }
    function prune() { return new Promise((resolve, reject) => {
        const tx = db.transaction('routes', 'readwrite'), cursor = tx.objectStore('routes').openCursor();
        cursor.onsuccess = () => { const row = cursor.result; if (!row) return;
            if (row.value.snapshot && (!row.value.expires || row.value.expires < Date.now())) { const value = row.value; value.snapshot = null; row.update(value); }
            row.continue();
        };
        tx.oncomplete = resolve; tx.onerror = tx.onabort = reject;
    }); }
    function effective(row = record) { return CTDriverState.optimistic(row.snapshot, row.queue); }
    function confirmed(row = record) { return (row.snapshot?.stops || []).filter(stop => stop.confirmed).map(stop => stop.id); }
    function shell() {
        root.innerHTML = `<article class="driver-app"><header class="driver-header"><strong>Sua rota</strong><p class="connection-banner" role="status"></p></header>
            <div class="driver-map"><div class="map-tools"><button type="button" data-focus>Focar parada</button><button type="button" data-expand>Expandir</button></div><div class="map-canvas" role="region" aria-label="Mapa da rota"></div></div>
            <div class="driver-sheet"><div class="route-row"><span class="route-label"></span><button type="button" data-stops>Ver paradas ☷</button></div>
            <nav class="stop-navigation" aria-label="Consultar parada"><button type="button" data-previous aria-label="Parada anterior">←</button><div><small>VISUALIZANDO</small><strong>Parada <span data-position></span></strong><span data-active-stop></span></div><button type="button" data-next aria-label="Próxima parada">→</button></nav>
            <div class="stop-card" tabindex="0" aria-label="Dados da parada; deslize para consultar outra"><div class="destination-title"><span data-stage></span><strong data-order></strong></div>
            <div class="info-row person-row">${icon('person')}<div><small>DESTINATÁRIO</small><h1 class="recipient" data-name></h1></div></div>
            <div class="info-row">${icon('pin')}<div><small>ENDEREÇO</small><p class="street" data-address></p><p data-neighborhood></p><p data-city></p><p class="address-detail" data-detail></p></div></div>
            <div class="info-row complement-row">${icon('home')}<div><small>COMPLEMENTO</small><p data-complement></p></div></div></div>
            <a class="contact-link" data-whatsapp target="_blank" rel="noopener noreferrer">${icon('whatsapp')}<span><small>WhatsApp</small><strong data-number></strong></span><span aria-hidden="true">↗</span></a>
            <div class="navigation-links"><a class="waze-link" data-waze target="_blank" rel="noopener noreferrer">${icon('waze')}<span>Abrir Waze</span><span aria-hidden="true">↗</span></a><a class="maps-link" data-maps target="_blank" rel="noopener noreferrer">${icon('maps')}<span>Abrir Maps</span><span aria-hidden="true">↗</span></a></div>
            <button type="button" data-current hidden>Voltar à parada atual</button><p class="current-message" data-message role="status"></p><div class="swipe-area"><label for="driver-slide"></label><input id="driver-slide" type="range" min="0" max="100" value="0" aria-label="Deslize para confirmar a etapa"><span class="swipe-arrow" aria-hidden="true">→</span></div><p class="sync-state" data-sync></p><button class="correction" type="button" data-correct hidden>Corrigir esta parada</button><button type="button" data-reconcile hidden>Conferir pendências</button></div>
            <section class="stop-menu" hidden aria-label="Paradas da rota"><div class="stop-menu-title"><h2>Paradas da rota</h2><button type="button" data-close-list>Fechar</button></div><div data-stop-list></div></section><section class="driver-done" hidden><div class="done-check">✓</div><h2>Rota concluída!</h2><p>Muito obrigado e boa viagem.</p><p data-done-sync></p></section></article>`;
        q('.driver-sheet').hidden = true; q('.driver-map').hidden = true;
        q('[data-stops]').onclick = () => { q('.stop-menu').hidden = false; };
        const review = document.createElement('button'); review.type = 'button'; review.textContent = 'Consultar paradas ou corrigir'; review.dataset.review = '';
        review.onclick = () => { reviewDone = true; q('.driver-done').hidden = true; q('.stop-menu').hidden = false; }; q('.driver-done').append(review);
        q('[data-close-list]').onclick = () => { q('.stop-menu').hidden = true; };
        q('[data-correct]').onclick = () => { if (window.confirm('Corrigir esta parada e retornar a sequência posterior para aguardando?')) act('correct'); };
        q('[data-reconcile]').onclick = reconcile;
        q('[data-previous]').onclick = () => selectStop((record.selected || 0) - 1);
        q('[data-next]').onclick = () => selectStop((record.selected || 0) + 1);
        q('[data-current]').onclick = () => selectStop(effective().current);
        const card = q('.stop-card'); let gesture = null;
        const resetCard = () => { gesture = null; cardDragging = false; card.style.transform = ''; card.classList.remove('is-dragging'); };
        card.addEventListener('pointerdown', event => {
            if (!event.isPrimary || event.button !== 0 || event.target.closest('button,a,input,select,textarea')) return;
            gesture = { id: event.pointerId, x: event.clientX, y: event.clientY, width: card.clientWidth, horizontal: false };
        });
        card.addEventListener('pointermove', event => {
            if (!gesture || gesture.id !== event.pointerId) return;
            const dx = event.clientX - gesture.x, dy = event.clientY - gesture.y;
            if (!gesture.horizontal && Math.abs(dy) > 10 && Math.abs(dy) >= Math.abs(dx)) { resetCard(); return; }
            if (!gesture.horizontal && Math.abs(dx) > 10 && Math.abs(dx) > Math.abs(dy) * 1.2) {
                gesture.horizontal = true; cardDragging = true; card.classList.add('is-dragging'); card.setPointerCapture(event.pointerId);
            }
            if (gesture.horizontal) { event.preventDefault(); card.style.transform = 'translateX(' + Math.max(-gesture.width * .6, Math.min(gesture.width * .6, dx)) + 'px)'; }
        });
        card.addEventListener('pointerup', event => {
            if (!gesture || gesture.id !== event.pointerId) return;
            const dx = event.clientX - gesture.x, change = gesture.horizontal && Math.abs(dx) >= gesture.width * .5;
            resetCard(); if (change) selectStop((record.selected || 0) + (dx < 0 ? 1 : -1)); else { track('view_cancel'); render(); }
        });
        card.addEventListener('pointercancel', () => { resetCard(); track('view_cancel'); render(); });
        card.addEventListener('lostpointercapture', resetCard);
        card.addEventListener('keydown', event => { if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') { event.preventDefault(); selectStop((record.selected || 0) + (event.key === 'ArrowLeft' ? -1 : 1)); } });
        q('[data-focus]').onclick = () => { const point = record.snapshot.map?.points?.find(point => point.order_id === record.snapshot.stops[record.selected]?.id); if (map && point?.location) { map.panTo(point.location); map.setZoom(16); } };
        q('[data-expand]').onclick = () => { const open = q('.driver-app').classList.toggle('map-expanded'); q('[data-expand]').textContent = open ? 'Recolher' : 'Expandir'; if (map) google.maps.event.trigger(map, 'resize'); };
        const slider = q('#driver-slide'); let start = null, keyboard = false;
        slider.addEventListener('pointerdown', event => { keyboard = false; dragging = true; const rect = slider.getBoundingClientRect(); start = event.clientX <= rect.left + 55 ? { x: event.clientX, width: rect.width, id: event.pointerId } : null; try { slider.setPointerCapture(event.pointerId); } catch (_) {} });
        slider.addEventListener('input', () => { if (dragging) q('.swipe-area label').textContent = Number(slider.value) >= 75 ? 'Solte para confirmar' : slider.getAttribute('aria-label'); });
        slider.addEventListener('pointerup', event => { const full = start && event.pointerId === start.id && event.clientX - start.x >= Math.max(16, (start.width - 48) * .5) && Number(slider.value) >= 75; start = null; dragging = false; if (full) act(); else { slider.value = 0; render(); } });
        slider.addEventListener('pointercancel', () => { dragging = false; start = null; slider.value = 0; render(); });
        slider.addEventListener('change', () => { if (!start && !keyboard && !acting) slider.value = 0; });
        slider.addEventListener('keydown', event => { keyboard = true; if (event.key === 'Enter' && Number(slider.value) >= 75) { event.preventDefault(); act(); } });
        root.addEventListener('touchmove', event => { if (event.touches.length > 1 && !event.target.closest('.driver-map')) event.preventDefault(); }, { passive: false });
        for (const type of ['gesturestart', 'gesturechange', 'gestureend']) root.addEventListener(type, event => { if (!event.target.closest('.driver-map')) event.preventDefault(); }, { passive: false });
    }
    function render() {
        if (suspended || !record?.snapshot || dragging || cardDragging || !q('.driver-app')) return;
        // Cached text is useful immediately; ready/draft actions stay blocked below.
        q('.driver-sheet').hidden = false; q('.driver-map').hidden = false;
        let state;
        try { state = effective(); } catch (_) { state = record.snapshot.driver; record.conflict = true; }
        const rows = record.snapshot.stops || [], index = Math.min(record.selected || 0, Math.max(0, rows.length - 1)), stop = rows[index];
        const done = state.status === 'completed' || record.snapshot.closed;
        q('.driver-done').hidden = !done || reviewDone && !record.snapshot.closed;
        q('[data-review]').hidden = !!record.snapshot.closed;
        q('[data-done-sync]').textContent = record.queue.length ? 'Conclusão salva neste aparelho. Aguardando sincronização.' : 'Corrida encerrada e sincronizada.';
        q('.connection-banner').textContent = record.conflict ? 'Pendências para conferir' : !navigator.onLine ? 'Sem internet · rota salva' : offlineFailed ? 'Mantenha esta aba aberta' : !offlineReady ? 'Conectado' : 'Conectado · disponível offline';
        q('[data-sync]').textContent = record.queue.length ? record.queue.length + ' ações salvas no aparelho · ' + (syncing ? 'sincronizando…' : 'aguardando conexão') : 'Tudo sincronizado';
        q('[data-reconcile]').hidden = !record.conflict;
        if (!stop) return;
        const phase = state.stops[index].state, isCurrent = index === state.current && !done, blocked = record.conflict || record.snapshot.pending_dispatch;
        q('.driver-app').style.setProperty('--dm-state', colors[phase]);
        q('.route-label').textContent = 'ROTA ' + record.snapshot.slot; q('[data-position]').textContent = (index + 1) + ' de ' + rows.length;
        q('[data-active-stop]').textContent = done ? 'Corrida concluída' : 'Atual: parada ' + (state.current + 1);
        q('[data-previous]').disabled = index === 0; q('[data-next]').disabled = index === rows.length - 1;
        q('[data-current]').hidden = isCurrent || done;
        q('[data-order]').textContent = 'Pedido #' + stop.number; q('[data-name]').textContent = stop.name; q('[data-address]').textContent = stop.address; q('[data-detail]').textContent = stop.detail;
        const structured = ['neighborhood','city','region','postcode','complement'].some(field => typeof stop[field] === 'string');
        q('[data-detail]').hidden = structured;
        q('[data-neighborhood]').textContent = stop.neighborhood || '';
        q('[data-city]').textContent = [stop.city, stop.region].filter(Boolean).join(' / ') + (stop.postcode ? ' · ' + stop.postcode : '');
        q('[data-complement]').textContent = stop.complement || 'Não informado'; q('.complement-row').hidden = !structured;
        q('[data-stage]').textContent = phase === 'delivered' ? 'Parada concluída' : !isCurrent ? 'Aguardando sua vez' : phase === 'ready' ? 'Pronto para iniciar' : phase === 'started' ? 'A caminho' : 'Chegada registrada';
        q('[data-number]').textContent = stop.phone;
        q('[data-whatsapp]').hidden = !safeURL(stop.whatsapp); if (safeURL(stop.whatsapp)) q('[data-whatsapp]').href = stop.whatsapp;
        for (const [selector, destination] of [['[data-waze]', stop.waze], ['[data-maps]', stop.maps]]) {
            const link = q(selector), url = safeURL(destination); link.setAttribute('aria-disabled', String(!url));
            if (url) link.href = url; else link.removeAttribute('href');
        }
        const label = phase === 'started' ? 'Deslize para confirmar chegada' : index + 1 === rows.length ? 'Deslize para concluir a rota' : 'Concluir e iniciar a próxima parada';
        const preview = record.snapshot.pending_dispatch || phase === 'ready';
        q('.swipe-area').hidden = !!preview;
        q('.swipe-area label').textContent = !isCurrent ? 'Conclua a parada atual para avançar' : label;
        const slider = q('#driver-slide'); slider.value = 0; slider.disabled = !!preview || !isCurrent || !!blocked || acting;
        q('.swipe-area').classList.toggle('disabled', slider.disabled); slider.setAttribute('aria-label', q('.swipe-area label').textContent);
        q('[data-correct]').hidden = phase === 'ready'; q('[data-correct]').disabled = stop.confirmed || !!blocked || acting;
        q('[data-correct]').textContent = stop.confirmed ? 'Recebimento confirmado — revisão só pelo administrador' : 'Corrigir esta parada';
        q('[data-message]').textContent = notice || (record.snapshot.pending_dispatch ? 'Prévia da rota. A loja ainda não confirmou a retirada.' : phase === 'arrived' ? (record.queue.length ? 'Chegada salva. O cliente será atualizado após a sincronização.' : 'Chegada registrada no acompanhamento do cliente.') : phase === 'started' ? 'Ao chegar, deslize para registrar a chegada.' : 'Consulte as paradas da rota.');
        const list = q('[data-stop-list]'); list.replaceChildren();
        rows.forEach((row, i) => {
            const button = document.createElement('button'); button.type = 'button'; button.className = 'stop-choice'; button.setAttribute('aria-current', String(i === index));
            const number = document.createElement('span'); number.className = 'stop-index'; number.textContent = i + 1; number.style.color = colors[state.stops[i].state];
            const text = document.createElement('span'); text.textContent = row.name;
            const address = document.createElement('small'); address.textContent = row.address; text.append(address);
            const status = document.createElement('small'); status.textContent = row.confirmed ? 'Recebimento confirmado' : state.stops[i].state === 'delivered' ? 'Concluída' : i === state.current ? 'Parada atual' : 'Aguardando sua vez'; text.append(status);
            button.append(number, text); button.onclick = async () => { await selectStop(i); q('.stop-menu').hidden = true; }; list.append(button);
        });
        if (!firstText) { firstText = true; track('first_text_' + (firstRead ? 'idb' : record.snapshot.read_source === 'mirror' ? 'mirror' : 'origin')); }
        drawMap(record.snapshot, state, index);
    }

    async function act(type) {
        if (acting || cardDragging || !record?.snapshot) return;
        acting = true; const slider = q('#driver-slide'); slider.disabled = true;
        let navigate = '';
        try {
            const displayed = effective(), expected = displayed.version;
            const selected = record.selected || 0, shown = record.snapshot.stops[selected];
            if (displayed.stops[selected].state === 'ready') throw new Error('Aguarde a liberação da rota pela loja.');
            const action = type || (displayed.stops[selected].state === 'started' ? 'arrive' : 'complete');
            await edit(value => {
                if (value.conflict || value.snapshot.pending_dispatch) throw new Error('Confira o estado da rota antes de continuar.');
                const state = effective(value);
                if (state.version !== expected) throw new Error('A rota mudou em outra aba. Confira a etapa e deslize novamente.');
                const event = { id: crypto.randomUUID(), device: value.device, seq: (state.devices[value.device] || 0) + 1,
                    version: state.version, stop_id: shown.id, type: action, at: new Date().toISOString() };
                const next = CTDriverState.apply(state, event, confirmed(value));
                value.queue.push(event); value.selected = next.current;
                reviewDone = false;
                if (action === 'start' || action === 'complete' && next.status !== 'completed') navigate = safeURL(value.snapshot.stops[next.current].waze);
            });
            track('action_saved'); notice = 'Ação salva neste aparelho.'; render();
            // Persistência concluída ANTES de abrir outro contexto. Nunca substituir
            // este painel, mesmo quando o navegador bloquear ou o usuário cancelar.
            if (navigate) {
                notice = 'Etapa salva. Use Abrir com Waze se a navegação não abrir.';
                try { window.open(navigate, '_blank', 'noopener,noreferrer'); }
                catch (_) { /* O link explícito continua disponível no painel. */ }
            }
        } catch (error) { track('action_rejected'); notice = error.message; }
        finally { acting = false; render(); sync(); }
    }

    async function network(events = []) {
        const batch = (record.telemetry || []).slice(0, 20), body = { route_id: routeId, events, telemetry: batch, operation: tab, page_version: script.dataset.version || 'unknown' }; if (token) body.token = token;
        if (!firstRead && !events.length && Number.isInteger(record?.snapshot?.route_revision)) body.known_revision = record.snapshot.route_revision;
        const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 23000);
        try {
            const response = await fetch(script.dataset.endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: { 'X-CTDRV': '1' }, body: new URLSearchParams({ action: 'ctwpml_driver', payload: JSON.stringify(body) }) });
            const result = await response.json();
            if (!response.ok || !result.success) { const error = new Error(result.data?.message || 'Não foi possível conferir a rota.'); error.status = response.status; throw error; }
            const sent = new Set(batch.map(entry => entry.id));
            await edit(value => { value.telemetry = (value.telemetry || []).filter(entry => !sent.has(entry.id)); }, false);
            token = null; firstRead = false; return result.data;
        } finally { clearTimeout(timeout); }
    }
    async function sync() {
        if (suspended || syncing || acting || dragging || cardDragging || denied || document.hidden || !navigator.onLine || record?.conflict) return;
        syncing = true; clearTimeout(timer);
        try {
            await edit(() => {}, false);
            const pending = record.queue.slice(0, 20), data = await network(pending), ids = new Set(pending.map(event => event.id));
            await edit(value => {
                value.queue = value.queue.filter(event => !ids.has(event.id));
                if (!data.unchanged && (!value.snapshot || data.driver.version >= value.snapshot.driver.version &&
                    (!Number.isInteger(data.route_revision) || !Number.isInteger(value.snapshot.route_revision) || data.route_revision >= value.snapshot.route_revision))) value.snapshot = data;
                value.expires = Date.now() + 7 * 86400000;
                if (data.closed && !value.queue.length) { value.selected = 0; value.snapshot = { route_id: data.route_id, closed: true, driver: data.driver }; }
            });
            notice = ''; render();
        } catch (error) {
            if ([403,410].includes(error.status)) {
                denied = true;
                await edit(value => { value.snapshot = null; value.conflict = true; });
                map = null; markers = []; mapSignature = null;
                root.textContent = 'Este acesso foi encerrado ou revogado. Peça ajuda ao responsável. As referências das ações pendentes foram preservadas neste aparelho.';
            } else {
                if ([409,422].includes(error.status)) await edit(value => { value.conflict = true; });
                notice = error.message || 'Sem resposta. As ações permanecem salvas.'; render();
                if (!record?.snapshot && q('.connection-banner')) q('.connection-banner').textContent = notice + ' Tentaremos novamente ao reconectar.';
            }
        } finally { syncing = false; if (!suspended) { if (record?.snapshot) render(); timer = setTimeout(sync, record?.queue.length && !record.conflict ? 3000 : notice ? 20000 : 5000); } }
    }
    async function reconcile() {
        if (!navigator.onLine) { notice = 'Reconecte para consultar o estado confirmado pela loja.'; render(); return; }
        if (!window.confirm('Conferir o estado da loja e abandonar as ações locais conflitantes? As referências serão guardadas para revisão.')) return;
        try {
            const data = await network();
            await edit(value => { value.discarded = [...value.discarded, ...value.queue].slice(-1000); value.queue = []; value.snapshot = data; value.expires = Date.now() + 7 * 86400000; value.conflict = false; value.selected = data.driver.current; });
            notice = 'Estado da loja recuperado. Pendências anteriores preservadas para conferência.'; render(); sync();
        } catch (error) { notice = error.message; render(); }
    }

    async function drawMap(data, state, selected) {
        if (!data.maps_key || !data.map?.points?.length) { q('.map-canvas').textContent = 'Consulte o endereço abaixo ou abra o aplicativo de navegação.'; return; }
        if (!mapPromise) mapPromise = new Promise((resolve, reject) => {
            if (window.google?.maps?.Map) { resolve(google.maps); return; }
            window.ctdrvMapsReady = () => resolve(google.maps);
            const source = document.createElement('script'); source.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(data.maps_key) + '&callback=ctdrvMapsReady&loading=async';
            source.referrerPolicy = 'strict-origin-when-cross-origin'; source.onerror = () => reject(new Error('Mapa indisponível. Use o endereço salvo.')); document.head.append(source);
            setTimeout(() => reject(new Error('Mapa indisponível. Use o endereço salvo.')), 15000);
        });
        try {
            const maps = await mapPromise, signature = JSON.stringify(data.map);
            if (denied || !q('.map-canvas') || record?.snapshot?.closed) return;
            if (signature !== mapSignature) {
                map = new maps.Map(q('.map-canvas'), { mapTypeControl: false, streetViewControl: false, fullscreenControl: false, gestureHandling: 'greedy' });
                const bounds = new maps.LatLngBounds(); markers = [];
                if (data.map.origin) { bounds.extend(data.map.origin); new maps.Marker({ map, position: data.map.origin, label: 'S', title: 'Saída' }); }
                for (const point of data.map.points) {
                    bounds.extend(point.location); markers.push({ id: point.order_id, marker: new maps.Marker({ map, position: point.location, zIndex: 5 }) });
                }
                new maps.Polyline({ map, path: data.map.path, strokeColor: '#1765d8', strokeWeight: 5, zIndex: 1 }); map.fitBounds(bounds, 45); mapSignature = signature;
            }
            markers.forEach(({ id, marker }) => { const index = state.stops.findIndex(stop => stop.id === id); if (index < 0) return;
                marker.setLabel({ text: String(index + 1), color: '#fff', fontWeight: '700' });
                marker.setIcon({ path: maps.SymbolPath.CIRCLE, scale: index === selected ? 20 : 16, fillColor: colors[state.stops[index].state], fillOpacity: 1, strokeWeight: 2, strokeColor: '#fff' });
            });
        } catch (error) { if (!map && q('.map-canvas')) q('.map-canvas').textContent = error.message; }
    }
    async function worker() {
        if (!('serviceWorker' in navigator)) { offlineFailed = true; notice = 'Este navegador não permite reabrir a página offline. Mantenha a aba aberta.'; render(); return; }
        try {
            const registration = await navigator.serviceWorker.register(script.dataset.worker, { scope: location.pathname });
            const active = registration.installing || registration.waiting;
            if (active) await new Promise((resolve, reject) => { active.addEventListener('statechange', () => { if (active.state === 'activated') resolve(); if (active.state === 'redundant') reject(new Error('Offline indisponível')); }); });
            offlineReady = true; track('offline_ready'); render();
        } catch (_) { offlineFailed = true; track('offline_failed'); notice = 'Mantenha esta aba aberta para conservar o acesso. A reabertura offline não pôde ser preparada.'; render(); }
    }
    (async () => {
        try { db = await openDB(); await prune(); await edit(() => {}, false); shell(); if (record.snapshot) render(); else q('.connection-banner').textContent = 'Carregando a rota autorizada. O primeiro acesso precisa de internet.'; worker(); await sync(); }
        catch (error) { root.textContent = error.message; }
    })();
    channel?.addEventListener('message', async event => { if (event.data?.tab !== tab && db && !acting && !dragging && !cardDragging) { await edit(() => {}, false); render(); } });
    window.addEventListener('online', () => { notice = ''; sync(); });
    window.addEventListener('offline', render);
    document.addEventListener('visibilitychange', () => { clearTimeout(timer); if (!document.hidden) sync(); });
    window.addEventListener('pagehide', () => { suspended = true; clearTimeout(timer); });
    window.addEventListener('pageshow', () => { suspended = false; sync(); });
})();
