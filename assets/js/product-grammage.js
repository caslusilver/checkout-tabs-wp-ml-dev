/* Real native cart products; visual gestures never write a cart or create SKUs. */
(() => {
    'use strict';
    function init(root) {
        if (root.dataset.ready) return;
        let config;
        try { config = JSON.parse(root.dataset.config); } catch (_) { return; }
        root.dataset.ready = '1';
        const minimum = Number(config.min) || 4, maximum = Math.max(12, minimum);
        const q = s => root.querySelector(s), ruler = q('.cg-ruler'), buttons = [...root.querySelectorAll('[data-grams]')];
        const custom = q('.cg-custom'), input = custom.querySelector('input'), add = q('[data-add]'), buy = q('[data-buy]'), units = q('[data-quantity]'), feedback = q('[data-feedback]');
        let selected = 0, busy = false, moved = false, timer = 0, userScroll = false, down = null, programmatic = false, intent = 'cart', navigating = false;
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
            programmatic = true;
            ruler.scrollTo({left: button.offsetLeft - ruler.clientWidth / 2 + button.offsetWidth / 2, behavior: smooth ? 'smooth' : 'instant'});
            clearTimeout(timer);
            timer = setTimeout(() => { programmatic = false; root.classList.remove('cg-moving'); }, 400);
        }
        function choose(grams, smooth = true) {
            if (busy) return;
            paint(grams);
            const button = buttons.find(b => Number(b.dataset.grams) === grams);
            if (button) center(button, smooth);
        }
        buttons.forEach(button => button.addEventListener('click', e => {
            if (moved) { e.preventDefault(); return; }
            choose(Number(button.dataset.grams));
        }));
        ruler.addEventListener('pointerdown', e => {
            if (busy) return;
            userScroll = true; programmatic = false; moved = false;
            if (e.pointerType === 'mouse') down = {x: e.clientX, left: ruler.scrollLeft, id: e.pointerId};
        });
        ruler.addEventListener('pointermove', e => {
            if (!down || busy) return;
            const delta = e.clientX - down.x;
            if (Math.abs(delta) > 5) { moved = true; ruler.setPointerCapture(e.pointerId); ruler.scrollLeft = down.left - delta; }
        });
        function release() { down = null; setTimeout(() => { moved = false; }, 50); }
        ruler.addEventListener('pointerup', release);
        ruler.addEventListener('pointercancel', release);
        ruler.addEventListener('lostpointercapture', release);
        ruler.addEventListener('wheel', () => { if (!busy) { userScroll = true; programmatic = false; } }, {passive: true});
        function nearest() {
            const mid = ruler.scrollLeft + ruler.clientWidth / 2;
            return buttons.reduce((a, b) => Math.abs(b.offsetLeft + b.offsetWidth / 2 - mid) < Math.abs(a.offsetLeft + a.offsetWidth / 2 - mid) ? b : a);
        }
        ruler.addEventListener('scroll', () => {
            if (busy || programmatic || !userScroll) return;
            root.classList.add('cg-moving');
            paint(Number(nearest().dataset.grams));
            clearTimeout(timer);
            timer = setTimeout(() => { root.classList.remove('cg-moving'); userScroll = false; }, 170);
        }, {passive: true});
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
        }));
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
