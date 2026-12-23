/* Inlined in the generic shell: starts the authorized text read before external assets. */
(() => {
    'use strict';
    const script = document.currentScript, hash = new URLSearchParams(location.hash.slice(1));
    const routeId = Number(hash.get('rota')), token = hash.get('acesso');
    if (!Number.isSafeInteger(routeId) || routeId < 1) return;
    const operation = crypto.randomUUID(), controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 23000);
    const boot = window.CTDriverBoot = { routeId, token, operation, started: performance.now() };
    history.replaceState(null, '', location.pathname + location.search + '#rota=' + routeId);
    boot.promise = (async () => {
        try {
            const payload = { route_id: routeId, events: [], view: 'basic', operation, page_version: script.dataset.version };
            if (token) payload.token = token;
            else { try { const context = sessionStorage.getItem(script.dataset.scope + ':' + routeId); if (context) payload.access_context = context; } catch (_) {} }
            const response = await fetch(script.dataset.endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: { 'X-CTDRV': '1' }, body: new URLSearchParams({ action: 'ctwpml_driver', payload: JSON.stringify(payload) }) });
            const result = await response.json();
            if (!response.ok || !result.success) return { error: result.data?.message || 'A rota ainda não respondeu.', status: response.status };
            boot.received = performance.now();
            // Never replace an initialized app or render unverified persisted data here.
            const root = document.getElementById('ctwpml-driver'), stop = result.data.stops?.[result.data.driver?.current || 0];
            if (root && !root.querySelector('.driver-app') && stop && !result.data.closed) {
                const card = document.createElement('section'); card.className = 'driver-early';
                for (const [tag, value] of [['small','Sua rota'], ['h1',stop.name], ['p',stop.address], ['p',[stop.neighborhood,stop.city,stop.complement].filter(Boolean).join(' · ')]]) {
                    const row = document.createElement(tag); row.textContent = value || ''; card.append(row);
                }
                root.prepend(card); boot.firstText = performance.now();
            }
            return { data: result.data };
        } catch (_) { return { error: 'Conexão lenta ou indisponível. Tentaremos novamente.', status: 0 }; }
        finally { clearTimeout(timeout); }
    })();
})();
