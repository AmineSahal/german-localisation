# WooCommerce Legal Compliance Plugin — Full Architecture Overview

## Building a Clone of Germanized for WooCommerce

> **Research Source:** GitHub repository `vendidero/woocommerce-germanized` (GPL-3.0 license), WordPress.org plugin listing, official Vendidero documentation, and deep code analysis of the v4.x codebase.

---

## 1. Executive Summary

Germanized for WooCommerce is a comprehensive plugin that adapts WooCommerce to meet legal compliance requirements for the German/EU market. The plugin covers product labeling, checkout flow modifications, legal page management, tax handling, email attachments, payment gateways, shipping integrations, and much more.

This document provides the full architecture required to build a functionally equivalent plugin from scratch — with your own code structure, menu layout, and naming conventions.

---

## 2. Technology Stack & Requirements

| Component | Version / Detail |
|---|---|
| **Language** | PHP 7.4+ (85.4% of codebase), JavaScript/ES6 (11.3%), SCSS (1.9%) |
| **Framework** | WordPress 5.4+, WooCommerce 3.9+ |
| **Build Tools** | `@wordpress/scripts` (webpack-based), Composer for PHP dependencies |
| **Autoloading** | PSR-4 via Composer (`Vendidero\Germanized\` → `src/`) |
| **Blocks** | WooCommerce Blocks / Gutenberg integration (React/JSX) |
| **Testing** | PHPUnit, Docker-based integration tests |
| **Linting** | PHPCS with WooCommerce Sniffs, ESLint via `wp-scripts` |
| **License** | GPL-3.0+ |

---

## 3. Repository Structure (Reference Analysis)

The original plugin uses this directory layout:

```
woocommerce-germanized/
├── woocommerce-germanized.php    # Main plugin bootstrap file
├── uninstall.php                 # Cleanup on uninstall
├── composer.json                 # PHP dependencies & autoloading
├── package.json                  # JS build dependencies
├── webpack.config.js             # JS/Block build config
├── wpml-config.xml               # WPML compatibility definitions
│
├── src/                          # PSR-4 Namespace: Vendidero\Germanized\
│   ├── Autoloader.php            # Custom autoloader
│   ├── Packages.php              # Sub-package loader
│   ├── Shopmark.php              # Core shopmark (legal notice) system
│   ├── Shopmarks.php             # Shopmark registry & manager
│   ├── PluginsHelper.php         # Pro/add-on version detection
│   └── ...                       # Additional PSR-4 classes
│
├── includes/                     # Legacy-style WC class loading
│   ├── class-wc-gzd-checkout.php              # Checkout flow modifications
│   ├── class-wc-gzd-legal-checkbox.php        # Individual checkbox model
│   ├── class-wc-gzd-legal-checkbox-manager.php # Checkbox registry/factory
│   ├── class-wc-gzd-customer-helper.php       # DOI, activation, customer fields
│   ├── class-wc-gzd-emails.php               # Email template attachments
│   ├── class-wc-gzd-product-factory.php       # GZD product decorator factory
│   ├── class-wc-gzd-delivery-times.php        # Delivery time taxonomy manager
│   ├── class-wc-gzd-units.php                 # Unit measurement taxonomy
│   ├── class-wc-gzd-price-labels.php          # Sale price label taxonomy
│   ├── class-wc-gzd-manufacturers.php         # GPSR manufacturer taxonomy
│   ├── class-wc-gzd-deposit-types.php         # Deposit type taxonomy (food)
│   ├── class-wc-gzd-nutrients.php             # Nutrient taxonomy (food)
│   ├── class-wc-gzd-allergenic.php            # Allergen taxonomy (food)
│   ├── class-wc-gzd-install.php               # Database/options installer
│   ├── class-wc-gzd-ajax.php                  # AJAX handlers
│   ├── class-wc-gzd-shortcodes.php            # Frontend shortcodes
│   │
│   ├── abstracts/                              # Abstract base classes
│   │   ├── abstract-wc-gzd-product.php         # Base product decorator
│   │   └── abstract-wc-gzd-compatibility*.php  # Plugin compatibility bases
│   │
│   ├── admin/                                  # WP-Admin functionality
│   │   ├── class-wc-gzd-admin.php              # Main admin controller
│   │   ├── class-wc-gzd-admin-welcome.php      # Welcome/about page
│   │   ├── class-wc-gzd-admin-notices.php      # Admin notifications
│   │   ├── class-wc-gzd-admin-legal-checkboxes.php  # Checkbox admin UI
│   │   ├── class-wc-gzd-admin-product-categories.php
│   │   ├── class-wc-gzd-admin-deposit-types.php
│   │   ├── class-wc-gzd-admin-manufacturers.php
│   │   ├── class-wc-gzd-admin-status.php       # WC Status tab
│   │   │
│   │   ├── settings/                           # Settings page tabs
│   │   │   ├── class-wc-gzd-settings-germanized.php  # Main settings controller
│   │   │   └── class-wc-gzd-settings-pointers.php    # Admin pointers/onboarding
│   │   │
│   │   ├── meta-boxes/                         # Product editor meta boxes
│   │   │   ├── class-wc-germanized-meta-box-product-data.php
│   │   │   └── class-wc-germanized-meta-box-product-data-variable.php
│   │   │
│   │   ├── notes/                              # WC Admin Note integrations
│   │   └── views/                              # Admin HTML view templates
│   │
│   ├── compatibility/                          # Third-party plugin compat
│   │   ├── class-wc-gzd-compatibility-*.php    # Per-plugin compat classes
│   │   └── ...
│   │
│   ├── gateways/                               # Payment gateways
│   │   ├── direct-debit/                       # SEPA Direct Debit gateway
│   │   │   ├── class-wc-gzd-gateway-direct-debit.php
│   │   │   ├── libraries/                      # IBAN validation, encryption
│   │   │   └── views/                          # Gateway-specific templates
│   │   └── invoice/                            # Pay by Invoice gateway
│   │
│   ├── legacy/                                 # Backward compatibility
│   ├── libraries/                              # Bundled PHP libraries
│   │
│   ├── wc-gzd-core-functions.php               # Global helper functions
│   ├── wc-gzd-product-functions.php            # Product helper functions
│   ├── wc-gzd-cart-functions.php               # Cart helper functions
│   ├── wc-gzd-template-hooks.php               # All template hook registrations
│   └── wc-gzd-template-functions.php           # Template rendering functions
│
├── templates/                    # Overridable WooCommerce templates
│   ├── checkout/
│   │   ├── order-submit.php                    # Modified submit button
│   │   └── review-order-product-table.php      # Enhanced order review
│   ├── single-product/
│   │   ├── delivery-time-info.php
│   │   ├── legal-info.php                      # Tax/shipping notices
│   │   ├── price-unit.php                      # Unit price display
│   │   ├── defect-description.php
│   │   ├── deposit.php
│   │   ├── nutrients.php
│   │   └── ...
│   ├── emails/                                 # Custom email templates
│   ├── global/                                 # Global fragments
│   └── ...
│
├── assets/                       # Frontend & admin assets
│   ├── js/
│   │   ├── blocks/               # React/JSX block components
│   │   └── static/               # Traditional JS files
│   ├── css/
│   └── images/
│
├── packages/                     # Composer-installed sub-packages
│   ├── woocommerce-eu-tax-helper/              # EU tax helper library
│   ├── eu-order-withdrawal-button-for-woocommerce/  # EU withdrawal button
│   ├── shiptastic-for-woocommerce/             # Shipment management (refactored)
│   ├── one-stop-shop-woocommerce/              # OSS tax compliance
│   └── shiptastic-integration-for-dhl/         # DHL carrier integration
│
├── i18n/languages/               # Translation files (.po/.mo)
├── dummy-data/                   # Sample product data for testing
├── tests/                        # PHPUnit test suites
└── bin/                          # Build & deploy scripts
```

---

## 4. Core Architecture Patterns

### 4.1 Plugin Bootstrap Pattern

The main plugin file (`woocommerce-germanized.php`) follows the WooCommerce singleton pattern:

```
1. Check PHP version (>= 5.6)
2. Load PSR-4 Autoloader (src/Autoloader.php)
3. Initialize Packages (src/Packages.php) — loads sub-packages
4. Instantiate main singleton class (WooCommerce_Germanized)
5. On 'plugins_loaded' hook: verify WooCommerce is active
6. On 'woocommerce_loaded': include additional files
7. On 'init': load textdomain, register post types/taxonomies
8. On 'before_woocommerce_init': declare HPOS & Block compatibility
```

**Key architectural decision:** The plugin uses TWO autoloading systems:
- **PSR-4** (`src/` directory) for modern namespaced classes
- **Legacy class-map autoloader** (`includes/` directory) for WC-convention classes (`WC_GZD_*`)

### 4.2 Sub-Package System

The plugin uses Composer's `installer-paths` to embed independent packages as sub-modules:

```json
{
  "extra": {
    "installer-paths": {
      "packages/woocommerce-eu-tax-helper": ["vendidero/woocommerce-eu-tax-helper"],
      "packages/eu-order-withdrawal-button-for-woocommerce": ["vendidero/eu-order-withdrawal-button-for-woocommerce"]
    }
  }
}
```

The `Packages.php` class discovers and initializes these packages at boot time, each with their own `Package::init()` entry point. This enables features like OSS and Shiptastic to be developed and versioned independently.

### 4.3 Shopmark System (Core Innovation)

The **Shopmark** system is the plugin's most distinctive architecture. A "shopmark" is a legal notice element (unit price, delivery time, tax notice, etc.) that can be placed at configurable WooCommerce hook points with adjustable priority.

```
Shopmark
├── type (e.g., "unit_price", "delivery_time", "tax_info", "shipping_costs")
├── location (e.g., "single_product", "product_loop", "cart", "product_block")
├── hook_name (e.g., "woocommerce_single_product_summary")
├── priority (numeric, configurable via admin)
├── callback (template rendering function)
└── option_name (wp_options key for persistence)
```

**Registry pattern:** `Shopmarks::get('single_product')` returns all registered shopmarks for that location. Each shopmark stores its configuration in `wp_options` with a naming convention: `woocommerce_gzd_display_{location}_{type}`.

Locations available: `single_product`, `single_product_grouped`, `product_loop`, `product_block`, `cart`, `mini_cart`, `checkout`.

Types available: `unit_price`, `delivery_time_info`, `tax_info`, `shipping_costs_info`, `product_units`, `defect_description`, `deposit`, `deposit_packaging_type`, `nutri_score`, `manufacturer`, `nutrients`, `food_description`, `alcohol_content`, `power_supply`, and more.

### 4.4 Legal Checkbox System

The checkbox system is a full CRUD framework for managing legal checkboxes displayed at various frontend locations:

```
WC_GZD_Legal_Checkbox_Manager (singleton, registry)
├── register_core_checkboxes()     # Built-in checkboxes
├── get_checkboxes(filter, context) # Query with location/type filters
└── manages instances of:
    └── WC_GZD_Legal_Checkbox
        ├── id (unique slug)
        ├── label (with placeholder support: {term_link}, {revocation_link}, etc.)
        ├── error_message
        ├── locations[] (checkout, pay_for_order, register)
        ├── types[] (downloadable, service, etc.)
        ├── is_mandatory
        ├── hide_input (display as label only)
        ├── show_for_categories[]
        ├── show_for_payment_methods[]
        ├── supporting_locations[]
        └── validate(location) → bool
```

**Core checkboxes registered by default:**

| ID | Purpose |
|---|---|
| `terms` | Terms & Conditions + Cancellation Policy agreement |
| `download` | Digital product revocation waiver |
| `service` | Service product revocation waiver |
| `parcel_delivery` | Parcel delivery data transfer consent |
| `photovoltaic_systems` | Photovoltaic VAT exemption eligibility |
| `age_verification` | Minimum age confirmation |
| `privacy` | Privacy policy (registration form) |
| Custom | User-defined via admin UI |

---

## 5. Feature Modules — Complete Breakdown

### 5.1 Product Data Extensions

The plugin decorates WooCommerce products with additional fields via a **Product Factory + Decorator pattern**:

```
WC_GZD_Product_Factory
└── creates WC_GZD_Product (wraps WC_Product)
    ├── Unit Price System
    │   ├── _unit (taxonomy: product_unit, e.g., "kg", "ml", "piece")
    │   ├── _unit_base (e.g., 100 for "per 100ml")
    │   ├── _unit_product (actual product quantity, e.g., 500ml)
    │   ├── _unit_price_regular / _unit_price_sale
    │   ├── _unit_price_auto (auto-calculate from price ÷ quantity)
    │   └── get_unit_price_html() → formatted string
    │
    ├── Delivery Time
    │   ├── _delivery_time (taxonomy: product_delivery_time)
    │   ├── _delivery_time_countries (JSON: per-country overrides)
    │   ├── _default_delivery_time (taxonomy term, fallback)
    │   └── get_delivery_time_html() → formatted string
    │
    ├── Price Labels
    │   ├── _sale_price_label (taxonomy: product_price_label, e.g., "Old price")
    │   ├── _sale_price_regular_label (e.g., "New price")
    │   └── Filters on woocommerce_get_price_html
    │
    ├── Manufacturer / GPSR
    │   ├── _manufacturer (taxonomy: product_manufacturer)
    │   ├── _manufacturer_url
    │   ├── _safety_documents (array of attachment IDs)
    │   └── _responsible_person fields
    │
    ├── Tax & Legal Flags
    │   ├── _differential_taxation (bool)
    │   ├── _free_shipping (bool)
    │   ├── _is_service (bool, affects revocation rights)
    │   ├── _is_used_good (bool)
    │   ├── _is_defective_copy (bool)
    │   ├── _defect_description (WYSIWYG text)
    │   ├── _photovoltaic_system (bool, zero-tax eligibility)
    │   ├── _min_age (integer, for age verification)
    │   └── _gtin / _mpn (product identifiers)
    │
    ├── Food Data
    │   ├── _is_food (bool)
    │   ├── _nutrients[] (taxonomy: product_nutrient, with values)
    │   ├── _allergenics[] (taxonomy: product_allergenic)
    │   ├── _ingredients (text with allergen highlighting)
    │   ├── _nutri_score (A-E rating)
    │   ├── _drained_weight
    │   ├── _net_filling_quantity
    │   ├── _food_description (mandatory info type)
    │   ├── _food_distributor
    │   ├── _food_place_of_origin
    │   ├── _alcohol_content (percentage)
    │   └── _deposit_type (taxonomy: product_deposit_type)
    │
    ├── Cart Description
    │   └── _mini_desc (short text shown in cart/checkout)
    │
    └── Variation Support
        └── All above fields available per-variation with "same as parent" fallback
```

**Custom Taxonomies Registered:**

| Taxonomy Slug | Type | Purpose |
|---|---|---|
| `product_delivery_time` | Hierarchical | Delivery time options (e.g., "2-3 business days") |
| `product_unit` | Flat | Measurement units (kg, ml, piece, etc.) |
| `product_price_label` | Flat | Sale price label texts |
| `product_manufacturer` | Flat | GPSR manufacturer entities |
| `product_deposit_type` | Flat | Deposit classifications (reusable/disposable) |
| `product_nutrient` | Hierarchical | Nutritional values (energy, fat, carbs, etc.) |
| `product_allergenic` | Flat | Allergen categories |

### 5.2 Checkout Modifications

The `WC_GZD_Checkout` singleton is one of the largest classes. It modifies the checkout flow extensively:

```
Checkout Modifications
├── Button Solution
│   ├── Replace submit button text → "Buy Now" (configurable)
│   ├── Move payment methods ABOVE order review
│   ├── Add order totals section before submit
│   └── Template: checkout/order-submit.php
│
├── Legal Checkboxes Injection
│   ├── Render checkboxes from Legal_Checkbox_Manager
│   ├── AJAX fragment refresh on order review update
│   ├── Server-side validation on checkout submission
│   └── Store checkbox states as order meta
│
├── Custom Fields
│   ├── Title field (Herr/Frau) — optional, configurable
│   ├── Field priority/ordering adjustments
│   └── Admin order screen field display
│
├── Product Table Enhancement
│   ├── Add thumbnails to checkout order review table
│   ├── Add cart item descriptions
│   ├── Product hiding for specific item types
│   └── Template: checkout/review-order-product-table.php
│
├── Tax Handling
│   ├── Split tax calculation for shipping costs
│   ├── Differential taxation validation (no mixed carts)
│   ├── Photovoltaic system zero-tax application
│   ├── Small business regulation notices
│   └── Tax label formatting ("X% VAT" vs "VAT")
│
├── Shipping Modifications
│   ├── Force free shipping method selection when available
│   ├── Hide other methods when free shipping active (configurable)
│   └── Pickup location integration
│
├── Order Notes
│   ├── Parcel delivery opt-in recording
│   ├── Photovoltaic eligibility recording
│   ├── Minimum age requirement recording
│   └── Checkbox agreement documentation
│
└── Pay-for-Order Page
    ├── Force redirect to pay page for certain gateways
    ├── Legal checkbox display on pay page
    └── Nonce handling for re-payment
```

### 5.3 Email System Extensions

```
WC_GZD_Emails
├── Custom Email Classes
│   ├── WC_GZD_Email_Customer_New_Account_Activation    # DOI activation email
│   ├── WC_GZD_Email_Customer_SEPA_Direct_Debit_Mandate # SEPA mandate confirmation
│   ├── WC_GZD_Email_Customer_Paid_For_Order            # "Order paid" notification
│   └── Shipment notification emails (via Shiptastic package)
│
├── Legal Page Attachments
│   ├── Configurable per-email: which legal pages to attach
│   ├── Supported pages: Terms, Revocation, Privacy, Imprint
│   ├── Rendering mode: plain text content injection
│   └── Pro feature: PDF attachment generation
│
├── Email Template Overrides
│   ├── Filter: woocommerce_germanized_email_template_hook
│   └── Custom template path resolution
│
└── Hooks
    ├── woocommerce_email_footer → inject legal page content
    ├── woocommerce_email_order_details → add order-specific legal text
    └── Per-email configuration via WC Settings → Emails
```

### 5.4 Double Opt-In (DOI) System

```
WC_GZD_Customer_Helper
├── Account Activation Flow
│   ├── On registration → generate activation hash (PasswordHash)
│   ├── Store _woocommerce_activation meta on user
│   ├── Send activation email with unique URL
│   ├── On click → verify hash, activate account
│   ├── Optionally block checkout for unactivated users
│   └── Resend activation link (session-based user detection)
│
├── Cleanup System
│   ├── WP-Cron scheduled cleanup of unactivated accounts
│   ├── Configurable cleanup interval
│   └── Excluded roles: administrator, editor, author, shop_manager
│
├── Custom Fields on User Profile
│   ├── Title field (billing/shipping)
│   └── Custom checkout fields synced to user meta
│
└── Social Login Compatibility
    └── Check activation status on social login attempts
```

### 5.5 Tax & VAT Systems

```
Tax Compliance Stack
├── Small Business Regulation (§19 UStG)
│   ├── Global toggle in settings
│   ├── Hide all VAT displays when enabled
│   ├── Replace tax labels with small business notice
│   └── Custom notice text (configurable)
│
├── Differential Taxation (§25a UStG)
│   ├── Per-product flag
│   ├── Prevent mixed carts (differential + regular)
│   ├── Custom notice on product page
│   └── Cart/checkout validation
│
├── Virtual VAT (Pre-OSS Legacy)
│   ├── Maintain gross price, adjust net for buyer country
│   ├── Deprecated in favor of OSS package
│   └── Compatibility wrapper class
│
├── One Stop Shop (OSS) — Sub-Package
│   ├── Delivery threshold monitoring (€10,000 B2C)
│   ├── Auto-observe threshold via WP-Cron
│   ├── Email + admin notifications at threshold proximity
│   ├── Tax rate management per EU country
│   ├── Quarterly/monthly/yearly tax reports
│   ├── CSV export (standard + BOP-compatible for Germany)
│   ├── Tax rate auto-refresh on scheduled changes
│   └── B2B exclusion handling
│
├── EU Tax Helper — Sub-Package
│   ├── Shared utility for OSS procedure detection
│   ├── Country-to-tax-rate mapping
│   ├── Postcode-based exemptions (e.g., Canary Islands)
│   └── B2B + VAT ID interaction logic
│
├── Split Tax Calculation
│   ├── Shipping costs taxed proportionally to cart tax rates
│   ├── Fee tax split calculation
│   └── Hooks into WC tax calculation pipeline
│
└── Photovoltaic Systems
    ├── Per-product eligibility flag
    ├── Checkout checkbox for buyer eligibility
    ├── Zero-tax rate application when conditions met
    └── Country-specific legal text placeholders
```

### 5.6 Payment Gateways

```
Built-in Gateways
├── SEPA Direct Debit (Lastschrift)
│   ├── extends WC_Payment_Gateway
│   ├── Checkout Fields: IBAN, BIC, Account Holder
│   ├── IBAN validation (built-in library)
│   ├── Field encryption (AES, with key management)
│   ├── SEPA mandate generation (PDF, Pro)
│   ├── SEPA XML export for bank transfer
│   ├── Pre-notification system (configurable days before debit)
│   ├── Mandate reference generation
│   ├── Order admin panel: SEPA data display + XML download
│   ├── Batch XML export for multiple orders
│   └── Data anonymization support
│
└── Pay by Invoice (Kauf auf Rechnung)
    ├── Simple gateway, no external API
    ├── Configurable payment instructions
    ├── Optionally restricted to certain customer roles
    └── Best integration with PDF invoice system (Pro)
```

### 5.7 Shipment Management (Shiptastic Package)

```
Shiptastic for WooCommerce (formerly Germanized Shipments)
├── Data Model
│   ├── Custom DB tables: wc_gzd_shipments, wc_gzd_shipment_items
│   ├── Shipment object (extends WC_Data)
│   │   ├── Types: simple, return
│   │   ├── Statuses: draft, processing, shipped, delivered, returned
│   │   ├── Address splitting (street/number parsing, German format)
│   │   ├── Tracking URL generation
│   │   ├── Pickup location support
│   │   └── Weight/dimensions management
│   └── ShipmentItem (linked to WC_Order_Item)
│
├── Order Integration
│   ├── Shipment meta box on order edit screen
│   ├── Auto-create shipments on order status change (configurable)
│   ├── Multiple shipments per order support
│   ├── Packing algorithm (auto-select packaging based on items)
│   └── Commercial/pro-forma invoice generation
│
├── Shipping Providers
│   ├── Abstract ShippingProvider interface
│   ├── ShippingProviderAuto (for API-connected providers)
│   ├── Built-in: DHL, Deutsche Post, UPS (via integration packages)
│   ├── Manual provider (tracking URL only)
│   └── Provider registry with settings UI
│
├── Label System
│   ├── Label generation via carrier APIs
│   ├── Custom upload directory (wp-content/uploads/wc-gzd-*)
│   ├── Auto-label on shipment status change
│   └── Return label generation
│
├── Customer-Facing
│   ├── Shipment notification emails
│   ├── Tracking in customer account
│   ├── Return request flow (customer-initiated)
│   └── Pickup location selection in checkout
│
├── REST API Extensions
│   ├── Shipment CRUD endpoints
│   └── Store API routes for pickup locations (Block checkout)
│
└── Carrier Integrations (Sub-Packages)
    ├── shiptastic-integration-for-dhl/
    │   ├── DHL Paket API integration
    │   ├── Preferred delivery services (day, time, location)
    │   ├── DHL Warenpost
    │   ├── Packstation/pickup location support
    │   └── Returns label generation
    └── shiptastic-integration-for-ups/
```

### 5.8 Legal Pages & Content

```
Legal Pages System
├── Auto-Generated Pages on Install
│   ├── Terms & Conditions (AGB)
│   ├── Cancellation/Revocation Policy (Widerrufsbelehrung)
│   ├── Privacy Policy (Datenschutzerklärung)
│   ├── Imprint (Impressum)
│   ├── Shipping Costs (Versandkosten)
│   ├── Payment Methods (Zahlungsmethoden)
│   └── Data Security (Datensicherheit)
│
├── Page Linking
│   ├── wp_options: woocommerce_{page_slug}_page_id
│   ├── Permalink helpers: wc_gzd_get_page_permalink('terms')
│   └── Used in checkbox labels, email attachments, frontend notices
│
├── Shortcodes
│   ├── [revocation_form]         # Online withdrawal/revocation request form
│   ├── [payment_methods_info]    # Payment methods overview
│   ├── [gzd_product_unit_price]  # Product unit price (PageBuilder support)
│   ├── [gzd_product_units]       # Product units
│   ├── [gzd_product_delivery_time] # Delivery time
│   ├── [gzd_product_tax_notice]  # Tax notice
│   ├── [gzd_product_shipping_notice] # Shipping notice
│   ├── [gzd_product_defect_description] # Defect description
│   ├── [gzd_product_cart_desc]   # Mini cart description
│   └── [trusted_shops_badge]     # Trusted Shops badge
│
├── Revocation Form
│   ├── Frontend form submission
│   ├── Email notification to admin + customer
│   └── Integration with EU Withdrawal Button package
│
└── EU Withdrawal Button (Sub-Package)
    ├── EU Directive 2023/2673 compliance
    ├── Button displayed on order details page
    └── Form-based withdrawal request flow
```

### 5.9 Structured Data / Schema.org

```
Structured Data Enhancements
├── Filter: woocommerce_structured_data_product
├── Additions:
│   ├── GTIN (gtin / gtin13 / gtin8)
│   ├── MPN
│   ├── Delivery time → shippingDetails.deliveryTime
│   ├── Unit price → offers.priceSpecification
│   ├── Manufacturer → brand / manufacturer
│   └── Food: nutrition information
└── Fallback: global_unique_id for Woo's built-in GTIN field
```

### 5.10 WooCommerce Blocks Integration

```
Block Integration
├── Checkout Block
│   ├── Legal checkboxes as block components
│   ├── Order submit button customization
│   ├── Shopmark injection via render_block filters
│   └── Store API schema extensions for GZD product data
│
├── Product Blocks
│   ├── Product Grid Block: inject shopmarks via DOM manipulation
│   │   └── DOMDocument-based HTML injection at XPath locations
│   ├── Featured Product Block: filter render output
│   ├── Cart Block: shopmark fragments
│   └── Mini Cart Block: delivery time + legal info
│
├── Custom Blocks (assets/js/blocks/)
│   ├── Built with @wordpress/scripts
│   ├── Registered via block.json
│   └── React components for block-based checkout
│
└── Store API Extensions
    ├── Product data extension (unit price, delivery time, etc.)
    ├── Cart item data extension
    └── Checkout validation hooks
```

### 5.11 REST API Extensions

```
REST API Layer
├── Extends WooCommerce REST API v2
├── Product Endpoints: additional fields
│   ├── _unit, _unit_base, _unit_product, _unit_prices
│   ├── _delivery_time (term object)
│   ├── _sale_price_label, _sale_price_regular_label
│   ├── _mini_desc
│   ├── _differential_taxation, _free_shipping
│   ├── _is_service, _is_used_good, _is_defective_copy
│   ├── _defect_description
│   ├── _min_age
│   ├── Food-specific fields
│   └── Manufacturer / GPSR fields
├── Order Endpoints: checkbox data, legal info
└── Variation Endpoints: per-variation GZD data
```

### 5.12 Product CSV Import/Export

```
CSV Extension
├── Export: additional columns for all GZD product fields
├── Import: parse and save GZD fields from CSV
├── Column mapping in WooCommerce import wizard
└── Variation support for all extended fields
```

### 5.13 Compatibility Layer

```
Third-Party Compatibility
├── Theme Compatibility
│   ├── Per-theme classes with hook adjustments
│   ├── Shopmark priority/hook overrides
│   └── Theme detection + auto-configuration
│
├── Plugin Compatibility (includes/compatibility/)
│   ├── WooCommerce Role-Based Pricing
│   ├── WooCommerce Subscriptions
│   ├── WPML / Polylang
│   ├── Elementor / Divi Builder
│   ├── Klarna Checkout
│   ├── PayPal Payments
│   └── Various caching plugins
│
└── WooCommerce Feature Compatibility
    ├── HPOS (High Performance Order Storage) → declared compatible
    ├── Cart/Checkout Blocks → declared compatible
    └── Custom Order Tables → declared compatible
```

### 5.14 GDPR Compliance

```
GDPR Features
├── Data Export
│   ├── Hook into WordPress personal data exporter
│   ├── Export GZD-specific order meta (checkbox states, etc.)
│   └── Export SEPA direct debit data
│
├── Data Erasure
│   ├── Hook into WordPress personal data eraser
│   ├── Anonymize SEPA payment details
│   └── Clean up activation data
│
├── Consent Checkboxes
│   ├── Privacy checkbox on registration
│   ├── Privacy checkbox on checkout (configurable)
│   └── Configurable checkbox for all locations
│
└── DOI (Double Opt-In)
    └── Account activation requirement (see §5.4)
```

---

## 6. Admin Settings Architecture

Settings are organized under WooCommerce → Settings → Germanized with these sub-tabs:

```
Settings Tab Structure
├── General
│   ├── Shop details (small business toggle)
│   ├── Legal page assignments
│   ├── Submit button text
│   └── Customer title field toggle
│
├── Display
│   ├── Shopmark configuration (hook + priority per location)
│   ├── Sale price label settings
│   ├── Product listings options (add-to-cart button visibility)
│   ├── Checkout display (thumbnails, product descriptions)
│   └── Mini cart settings
│
├── Shopmarks
│   ├── Single Product shopmarks
│   ├── Product Loop shopmarks
│   ├── Product Block shopmarks
│   ├── Cart shopmarks
│   └── Each: enable/disable, hook name, priority, format string
│
├── Checkboxes
│   ├── List all registered checkboxes
│   ├── Per-checkbox: enable, label, error, locations, conditions
│   ├── Add custom checkbox UI
│   └── Per-checkbox specialized settings (age, parcel delivery, etc.)
│
├── Emails
│   ├── Per-email legal page attachment config
│   └── Email-specific text overrides
│
├── Double Opt-In
│   ├── Enable/disable
│   ├── Activation email settings
│   ├── Cleanup interval
│   └── Checkout blocking toggle
│
├── OSS (One Stop Shop)
│   ├── OSS participation status
│   ├── Threshold monitoring toggle
│   ├── Report generation
│   └── Tax rate management
│
├── Trusted Shops
│   └── Integration settings (badge, reviews, buyer protection)
│
├── Shipments / Shiptastic
│   ├── Global shipping settings
│   ├── Packaging management
│   ├── Notification email config
│   ├── Return settings
│   └── Per-carrier settings (DHL, UPS, etc.)
│
└── Status (WooCommerce → Status → Germanized tab)
    ├── System status checks
    ├── Template override detection
    ├── Version info
    └── Diagnostic tools (encryption key, tax table check)
```

---

## 7. Database Schema

### 7.1 WordPress Options (wp_options)

The plugin stores most configuration in `wp_options` with prefix `woocommerce_gzd_`:

```
woocommerce_gzd_small_enterprise              # bool
woocommerce_gzd_display_checkout_thumbnails    # bool
woocommerce_gzd_order_submit_btn_text          # string
woocommerce_gzd_display_{location}_{type}      # shopmark enable/disable
woocommerce_gzd_display_{location}_{type}_priority  # shopmark priority
woocommerce_gzd_display_{location}_{type}_hook # shopmark hook name
woocommerce_gzd_{page}_page_id                 # legal page IDs
woocommerce_gzd_shipping_costs_text            # configurable notice text
woocommerce_gzd_free_shipping_text             # free shipping notice text
woocommerce_gzd_enable_virtual_vat             # legacy virtual VAT
woocommerce_gzd_customer_activation            # DOI enabled
woocommerce_gzd_customer_cleanup_interval      # DOI cleanup days
woocommerce_gzd_legal_checkboxes_settings      # serialized checkbox config
... (100+ options total)
```

### 7.2 Product Meta (wp_postmeta / wc_product_meta_lookup)

All product-level GZD data stored as post meta with `_` prefix (see §5.1 for complete list).

### 7.3 User Meta

```
_woocommerce_activation           # DOI activation hash
billing_title / shipping_title    # Customer title
```

### 7.4 Order Meta

```
_parcel_delivery_opted_in         # Parcel delivery consent
_photovoltaic_system              # PV eligibility
_min_age                          # Minimum age requirement
_direct_debit_*                   # SEPA payment data (encrypted)
_checkbox_{id}                    # Legal checkbox states
```

### 7.5 Custom Tables (Shiptastic)

```sql
-- Shipments table
CREATE TABLE {prefix}wc_gzd_shipments (
    shipment_id BIGINT UNSIGNED AUTO_INCREMENT,
    shipment_date_created DATETIME,
    shipment_date_sent DATETIME,
    shipment_status VARCHAR(20),
    shipment_order_id BIGINT UNSIGNED,
    shipment_type VARCHAR(50),        -- 'simple' or 'return'
    shipment_tracking_id VARCHAR(200),
    shipment_shipping_provider VARCHAR(200),
    shipment_country VARCHAR(2),
    shipment_weight DECIMAL,
    -- ... address fields, packaging, pickup location
    PRIMARY KEY (shipment_id)
);

-- Shipment items table
CREATE TABLE {prefix}wc_gzd_shipment_items (
    shipment_item_id BIGINT UNSIGNED AUTO_INCREMENT,
    shipment_id BIGINT UNSIGNED,
    shipment_item_name TEXT,
    shipment_item_order_item_id BIGINT UNSIGNED,
    shipment_item_quantity INT,
    -- ... product details
    PRIMARY KEY (shipment_item_id)
);

-- Packaging table
CREATE TABLE {prefix}wc_gzd_packaging (
    packaging_id BIGINT UNSIGNED AUTO_INCREMENT,
    packaging_type VARCHAR(50),
    packaging_description TEXT,
    packaging_weight DECIMAL,
    packaging_length DECIMAL,
    packaging_width DECIMAL,
    packaging_height DECIMAL,
    -- ... rules and limits
    PRIMARY KEY (packaging_id)
);
```

---

## 8. Hook Architecture (Key Hooks & Filters)

### 8.1 Actions

```php
// Plugin lifecycle
do_action('woocommerce_germanized_loaded');
do_action('woocommerce_germanized_init');
do_action('woocommerce_germanized_before_init');

// Checkout
do_action('woocommerce_gzd_before_checkout_legal');
do_action('woocommerce_gzd_after_checkout_legal');
do_action('woocommerce_gzd_review_order_before_submit');
do_action('woocommerce_gzd_review_order_after_submit');

// Product display
do_action('woocommerce_gzd_single_product_legal_info');
do_action('woocommerce_gzd_product_loop_legal_info');

// Admin
do_action('woocommerce_gzd_status_{status}');
```

### 8.2 Filters

```php
// Product data
apply_filters('woocommerce_gzd_product_delivery_time_html', $html, $product);
apply_filters('woocommerce_gzd_unit_price_html', $html, $product);
apply_filters('woocommerce_gzd_shipping_costs_text', $text, $product);
apply_filters('woocommerce_gzd_tax_info_text', $text, $product);
apply_filters('woocommerce_gzd_product_is_revocation_exempt', $exempt, $product);

// Checkout
apply_filters('woocommerce_gzd_checkout_checkbox_is_checked', $checked, $id);
apply_filters('woocommerce_gzd_checkout_checkbox_is_visible', $visible, $id);
apply_filters('woocommerce_gzd_enable_force_pay_order', $enable, $order);

// Shopmarks
apply_filters('woocommerce_gzd_shopmark_{type}_default_priority', $priority);
apply_filters('woocommerce_gzd_shopmark_{type}_default_filter', $hook_name);
apply_filters('woocommerce_gzd_shopmark_is_enabled', $enabled, $shopmark);

// Legal checkboxes
apply_filters('woocommerce_gzd_legal_checkbox_{id}_label', $label);
apply_filters('woocommerce_gzd_legal_checkbox_{location}_{id}_validate', $valid);
apply_filters('woocommerce_gzd_legal_checkbox_show_for_categories', $cats, $cb);
apply_filters('woocommerce_gzd_legal_checkbox_show_for_payment_method', $show, $method, $cb);

// Templates
apply_filters('woocommerce_germanized_filter_template', $template, $name, $base);

// Emails
apply_filters('woocommerce_germanized_email_template_hook', $file, $template, $base);
```

---

## 9. Recommended Build Plan

### Phase 1: Core Foundation (Weeks 1-3)

1. **Plugin scaffold** — bootstrap, autoloader (PSR-4 + legacy), WC dependency check, HPOS/Blocks compatibility declaration
2. **Settings framework** — WC Settings tab registration with sub-tabs, option storage patterns
3. **Shopmark system** — Shopmark class, Shopmarks registry, location/type/hook/priority configuration, admin UI for shopmark management
4. **Product data extension** — GZD product decorator, custom taxonomies (delivery times, units, price labels), product meta box in admin, REST API extension
5. **Template system** — Template overriding mechanism (theme → plugin fallback), core templates for shopmark output

### Phase 2: Checkout & Legal (Weeks 4-6)

6. **Legal checkbox system** — Checkbox model, manager/registry, admin CRUD UI, frontend rendering, AJAX fragment refresh, server-side validation
7. **Checkout modifications** — Button solution (submit button text + layout), legal checkboxes in checkout, order notes on submission, custom fields (title), product table enhancements
8. **Legal pages** — Auto-create pages on install, permalink helpers, shortcodes, revocation form
9. **Email attachments** — Per-email legal page content injection, custom email classes (DOI activation, order paid)

### Phase 3: Tax & Compliance (Weeks 7-9)

10. **Tax systems** — Small business regulation, differential taxation, split tax calculation for shipping, photovoltaic zero-tax
11. **OSS package** — Threshold monitoring, tax reports, CSV export, auto tax rate refresh
12. **DOI system** — Activation hash generation, activation email, URL verification, cleanup cron, checkout blocking
13. **GDPR** — Data exporter/eraser hooks, consent checkbox management

### Phase 4: Payment & Shipping (Weeks 10-12)

14. **SEPA Direct Debit** — Gateway class, IBAN validation, field encryption, SEPA XML export, mandate system, pre-notification
15. **Invoice gateway** — Simple gateway with payment instructions
16. **Shipment management** — Custom tables, shipment data model, order integration, auto-creation, status management, notification emails
17. **Shipping provider framework** — Abstract provider, manual provider, tracking URL system

### Phase 5: Advanced Features (Weeks 13-16)

18. **Food compliance** — Nutrient taxonomy, allergen management, ingredient editor with allergen highlighting, Nutri-Score, deposit system, drained weight / net quantity
19. **GPSR / Manufacturer** — Manufacturer taxonomy, responsible person fields, safety documents
20. **Blocks integration** — Checkout block components, product block shopmark injection (DOM/XPath-based), Store API extensions
21. **CSV import/export** — Extended columns for all GZD fields, variation support
22. **Compatibility layer** — Theme detection, plugin-specific adapters (Elementor, WPML, PayPal, etc.)

### Phase 6: Polish & Pro Features (Weeks 17-20)

23. **Structured data** — Schema.org enrichment for products
24. **Setup wizard** — Guided onboarding for initial configuration
25. **Admin status page** — WC Status tab with diagnostics
26. **Pro feature stubs** — PDF invoices, multistep checkout, VAT ID validation, delayed contract conclusion, automatic unit price calculation
27. **Carrier integrations** — DHL Paket API, Deutsche Post, UPS (as separate packages)
28. **Testing** — PHPUnit test suites, Docker test environment

---

## 10. Key Design Decisions for Your Clone

### 10.1 Use Modern PHP Patterns
- Use PHP 8.0+ features (typed properties, match expressions, enums for shopmark types)
- Full PSR-4 autoloading from the start (no legacy class map)
- Dependency injection where practical

### 10.2 Modular Package Architecture
- Each major feature area (OSS, Shipments, Carrier Integrations) as a separate Composer package
- Feature flags / wp_options to enable/disable modules
- Clear interfaces between modules

### 10.3 Database Strategy
- Use WooCommerce HPOS APIs for order data from the start
- Custom tables for shipments (as Germanized does)
- Consider using WooCommerce's Data Store pattern for custom data types

### 10.4 Block-First Approach
- Build checkout modifications as Block Extensions (not just classic checkout hooks)
- Use Store API extensions for product data
- React components for admin settings where complex UI is needed

### 10.5 Internationalization Strategy
- English as primary language, with .pot file generation
- German translations included from day one
- WPML/Polylang compatibility via wpml-config.xml
- Consider supporting AT/CH market variations

### 10.6 Testing Strategy
- Docker-based WordPress + WooCommerce test environment
- PHPUnit for unit and integration tests
- E2E tests with Playwright for checkout flow validation
- WooCommerce REST API test coverage for extended endpoints

---

## 11. External Service Integrations

| Service | Integration Type | Feature |
|---|---|---|
| DHL Paket API | REST API | Label generation, tracking, pickup locations |
| Deutsche Post | REST API | Warenpost labels |
| UPS | REST API | Label generation, tracking |
| EU VAT (VIES) | SOAP API | VAT ID validation (Pro) |
| Trusted Shops | JavaScript Widget | Trust badge, reviews, buyer protection |
| lexoffice / sevDesk | REST API | Accounting integration (Pro) |
| BZSt (German tax authority) | CSV Export | OSS tax report format |

---

## 12. Licensing & Legal Notes

The original Germanized plugin is released under **GPL-3.0+**, which means:
- You may study the code architecture and patterns
- You may create a new plugin inspired by the same functionality
- You must NOT copy code verbatim and must write your own implementation
- Your clone should have its own unique branding, naming, and UI design
- Pro features are under a separate commercial license — implement equivalents from scratch

---

## 13. References

| Resource | URL |
|---|---|
| Main Repository | `github.com/vendidero/woocommerce-germanized` |
| WordPress.org | `wordpress.org/plugins/woocommerce-germanized/` |
| Official Site | `vendidero.com/woocommerce-germanized` |
| Feature Overview | `vendidero.com/woocommerce-germanized/features` |
| OSS Plugin | `wordpress.org/plugins/one-stop-shop-woocommerce/` |
| Shiptastic | `wordpress.org/plugins/shiptastic-for-woocommerce/` |
| DHL Integration | `github.com/vendidero/woocommerce-germanized-dhl` |
| Shipments Package | `github.com/vendidero/woocommerce-germanized-shipments` |
| EU Tax Helper | `github.com/vendidero/woocommerce-eu-tax-helper` |
| Vendidero Org | `github.com/vendidero` (12 repositories) |
