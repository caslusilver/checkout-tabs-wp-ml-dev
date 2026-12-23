/* Real native cart products; visual gestures never write a cart or create SKUs. */
(() => {
    'use strict';
    function init(root) {
        if (root.dataset.ready) return;
        let config;
        try { config = JSON.parse(root.dataset.config); } catch (_) { return; }
        const minimum = Number(config.min) || 4, maximum = Math.max(12, minimum);
        const q = s => root.querySelector(s), ruler = q('.cg-ruler'), buttons = [...root.querySelectorAll('[data-grams]')];
        const custom = q('.cg-custom'), input = custom?.querySelector('input'), add = q('[data-add]'), buy = q('[data-buy]'), units = q('[data-quantity]'), feedback = q('[data-feedback]');
        // Elementor can insert the wrapper/config before the actual controls.
        if (!ruler || !buttons.length || !input || !add || !buy || !units || !feedback || !q('.cg-confirm') || !q('.cg-conflict')) return;
        root.dataset.ready = '1';
        let selected = 0, busy = false, moved = false, down = null, intent = 'cart', navigating = false;
        // Cached markup from the previous release can still use direct number buttons.
        let track = q('.cg-ruler-track');
        if (!track) { track = document.createElement('div'); track.className = 'cg-ruler-track'; buttons.forEach(button => track.append(button)); ruler.append(track); }
        let wheelPosition = 0, suppressClickUntil = 0;
        const quantity = () => Number(units.value);
        const available = grams => !!config.options[String(grams)]?.available && !!config.options[String(grams)]?.totals?.[quantity()];
        function controls() {
            units.disabled = busy;
            [add, buy].forEach(button => { button.disabled = busy || !available(selected); button.setAttribute('aria-disabled', String(button.disabled)); });
        }
        function message(text, error = false) {
            feedback.textContent = text;
            feedback.classList.toggle('cg-error', error);
        }
        function paint(grams) {
            selected = grams;
            const row = config.options[String(grams)];
            q('[data-selected]').textContent = grams;
            buttons.forEach(b => b.setAttribute('aria-pressed', String(Number(b.dataset.grams) === grams)));
            [...units.options].forEach(option => { option.disabled = !row?.totals?.[option.value]; });
            const count = quantity(), delivered = (grams + config.bonus) * count;
            const equation=q('[data-equation]'),totalGrams=q('[data-total-grams]');
            if(equation)equation.textContent=`${count} × ${grams} g = ${grams * count} g${config.bonus ? ` + ${config.bonus * count} g de brinde` : ''} no total`;
            if(totalGrams)totalGrams.textContent=`${delivered} g no total`;
            q('[data-price]').textContent = available(grams) ? row.totals[count] : 'Indisponível nesta quantidade';
            q('[data-bonus]').textContent = count > 1 ? `${grams} g × ${count} unidades = ${grams * count} g comprados.${config.bonus ? ` Com o brinde, você recebe ${delivered} g.` : ` Você recebe ${delivered} g.`}` : (config.bonus ? `${grams} g + ${config.bonus} g de brinde. Você recebe ${grams + config.bonus} g.` : `Você recebe ${grams} g nesta embalagem.`);
            if(config.pack>0 && delivered % config.pack===0)q('[data-bonus]').textContent=`Você recebe ${delivered / config.pack} embalagens a vácuo de ${config.pack} g${config.bonus ? ', incluindo o brinde' : ''}.`;
            const badge = q('[data-weight]');
            if (badge) { badge.hidden = false; badge.textContent = `${delivered} g`; }
            q('.cg-conflict').hidden = true;
            root.classList.remove('cg-invalid');
            message(available(grams) ? '' : row?.reason || 'Esta quantidade de unidades não está disponível. Escolha uma quantidade menor.', !available(grams));
            controls();
        }
        function center(button, smooth = true) {
            wheelPosition = buttons.indexOf(button);
            ruler.scrollLeft = 0;
            track.style.transition = smooth ? '' : 'none';
            track.style.transform = `translateX(${-button.offsetLeft - button.offsetWidth / 2}px)`;
        }
        function choose(grams, smooth = true) {
            if (busy) return;
            paint(grams);
            const button = buttons.find(b => Number(b.dataset.grams) === grams);
            if (button) center(button, smooth);
        }
        buttons.forEach(button => button.addEventListener('click', e => {
            if (moved || performance.now() < suppressClickUntil) { e.preventDefault(); return; }
            choose(Number(button.dataset.grams));
        }));
        // One keyboard entry point avoids native focus-scrolling the clipped track.
        buttons.forEach(button => { button.tabIndex = -1; });
        ruler.addEventListener('pointerdown', e => {
            if (busy || down || (e.pointerType === 'mouse' && e.button !== 0)) return;
            moved = false;
            down = {x: e.clientX, y: e.clientY, index: wheelPosition, id: e.pointerId};
        });
        ruler.addEventListener('pointermove', e => {
            if (!down || busy || e.pointerId !== down.id) return;
            const dx = e.clientX - down.x, dy = e.clientY - down.y;
            if (!moved && Math.abs(dy) > Math.abs(dx) + 7) { down = null; return; }
            if (!moved && Math.abs(dx) < 7) return;
            moved = true; root.classList.add('cg-moving');
            if (!ruler.hasPointerCapture(e.pointerId)) ruler.setPointerCapture(e.pointerId);
            const cell = buttons[0].offsetWidth;
            wheelPosition = Math.max(0, Math.min(buttons.length - 1, down.index - dx / cell));
            track.style.transition = 'none';
            track.style.transform = `translateX(${-cell / 2 - wheelPosition * cell}px)`;
            const grams = Number(buttons[Math.round(wheelPosition)].dataset.grams);
            if (selected !== grams) paint(grams);
        });
        function release(e) {
            if (!down || (e && e.pointerId !== down.id)) return;
            const dragged = moved, id = down.id;
            down = null; moved = false; root.classList.remove('cg-moving');
            if (dragged) { suppressClickUntil = performance.now() + 180; choose(Number(buttons[Math.round(wheelPosition)].dataset.grams)); }
            if (ruler.hasPointerCapture(id)) ruler.releasePointerCapture(id);
        }
        ruler.addEventListener('pointerup', release);
        ruler.addEventListener('pointercancel', release);
        // Touch starts with implicit capture on the number button. Its bubbled loss when
        // capture moves to the ruler is not the end of the user's gesture.
        ruler.addEventListener('lostpointercapture', e => { if (e.target === ruler) release(e); });
        ruler.addEventListener('keydown', e => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
            e.preventDefault();
            const current = selected || minimum;
            const value = e.key === 'Home' ? minimum : e.key === 'End' ? maximum : Math.min(maximum, Math.max(minimum, current + (e.key === 'ArrowRight' ? 2 : -2)));
            choose(value);
        });
        q('[data-edit]').addEventListener('click', () => {
            if (busy) return;
            custom.hidden = !custom.hidden;
            if (!custom.hidden) { input.value = selected || ''; input.focus(); }
        });
        custom.addEventListener('submit', e => {
            e.preventDefault(); if (busy) return;
            const raw = input.value.trim(), grams = Number(raw);
            if (!/^\d{1,9}$/.test(raw) || grams < minimum || grams % 2 !== 0) {
                message(`Escolha de 2 em 2 gramas, a partir de ${minimum} g.`, true); input.focus(); return;
            }
            choose(grams); custom.hidden = true;
        });
        root.querySelectorAll('[data-image]').forEach(button => button.addEventListener('click', () => {
            const image = q('.cg-main-image');
            if (!image) return;
            image.src = button.dataset.image; image.removeAttribute('srcset'); image.removeAttribute('sizes');
            const thumbnail = mini?.querySelector('img');
            if (thumbnail) { thumbnail.src = button.dataset.image; thumbnail.removeAttribute('srcset'); thumbnail.removeAttribute('sizes'); }
        }));
        // Keep the real hero and controls in place. Only the read-only mobile summary is a portal,
        // outside Elementor's clipped/transformed containers; no fixed-height internal scroller.
        let mini = null;
        const source = q('.cg-mini-source'), hero = q('.cg-image'), purchase = q('.cg-purchase');
        if (source && hero) {
            const mobile = matchMedia('(max-width:680px)'), reduced = matchMedia('(prefers-reduced-motion:reduce)');
            mini = document.createElement('div'); mini.className = 'ctwpml-product-mini cg-mini-portal';
            mini.innerHTML = source.innerHTML; mini.hidden = true; document.body.append(mini);
            let lastY = window.scrollY, intentUntil = 0, aligned = false, scheduled = false, returning = false;
            function updatePhoto() {
                scheduled = false;
                if (!root.isConnected) { mini.remove(); return; }
                const rect = root.getBoundingClientRect(), image = hero.getBoundingClientRect(), now = performance.now();
                // Page owners can supply --cg-mobile-top for their fixed header. Safe areas are CSS-based.
                const offset = Math.max(8, parseFloat(getComputedStyle(root).getPropertyValue('--cg-mobile-top')) || 8);
                const y = window.scrollY, downward = y > lastY + 1; lastY = y;
                const active = mobile.matches && !returning && image.top + image.height * (mini.hidden ? .7 : .45) < offset && rect.bottom > offset + 180;
                mini.hidden = !active;
                if (!active) { aligned = false; return; }
                mini.style.left = `${Math.max(8,rect.left)}px`;
                mini.style.width = `${Math.min(rect.width,innerWidth - 16)}px`;
                mini.style.setProperty('--cg-mobile-top', `${offset}px`);
                if (!aligned && downward && now < intentUntil && !down && !busy && !document.querySelector('dialog[open]') && !/INPUT|SELECT|TEXTAREA/.test(document.activeElement?.tagName || '')) {
                    aligned = true;
                    const target = window.scrollY + purchase.getBoundingClientRect().top - mini.getBoundingClientRect().bottom - 12;
                    if (Math.abs(target - window.scrollY) > 5) window.scrollTo({top:Math.max(0,target), behavior:reduced.matches?'instant':'smooth'});
                }
            }
            const schedulePhoto = () => { if (!scheduled) { scheduled = true; requestAnimationFrame(updatePhoto); } };
            // Require deliberate page movement; ruler gestures cannot trigger the alignment.
            root.addEventListener('wheel', e => { if (e.deltaY > 0 && !e.target.closest('.cg-ruler,dialog')) intentUntil = performance.now() + 700; }, {passive:true});
            let touchY = null;
            root.addEventListener('touchstart', e => { touchY = e.target.closest('.cg-ruler,dialog') ? null : e.touches[0]?.clientY; }, {passive:true});
            root.addEventListener('touchmove', e => { if (touchY !== null && touchY - e.touches[0].clientY > 7) intentUntil = performance.now() + 700; }, {passive:true});
            window.addEventListener('scroll', schedulePhoto, {passive:true});
            window.addEventListener('resize', schedulePhoto, {passive:true});
            mobile.addEventListener('change', schedulePhoto);
            mini.querySelector('[data-photo-return]').addEventListener('click', () => {
                returning = true; mini.hidden = true; aligned = false; intentUntil = 0;
                root.scrollIntoView({behavior:reduced.matches?'instant':'smooth',block:'start'});
                setTimeout(() => { returning = false; schedulePhoto(); }, 800);
            });
            schedulePhoto();
        }
        units.addEventListener('change', () => { if (!busy) paint(selected); });
        async function submit(replace = false, destination = 'cart') {
            if (busy) return;
            if (!selected) { root.classList.add('cg-invalid'); message('Selecione quantos gramas você quer levar.', true); ruler.focus(); return; }
            if (!available(selected)) { message(config.options[String(selected)]?.reason || 'Escolha um tamanho disponível.', true); return; }
            intent = destination;
            busy = true; root.classList.add('cg-busy'); root.setAttribute('aria-busy', 'true'); controls();
            q('.cg-conflict').hidden = true; message('Adicionando ao carrinho…');
            const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 20000);
            try {
                const body = new FormData();
                Object.entries({action: 'ctwpml_grammage_add', nonce: config.nonce, product: config.product, grams: selected, quantity: quantity(), replace: replace ? '1' : '0'}).forEach(([k, v]) => body.append(k, v));
                const response = await fetch(config.ajax, {method: 'POST', credentials: 'same-origin', body, signal: controller.signal});
                const result = await response.json();
                if (!result.success) {
                    if (result.data?.replace_required) q('.cg-conflict').hidden = false;
                    throw new Error(result.data?.message || 'Não foi possível adicionar. Tente novamente.');
                }
                message(result.data.message || 'Seleção no carrinho.');
                if (destination === 'checkout') {
                    const checkout = new URL(result.data.checkout_url);
                    if (checkout.origin !== window.location.origin || !/^https?:$/.test(checkout.protocol)) throw new Error('Abra seu carrinho para continuar a compra.');
                    window.location.assign(checkout.href);
                    navigating = true;
                } else if (window.jQuery) window.jQuery(document.body).trigger('added_to_cart', [result.data.fragments || {}, result.data.cart_hash || '', window.jQuery(add)]);
            } catch (e) {
                message(e.name === 'AbortError' ? 'A resposta demorou. Confira seu carrinho antes de tentar novamente.' : e.message || 'Confira a conexão e tente novamente.', true);
            } finally {
                clearTimeout(timeout); busy = navigating; controls(); root.classList.toggle('cg-busy', busy); root.setAttribute('aria-busy', String(busy)); q('.cg-cart-link').hidden = false;
            }
        }
        const confirmation = q('.cg-confirm');
        let pendingSelection = null;
        function confirmSelection(destination) {
            if (busy || confirmation.open || !available(selected)) return;
            pendingSelection = {grams: selected, units: quantity(), destination};
            document.dispatchEvent(new CustomEvent('ctwpml:product-confirm'));
            const bonus = Number(config.bonus) || 0;
            q('[data-confirm-total]').textContent = `${(selected + bonus) * quantity()} g`;
            q('[data-confirm-description]').textContent = `${quantity()} ${quantity() === 1 ? 'unidade' : 'unidades'} de ${selected} g${bonus ? ` + ${bonus} g de brinde por unidade` : ''}.`;
            confirmation.showModal();
            // Announce the quantity without presenting an action as a highlighted warning.
            const heading = confirmation.querySelector('h2');
            if (heading) { heading.tabIndex = -1; heading.focus({preventScroll:true}); }
        }
        confirmation.addEventListener('close', () => { pendingSelection = null; });
        q('[data-cancel]').addEventListener('click', () => confirmation.close());
        confirmation.addEventListener('click', event => {
            if (event.target !== confirmation) return;
            const bounds = confirmation.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) confirmation.close();
        });
        q('[data-confirm]').addEventListener('click', () => {
            const selection = pendingSelection;
            pendingSelection = null;
            if (!selection) return;
            confirmation.close();
            if (selection.grams !== selected || selection.units !== quantity()) {
                message('A quantidade mudou. Confira sua seleção novamente.', true); return;
            }
            submit(false, selection.destination);
        });
        add.addEventListener('click', () => confirmSelection('cart'));
        buy.addEventListener('click', () => confirmSelection('checkout'));
        q('[data-replace]').addEventListener('click', () => submit(true, intent));
        q('[data-keep]').addEventListener('click', () => { q('.cg-conflict').hidden = true; message('A seleção atual do carrinho foi mantida.'); });
        // Start at the configured minimum; availability and native SKU checks still apply.
        choose(minimum, false);
        window.addEventListener('pageshow', event => { if (event.persisted) { busy = false; navigating = false; root.classList.remove('cg-busy'); root.setAttribute('aria-busy', 'false'); controls(); } });
        if (window.ResizeObserver) new ResizeObserver(() => { if (!down) { const b = buttons.find(b => Number(b.dataset.grams) === (selected || minimum)); if (b) center(b, false); } }).observe(ruler);
    }
    const scan = () => document.querySelectorAll('.ctwpml-grams').forEach(init);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan); else scan();
    if (window.jQuery) window.jQuery(window).on('elementor/frontend/init', () => window.elementorFrontend?.hooks?.addAction('frontend/element_ready/shortcode.default', scan));
    let scheduled=false;new MutationObserver(()=>{if(scheduled)return;scheduled=true;requestAnimationFrame(()=>{scheduled=false;scan();});}).observe(document.documentElement,{childList:true,subtree:true,attributes:true,attributeFilter:['data-config']});
})();
