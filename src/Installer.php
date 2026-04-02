<?php
/**
 * Plugin activation handler.
 *
 * Creates default legal pages, sets default options, and flushes rewrite rules.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations;

defined( 'ABSPATH' ) || exit;

final class Installer {

    /**
     * Run on plugin activation.
     */
    public static function activate(): void {
        self::create_legal_pages();
        self::set_default_options();
        update_option( 'grloc_version', GRLOC_VERSION );
        flush_rewrite_rules();
    }

    /* ------------------------------------------------------------------
     * Legal pages
     * ----------------------------------------------------------------*/

    private static function create_legal_pages(): void {
        $pages = [
            'grloc_terms_page_id'           => [
                'title'   => 'Terms & Conditions',
                'content' => '<!-- wp:paragraph --><p>Please add your terms and conditions here.</p><!-- /wp:paragraph -->',
            ],
            'grloc_revocation_page_id'      => [
                'title'   => 'Revocation Policy',
                'content' => '<!-- wp:paragraph --><p>Please add your revocation/cancellation policy here.</p><!-- /wp:paragraph -->',
            ],
            'grloc_privacy_page_id'         => [
                'title'   => 'Privacy Policy',
                'content' => '<!-- wp:paragraph --><p>Please add your privacy policy here.</p><!-- /wp:paragraph -->',
            ],
            'grloc_imprint_page_id'         => [
                'title'   => 'Imprint',
                'content' => '<!-- wp:paragraph --><p>Please add your legal imprint (Impressum) here.</p><!-- /wp:paragraph -->',
            ],
            'grloc_shipping_costs_page_id'  => [
                'title'   => 'Shipping Costs',
                'content' => '<!-- wp:paragraph --><p>Please add your shipping cost information here.</p><!-- /wp:paragraph -->',
            ],
            'grloc_payment_methods_page_id' => [
                'title'   => 'Payment Methods',
                'content' => '<!-- wp:paragraph --><p>Please add your accepted payment methods here.</p><!-- /wp:paragraph -->',
            ],
        ];

        foreach ( $pages as $option_key => $page ) {
            $existing_id = (int) get_option( $option_key, 0 );

            // Skip if a valid page already exists.
            if ( $existing_id > 0 && get_post_status( $existing_id ) !== false ) {
                continue;
            }

            $page_id = wp_insert_post( [
                'post_title'   => $page['title'],
                'post_content' => $page['content'],
                'post_status'  => 'draft',
                'post_type'    => 'page',
                'post_author'  => get_current_user_id() ?: 1,
            ] );

            if ( ! is_wp_error( $page_id ) ) {
                update_option( $option_key, $page_id );
            }
        }
    }

    /* ------------------------------------------------------------------
     * Default options
     * ----------------------------------------------------------------*/

    private static function set_default_options(): void {
        $defaults = [
            // -- Price Display --
            'grloc_show_unit_price'           => 'yes',
            'grloc_unit_price_text'           => '{price} / {unit}',
            'grloc_show_shipping_info'        => 'yes',
            'grloc_shipping_info_text'        => 'plus <a href="{url}">shipping costs</a>',
            'grloc_free_shipping_text'        => 'Free shipping',
            'grloc_show_tax_info'             => 'yes',
            'grloc_tax_info_text_incl'        => 'Includes {tax_rate}% VAT',
            'grloc_tax_info_text_excl'        => 'Excl. {tax_rate}% VAT',
            'grloc_show_delivery_time'        => 'yes',
            'grloc_delivery_time_text'        => 'Delivery time: {time}',
            'grloc_show_price_label'          => 'yes',
            'grloc_differential_tax_text'     => 'Differential taxation per &sect;25a UStG. VAT is not shown separately.',
            'grloc_small_business_text'       => 'Small business per &sect;19 UStG, no VAT charged.',

            // -- Checkout --
            'grloc_checkout_button_text'      => 'Buy Now (binding order)',
            'grloc_show_product_thumbnails'   => 'yes',
            'grloc_show_product_description'  => 'yes',
            'grloc_show_title_field'          => 'yes',
            'grloc_show_checkout_total_box'   => 'yes',
            'grloc_checkboxes_enabled'        => [ 'terms', 'revocation', 'privacy' ],
            'grloc_checkbox_terms_text'       => 'I have read and accept the <a href="{url}">Terms & Conditions</a>.',
            'grloc_checkbox_revocation_text'  => 'I have read the <a href="{url}">Revocation Policy</a>.',
            'grloc_checkbox_privacy_text'     => 'I have read and accept the <a href="{url}">Privacy Policy</a>.',

            // -- Emails --
            'grloc_attach_terms_pdf'          => 'no',
            'grloc_attach_revocation_pdf'     => 'no',
            'grloc_email_footer_legal'        => '',

            // -- Double Opt-In --
            'grloc_doi_enabled'               => 'no',
            'grloc_doi_redirect_page'         => '',
            'grloc_doi_email_subject'         => 'Please confirm your registration',
            'grloc_doi_activation_time'       => 48,

            // -- Tax & OSS --
            'grloc_oss_enabled'               => 'no',
            'grloc_small_business'            => 'no',
            'grloc_oss_threshold'             => 10000,
            'grloc_auto_import_rates'         => 'no',

            // -- EPR & Packaging --
            'grloc_epr_enabled'               => 'no',
            'grloc_lucid_number'              => '',
            'grloc_show_lucid_on_imprint'     => 'yes',
            'grloc_packaging_report_email'    => '',

            // -- GPSR --
            'grloc_gpsr_enabled'              => 'no',
            'grloc_gpsr_manufacturer_default' => '',
            'grloc_gpsr_eu_responsible'       => '',

            // -- Payment Gateways --
            'grloc_gateway_surcharge_enabled' => 'no',
            'grloc_gateway_icons_enabled'     => 'yes',

            // -- Tools --
            'grloc_delete_data_on_uninstall'  => 'no',
        ];

        foreach ( $defaults as $key => $value ) {
            // Only set if not already present (preserves user values on re-activation).
            if ( false === get_option( $key ) ) {
                update_option( $key, $value );
            }
        }
    }
}
