# German Localizations for WooCommerce

## End-to-End Plugin Architecture — Lean Build

**Plugin Slug:** `german-localizations`
**Prefix:** `grloc_`
**Target:** WordPress 6.9+ / WooCommerce 10.5+ / PHP 8.3+
**License:** Proprietary (internal, multi-store)
**Language:** English only — no translation files, no i18n layer

---

## 1. Core Design Principle: Nothing Extra

This plugin uses only what WooCommerce and WordPress already provide. No npm packages, no Composer runtime dependencies, no external JavaScript libraries, no translation layer, no bundled third-party PHP libraries. Every class loads through a single PSR-4 autoloader registered in the main plugin file. Every admin page uses native WooCommerce Settings API fields. Every frontend template uses standard WooCommerce template overrides. The result is a plugin that installs by uploading a single folder — no build step, no `composer install`, no `npm run build`.

**What we keep:** PHP classes, WooCommerce hooks, WordPress APIs, standard jQuery (already loaded by WooCommerce), and vanilla JavaScript where jQuery is unnecessary.

**What we remove compared to Germanized:** The entire `packages/` directory (no sub-packages), the `i18n/` directory (no translation files), all npm/webpack build tooling (no `package.json`, no `webpack.config.js`, no `node_modules`), Composer runtime dependencies (autoloader is self-contained), and all carrier/shipping integrations.

---

## 2. Technology Stack

| Layer | Technology | Why |
|---|---|---|
| Language | PHP 8.3+ | Current WooCommerce recommendation, typed properties, match expressions |
| CMS | WordPress 6.9+ | Latest stable with full Block Editor support |
| Commerce | WooCommerce 10.5+ | HPOS default, Block Checkout stable, Store API mature |
| Database | MySQL 8.0+ / MariaDB 10.6+ | WordPress requirement |
| Frontend JS | Vanilla JS + jQuery (WC-bundled) | Zero additional dependencies |
| Admin CSS | WordPress admin styles + minimal custom | Native look and feel |
| Testing | PHPUnit (dev only, not shipped) | Not included in production plugin |

**Composer is dev-only.** The production plugin ships without `vendor/`. The autoloader is a single PHP file (`src/Autoloader.php`) that maps the `GermanLocalizations\` namespace to `src/` using `spl_autoload_register`. No Composer runtime overhead.

---

## 3. Directory Structure

```
german-localizations/
├── german-localizations.php          # Plugin header + bootstrap (50 lines)
├── uninstall.php                     # Clean removal of all grloc_ options
│
├── src/                              # All PHP classes (PSR-4: GermanLocalizations\)
│   ├── Autoloader.php                # spl_autoload_register, no Composer
│   ├── Plugin.php                    # Singleton, dependency check, hook wiring
│   ├── Installer.php                 # Activation: create pages, set defaults
│   │
│   ├── Admin/
│   │   ├── SettingsController.php    # WC Settings tab + sub-nav registration
│   │   ├── Dashboard.php             # Compliance status dashboard widget
│   │   ├── ProductEditor.php         # Product meta box (simple + variable)
│   │   ├── OrderColumns.php          # Extra order list columns (EPR, checkbox status)
│   │   ├── SetupWizard.php           # First-run guided setup (5 steps)
│   │   ├── StatusPage.php            # WC Status → German Localizations diagnostics
│   │   ├── SettingsExporter.php      # JSON export/import for multi-store
│   │   └── assets/                   # Admin-only CSS + JS (no build step)
│   │       ├── admin.css             # Minimal admin styles
│   │       └── admin.js              # Vanilla JS for settings interactions
│   │
│   ├── Shopmarks/
│   │   ├── Shopmark.php              # Model: type, location, hook, priority, template
│   │   ├── Registry.php              # Register, query, and manage shopmarks
│   │   └── Renderer.php              # Loads templates, handles fallbacks
│   │
│   ├── Product/
│   │   ├── Decorator.php             # Wraps WC_Product with grloc_ meta accessors
│   │   ├── Factory.php               # Creates Decorator from WC_Product
│   │   ├── UnitPrice.php             # PAngV calculation engine
│   │   ├── DeliveryTime.php          # Taxonomy-based delivery times
│   │   ├── PriceLabels.php           # Sale price label taxonomy
│   │   ├── PriceHistory.php          # §11 PAngV 30-day lowest price tracker
│   │   ├── FoodData.php              # Nutrients, allergens, Nutri-Score, deposits
│   │   ├── DefectDescription.php     # Used goods / defective copies
│   │   └── StructuredData.php        # Schema.org enrichment filter
│   │
│   ├── Checkout/
│   │   ├── Controller.php            # Checkout hook orchestration
│   │   ├── ButtonSolution.php        # Submit button text + order review layout
│   │   ├── CheckboxManager.php       # Checkbox registry + rendering + validation
│   │   ├── Checkbox.php              # Single checkbox data model
│   │   ├── CustomFields.php          # Title field (Herr/Frau)
│   │   └── BlocksIntegration.php     # WC Checkout Blocks support
│   │
│   ├── Tax/
│   │   ├── Controller.php            # Tax display hooks
│   │   ├── SmallBusiness.php         # §19 UStG Kleinunternehmer
│   │   ├── SplitTax.php              # Split tax for shipping/fees
│   │   ├── DifferentialTax.php       # §25a UStG
│   │   ├── PhotovoltaicZeroTax.php   # PV system zero-rate
│   │   └── VatNotices.php            # "incl. X% VAT" formatting
│   │
│   ├── OSS/
│   │   ├── Controller.php            # OSS orchestrator
│   │   ├── ThresholdMonitor.php      # €10k threshold + WP-Cron + admin alerts
│   │   ├── TaxRateManager.php        # EU country rates, postcode exemptions
│   │   ├── ReportGenerator.php       # Quarterly/monthly/yearly reports
│   │   └── CSVExporter.php           # Standard + BOP format exports
│   │
│   ├── EPR/
│   │   ├── Controller.php            # EPR data orchestrator
│   │   ├── PackagingTracker.php      # Per-product + per-order packaging data
│   │   ├── LUCIDNumber.php           # LUCID registration storage + display
│   │   ├── PackagingReport.php       # Annual volume reports by material
│   │   ├── DepositSystem.php         # Einwegpfand cart integration
│   │   └── SUPTracker.php            # Single-Use Plastics (2025+)
│   │
│   ├── GPSR/
│   │   ├── Controller.php            # GPSR orchestrator
│   │   ├── ManufacturerTaxonomy.php  # Custom taxonomy + extended fields
│   │   ├── ResponsiblePerson.php     # EU responsible person defaults + per-product
│   │   ├── ProductIdentifiers.php    # GTIN, MPN, batch, serial
│   │   └── SafetyDocuments.php       # PDF attachment management
│   │
│   ├── Legal/
│   │   ├── Pages.php                 # Auto-create + link legal pages
│   │   ├── EmailAttachments.php      # Legal page content in WC emails
│   │   ├── RevocationForm.php        # [grloc_revocation_form] shortcode
│   │   ├── WithdrawalButton.php      # EU 2023/2673 withdrawal button
│   │   ├── Shortcodes.php            # All product + legal shortcodes
│   │   └── ImprintFields.php         # Imprint data storage
│   │
│   ├── Customer/
│   │   ├── DoubleOptIn.php           # DOI activation flow
│   │   ├── ActivationEmail.php       # extends WC_Email
│   │   ├── AccountCleanup.php        # WP-Cron cleanup of unactivated accounts
│   │   └── GDPRHandler.php           # Data export + erasure hooks
│   │
│   ├── Payment/
│   │   ├── SEPADirectDebit.php       # extends WC_Payment_Gateway
│   │   ├── IBANValidator.php         # MOD-97 validation (pure PHP, no library)
│   │   ├── SEPAXMLExporter.php       # PAIN.008 XML generation (pure PHP)
│   │   ├── MandateManager.php        # Mandate reference generation
│   │   └── PayByInvoice.php          # extends WC_Payment_Gateway
│   │
│   ├── API/
│   │   ├── ProductFields.php         # REST API product field extensions
│   │   ├── OrderFields.php           # REST API order field extensions
│   │   └── StoreAPIExtension.php     # Block Checkout Store API
│   │
│   ├── Compatibility/
│   │   ├── Manager.php               # Auto-detect + conditional loading
│   │   ├── WPMLCompat.php            # WPML attribute registration
│   │   └── ThemeCompat.php           # Theme-specific hook adjustments
│   │
│   └── CSV/
│       ├── ProductExporter.php       # Extended CSV export columns
│       └── ProductImporter.php       # Extended CSV import mapping
│
├── templates/                        # Overridable via theme
│   ├── checkout/
│   │   ├── order-submit.php
│   │   └── review-order-product-table.php
│   ├── single-product/
│   │   ├── unit-price.php
│   │   ├── delivery-time.php
│   │   ├── tax-info.php
│   │   ├── shipping-costs-info.php
│   │   ├── defect-description.php
│   │   ├── deposit-info.php
│   │   ├── nutrients.php
│   │   ├── manufacturer-info.php
│   │   └── price-labels.php
│   ├── emails/
│   │   ├── customer-activation.php
│   │   └── legal-page-attachment.php
│   ├── global/
│   │   ├── revocation-form.php
│   │   └── withdrawal-button.php
│   └── loop/
│       └── legal-info.php
│
└── assets/                           # Static assets — no build step
    ├── css/
    │   ├── frontend.css              # Minimal frontend styles (< 5 KB)
    │   └── admin.css                 # Admin panel styles (< 10 KB)
    ├── js/
    │   ├── unit-price-observer.js    # Variable product unit price updater
    │   ├── checkout.js               # Checkbox AJAX refresh + validation
    │   └── sepa-form.js              # IBAN validation + field masking
    └── images/
        └── icons/                    # SVG icons for admin dashboard
```

**Total file count:** ~85 PHP classes, ~15 templates, ~6 asset files. No build artifacts, no vendor directory, no node_modules.

---

## 4. Admin UX Design

The admin experience is designed around three principles: **progressive disclosure** (show only what matters for the current task), **contextual help** (explain what each setting does in plain language, right next to it), and **visual compliance status** (always show the operator at a glance what is compliant and what needs attention).

### 4.1 First-Run Setup Wizard

When the plugin is activated for the first time (detected by the absence of `grloc_setup_complete` option), a full-screen setup wizard launches. This wizard replaces the typical "wall of settings" with a guided 5-step flow:

**Step 1 — Store Type.** A single choice: "Are you a standard business (charging VAT)?" or "Are you a small business under §19 UStG (no VAT)?". This single selection automatically configures all tax-related notices, hides or shows VAT fields throughout the plugin, and adjusts the checkout layout. The UI is two large clickable cards side by side — no dropdowns, no confusion.

**Step 2 — Legal Pages.** The wizard shows a list of required legal pages (Terms, Revocation, Privacy, Imprint, Shipping Costs, Payment Methods) with a status indicator next to each: green checkmark if the page exists and is linked, red dot if missing. A "Create All Missing Pages" button auto-generates any missing pages as empty drafts and links them. Alternatively, each page has a dropdown to select an existing page. This step alone eliminates 90% of first-run confusion.

**Step 3 — Your Business Details.** Fields for company name, address, email, phone, LUCID registration number, and default manufacturer information (for GPSR). These are stored once and used throughout: imprint page shortcode, GPSR product defaults, SEPA mandate headers, and email footers.

**Step 4 — Checkout Preferences.** Three toggle switches with live preview text: "Button text" (input field, defaults to "Zahlungspflichtig bestellen"), "Show customer title field (Herr/Frau)" (on/off), "Show product thumbnails in checkout" (on/off). Below, a checkbox list of which legal checkboxes to enable at checkout, each with a one-line description.

**Step 5 — Tax & OSS.** "Are you participating in the OSS procedure?" (Yes / No / I'm observing the threshold). If "Yes", a button "Import EU Tax Rates" populates all 27 member state rates. If "Observing", threshold monitoring is enabled with the admin email for alerts. A brief plain-language explanation of what OSS is and when it applies.

After Step 5, the wizard displays a completion screen with a compliance score (e.g., "8 of 10 requirements configured") and direct links to the remaining items.

### 4.2 Settings Architecture (WC Settings Tab)

All settings live under **WooCommerce → Settings → German Localizations**. The tab uses WooCommerce's native sub-navigation (horizontal pills) with these sections:

**Dashboard** — Not a settings page, but a visual compliance overview. A card grid showing the status of each regulatory area:

```
┌─────────────────────────┐  ┌─────────────────────────┐
│  ✅ Price Display        │  │  ✅ Checkout Compliance  │
│  Unit prices active      │  │  Button solution active  │
│  Tax notices active      │  │  3 checkboxes enabled    │
│  30-day history active   │  │  Terms page linked       │
└─────────────────────────┘  └─────────────────────────┘
┌─────────────────────────┐  ┌─────────────────────────┐
│  ⚠️ OSS / Tax            │  │  ✅ Legal Pages          │
│  OSS: Observing          │  │  6/6 pages linked        │
│  Threshold: €4,200/€10k  │  │  Email attachments: 3    │
│  Click to view report    │  │                          │
└─────────────────────────┘  └─────────────────────────┘
┌─────────────────────────┐  ┌─────────────────────────┐
│  ❌ EPR / Packaging      │  │  ⚠️ GPSR                 │
│  LUCID number missing    │  │  Default manufacturer    │
│  Click to configure →    │  │  set — 12 products miss  │
│                          │  │  individual data         │
└─────────────────────────┘  └─────────────────────────┘
```

Each card is clickable and jumps to the relevant settings section. The status icons (✅ ⚠️ ❌) are computed dynamically from current option values. This gives the store operator an instant answer to "am I compliant?" without reading documentation.

**Price Display** — Settings grouped by location. Instead of a flat list of 40 options, this section uses an accordion-style layout:

*Single Product Page* — expands to show toggles for each shopmark (unit price, delivery time, tax notice, shipping notice, deposit, manufacturer), each with a hook selector (dropdown of common WooCommerce hooks) and a priority number input. A "Reset to Defaults" button per location.

*Product Listings (Loop)* — same pattern, but typically fewer shopmarks.

*Cart & Checkout* — shopmarks shown in order review table.

Below the accordions: global text fields for the shipping costs notice text (with `{link}` placeholder explained inline), free shipping text, and tax display format.

**Checkout** — Two sub-sections.

*Button & Layout:* submit button text (input), payment method position (radio: before/after order review), product thumbnails toggle, product descriptions toggle.

*Legal Checkboxes:* a sortable list (drag handle + cards) showing all registered checkboxes. Each card shows the checkbox name, a green/gray enabled toggle, and an "Edit" link that expands inline to reveal: label text (textarea with placeholder reference), error message, locations (multi-select: checkout, pay-for-order, registration), product type conditions, and mandatory/optional toggle. An "Add Custom Checkbox" button at the bottom opens an inline form. No page reloads — all interactions are AJAX via `wp_ajax_` handlers.

**Emails** — A matrix table. Rows are WooCommerce email templates (Processing Order, Completed Order, Refunded Order, etc.). Columns are legal pages (Terms, Revocation, Privacy). Checkboxes at intersections control which pages attach to which emails. One glance shows the entire configuration.

**Double Opt-In** — Five settings on one screen: enable/disable toggle, cleanup interval (dropdown: 3/7/14/30 days), block checkout for unactivated users toggle, activation email subject (input), and a "Clean Up Now" button that shows how many unactivated accounts exist and removes them immediately.

**Tax & OSS** — OSS participation status (radio: Not participating / Observing threshold / Participating). When observing/participating: threshold progress bar showing current year B2C EU sales vs. €10,000. "Refresh EU Tax Rates" button with last-refreshed timestamp. Report generation section with date pickers and export buttons (CSV Standard, CSV BOP). A "VAT ID Settings" sub-section for enabling the VAT ID field at checkout and configuring VIES validation.

**EPR & Packaging** — LUCID registration number input with format validation. Dual system provider name + contract number + expiry date. Default packaging weights per material type (table with rows: paper, plastic, glass, metal, wood, composite — each with a weight input in grams). Deposit system enable/disable + default deposit amount. "Generate Report" button for annual packaging volumes.

**GPSR** — Default manufacturer (dropdown from manufacturer taxonomy). Default responsible person fields (name, address, email). A "Products Missing GPSR Data" counter with a link to a filtered product list showing products without manufacturer assignment.

**Payment Gateways** — These settings also appear under WooCommerce → Settings → Payments (standard WC gateway registration), but are mirrored here for convenience: SEPA Direct Debit toggle + configuration link, Pay by Invoice toggle + configuration link.

**Tools** — Export Settings (JSON download), Import Settings (JSON upload with dry-run preview showing what will change), Reset All Settings, and Re-run Setup Wizard.

### 4.3 Product Editor UX

Product-level German Localizations fields appear in the WooCommerce product editor as a dedicated tab (icon: a shield with a checkmark, labeled "Compliance"). This tab contains accordion sections:

*Price & Units:* Unit (dropdown from taxonomy), product quantity (number), base quantity (number, default 1), auto-calculate unit price (toggle), explicit unit price regular/sale (number, shown only when auto-calc is off).

*Delivery:* Delivery time (dropdown from taxonomy), per-country overrides (repeater: country dropdown + delivery time dropdown), free shipping flag.

*Tax & Legal:* Differential taxation (toggle), is service product (toggle), is used good (toggle), is defective copy (toggle + textarea for defect description), minimum age (dropdown: none/16/18), photovoltaic system (toggle).

*Food (conditional — shown only when "Is Food" is checked):* Nutrients (repeater: nutrient dropdown + value + unit), allergens (multi-select from taxonomy), ingredients (textarea with allergen highlighting), Nutri-Score (A-E dropdown), drained weight, net filling quantity, alcohol content, food distributor, place of origin, deposit type (dropdown from taxonomy).

*GPSR:* Manufacturer (dropdown from taxonomy, defaults to global), responsible person override fields, GTIN, MPN, batch number, serial number, safety documents (WP media uploader, multiple PDFs).

*Packaging (EPR):* Packaging weight (grams), packaging material (dropdown), packaging type (dropdown: transport/sales/service).

For **variable products**, each variation shows a collapsed "Compliance" section with the same fields. A "Same as parent" checkbox per field group saves time — only override what differs.

### 4.4 Order Screen Integration

On the WooCommerce order edit screen, a meta box "German Localizations" displays (read-only) which legal checkboxes the customer agreed to (with timestamps), whether the customer opted in to parcel delivery data sharing, photovoltaic eligibility status, minimum age requirement, SEPA Direct Debit details (masked IBAN, mandate reference), and packaging data (weight, material, type) with edit capability for the EPR fields.

### 4.5 Dashboard Widget

A compact WordPress dashboard widget "German Localizations — Compliance Status" shows three numbers: regulatory areas fully configured, items needing attention, and OSS threshold progress. It links directly to the main settings dashboard.

---

## 5. Feature Modules — Specifications

### 5.1 Shopmark System

Each shopmark is a PHP object with these properties: `$type` (string, e.g. `unit_price`), `$location` (string, e.g. `single_product`), `$hook` (string, the WooCommerce action/filter name), `$priority` (int), `$callback` (callable, the rendering function), `$template` (string, path to template file), and `$is_enabled` (bool, from options).

The `Registry` class holds all registered shopmarks in a static array, provides `Registry::get($location)` to retrieve all shopmarks for a location, and `Registry::register($shopmark)` to add new ones. On `init`, the Registry reads option values to configure each shopmark's hook and priority, then calls `add_action()` or `add_filter()` for enabled shopmarks.

For WooCommerce Blocks: The `Renderer` class hooks into `render_block_{block_type}` for product blocks. It uses PHP's `DOMDocument` to parse the block HTML output, finds the price element by CSS class via XPath (`//div[contains(@class, 'wc-block-components-product-price')]`), and appends shopmark HTML after it. This avoids any JavaScript dependency.

### 5.2 Unit Price Engine (PAngV)

The `UnitPrice` class exposes `calculate($product_price, $product_quantity, $base_quantity)` returning the per-unit price, and `format($unit_price, $unit_slug)` returning the display string (e.g., "€9.98 / 1 kg"). It hooks into `woocommerce_get_price_html` to append the unit price. For variable products, it adds unit price data to `woocommerce_available_variation` so the frontend `unit-price-observer.js` can swap the displayed unit price when a variation is selected.

The **30-day price history** (`PriceHistory`) hooks into `woocommerce_product_set_regular_price` and `woocommerce_product_set_sale_price`. On every price change, it appends `{price, timestamp}` to a `_grloc_price_history` meta array. The `get_lowest_30_day_price($product_id)` method filters the array to the last 30 days and returns the minimum. This value is used when filtering sale price HTML to comply with §11 PAngV.

### 5.3 Checkout Compliance

**Button Solution:** The `ButtonSolution` class filters `woocommerce_order_button_text` to return the configured text. It overrides the `checkout/order-submit.php` template to wrap the button in a summary section showing the order total with a "Your order contains X items" line above the button.

**Checkbox System:** The `CheckboxManager` is a singleton that registers built-in checkboxes on `init`, stores custom checkboxes in `grloc_custom_checkboxes` option (serialized array), renders visible checkboxes at `woocommerce_review_order_before_submit` (classic) and via Store API extension (blocks), validates on `woocommerce_checkout_process`, stores agreed checkboxes as order meta on `woocommerce_checkout_create_order`, and refreshes checkbox visibility via the `woocommerce_update_order_review_fragments` filter (AJAX on payment method / shipping change). Each `Checkbox` object evaluates its visibility based on cart contents (product types, categories), selected payment method, and location.

### 5.4 OSS Tax Compliance

The `ThresholdMonitor` runs a daily WP-Cron job (`grloc_oss_threshold_check`) that queries completed orders from the current calendar year, sums revenue where `billing_country != base_country` and `billing_country` is in the EU-27 list, compares against €10,000, and triggers email + admin notice at 80% and 100%. The sum is cached in a transient (`grloc_oss_threshold_sum`) with a 12-hour expiry to avoid repeated heavy queries.

The `TaxRateManager` provides a `refresh_eu_rates()` method that populates WooCommerce's `woocommerce_tax_rates` table with current EU standard and reduced rates. Rates are hardcoded in a PHP array (last updated timestamp stored in options) because the EU tax rates change infrequently and there is no reliable public API. Postcode-based exemptions (Canary Islands, Heligoland, Büsingen, Mount Athos, etc.) are added as location-specific rate overrides. A manual "Refresh Rates" button in admin reloads the hardcoded array and shows the last-updated date.

The `ReportGenerator` queries orders for a given period, groups by destination country and tax rate, calculates net and tax amounts, and produces data suitable for the `CSVExporter` which outputs two formats: a standard CSV and a BOP-compatible CSV for the German BZSt portal.

### 5.5 EPR & Packaging

Per-product meta: `_grloc_packaging_weight_g` (int), `_grloc_packaging_material` (enum: paper, plastic, glass, metal, wood, composite), `_grloc_packaging_type` (enum: transport, sales, service).

On order completion, the `PackagingTracker` sums product-level packaging data for all items and stores the total on the order as `_grloc_order_packaging_weight`, `_grloc_order_packaging_materials` (JSON object: `{paper: 50, plastic: 12}`).

The `PackagingReport` aggregates order packaging data for a date range, outputs totals by material type in kilograms, and exports as CSV. This report feeds into the annual declaration to the dual system and the LUCID register.

The `DepositSystem` adds a deposit amount as a WooCommerce fee line on the cart. It hooks into `woocommerce_cart_calculate_fees`, iterates cart items, checks each product's `_grloc_deposit_amount`, and calls `WC()->cart->add_fee()` with "Pfand (Deposit)" as the label and the sum as the amount. The deposit appears as a separate line in cart totals, checkout totals, and order totals.

### 5.6 GPSR

The `ManufacturerTaxonomy` registers a non-hierarchical taxonomy `grloc_manufacturer` on the `product` post type. Term meta stores: `manufacturer_address`, `manufacturer_email`, `manufacturer_url`, `manufacturer_country`. The admin term edit screen uses standard WordPress term meta fields.

The `ResponsiblePerson` class stores global defaults in options (`grloc_responsible_person_name`, `_address`, `_email`). Products inherit the global default unless overridden at the product level. The `GPSRDisplay` shopmark renders manufacturer name + address, responsible person (if different from manufacturer), GTIN, and links to safety documents.

### 5.7 Legal Pages & Email Attachments

The `Pages` class on activation creates WordPress pages for each required legal page, stores page IDs in options, and provides `Pages::get_url($page_key)` for use in checkbox labels and email content. Pages are created with the status `draft` so the operator must add content and publish.

The `EmailAttachments` class hooks into `woocommerce_email_after_order_table` (or `woocommerce_email_footer` depending on the option). It reads the attachment matrix from `grloc_email_legal_matrix` (a serialized 2D array: `[email_id][page_key] => bool`), fetches page content via `apply_filters('the_content', get_post_field('post_content', $page_id))`, and appends it with an `<h2>` heading matching the page title.

### 5.8 Double Opt-In

The `DoubleOptIn` class hooks into `woocommerce_created_customer` to generate an activation token (`wp_generate_password(32, false)`), store its `wp_hash()` in user meta, set `_grloc_account_active = 0`, and trigger the `ActivationEmail`. The `authenticate` filter returns `WP_Error` for inactive accounts. The activation URL is handled via `init` hook checking for `?grloc_activate={token}&user={id}`, validating the hash, and setting `_grloc_account_active = 1`.

### 5.9 Payment Gateways

**SEPA Direct Debit:** The `IBANValidator` implements MOD-97 in pure PHP (no library): move first 4 characters to end, replace letters with numbers (A=10, B=11...), compute modulo 97, check result equals 1. Field encryption uses `openssl_encrypt` / `openssl_decrypt` with AES-256-CBC. The key is stored as a PHP constant `GRLOC_ENCRYPTION_KEY` in `wp-config.php` — the setup wizard prompts the admin to add it, or the plugin generates one and writes it via `WP_Filesystem` if permissions allow. The `SEPAXMLExporter` generates PAIN.008.001.02 XML using PHP's `DOMDocument` — no XML library needed.

**Pay by Invoice:** Minimal gateway that sets order status to `on-hold`, displays configurable payment instructions on the thank-you page and in the order confirmation email. Can be restricted to logged-in customers only or customers with specific roles.

---

## 6. Custom Taxonomies

| Slug | Hierarchical | Product Type | Purpose |
|---|---|---|---|
| `grloc_delivery_time` | No | `product` | Delivery time options |
| `grloc_unit` | No | `product` | Measurement units (kg, l, m, m², piece) |
| `grloc_price_label` | No | `product` | Sale price label texts (Old price, New price) |
| `grloc_manufacturer` | No | `product` | GPSR manufacturers with address/email meta |
| `grloc_deposit_type` | No | `product` | Deposit classification (reusable/disposable) |
| `grloc_nutrient` | Yes | `product` | Nutritional values (energy, fat, carbs, etc.) |
| `grloc_allergen` | No | `product` | Allergen categories |

All registered on `init` at priority 5 (before WooCommerce product registration at 10).

---

## 7. Data Storage

**No custom database tables.** Everything uses WordPress/WooCommerce native storage:

Options table (`wp_options`): ~120 entries with `grloc_` prefix covering all plugin settings, shopmark configurations, legal page IDs, email attachment matrix, OSS status, EPR details, GPSR defaults, and gateway settings.

Product meta: ~35 possible meta fields per product with `_grloc_` prefix. Most products will have 5-8 populated fields. Variable product variations inherit from parent unless explicitly overridden.

Order meta: Checkbox agreement records, packaging data, SEPA payment details, photovoltaic/age verification flags. All accessed via HPOS-compatible `$order->get_meta()` / `$order->update_meta_data()`.

User meta: DOI activation hash, activation status, customer title. WooCommerce tax rate tables: OSS country rates stored in standard `woocommerce_tax_rates` and `woocommerce_tax_rate_locations`.

Transients: OSS threshold sum (12-hour expiry), price history pruning flag (daily).

---

## 8. Multi-Store Deployment

### 8.1 Settings Export/Import

The `SettingsExporter` class provides:

`export()` — queries all `grloc_*` options from `wp_options`, serializes to JSON, and triggers a browser download. Excludes activation-specific data (setup wizard state, transients).

`import($json, $dry_run = false)` — parses the JSON, validates keys against a whitelist of known `grloc_*` options, and either returns a diff preview (dry run) or applies all values via `update_option()`. The dry run shows a table: Option Name | Current Value | New Value | Action (create/update/skip).

`reset()` — deletes all `grloc_*` options and re-runs the installer defaults.

### 8.2 WP-CLI Commands

The plugin registers WP-CLI commands under the `grloc` namespace:

`wp grloc export > settings.json` — stdout JSON export.
`wp grloc import settings.json [--dry-run]` — apply settings from file.
`wp grloc status` — print compliance dashboard as ASCII table.
`wp grloc oss-report --period=2026-Q1 --format=csv` — generate OSS report to stdout.
`wp grloc epr-report --year=2025 --format=csv` — generate packaging report.
`wp grloc refresh-tax-rates` — populate EU tax rates.
`wp grloc cleanup-accounts` — remove unactivated accounts now.

### 8.3 Deployment Script Pattern

```bash
#!/bin/bash
# deploy.sh — deploy to all stores from stores.txt
PLUGIN_ZIP="german-localizations.zip"
SETTINGS="template-settings.json"

while IFS= read -r alias; do
  echo "→ Deploying to $alias"
  wp @"$alias" plugin install "$PLUGIN_ZIP" --force --activate
  wp @"$alias" grloc import "$SETTINGS"
  wp @"$alias" grloc refresh-tax-rates
  echo "  ✓ Done"
done < stores.txt
```

---

## 9. Regulatory Checklist

| # | Regulation | Requirement | Plugin Module | Settings Section |
|---|---|---|---|---|
| 1 | PAngV §3 | Total price incl. VAT visible | Tax → VatNotices | Price Display |
| 2 | PAngV §4 | Base/unit price per kg or liter | Product → UnitPrice | Price Display |
| 3 | PAngV §6 | Shipping cost disclosure | Shopmarks → shipping_costs | Price Display |
| 4 | PAngV §11 | 30-day lowest price on reductions | Product → PriceHistory | Price Display |
| 5 | §19 UStG | Small business VAT exemption notice | Tax → SmallBusiness | Tax & OSS |
| 6 | §25a UStG | Differential taxation notice | Tax → DifferentialTax | Price Display |
| 7 | BGB §312g | Button solution (Buttonlösung) | Checkout → ButtonSolution | Checkout |
| 8 | BGB §312d | Revocation rights information | Legal → Pages + Checkboxes | Checkboxes |
| 9 | EU 2023/2673 | Easy withdrawal button | Legal → WithdrawalButton | Legal |
| 10 | EU 2011/83 | 14-day withdrawal, info duties | Legal → Pages | Legal |
| 11 | Omnibus 2019/2161 | 30-day lowest price for sales | Product → PriceHistory | Price Display |
| 12 | OSS (2017/2455) | Cross-border B2C VAT via single portal | OSS module | Tax & OSS |
| 13 | GDPR / DSGVO | Consent, data export, erasure | Customer → GDPRHandler | DOI + Checkboxes |
| 14 | DDG §5 | Imprint obligation | Legal → ImprintFields | Legal |
| 15 | VerpackG | Packaging registration + dual system | EPR module | EPR |
| 16 | EWKFondsG | Single-use plastics fund (2025+) | EPR → SUPTracker | EPR |
| 17 | GPSR (2023/988) | Product safety, manufacturer data | GPSR module | GPSR |
| 18 | BFSG (EAA) | WCAG 2.1 AA accessibility | All templates | — |
| 19 | DOI case law | Double opt-in for accounts | Customer → DoubleOptIn | DOI |
| 20 | ElektroG / BattG | WEEE/battery registration display | GPSR → ProductIdentifiers | GPSR |

---

## 10. Build Plan

### Phase 1 — Skeleton + Shopmarks + Products (Weeks 1-4)

Build the bootstrap (`german-localizations.php`), the PSR-4 autoloader (single file, no Composer), the Plugin singleton with WC dependency check and HPOS/Blocks compatibility declarations, the Installer (page creation, default options), the Settings controller with the Dashboard compliance overview, the full shopmark system (Registry, Shopmark model, Renderer, admin configuration), product data extensions (Decorator, Factory, all meta fields, product editor tab), custom taxonomy registration (all 7 taxonomies), and the setup wizard (5-step guided flow).

### Phase 2 — Price Display + Templates (Weeks 5-7)

Build the unit price engine with auto-calculation, the 30-day price history tracker, all frontend templates (unit price, delivery time, tax info, shipping costs, deposit, nutrients, manufacturer, defect description, price labels), the shopmark hook/priority admin UI with per-location accordions, WooCommerce Blocks product shopmark injection via DOMDocument, the variable product unit price JavaScript observer, and Schema.org structured data enrichment.

### Phase 3 — Checkout + Legal (Weeks 8-10)

Build the button solution (template override, text filter), the complete checkbox framework (model, manager, admin sortable card UI, AJAX rendering, server-side validation, order meta storage), all built-in checkboxes, the Checkout Blocks integration (Store API extension for checkboxes), legal page auto-creation and linking, email legal page attachments with the matrix UI, the revocation form shortcode, the EU withdrawal button, and all legal shortcodes.

### Phase 4 — Tax + OSS (Weeks 11-13)

Build the small business regulation module, differential taxation, split tax calculation, photovoltaic zero-tax, the OSS controller with threshold monitoring (WP-Cron, email alerts, admin notice, progress bar), the tax rate manager with hardcoded EU rates and postcode exemptions, the report generator with date range selection, the CSV exporter (standard + BOP format), and the VAT ID checkout field with VIES validation.

### Phase 5 — EPR + GPSR (Weeks 14-16)

Build the EPR module (LUCID number storage, per-product packaging fields, per-order packaging aggregation, packaging report generator, dual system contract tracking, SUP tracking), the deposit system (cart fee integration, product page display), the GPSR module (manufacturer taxonomy with extended term meta, responsible person defaults, product identifiers, safety document attachments, frontend display shopmark), and the products-missing-GPSR-data admin filter.

### Phase 6 — Payments + Customer + API (Weeks 17-20)

Build SEPA Direct Debit (IBAN validator, checkout fields, encryption, mandate generation, pre-notification email, PAIN.008 XML export, admin order meta box), Pay by Invoice, Double Opt-In (activation flow, email class, cleanup cron, checkout blocking, resend link), GDPR data export/erasure hooks, REST API product and order field extensions, Store API extension for Block Checkout, CSV import/export extensions, compatibility layer (WPML, theme detection), WP-CLI commands, settings JSON export/import, and the admin status/diagnostics page.

---

## 11. Stability Guarantees

**No external dependencies at runtime.** The plugin loads only its own PHP files, WooCommerce core classes, and WordPress core functions. If WooCommerce is deactivated, the plugin deactivates itself cleanly with an admin notice. If any required PHP extension is missing (`openssl` for SEPA encryption, `dom` for Block shopmark injection), the plugin disables the affected feature with an admin notice explaining what's missing, rather than crashing.

**Defensive coding patterns.** Every `get_option()` call has a default value. Every `$order->get_meta()` call checks for false/empty before use. Every taxonomy term query checks `is_wp_error()`. Every template inclusion uses `wc_get_template()` with a fallback path. Every AJAX handler verifies nonces and capabilities.

**No database migrations.** The plugin stores everything in standard WordPress tables. There are no custom tables to create, alter, or migrate. Upgrading the plugin never requires a database migration step. New options are created with defaults on first access via `get_option('grloc_new_option', 'default_value')`.

**Version-gated features.** The plugin checks `WC()->version` before using APIs introduced in specific WooCommerce versions. Block Checkout integration is conditionally loaded only when `\Automattic\WooCommerce\StoreApi\StoreApi` class exists. HPOS-specific code paths are behind `OrderUtil::custom_orders_table_usage_is_enabled()` checks.
