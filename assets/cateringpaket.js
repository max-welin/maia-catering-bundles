/* Cateringpaket – step form on the product page (ACF-driven) */
(function () {
    const CFG = window.CateringpaketConfig || {};
    const PRICE = Number(CFG.price) || 0;
    const MIN = Math.max(1, parseInt(CFG.min, 10) || 1);
    const GROUPS = Array.isArray(CFG.groups) ? CFG.groups : [];
    const fmt = new Intl.NumberFormat('sv-SE', { style: 'currency', currency: 'SEK', minimumFractionDigits: 0, maximumFractionDigits: 2 });

    const ICON_MINUS = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>';
    const ICON_PLUS  = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg>';
    const ICON_UP    = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 15l-6-6-6 6"/></svg>';
    const ICON_DOWN  = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
    const ICON_INFO  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>';

    const STORE_KEY = 'cateringpaket_' + location.pathname;

    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = v => parseInt(v, 10) || 0;

    function setValue(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function init() {
        if (!GROUPS.length) return;

        const form = document.querySelector('form.cart');
        if (!form || form.querySelector('.up-package')) return;
        const qtyInput = form.querySelector('input.qty, input[name="quantity"]');
        if (!qtyInput) return;
        const button = form.querySelector('.single_add_to_cart_button, button[type="submit"]');

        // Build internal state from ACF groups
        const groups = GROUPS.map(g => ({
            title: g.title,
            cartTitle: g.cartTitle || g.title,
            items: g.items.map(it => ({
                name: it.name,
                allergens: it.allergens || '',
                value: 0
            }))
        }));

        // Build the UI
        const ui = document.createElement('div');
        ui.className = 'up-package';
        let html =
            '<section class="up-step">' +
              '<div class="up-head"><span class="up-num">1</span><label for="up-people" class="up-title">Hur många är ni?</label></div>' +
              '<div class="up-row">' +
                '<div class="up-qty">' +
                  '<input id="up-people" type="number" min="' + MIN + '" step="1" inputmode="numeric">' +
                  '<div class="up-arrows">' +
                    '<button type="button" class="up-arrow" data-people="1" aria-label="Fler personer">' + ICON_UP + '</button>' +
                    '<button type="button" class="up-arrow" data-people="-1" aria-label="Färre personer">' + ICON_DOWN + '</button>' +
                  '</div>' +
                '</div>' +
                '<span class="up-muted">Minst ' + MIN + ' personer</span>' +
              '</div>' +
            '</section>';

        let step = 2;
        groups.forEach((g, gi) => {
            html += '<section class="up-step">' +
                '<div class="up-head"><span class="up-num">' + (step++) + '</span><h3 class="up-title">' + esc(g.title) + '</h3><span class="up-badge" data-badge="' + gi + '" aria-live="polite"></span></div>' +
                '<div class="up-grid">' +
                g.items.map((it, ii) =>
                    '<div class="up-card" data-card="' + gi + '-' + ii + '">' +
                      '<div class="up-card-info">' +
                        '<span class="up-name">' + esc(it.name) + '</span>' +
                        (it.allergens ? '<span class="up-allergens">' + ICON_INFO + ' ' + esc(it.allergens) + '</span>' : '') +
                      '</div>' +
                      '<div class="up-stepper">' +
                        '<button type="button" class="up-btn" data-g="' + gi + '" data-i="' + ii + '" data-d="-1" aria-label="Ta bort en ' + esc(it.name) + '">' + ICON_MINUS + '</button>' +
                        '<input type="text" class="up-count" value="0" inputmode="numeric" pattern="[0-9]*" autocomplete="off" data-g="' + gi + '" data-i="' + ii + '" aria-label="Antal ' + esc(it.name) + '">' +
                        '<button type="button" class="up-btn" data-g="' + gi + '" data-i="' + ii + '" data-d="1" aria-label="Lägg till en ' + esc(it.name) + '">' + ICON_PLUS + '</button>' +
                      '</div>' +
                    '</div>'
                ).join('') +
                '</div></section>';
        });

        html += '<div class="up-summary">' +
                  '<span class="up-muted" data-calc></span>' +
                  '<span>Totalt <span class="up-sum" data-sum></span> inkl. moms</span>' +
                '</div>';
        ui.innerHTML = html;

        // Hide quantity and heading, show our UI
        const qtyWrap = qtyInput.closest('.quantity') || qtyInput;
        qtyWrap.classList.add('up-hidden');
        form.classList.add('up-js');
        if (button) button.insertAdjacentElement('beforebegin', ui);
        else form.appendChild(ui);

        // Split layout
        const parts = [ui];
        const target = document.querySelector('.cateringpaket-full');
        let proxy = null;
        if (target) {
            const full = document.createElement('div');
            full.className = 'up-package up-package--full';
            [...ui.children].slice(1).forEach(el => full.appendChild(el));
            if (button) {
                proxy = document.createElement('button');
                proxy.type = 'button';
                proxy.className = 'up-submit';
                proxy.textContent = (button.tagName === 'INPUT' ? button.value : button.textContent).trim();
                proxy.addEventListener('click', () => { if (!button.disabled) button.click(); });
                const footer = document.createElement('div');
                footer.className = 'up-footer';
                const summary = full.querySelector('.up-summary');
                full.insertBefore(footer, summary);
                footer.appendChild(summary);
                footer.appendChild(proxy);
                button.classList.add('up-hidden');
                qtyWrap.classList.add('up-hidden');
            }
            target.appendChild(full);
            ui.classList.add('up-package--split');
            parts.push(full);
        }
        const q = sel => {
            for (const p of parts) {
                const el = p.querySelector(sel);
                if (el) return el;
            }
            return null;
        };

        const peopleInput = ui.querySelector('#up-people');
        const people = () => Math.max(MIN, num(qtyInput.value));

        function setPeople(n) {
            setValue(qtyInput, Math.max(MIN, n));
            update();
        }

        function update() {
            const total = people();
            if (document.activeElement !== peopleInput) peopleInput.value = total;
            q('[data-people="-1"]').disabled = total <= MIN;
            q('[data-calc]').textContent = total + ' personer \u00d7 ' + fmt.format(PRICE);
            q('[data-sum]').textContent = fmt.format(total * PRICE);

            let allOk = true;
            groups.forEach((g, gi) => {
                const sum = g.items.reduce((s, it) => s + it.value, 0);
                const left = total - sum;
                const badge = q('[data-badge="' + gi + '"]');
                if (left > 0) {
                    badge.textContent = sum + ' av ' + total + ' valda \u00b7 ' + left + ' kvar';
                    badge.className = 'up-badge up-badge--remaining'; allOk = false;
                } else if (left < 0) {
                    badge.textContent = (-left) + ' f\u00f6r m\u00e5nga \u2013 ta bort ' + (-left);
                    badge.className = 'up-badge up-badge--over'; allOk = false;
                } else {
                    badge.textContent = sum + ' av ' + total + ' valda';
                    badge.className = 'up-badge up-badge--done';
                }
                g.items.forEach((it, ii) => {
                    const c = it.value;
                    const card = q('[data-card="' + gi + '-' + ii + '"]');
                    card.classList.toggle('is-active', c > 0);
                    const countEl = card.querySelector('.up-count');
                    if (document.activeElement !== countEl) countEl.value = c;
                    card.querySelector('[data-d="-1"]').disabled = c === 0;
                    card.querySelector('[data-d="1"]').disabled = left <= 0;
                });
            });
            [button, proxy].forEach(btn => {
                if (!btn) return;
                btn.disabled = !allOk;
                btn.setAttribute('aria-disabled', String(!allOk));
            });
        }

        const onClick = e => {
            const pb = e.target.closest('[data-people]');
            if (pb) { setPeople(people() + num(pb.dataset.people)); return; }
            const b = e.target.closest('.up-btn');
            if (!b || b.disabled) return;
            const it = groups[num(b.dataset.g)].items[num(b.dataset.i)];
            it.value = Math.max(0, it.value + num(b.dataset.d));
            update();
        };
        const countItem = el => groups[num(el.dataset.g)].items[num(el.dataset.i)];
        const onCountInput = e => {
            const el = e.target;
            if (!el.classList.contains('up-count')) return;
            const digits = el.value.replace(/\D/g, '');
            if (digits !== el.value) el.value = digits;
            countItem(el).value = num(digits);
            update();
        };
        const onCountChange = e => {
            if (e.target.classList.contains('up-count')) e.target.value = countItem(e.target).value;
        };
        const onCountFocus = e => {
            if (e.target.classList.contains('up-count')) e.target.select();
        };
        const onCountKey = e => {
            if (e.key === 'Enter' && e.target.classList.contains('up-count')) {
                e.preventDefault();
                e.target.blur();
            }
        };

        parts.forEach(p => {
            p.addEventListener('click', onClick);
            p.addEventListener('input', onCountInput);
            p.addEventListener('change', onCountChange);
            p.addEventListener('focusin', onCountFocus);
            p.addEventListener('keydown', onCountKey);
        });

        peopleInput.addEventListener('input', () => {
            const v = num(peopleInput.value);
            if (v >= MIN) setPeople(v);
        });
        peopleInput.addEventListener('change', () => {
            setPeople(num(peopleInput.value));
            peopleInput.value = people();
        });

        form.addEventListener('submit', e => {
            if (button && button.disabled) { e.preventDefault(); return; }
            let gi = form.querySelector('input[name="_cateringpaket_groups"]');
            if (!gi) {
                gi = document.createElement('input');
                gi.type = 'hidden';
                gi.name = '_cateringpaket_groups';
                form.appendChild(gi);
            }
            gi.value = JSON.stringify(groups.map(g => ({
                title: g.cartTitle,
                items: g.items.filter(it => it.value > 0).map(it => ({
                    name: it.name,
                    qty: it.value
                }))
            })));
            try {
                const state = {
                    people: qtyInput.value,
                    options: groups.map(g => g.items.map(it => it.value))
                };
                sessionStorage.setItem(STORE_KEY, JSON.stringify(state));
            } catch (ex) { /* quota or private mode */ }
        });

        // Restore state after a validation error
        if (document.querySelector('.woocommerce-error')) {
            try {
                const raw = sessionStorage.getItem(STORE_KEY);
                if (raw) {
                    const state = JSON.parse(raw);
                    if (state.people) setValue(qtyInput, Math.max(MIN, num(state.people)));
                    if (state.options) {
                        state.options.forEach((vals, gi) => {
                            if (!groups[gi]) return;
                            vals.forEach((v, ii) => {
                                if (!groups[gi].items[ii]) return;
                                groups[gi].items[ii].value = num(v);
                            });
                        });
                    }
                }
            } catch (ex) { /* corrupt or missing */ }
        }
        try { sessionStorage.removeItem(STORE_KEY); } catch (ex) {}

        update();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
