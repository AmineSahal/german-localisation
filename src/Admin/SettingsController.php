<?php
/**
 * WooCommerce Settings tab: German Localizations.
 *
 * Provides a top-level WC settings tab with horizontal pill sub-navigation
 * and section-specific fields rendered via the WC Settings API.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Admin;

defined( 'ABSPATH' ) || exit;

final class SettingsController {

    /** @var array<string,string> Sub-section slug => label. */
    private const SECTIONS = [
        ''                => 'Dashboard',
        'price_display'   => 'Price Display',
        'checkout'        => 'Checkout',
        'emails'          => 'Emails',
        'double_opt_in'   => 'Double Opt-In',
        'tax_oss'         => 'Tax & OSS',
        'epr_packaging'   => 'EPR & Packaging',
        'gpsr'            => 'GPSR',
        'payment_gateways'=> 'Payment Gateways',
        'tools'           => 'Tools',
    ];

    public function __construct() {
        add_filter( 'woocommerce_settings_tabs_array', [ $this, 'add_tab' ], 50 );
        add_action( 'woocommerce_settings_tabs_german_localizations', [ $this, 'output' ] );
        add_action( 'woocommerce_update_options_german_localizations', [ $this, 'save' ] );
        add_action( 'woocommerce_sections_german_localizations', [ $this, 'output_sections' ] );
    }

    /* ------------------------------------------------------------------
     * Tab registration
     * ----------------------------------------------------------------*/

    public function add_tab( array $tabs ): array {
        $tabs['german_localizations'] = 'German Localizations';
        return $tabs;
    }

    /* ------------------------------------------------------------------
     * Section pills
     * ----------------------------------------------------------------*/

    public function output_sections(): void {
        $current = $this->current_section();
        echo '<ul class="subsubsub grloc-settings-pills">';
        $links = [];
        foreach ( self::SECTIONS as $slug => $label ) {
            $url     = admin_url( 'admin.php?page=wc-settings&tab=german_localizations&section=' . $slug );
            $class   = $current === $slug ? 'current' : '';
            $links[] = sprintf(
                '<li><a href="%s" class="%s">%s</a></li>',
                esc_url( $url ),
                esc_attr( $class ),
                esc_html( $label )
            );
        }
        echo implode( ' | ', $links );
        echo '</ul><br class="clear" />';
    }

    /* ------------------------------------------------------------------
     * Output
     * ----------------------------------------------------------------*/

    public function output(): void {
        $section = $this->current_section();

        if ( '' === $section ) {
            Dashboard::instance()->render();
            return;
        }

        $fields = $this->get_fields( $section );
        \WC_Admin_Settings::output_fields( $fields );
    }

    /* ------------------------------------------------------------------
     * Save
     * ----------------------------------------------------------------*/

    public function save(): void {
        $section = $this->current_section();
        if ( '' === $section ) {
            return; // Dashboard has nothing to save.
        }

        $fields = $this->get_fields( $section );
        \WC_Admin_Settings::save_fields( $fields );
    }

    /* ------------------------------------------------------------------
     * Field definitions per section
     * ----------------------------------------------------------------*/

    /**
     * @return array<int,array<string,mixed>>
     */
    private function get_fields( string $section ): array {
        return match ( $section ) {
            'price_display'    => $this->fields_price_display(),
            'checkout'         => $this->fields_checkout(),
            'emails'           => $this->fields_emails(),
            'double_opt_in'    => $this->fields_double_opt_in(),
            'tax_oss'          => $this->fields_tax_oss(),
            'epr_packaging'    => $this->fields_epr_packaging(),
            'gpsr'             => $this->fields_gpsr(),
            'payment_gateways' => $this->fields_payment_gateways(),
            'tools'            => $this->fields_tools(),
            default            => [],
        };
    }

    /* --- Price Display ------------------------------------------------*/

    private function fields_price_display(): array {
        return [
            [
                'title' => 'Price Display',
                'type'  => 'title',
                'id'    => 'grloc_price_display_options',
                'desc'  => 'Configure how product prices are displayed to comply with German price regulations (PAngV).',
            ],
            [
                'title'   => 'Show Unit Price',
                'desc'    => 'Display the base/unit price next to the product price.',
                'id'      => 'grloc_show_unit_price',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Unit Price Format',
                'desc'    => 'Use placeholders: {price}, {unit}.',
                'id'      => 'grloc_unit_price_text',
                'type'    => 'text',
                'default' => '{price} / {unit}',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Show Shipping Info',
                'desc'    => 'Display shipping cost link below the price.',
                'id'      => 'grloc_show_shipping_info',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Shipping Info Text',
                'desc'    => 'Use {url} for the shipping costs page link.',
                'id'      => 'grloc_shipping_info_text',
                'type'    => 'text',
                'default' => 'plus <a href="{url}">shipping costs</a>',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Free Shipping Text',
                'desc'    => 'Shown when free shipping applies.',
                'id'      => 'grloc_free_shipping_text',
                'type'    => 'text',
                'default' => 'Free shipping',
            ],
            [
                'title'   => 'Show Tax Info',
                'desc'    => 'Display VAT information below the price.',
                'id'      => 'grloc_show_tax_info',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Tax Info (Incl. VAT)',
                'desc'    => 'Use {tax_rate} placeholder.',
                'id'      => 'grloc_tax_info_text_incl',
                'type'    => 'text',
                'default' => 'Includes {tax_rate}% VAT',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Tax Info (Excl. VAT)',
                'desc'    => 'Use {tax_rate} placeholder.',
                'id'      => 'grloc_tax_info_text_excl',
                'type'    => 'text',
                'default' => 'Excl. {tax_rate}% VAT',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Show Delivery Time',
                'desc'    => 'Display delivery time on product pages.',
                'id'      => 'grloc_show_delivery_time',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Delivery Time Text',
                'desc'    => 'Use {time} placeholder.',
                'id'      => 'grloc_delivery_time_text',
                'type'    => 'text',
                'default' => 'Delivery time: {time}',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Show Price Label',
                'desc'    => 'Display price labels (e.g. "from", "RRP") when assigned.',
                'id'      => 'grloc_show_price_label',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Differential Taxation Text',
                'desc'    => 'Shown for products using margin scheme taxation (&sect;25a UStG).',
                'id'      => 'grloc_differential_tax_text',
                'type'    => 'textarea',
                'default' => 'Differential taxation per &sect;25a UStG. VAT is not shown separately.',
                'css'     => 'min-width:350px; height:60px;',
            ],
            [
                'title'   => 'Small Business Text',
                'desc'    => 'Shown when the store operates under the small business regulation (&sect;19 UStG).',
                'id'      => 'grloc_small_business_text',
                'type'    => 'textarea',
                'default' => 'Small business per &sect;19 UStG, no VAT charged.',
                'css'     => 'min-width:350px; height:60px;',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_price_display_options',
            ],
        ];
    }

    /* --- Checkout -----------------------------------------------------*/

    private function fields_checkout(): array {
        return [
            [
                'title' => 'Checkout',
                'type'  => 'title',
                'id'    => 'grloc_checkout_options',
                'desc'  => 'Configure checkout page compliance options.',
            ],
            [
                'title'   => 'Order Button Text',
                'desc'    => 'German law requires a binding purchase indication.',
                'id'      => 'grloc_checkout_button_text',
                'type'    => 'text',
                'default' => 'Buy Now (binding order)',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Show Product Thumbnails',
                'desc'    => 'Display product thumbnails in the order review table.',
                'id'      => 'grloc_show_product_thumbnails',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Show Product Short Description',
                'desc'    => 'Display product short descriptions in the order review.',
                'id'      => 'grloc_show_product_description',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Show Title/Salutation Field',
                'desc'    => 'Add a title field (Mr./Mrs.) to billing address.',
                'id'      => 'grloc_show_title_field',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Show Order Total Box',
                'desc'    => 'Display a prominent total cost box above the order button.',
                'id'      => 'grloc_show_checkout_total_box',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Terms Checkbox Text',
                'desc'    => 'Use {url} for the terms page link.',
                'id'      => 'grloc_checkbox_terms_text',
                'type'    => 'textarea',
                'default' => 'I have read and accept the <a href="{url}">Terms & Conditions</a>.',
                'css'     => 'min-width:350px; height:60px;',
            ],
            [
                'title'   => 'Revocation Checkbox Text',
                'desc'    => 'Use {url} for the revocation page link.',
                'id'      => 'grloc_checkbox_revocation_text',
                'type'    => 'textarea',
                'default' => 'I have read the <a href="{url}">Revocation Policy</a>.',
                'css'     => 'min-width:350px; height:60px;',
            ],
            [
                'title'   => 'Privacy Checkbox Text',
                'desc'    => 'Use {url} for the privacy page link.',
                'id'      => 'grloc_checkbox_privacy_text',
                'type'    => 'textarea',
                'default' => 'I have read and accept the <a href="{url}">Privacy Policy</a>.',
                'css'     => 'min-width:350px; height:60px;',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_checkout_options',
            ],
        ];
    }

    /* --- Emails -------------------------------------------------------*/

    private function fields_emails(): array {
        return [
            [
                'title' => 'Emails',
                'type'  => 'title',
                'id'    => 'grloc_email_options',
                'desc'  => 'Configure legal attachments and footer text for WooCommerce emails.',
            ],
            [
                'title'   => 'Attach Terms & Conditions PDF',
                'desc'    => 'Attach a PDF of the terms page to order confirmation emails.',
                'id'      => 'grloc_attach_terms_pdf',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => 'Attach Revocation PDF',
                'desc'    => 'Attach a PDF of the revocation policy to order confirmation emails.',
                'id'      => 'grloc_attach_revocation_pdf',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => 'Legal Footer Text',
                'desc'    => 'Appended to all WooCommerce emails. Supports HTML.',
                'id'      => 'grloc_email_footer_legal',
                'type'    => 'textarea',
                'default' => '',
                'css'     => 'min-width:350px; height:100px;',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_email_options',
            ],
        ];
    }

    /* --- Double Opt-In ------------------------------------------------*/

    private function fields_double_opt_in(): array {
        return [
            [
                'title' => 'Double Opt-In',
                'type'  => 'title',
                'id'    => 'grloc_doi_options',
                'desc'  => 'Require email verification before customer accounts become active.',
            ],
            [
                'title'   => 'Enable Double Opt-In',
                'desc'    => 'New customer registrations must confirm their email address.',
                'id'      => 'grloc_doi_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => 'Confirmation Email Subject',
                'id'      => 'grloc_doi_email_subject',
                'type'    => 'text',
                'default' => 'Please confirm your registration',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Redirect After Confirmation',
                'desc'    => 'Select a page to redirect customers to after confirming their email.',
                'id'      => 'grloc_doi_redirect_page',
                'type'    => 'single_select_page',
                'default' => '',
                'class'   => 'wc-enhanced-select-nostd',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'             => 'Activation Link Validity (hours)',
                'desc'              => 'How long the confirmation link remains valid.',
                'id'                => 'grloc_doi_activation_time',
                'type'              => 'number',
                'default'           => 48,
                'custom_attributes' => [ 'min' => 1, 'max' => 168 ],
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_doi_options',
            ],
        ];
    }

    /* --- Tax & OSS ----------------------------------------------------*/

    private function fields_tax_oss(): array {
        return [
            [
                'title' => 'Tax & OSS',
                'type'  => 'title',
                'id'    => 'grloc_tax_oss_options',
                'desc'  => 'One-Stop-Shop (OSS) and general German tax settings.',
            ],
            [
                'title'   => 'Small Business Regulation (&sect;19 UStG)',
                'desc'    => 'Enable if your business is exempt from charging VAT.',
                'id'      => 'grloc_small_business',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => 'Enable OSS Support',
                'desc'    => 'Apply destination-country VAT rates for EU cross-border B2C sales.',
                'id'      => 'grloc_oss_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'             => 'OSS Threshold (EUR)',
                'desc'              => 'Annual EU-wide distance selling threshold.',
                'id'                => 'grloc_oss_threshold',
                'type'              => 'number',
                'default'           => 10000,
                'custom_attributes' => [ 'min' => 0 ],
                'css'               => 'width:120px;',
            ],
            [
                'title'   => 'Auto-Import EU Tax Rates',
                'desc'    => 'Automatically create/update WooCommerce tax rates for all EU countries.',
                'id'      => 'grloc_auto_import_rates',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_tax_oss_options',
            ],
        ];
    }

    /* --- EPR & Packaging ----------------------------------------------*/

    private function fields_epr_packaging(): array {
        return [
            [
                'title' => 'EPR & Packaging',
                'type'  => 'title',
                'id'    => 'grloc_epr_options',
                'desc'  => 'Extended Producer Responsibility and German Packaging Act (VerpackG) compliance.',
            ],
            [
                'title'   => 'Enable EPR Module',
                'desc'    => 'Track packaging data per order for reporting obligations.',
                'id'      => 'grloc_epr_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => 'LUCID Registration Number',
                'desc'    => 'Your LUCID packaging register number (e.g., DE1234567890123).',
                'id'      => 'grloc_lucid_number',
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Display LUCID on Imprint',
                'desc'    => 'Show the LUCID number on your imprint page automatically.',
                'id'      => 'grloc_show_lucid_on_imprint',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'title'   => 'Packaging Report Email',
                'desc'    => 'Email address to receive packaging weight summaries.',
                'id'      => 'grloc_packaging_report_email',
                'type'    => 'email',
                'default' => '',
                'css'     => 'min-width:350px;',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_epr_options',
            ],
        ];
    }

    /* --- GPSR ---------------------------------------------------------*/

    private function fields_gpsr(): array {
        return [
            [
                'title' => 'GPSR',
                'type'  => 'title',
                'id'    => 'grloc_gpsr_options',
                'desc'  => 'General Product Safety Regulation (EU) 2023/988 compliance.',
            ],
            [
                'title'   => 'Enable GPSR Module',
                'desc'    => 'Display manufacturer and EU responsible person information on product pages.',
                'id'      => 'grloc_gpsr_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => 'Default Manufacturer',
                'desc'    => 'Select a default manufacturer for products without an explicit assignment.',
                'id'      => 'grloc_gpsr_manufacturer_default',
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'EU Responsible Person',
                'desc'    => 'Name and address of the EU responsible person (required for non-EU manufacturers).',
                'id'      => 'grloc_gpsr_eu_responsible',
                'type'    => 'textarea',
                'default' => '',
                'css'     => 'min-width:350px; height:80px;',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_gpsr_options',
            ],
        ];
    }

    /* --- Payment Gateways ---------------------------------------------*/

    private function fields_payment_gateways(): array {
        return [
            [
                'title' => 'Payment Gateways',
                'type'  => 'title',
                'id'    => 'grloc_gateway_options',
                'desc'  => 'Payment-related legal compliance settings.',
            ],
            [
                'title'   => 'Enable Surcharge Display',
                'desc'    => 'Show any gateway surcharges clearly before order confirmation.',
                'id'      => 'grloc_gateway_surcharge_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => 'Show Gateway Icons',
                'desc'    => 'Display payment method icons on product pages and footer.',
                'id'      => 'grloc_gateway_icons_enabled',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_gateway_options',
            ],
        ];
    }

    /* --- Tools --------------------------------------------------------*/

    private function fields_tools(): array {
        return [
            [
                'title' => 'Tools',
                'type'  => 'title',
                'id'    => 'grloc_tools_options',
                'desc'  => 'Import, export, and reset plugin settings.',
            ],
            [
                'title'   => 'Delete Data on Uninstall',
                'desc'    => 'Remove all plugin data when the plugin is deleted. If disabled, data is preserved for re-installation.',
                'id'      => 'grloc_delete_data_on_uninstall',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_tools_options',
            ],
            [
                'title' => 'Export / Import',
                'type'  => 'title',
                'id'    => 'grloc_tools_export_import',
                'desc'  => '<button type="button" class="button grloc-export-btn">Export Settings</button> '
                         . '<button type="button" class="button grloc-import-btn">Import Settings</button> '
                         . '<button type="button" class="button button-link-delete grloc-reset-btn">Reset to Defaults</button>'
                         . '<input type="file" id="grloc-import-file" accept=".json" style="display:none;" />'
                         . '<div id="grloc-import-preview" style="display:none;margin-top:10px;"></div>',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_tools_export_import',
            ],
        ];
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ----------------------------------------------------------------*/

    private function current_section(): string {
        // phpcs:ignore WordPress.Security.NonceVerification
        return isset( $_GET['section'] ) ? sanitize_key( $_GET['section'] ) : '';
    }
}
