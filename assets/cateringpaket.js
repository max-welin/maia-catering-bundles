/* Cateringpaket – step form on the product page (ACF-driven) */
(function () {
  const CFG = window.CateringpaketConfig || {};
  const PRICE = Number(CFG.price) || 0;
  const MIN = Math.max(1, parseInt(CFG.min, 10) || 1);
  const GROUPS = Array.isArray(CFG.groups) ? CFG.groups : [];
  const fmt = new Intl.NumberFormat("sv-SE", {
    style: "currency",
    currency: "SEK",
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  });

  const ICON_INFO =
    '<svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor"/><line x1="12" y1="16" x2="12" y2="12" stroke="#fff" stroke-width="2" stroke-linecap="round"/><line x1="12" y1="8" x2="12.01" y2="8" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>';
  const ICON_CHEVRON =
    '<svg class="up-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';

  const STORE_KEY = "cateringpaket_" + location.pathname;

  const esc = (s) =>
    String(s).replace(
      /[&<>"']/g,
      (c) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[c],
    );
  const num = (v) => parseInt(v, 10) || 0;

  function setValue(input, value) {
    input.value = value;
    input.dispatchEvent(new Event("input", { bubbles: true }));
    input.dispatchEvent(new Event("change", { bubbles: true }));
  }

  function init() {
    if (!GROUPS.length) return;

    const form = document.querySelector("form.cart");
    if (!form || form.querySelector(".up-package")) return;
    const qtyInput = form.querySelector('input.qty, input[name="quantity"]');
    if (!qtyInput) return;
    const button = form.querySelector(
      '.single_add_to_cart_button, button[type="submit"]',
    );

    // Build internal state from ACF groups
    const groups = GROUPS.map((g) => ({
      title: g.title,
      cartTitle: g.cartTitle || g.title,
      items: g.items.map((it) => ({
        name: it.name,
        ingredients: it.ingredients || "",
        allergens: it.allergens || "",
        value: 0,
      })),
    }));

    // Build the UI
    const ui = document.createElement("div");
    ui.className = "up-package";
    let html =
      '<section class="up-step">' +
      '<div class="up-head"><span class="up-num">1</span><label for="up-people" class="up-title">Hur många är ni?</label></div>' +
      '<div class="up-row">' +
      '<input id="up-people" class="up-input" type="number" min="' +
      MIN +
      '" step="1" inputmode="numeric">' +
      '<span class="up-muted">Minst ' +
      MIN +
      " personer</span>" +
      "</div>" +
      "</section>";

    let step = 2;
    groups.forEach((g, gi) => {
      html +=
        '<section class="up-step">' +
        '<div class="up-head"><span class="up-num">' +
        step++ +
        '</span><h3 class="up-title">' +
        esc(g.title) +
        '</h3><span class="up-badge" data-badge="' +
        gi +
        '" aria-live="polite"></span></div>' +
        '<div class="up-grid">' +
        g.items
          .map(
            (it, ii) =>
              '<div class="up-card' +
              (it.ingredients || it.allergens ? " up-card--expandable" : "") +
              '" data-card="' +
              gi +
              "-" +
              ii +
              '">' +
              '<div class="up-card-info">' +
              '<div class="up-card-head">' +
              '<span class="up-name">' +
              esc(it.name) +
              "</span>" +
              (it.ingredients || it.allergens
                ? '<button type="button" class="up-toggle" aria-expanded="false" aria-label="Visa innehåll för ' +
                  esc(it.name) +
                  '">' +
                  ICON_CHEVRON +
                  "</button>"
                : "") +
              "</div>" +
              ((it.ingredients || it.allergens)
                ? '<div class="up-details">' +
                  '<div class="up-details-inner">' +
                  (it.ingredients
                    ? '<ul class="up-ingredients">' +
                      it.ingredients
                        .split(/[\n,]/)
                        .map((s) => s.trim())
                        .filter(Boolean)
                        .map((s) => "<li>" + esc(s) + "</li>")
                        .join("") +
                      "</ul>"
                    : "") +
                  (it.allergens
                    ? '<p class="up-allergens-line" title="Allergener">' + ICON_INFO + " " + esc(it.allergens) + "</p>"
                    : "") +
                  "</div></div>"
                : "") +
              "</div>" +
              '<input type="number" class="up-count" value="0" min="0" step="1" autocomplete="off" data-g="' +
              gi +
              '" data-i="' +
              ii +
              '" aria-label="Antal ' +
              esc(it.name) +
              '">' +
              "</div>",
          )
          .join("") +
        "</div></section>";
    });

    html +=
      '<div class="up-summary">' +
      '<span>Totalt <span class="up-sum" data-sum></span> inkl. moms</span>' +
      "</div>";
    ui.innerHTML = html;

    // Hide quantity and heading, show our UI
    const qtyWrap = qtyInput.closest(".quantity") || qtyInput;
    qtyWrap.classList.add("up-hidden");
    form.classList.add("up-js");
    if (button) button.insertAdjacentElement("beforebegin", ui);
    else form.appendChild(ui);

    // Split layout
    let parts = [ui];
    const target = document.querySelector(".cateringpaket-full");
    let proxy = null;
    if (target) {
      const full = document.createElement("div");
      full.className = "up-package up-package--full";
      [...ui.children].forEach((el) => full.appendChild(el));
      if (button) {
        proxy = document.createElement("button");
        proxy.type = "button";
        proxy.className = "up-submit";
        proxy.textContent = (
          button.tagName === "INPUT" ? button.value : button.textContent
        ).trim();
        proxy.addEventListener("click", () => {
          if (!button.disabled) button.click();
        });
        const footer = document.createElement("div");
        footer.className = "up-footer";
        const summary = full.querySelector(".up-summary");
        full.insertBefore(footer, summary);
        footer.appendChild(summary);
        footer.appendChild(proxy);
        button.classList.add("up-hidden");
        qtyWrap.classList.add("up-hidden");
      }
      target.appendChild(full);
      ui.remove();
      parts = [full];
    }
    const q = (sel) => {
      for (const p of parts) {
        const el = p.querySelector(sel);
        if (el) return el;
      }
      return null;
    };

    // Kept up to date on every change (not only on submit), so themes that add to the
    // cart via AJAX and serialize the form on click still send the selection.
    const hidden = document.createElement("input");
    hidden.type = "hidden";
    hidden.name = "_cateringpaket_groups";
    form.appendChild(hidden);
    const serialize = () =>
      JSON.stringify(
        groups.map((g) => ({
          title: g.cartTitle,
          items: g.items
            .filter((it) => it.value > 0)
            .map((it) => ({ name: it.name, qty: it.value })),
        })),
      );

    const peopleInput = q("#up-people");
    const people = () => Math.max(MIN, num(qtyInput.value));

    function setPeople(n) {
      setValue(qtyInput, Math.max(MIN, n));
      update();
    }

    function update() {
      const total = people();
      if (document.activeElement !== peopleInput) peopleInput.value = total;
      q("[data-sum]").textContent = fmt.format(total * PRICE);

      let allOk = true;
      groups.forEach((g, gi) => {
        const sum = g.items.reduce((s, it) => s + it.value, 0);
        const left = total - sum;
        const badge = q('[data-badge="' + gi + '"]');
        if (left > 0) {
          badge.textContent =
            sum + " av " + total + " valda \u00b7 " + left + " kvar";
          badge.className = "up-badge up-badge--remaining";
          allOk = false;
        } else if (left < 0) {
          badge.textContent =
            sum + " av " + total + " valda \u00b7 ta bort " + -left;
          badge.className = "up-badge up-badge--over";
          allOk = false;
        } else {
          badge.textContent = sum + " av " + total + " valda";
          badge.className = "up-badge up-badge--done";
        }
        g.items.forEach((it, ii) => {
          const c = it.value;
          const countEl = q('[data-card="' + gi + "-" + ii + '"] .up-count');
          if (document.activeElement !== countEl) countEl.value = c;
          countEl.max = c + Math.max(0, left);
        });
      });
      hidden.value = serialize();
      [button, proxy].forEach((btn) => {
        if (!btn) return;
        btn.disabled = !allOk;
        btn.setAttribute("aria-disabled", String(!allOk));
      });
    }

    const countItem = (el) =>
      groups[num(el.dataset.g)].items[num(el.dataset.i)];
    const onCountInput = (e) => {
      const el = e.target;
      if (!el.classList.contains("up-count")) return;
      const digits = el.value.replace(/\D/g, "");
      if (digits !== el.value) el.value = digits;
      countItem(el).value = num(digits);
      update();
    };
    const onCountChange = (e) => {
      if (e.target.classList.contains("up-count"))
        e.target.value = countItem(e.target).value;
    };
    const onCountFocus = (e) => {
      if (e.target.classList.contains("up-count")) e.target.select();
    };
    const onCountKey = (e) => {
      if (e.key === "Enter" && e.target.classList.contains("up-count")) {
        e.preventDefault();
        e.target.blur();
      }
    };

    parts.forEach((p) => {
      p.addEventListener("input", onCountInput);
      p.addEventListener("change", onCountChange);
      p.addEventListener("focusin", onCountFocus);
      p.addEventListener("keydown", onCountKey);
      p.addEventListener("click", (e) => {
        // The whole card toggles the content, except the count input.
        const card = e.target.closest(".up-card--expandable");
        if (!card || e.target.closest(".up-count")) return;
        const btn = card.querySelector(".up-toggle");
        const details = card.querySelector(".up-details");
        const isOpen = details.classList.toggle("is-open");
        card.classList.toggle("is-open", isOpen);
        btn.setAttribute("aria-expanded", String(isOpen));
      });
    });

    peopleInput.addEventListener("input", () => {
      const v = num(peopleInput.value);
      if (v >= MIN) setPeople(v);
    });
    peopleInput.addEventListener("change", () => {
      setPeople(num(peopleInput.value));
      peopleInput.value = people();
    });

    form.addEventListener("submit", (e) => {
      if (button && button.disabled) {
        e.preventDefault();
        return;
      }
      hidden.value = serialize();
      try {
        const state = {
          people: qtyInput.value,
          options: groups.map((g) => g.items.map((it) => it.value)),
        };
        sessionStorage.setItem(STORE_KEY, JSON.stringify(state));
      } catch (ex) {
        /* quota or private mode */
      }
    });

    // Restore state after a validation error
    if (
      document.querySelector(
        ".woocommerce-error, .wc-block-components-notice-banner.is-error",
      )
    ) {
      try {
        const raw = sessionStorage.getItem(STORE_KEY);
        if (raw) {
          const state = JSON.parse(raw);
          if (state.people)
            setValue(qtyInput, Math.max(MIN, num(state.people)));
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
      } catch (ex) {
        /* corrupt or missing */
      }
    }
    try {
      sessionStorage.removeItem(STORE_KEY);
    } catch (ex) {}

    update();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
