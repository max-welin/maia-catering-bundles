/* Cateringpaket – step form on the product page */
(function () {
    const CFG = window.CateringpaketConfig || {};
    const PRICE = Number(CFG.price) || 0;
    const MIN = Math.max(1, parseInt(CFG.min, 10) || 1);
    const fmt = new Intl.NumberFormat('sv-SE', { style: 'currency', currency: 'SEK', minimumFractionDigits: 0, maximumFractionDigits: 2 });
    const SKIP = ['hidden', 'submit', 'button', 'checkbox', 'radio'];

    const ICON_MINUS = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>';
    const ICON_PLUS  = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg>';

    const STORE_KEY = 'cateringpaket_' + location.pathname;

    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = v => parseInt(v, 10) || 0;

    function fieldInputs(form, qty) {
        return [...form.querySelectorAll('input')].filter(i => i !== qty && !SKIP.includes(i.type) && !i.closest('.up-package'));
    }

    function labelText(input) {
        let t = '';
        if (input.id) {
            const l = document.querySelector('label[for="' + CSS.escape(input.id) + '"]');
            if (l) t = l.textContent;
        }
        if (!t && input.closest('label')) t = input.closest('label').textContent;
        let el = input.parentElement;
        for (let i = 0; !t && i < 4 && el; i++) {
            const l = el.querySelector('label');
            if (l) t = l.textContent;
            el = el.parentElement;
        }
        if (!t) t = input.getAttribute('aria-label') || input.placeholder || input.name || '';
        return t.replace(/\*/g, '').replace(/\s+/g, ' ').trim();
    }

    // Reads the fields in the order they appear in Product input fields.
    // A Paragraph field (no input) starts a new group and becomes its heading,
    // the Number fields below it become the group's options.
    function buildGroups(container, inputs, skip) {
        const groups = [];
        let current = null;
        const startGroup = raw => {
            const pipe = raw.indexOf('|');
            const title = pipe >= 0 ? raw.slice(0, pipe).trim() : raw;
            const cartTitle = pipe >= 0 ? raw.slice(pipe + 1).trim() : raw;
            current = { title, cartTitle, items: [] };
            groups.push(current);
        };
        (function walk(el) {
            [...el.children].forEach(child => {
                const inside = inputs.filter(i => child === i || child.contains(i));
                if (inside.length === 0) {
                    if (/^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT)$/.test(child.tagName) || skip(child)) return;
                    const text = child.textContent.replace(/\s+/g, ' ').trim();
                    if (text) startGroup(text);
                } else if (inside.length === 1) {
                    if (!current) startGroup('');
                    current.items.push({ input: inside[0], name: labelText(inside[0]) });
                } else {
                    walk(child);
                }
            });
        })(container);
        return groups.filter(g => g.items.length);
    }

    // Dispatch events so the add-ons plugin and the theme notice the change
    function setValue(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // Hide the original fields (they stay in the form and are submitted as usual)
    function hideOriginals(form, inputs, qtyInput, button) {
        const blocks = el => el.contains(qtyInput) || (button && el.contains(button));
        let box = inputs[0].parentElement;
        while (box && box !== form && !inputs.every(i => box.contains(i))) box = box.parentElement;
        if (box && box !== form && !blocks(box)) {
            box.classList.add('up-hidden');
        } else {
            inputs.forEach(input => {
                let w = input;
                while (w.parentElement && w.parentElement !== form && !blocks(w.parentElement)
                    && fieldInputs(form, qtyInput).filter(i => w.parentElement.contains(i)).length === 1) {
                    w = w.parentElement;
                }
                w.classList.add('up-hidden');
            });
        }
        const qtyWrap = qtyInput.closest('.quantity') || qtyInput;
        if (!button || !qtyWrap.contains(button)) qtyWrap.classList.add('up-hidden');
    }

    function init(attempt) {
        const forms = [...document.querySelectorAll('form.cart')];
        let form = null, qtyInput = null;
        for (const f of forms) {
            const q = f.querySelector('input.qty, input[name="quantity"]');
            if (fieldInputs(f, q).length) { form = f; qtyInput = q; break; }
        }
        if (!form) {
            if (attempt < 10) setTimeout(() => init(attempt + 1), 500);
            return;
        }
        if (!qtyInput || form.querySelector('.up-package')) return;

        const button = form.querySelector('.single_add_to_cart_button, button[type="submit"]');
        const inputs = fieldInputs(form, qtyInput);
        let container = inputs[0].parentElement;
        while (container && container !== form && !inputs.every(i => container.contains(i))) container = container.parentElement;
        const skip = el => el.contains(qtyInput) || (button && el.contains(button)) || el.classList.contains('package-qty-heading');
        const groups = buildGroups(container || form, inputs, skip);
        if (!groups.length) return;

        inputs.forEach(input => { input.min = 0; input.step = 1; });

        // Build the UI
        const ui = document.createElement('div');
        ui.className = 'up-package';
        let html =
            '<section class="up-step">' +
              '<div class="up-head"><span class="up-num">1</span><label for="up-people" class="up-title">Hur många är ni?</label></div>' +
              '<div class="up-row">' +
                '<div class="up-qty">' +
                  '<button type="button" class="up-qbtn" data-people="-1" aria-label="Färre personer">' + ICON_MINUS + '</button>' +
                  '<input id="up-people" type="number" min="' + MIN + '" step="1" inputmode="numeric">' +
                  '<button type="button" class="up-qbtn" data-people="1" aria-label="Fler personer">' + ICON_PLUS + '</button>' +
                '</div>' +
                '<span class="up-muted">Minst ' + MIN + ' personer</span>' +
              '</div>' +
            '</section>';

        let step = 2;
        groups.forEach((g, gi) => {
            if (!g.items.length) return;
            html += '<section class="up-step">' +
                '<div class="up-head"><span class="up-num">' + (step++) + '</span><h3 class="up-title">' + esc(g.title) + '</h3><span class="up-badge" data-badge="' + gi + '" aria-live="polite"></span></div>' +
                '<div class="up-grid">' +
                g.items.map((it, ii) =>
                    '<div class="up-card" data-card="' + gi + '-' + ii + '">' +
                      '<span class="up-name">' + esc(it.name) + '</span>' +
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

        hideOriginals(form, inputs, qtyInput, button);
        form.classList.add('up-js');
        if (button) button.insertAdjacentElement('beforebegin', ui);
        else form.appendChild(ui);

        // Split layout: if the page template has a .cateringpaket-full element, steps 2+,
        // the summary and a proxy add-to-cart button are moved there (full width below the
        // image). Step 1 stays in the form. The original button stays hidden in the form and
        // is clicked by the proxy, so the form submits exactly as before.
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
                full.appendChild(proxy);
                button.classList.add('up-hidden');
                (qtyInput.closest('.quantity') || qtyInput).classList.add('up-hidden');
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
            q('[data-calc]').textContent = total + ' personer × ' + fmt.format(PRICE);
            q('[data-sum]').textContent = fmt.format(total * PRICE);

            let allOk = true;
            groups.forEach((g, gi) => {
                if (!g.items.length) return;
                const sum = g.items.reduce((s, it) => s + num(it.input.value), 0);
                const left = total - sum;
                const badge = q('[data-badge="' + gi + '"]');
                if (left > 0) {
                    badge.textContent = sum + ' av ' + total + ' valda · ' + left + ' kvar';
                    badge.className = 'up-badge up-badge--remaining'; allOk = false;
                } else if (left < 0) {
                    badge.textContent = (-left) + ' för många – ta bort ' + (-left);
                    badge.className = 'up-badge up-badge--over'; allOk = false;
                } else {
                    badge.textContent = sum + ' av ' + total + ' valda';
                    badge.className = 'up-badge up-badge--done';
                }
                g.items.forEach((it, ii) => {
                    const c = num(it.input.value);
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
            const next = Math.max(0, num(it.input.value) + num(b.dataset.d));
            setValue(it.input, next === 0 ? '' : next);
            update();
        };
        // The count in each card is also a text field, so large amounts can be typed in.
        // Typing more than is left is allowed; the badge then shows "för många" and the
        // add-to-cart button stays disabled, same as with the buttons.
        const countItem = el => groups[num(el.dataset.g)].items[num(el.dataset.i)];
        const onCountInput = e => {
            const el = e.target;
            if (!el.classList.contains('up-count')) return;
            const digits = el.value.replace(/\D/g, '');
            if (digits !== el.value) el.value = digits;
            setValue(countItem(el).input, num(digits) || '');
            update();
        };
        const onCountChange = e => {
            if (e.target.classList.contains('up-count')) e.target.value = num(countItem(e.target).input.value);
        };
        const onCountFocus = e => {
            if (e.target.classList.contains('up-count')) e.target.select();
        };
        const onCountKey = e => {
            // Enter confirms the number instead of submitting the form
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
            // Pass group structure so the server can show grouped cart/order lines
            let gi = form.querySelector('input[name="_cateringpaket_groups"]');
            if (!gi) {
                gi = document.createElement('input');
                gi.type = 'hidden';
                gi.name = '_cateringpaket_groups';
                form.appendChild(gi);
            }
            gi.value = JSON.stringify(groups.map(g => ({
                title: g.cartTitle,
                fields: g.items.map(it => it.name),
                items: g.items.filter(it => num(it.input.value) > 0).map(it => ({
                    name: it.name,
                    qty: num(it.input.value)
                }))
            })));
            // Save state so it survives a server-side validation reload
            try {
                const state = {
                    people: qtyInput.value,
                    options: groups.map(g => g.items.map(it => it.input.value))
                };
                sessionStorage.setItem(STORE_KEY, JSON.stringify(state));
            } catch (ex) { /* quota or private mode */ }
        });

        // Restore state after a validation error (page reloaded with .woocommerce-error)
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
                                setValue(groups[gi].items[ii].input, v);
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
        document.addEventListener('DOMContentLoaded', () => init(1));
    } else {
        init(1);
    }
})();
