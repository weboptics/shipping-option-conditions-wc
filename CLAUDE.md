# Shipping Option Conditions for WooCommerce — Reference

## Plugin Header

| Field            | Value                                                        |
|------------------|--------------------------------------------------------------|
| Plugin Name      | Shipping Option Conditions for WooCommerce                   |
| Plugin URI       | https://github.com/weboptics/shipping-option-conditions-wc   |
| Version          | 1.2.3                                                        |
| Requires WP      | 5.8                                                          |
| Requires PHP     | 7.2                                                          |
| Author           | WebOptics (https://weboptics.co/)                            |
| License          | GPL v2 or later                                              |
| Text Domain      | shipping-option-conditions-wc                                |
| Requires Plugin  | woocommerce                                                  |

Plugin slug (`shipping-option-conditions-wc`) contains "wc", a term WordPress.org now
restricts in *new* plugin slugs. This plugin is already live on WordPress.org under
this slug and is grandfathered in — do not rename it.

---

## File Tree

```
shipping-option-conditions-wc/
├── includes/
│   ├── class-hs-wcsh-init.php          # Core plugin class
│   ├── class-hs-wcsh-cs.php            # Custom WC_Shipping_Method
│   └── tables/
│       └── class-hs-wcsh-state-table.php  # WP_List_Table for admin UI
├── .github/workflows/master.yml        # GitHub Actions CI (SVN deploy on tag push)
├── .vscode/                            # Editor snippets & settings
├── .wordpress-org/                     # Plugin banner/icon/screenshots (synced to WP.org assets)
├── .distignore                         # Files excluded from the SVN/production build
├── changelog.txt
├── composer.json / composer.lock
├── package.json / package-lock.json
├── phpcs.xml.dist
├── readme.txt                          # WordPress.org plugin readme (parsed by WP.org — description, FAQ, changelog, Tested up to)
├── README.md                           # Short GitHub-facing pointer to readme.txt (excluded from SVN build)
└── shipping-option-conditions-wc.php   # Main plugin entry point
```

---

## Constants (defined in main file)

| Constant              | Value                          |
|-----------------------|--------------------------------|
| `HS_WCSH_PLUGIN_FILE` | Absolute path to main plugin file |
| `HS_WCSH_PLUGIN_DIR`  | Absolute path to plugin folder |
| `HS_WCSH_PLUGIN_URL`  | URL to plugin folder           |

No version constant is defined; the version lives only in the plugin header comment
(and should be kept in sync with `readme.txt`'s `Stable tag` and the `@package` docblocks).

---

## Classes

### `HS_WCSH_Init` — [includes/class-hs-wcsh-init.php](includes/class-hs-wcsh-init.php)

Core class. Instantiated via `hs_wcsh_run()` on `plugins_loaded`. File has an `ABSPATH` guard.

| Method | Description |
|--------|-------------|
| `__construct()` | Registers all hooks. Bails early if WooCommerce is not active. |
| `add_shipping_section($sections)` | Appends "Conditional Shipping" entry to WooCommerce → Settings → Shipping sections. |
| `add_shipping_section_settings($settings, $current_section)` | Renders zone-tab navigation + state table for the Conditional Shipping admin page. |
| `hide_shipping_when_free_is_available($rates)` | Filters `woocommerce_package_rates` (priority 100): removes non-free methods when a free-shipping method with `woo_show_hide` enabled is present. Respects `woo_show_hide_override` on individual methods. |
| `hide_shipping_by_cart_total($rates)` | Filters `woocommerce_package_rates` (priority 101): for rates whose method settings have `condition === 'cart_total'`, hides the rate if the cart subtotal is below `woo_cart_min_total` or above `woo_cart_max_total`. |
| `hide_shipping_by_product_category($rates)` | Filters `woocommerce_package_rates` (priority 102): for rates whose method settings have `condition === 'product_category'`, hides/shows the rate based on `woo_category_condition` (`show_if_in_cart` / `hide_if_in_cart`) matched against `woo_categories` vs. the cart's product category IDs. |
| `shipping_instance_form_add_extra_fields_free($settings)` | Adds "Show / Hide" checkbox to Free Shipping method settings. |
| `shipping_instance_form_add_extra_fields_others($settings)` | Adds "Show / Hide - Override" checkbox to all other shipping method settings. Always registered last so this field renders at the bottom of the modal. |
| `shipping_instance_form_add_condition_type_field($settings)` | Adds/extends the single `condition` select field ("No condition" / "Cart Total" / "Product Category"). If the method already defines its own `condition` field (e.g. `HS_WCSH_CS`'s "By State/County"), merges these options into it instead of adding a duplicate field. |
| `shipping_instance_form_add_cart_total_fields($settings)` | Adds `woo_cart_min_total` / `woo_cart_max_total` price fields, tagged with `woo-conditional-field woo-condition-group-cart_total` so JS only reveals them when `condition === 'cart_total'`. |
| `shipping_instance_form_add_category_fields($settings)` | Adds `woo_category_condition` (select) and `woo_categories` (select2 multiselect of product categories), tagged `woo-condition-group-product_category`. |
| `shipping_instance_form_fields_filters()` | On `woocommerce_init`: attaches the field filters above to every registered shipping method's `woocommerce_shipping_instance_form_fields_{id}` hook — condition + condition-specific fields first, Show/Hide(-Override) always last. |
| `custom_plugin_activation_notice()` | `admin_notices`: shows a warning if WooCommerce is missing. |
| `custom_admin_footer()` | `admin_footer`: injects inline CSS + jQuery. CSS hides any `fieldset`/`label` pair carrying `.woo-conditional-field` by default (WooCommerce strips the Settings API's `<table>`/`<tr>` markup in the shipping-method modal, flattening rows into plain `label`+`fieldset` siblings, so hiding must target those, not `<tr>`). JS (`hswcshSyncConditionFields`) shows only the fieldset/label pair matching the selected `condition` value, re-run on page load, on `wc_backbone_modal_loaded` (every modal reopen), and on the condition select's `change`. Also re-triggers `wc-enhanced-select-init` on modal load so the Product Categories multiselect gets select2-enhanced (WooCommerce only auto-inits select2 on initial page load, not for AJAX-injected modal content). Also binds billing/shipping city change → `update_checkout`. |
| `custom_wp_footer()` | `wp_footer`: injects empty `<style>` block (placeholder). |
| `save_plugin_woocommerce_tab_data()` | Verifies the `woocommerce-settings` nonce (`check_admin_referer`), then iterates posted `zone_data` and calls `update_option()` for each state cost. |
| `handle_save_for_custom_shipping_tab()` | Handles form POST on `woocommerce_settings_save_shipping` for the conditional section. |
| `recursive_sanitize_text_field($array)` | Recursively sanitizes nested arrays before saving. |

---

### `HS_WCSH_CS` — [includes/class-hs-wcsh-cs.php](includes/class-hs-wcsh-cs.php)

Custom shipping method. Extends `WC_Shipping_Method`. File has an `ABSPATH` guard.
Declares `$description`, `$condition`, `$city_name_weight_fallback` as real class
properties (PHP 8.2+ deprecates undeclared dynamic properties).

| Property / Method | Value / Description |
|-------------------|---------------------|
| `$id` | `'conditional_shipping_class'` |
| Supports | `'shipping-zones'`, `'instance-settings-modal'` |
| `__construct($instance_id)` | Sets up method ID, title, supports array. |
| `init()` | Calls `init_form_fields()` and `init_settings()`, registers save action. |
| `init_form_fields()` | Defines `title` (text), `condition` (select — "By State/County", plus "Cart Total"/"Product Category" merged in by `HS_WCSH_Init::shipping_instance_form_add_condition_type_field()`), and `cost` (price — used by rates added under any condition other than "By State/County"; tagged `woo-condition-group-cart_total woo-condition-group-product_category` so it's only revealed for those). |
| `calculate_shipping($package)` | If `condition === 'state_county'`: gets shipping zone for package → extracts destination state → reads cost from `conditional_shipping_option_[zone_id]_[state]` option → adds rate. Otherwise (`cart_total`, `product_category`, or unset): adds a rate using the `cost` option so `HS_WCSH_Init`'s `woocommerce_package_rates` filters have something to show/hide. |

---

### `HS_WCSH_State_Table` — [includes/tables/class-hs-wcsh-state-table.php](includes/tables/class-hs-wcsh-state-table.php)

Admin list table. Extends `WP_List_Table`. File has an `ABSPATH` guard.

| Method | Description |
|--------|-------------|
| `__construct($zone_id)` | Stores zone ID, sets up parent table args. |
| `prepare_items()` | Paginates at 10 items/page. Calls `get_shipping_zones()` to populate `$this->items`. |
| `get_shipping_zones()` | Reads zone locations → maps state codes to names via WooCommerce → fetches saved costs from DB → returns rows with HTML `<input>` for amount (value/name attributes escaped with `esc_attr()`/`esc_html()`). |
| `get_columns()` | Returns three columns: Zone Name (state code), Zone Code (state name + country), Zone Amount (cost input). |
| `column_default($item, $column)` | Returns the cell value for the three known columns; returns `''` for anything else (no debug/`print_r` fallback). |
| `get_states_by_country_codes($codes)` | Merges WooCommerce state lists for given country codes, prefixed with country code. |

---

## Database / Options

No custom DB tables. All data is stored as WordPress options.

| Option Key Pattern | Content |
|--------------------|---------|
| `conditional_shipping_option_{ZONE_ID}_{STATE_CODE}` | Shipping cost (string, e.g. `"10.99"`). Empty = free. Used only when a method's `condition === 'state_county'`. |
| `woocommerce_{METHOD_ID}_{INSTANCE_ID}_settings` | WC method settings array. Common keys added by this plugin: `woo_show_hide` (Free Shipping only), `woo_show_hide_override` (all other methods), `condition` (`''` / `'state_county'` [`HS_WCSH_CS` only] / `'cart_total'` / `'product_category'`), `woo_cart_min_total`, `woo_cart_max_total`, `woo_category_condition` (`''` / `'show_if_in_cart'` / `'hide_if_in_cart'`), `woo_categories` (array of `product_cat` term IDs), and on `HS_WCSH_CS` specifically, `cost`. |

---

## Hooks

### Actions

| Hook | Priority | Callback | Purpose |
|------|----------|----------|---------|
| `plugins_loaded` | default | `hs_wcsh_run()` | Bootstrap plugin |
| `woocommerce_shipping_init` | default | loads `HS_WCSH_CS` | Register custom method class |
| `woocommerce_init` | default | `shipping_instance_form_fields_filters()` | Attach per-method form-field filters |
| `woocommerce_settings_save_shipping` | default | `handle_save_for_custom_shipping_tab()` | Save state costs on settings POST |
| `woocommerce_update_options_shipping_conditional_shipping_class` | default | `init_settings()` | Save method-level options |
| `admin_notices` | default | `custom_plugin_activation_notice()` | WooCommerce missing warning |
| `admin_footer` | default | `custom_admin_footer()` | Inline CSS + JS in admin |
| `wp_footer` | default | `custom_wp_footer()` | Placeholder style on frontend |

### Filters

| Hook | Priority | Callback | Purpose |
|------|----------|----------|---------|
| `woocommerce_get_sections_shipping` | default | `add_shipping_section()` | Add "Conditional Shipping" tab |
| `woocommerce_get_settings_shipping` | default | `add_shipping_section_settings()` | Render zone/state table |
| `woocommerce_package_rates` | 100 | `hide_shipping_when_free_is_available()` | Hide non-free rates |
| `woocommerce_package_rates` | 101 | `hide_shipping_by_cart_total()` | Hide rates outside their configured cart-total range |
| `woocommerce_package_rates` | 102 | `hide_shipping_by_product_category()` | Hide/show rates based on product categories in the cart |
| `woocommerce_shipping_methods` | default | adds `HS_WCSH_CS` | Register custom shipping method |
| `woocommerce_shipping_instance_form_fields_{METHOD_ID}` | default | `shipping_instance_form_add_condition_type_field()`, `shipping_instance_form_add_cart_total_fields()`, `shipping_instance_form_add_category_fields()`, then `shipping_instance_form_add_extra_fields_free()` (Free Shipping) or `shipping_instance_form_add_extra_fields_others()` (all other methods) | Build each method's settings fields, in that order, per-method, dynamically via `shipping_instance_form_fields_filters()` |

---

## Admin UI

**Location:** WooCommerce → Settings → Shipping → Conditional Shipping (zone/state table), plus every shipping method's own instance-settings modal (Condition + condition-specific fields + Show/Hide).

- **Zone tabs:** one tab per WooCommerce shipping zone, identified by `custom_tab=zone-{ZONE_ID}` URL param.
- **State table:** 10 rows per page; columns — state code, state name + country, cost input.
- **Form fields:** `zone_data[{ZONE_ID}][{STATE_CODE}]` posted on save.
- **Shipping method settings modal**, field order (same for every method type):
  1. Title (and, on `HS_WCSH_CS`, the merged Condition select).
  2. Condition-specific fields, shown/hidden by JS based on the Condition value: Cost (`HS_WCSH_CS` only), Min/Max Cart Total, Product Category Condition + Product Categories multiselect.
  3. Show / Hide (Free Shipping) or Show / Hide - Override (all other methods) — always rendered last.
- WooCommerce's shipping-method modal strips the Settings API's `<table>`/`<tr>` wrapper and flattens each field's `<label>` + `<fieldset>` into plain siblings — any future field-visibility JS/CSS must target `label`/`fieldset`, not `<tr>`.
- WooCommerce only auto-initializes select2 (`wc-enhanced-select-init`) on the original page load, not for content injected into the modal via AJAX — `custom_admin_footer()` re-triggers it on `wc_backbone_modal_loaded`.

---

## No REST API

No REST endpoints are registered. All data flows through standard WP admin forms.

---

## Key Interactions / Logic Flow

1. **Admin saves state costs** → `handle_save_for_custom_shipping_tab()` → `save_plugin_woocommerce_tab_data()` (nonce-verified) → `update_option('conditional_shipping_option_{zone}_{state}', cost)`.
2. **Admin picks a Condition** on a shipping method instance → reveals only that condition's fields in the modal (JS) → on save, WooCommerce persists them into that instance's `..._settings` option under the `condition` key (and `cost`/`woo_cart_min_total`/`woo_cart_max_total`/`woo_category_condition`/`woo_categories` as relevant).
3. **Customer at checkout** → `woocommerce_package_rates` filter chain fires in order: `hide_shipping_when_free_is_available()` (100) → `hide_shipping_by_cart_total()` (101) → `hide_shipping_by_product_category()` (102). Each inspects the rate's method settings and removes ineligible rates.
4. **`HS_WCSH_CS::calculate_shipping()`** → if `condition === 'state_county'`, determines destination zone, looks up the per-state cost option, and adds that rate; otherwise adds a rate using `cost` so the cart-total/category filters above have something to act on.
5. **City field change (frontend/checkout)** → jQuery triggers WC checkout update so rates recalculate dynamically.

---

## WordPress.org / Plugin Check Notes

- `readme.txt` (not `README.md`) is what WordPress.org parses for the public plugin page — description, FAQ, screenshots list, and the `Tested up to`/`Stable tag` compatibility fields. Keep its `Tested up to` current; `README.md` is just a short GitHub-facing pointer, excluded from the SVN build via `.distignore`.
- `.distignore` excludes dev-only files (`.git`, `.github`, `.vscode`, node/composer/PHPCS config, `CLAUDE.md`, `ROADMAP.md`, `README.md`, `.DS_Store`) from the production/SVN build — Plugin Check warnings about those files existing in the repo are not actionable, since they never ship.
- The plugin slug containing "wc" is a Plugin Check warning that does not apply here — this plugin is already live on WordPress.org under this slug (grandfathered); do not rename it.
- All three `includes/*.php` files have an `ABSPATH` guard (`if ( ! defined( 'ABSPATH' ) ) exit;`) — keep this in any new file added under `includes/`.
