# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

"Maia - Cateringpaket" is a single-file WooCommerce plugin (`cateringpaket.php`) plus two plain assets (`assets/cateringpaket.js`, `assets/cateringpaket.css`). It turns a WooCommerce product into a catering "package": the customer picks number of people (quantity = people, with a minimum), then distributes that number across choices in one or more groups using +/- steppers, and sees a running total. Each option can display allergen information.

There is no build step, package manager, linter config or test suite. JS is vanilla ES2015+ (no bundler, no jQuery); CSS is hand-written. To try changes, the plugin must run inside a WordPress + WooCommerce + ACF Pro site (requires WP 6.0+, PHP 7.4+, WC 7.0+). Quick syntax check: `php -l cateringpaket.php`.

Code (comments, identifiers, CSS classes) is in English, but all customer- and admin-facing text is **Swedish** and must stay Swedish. The `cateringpaket` slug (text domain, handles, function/constant prefix) and the stored ACF field names `_cateringpaket_enabled`/`_cateringpaket_min`/`_cateringpaket_groups` are kept as-is.

## Architecture

**Groups, options and allergens are stored in ACF Pro fields** registered programmatically via `acf/init`. The ACF field group "Cateringpaket" appears on all products and contains:
- `_cateringpaket_enabled` (true/false) — toggle
- `_cateringpaket_min` (number, default 10) — minimum people count
- `_cateringpaket_groups` (repeater) — each row has `group_name`, `group_cart_name`, and an `options` sub-repeater with `option_name` and `option_allergens`

1. **PHP (server side)**
   - Registers the ACF field group. `cateringpaket_min($product)` uses `get_field()` and returns 0 for non-package products, so every hook gates on it.
   - `cateringpaket_get_groups($product_id)` builds a JSON-ready array from the ACF repeater.
   - Enforces the minimum via `woocommerce_quantity_input_args` and `woocommerce_add_to_cart_validation`.
   - In product loops the button reads "Välj paket" and links to the product page (no AJAX add-to-cart), via the `woocommerce_product_add_to_cart_text/_url/_description` filters and `woocommerce_product_supports` → `ajax_add_to_cart` = false.
   - Rewrites price HTML on the product page to "X kr per person, inkl. moms", adds the `cateringpaket-product` body class.
   - Enqueues CSS/JS only on package product pages and injects `window.CateringpaketConfig = { price, min, groups }` inline before the script.
   - Adds `data-no-optimize` / `data-no-defer` / `data-cfasync` to the script tag so optimisation plugins don't defer/combine it. Declares HPOS compatibility (plugin never touches orders).

2. **JS (client side) — data-driven from CateringpaketConfig.groups**
   - Reads `CFG.groups` directly (no DOM scraping, no retry loop).
   - Builds internal state objects with `value` per option (not backed by hidden DOM inputs).
   - Renders step 1 with a compact quantity input (stacked ▲▼ arrows), and step 2+ with option cards showing name + allergens + stepper.
   - The people count writes to the real WooCommerce quantity input via `setValue()`.
   - The add-to-cart button is disabled until every group's selections sum exactly to the number of people.
   - On submit, group selections are serialized as a hidden `_cateringpaket_groups` JSON field.
   - **Split layout:** if the page template contains an element with class `cateringpaket-full` (added by hand in the Elementor single-product template, below the image + summary row), step 1 stays in the form and steps 2+, the summary and a proxy add-to-cart button are moved into that element. The proxy clicks the real (hidden) button, so submission is unchanged. Without the element everything stays in the form. Group cards there are 3/2/1 columns at desktop/tablet (≤1024px)/mobile (≤767px, Elementor's mobile breakpoint). The divider between step 1 and step 2 is the top border of the full-width part.

CSS uses many `!important` overrides deliberately to beat theme/Elementor button and input styles; classes are prefixed `up-`. The add-to-cart button uses `--up-blue` for its background colour.

Asset URLs are versioned with each file's `filemtime`, so cache busting is automatic. `CATERINGPAKET_VERSION` is only a fallback if the file can't be read.
