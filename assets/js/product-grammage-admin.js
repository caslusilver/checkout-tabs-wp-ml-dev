(($) => {
    'use strict';
    function init() {
        const root = document.getElementById('ctwpml_grammage_data');
        if (!root || root.dataset.ready) return;
        root.dataset.ready = '1';
        const field = name => document.getElementById('ctwpml_grams_' + name), body = root.querySelector('[data-grams-preview]');
        const toggles = [
            ['enabled', 'Ativado', 'Desativado'],
            ['replace', 'Usar também na página do produto', 'Somente shortcode'],
            ['available', 'Compra liberada ao salvar', 'Compra bloqueada ao salvar']
        ].map(([name, on, off]) => {
            const input = field(name), status = document.createElement('span');
            status.className = 'cga-toggle-state'; status.dataset.toggleState = name; status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
            input.insertAdjacentElement('afterend', status);
            return {input, status, on, off};
        });
        const textCell = text => { const td = document.createElement('td'); td.textContent = text; return td; };
        function number(value) {
            let raw = String(value || '').trim();
            if (raw.includes(',')) raw = raw.replace(/\./g, '').replace(',', '.');
            return Number(raw);
        }
        function preview() {
            toggles.forEach(({input, status, on, off}) => { status.dataset.enabled = input.checked ? '1' : '0'; status.textContent = input.checked ? on : off; });
            root.querySelector('[data-grams-auto]').hidden = field('mode').value !== 'auto';
            root.querySelector('[data-grams-existing]').hidden = field('mode').value === 'auto';
            root.querySelectorAll('[data-grams-auto] input,[data-grams-auto] select').forEach(n => { n.disabled = field('mode').value !== 'auto'; });
            root.querySelectorAll('[data-grams-existing] input,[data-grams-existing] select').forEach(n => { n.disabled = field('mode').value === 'auto'; });
            const note = root.querySelector('[data-grams-preview-note]'), prefix = document.getElementById('_sku')?.value.trim() || '';
            note.classList.remove('cga-warning');
            const bonus = number(field('bonus').value), min = number(field('minimum').value), digits = number(field('digits').value), unit = number(field('unit').value);
            const fixedRaw = field('minimum_price').value.trim(), fixed = number(fixedRaw);
            body.replaceChildren();
            if (fixedRaw && (!/^\d{1,12}(?:[.,]\d{1,6})?$/.test(fixedRaw) || !Number.isFinite(fixed) || fixed <= 0)) { note.textContent = 'Informe um preço fixo mínimo maior que zero, sem separador de milhar, ou deixe vazio.'; return; }
            if (!prefix || !Number.isInteger(bonus) || bonus < 0 || !Number.isInteger(min) || min < 2 || min % 2 || !Number.isInteger(digits) || digits < 2 || digits > 8 || !Number.isFinite(unit) || unit <= 0) {
                note.textContent = 'Preencha o prefixo em Inventário, preço por grama, brinde e mínimo para visualizar. Nada é criado nesta prévia.'; return;
            }
            const first = Math.max(2, Math.ceil((min - (field('minimum_basis').value === 'delivered' ? bonus : 0)) / 2) * 2), values = [];
            for (let g = first; g <= Math.max(30, first); g += 2) values.push(g);
            const extra = field('extra').value.trim().split(/[\s,;]+/).filter(Boolean);
            if (extra.length > 100 || extra.some(v => !/^\d{1,9}$/.test(v) || Number(v) < first || Number(v) % 2)) { note.textContent = 'Revise as gramagens adicionais: pares, acima do mínimo, separadas por vírgula.'; return; }
            values.push(...extra.map(Number));
            [...new Set(values)].sort((a, b) => a - b).forEach(g => {
                const delivered = g + bonus, sku = prefix + String(field('sku_basis').value === 'delivered' ? delivered : g).padStart(digits, '0');
                const row = document.createElement('tr');
                [g + ' g', bonus + ' g', delivered + ' g', sku, (fixedRaw && g === first ? fixed : unit * g).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2})].forEach(text => row.append(textCell(text)));
                body.append(row);
            });
            if (!field('enabled').checked) {
                note.textContent = 'O seletor está desativado. Marque Ativar seleção por gramagem e clique Atualizar para preparar e habilitar os tamanhos.';
                note.classList.add('cga-warning');
            } else if (!field('available').checked) {
                note.textContent = 'Ao Atualizar, os tamanhos serão salvos FORA DE ESTOQUE e não poderão entrar no carrinho. Marque Liberar compra dos tamanhos para disponibilizá-los.';
                note.classList.add('cga-warning');
            } else note.textContent = 'Ao Atualizar, os tamanhos serão preparados como disponíveis. Esta prévia é um cálculo; o servidor verifica SKUs e permissões ao salvar. Preços seguem a configuração de impostos do WooCommerce.';
        }
        root.addEventListener('input', preview); root.addEventListener('change', preview);
        document.getElementById('_sku')?.addEventListener('input', preview);
        root.addEventListener('click', e => {
            if (e.target.closest('[data-grams-remove]')) { e.target.closest('tr').remove(); return; }
            if (!e.target.closest('[data-grams-link-add]')) return;
            const index = 'new' + Date.now() + Math.floor(Math.random() * 100000), row = document.createElement('tr');
            const amount = document.createElement('input'); amount.type = 'number'; amount.min = '2'; amount.step = '2'; amount.className = 'cga-grams'; amount.name = `ctwpml_grams_links[${index}][grams]`; amount.setAttribute('aria-label', 'Gramas comprados');
            const product = document.createElement('select'); product.className = 'wc-product-search cga-product'; product.name = `ctwpml_grams_links[${index}][product]`; product.dataset.placeholder = 'Pesquisar por nome, ID ou SKU'; product.dataset.action = 'woocommerce_json_search_products'; product.dataset.allow_clear = 'true'; product.setAttribute('aria-label', 'Produto existente');
            const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'button'; remove.dataset.gramsRemove = ''; remove.textContent = 'Remover linha';
            [amount, product, remove].forEach(control => { const td = document.createElement('td'); td.append(control); row.append(td); });
            root.querySelector('[data-grams-links]').append(row); $(document.body).trigger('wc-enhanced-select-init'); amount.focus();
        });
        preview();
    }
    $(init);
})(jQuery);
