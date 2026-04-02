<?php
/**
 * All plugin shortcodes.
 *
 * Registers and renders shortcodes for legal content, product data,
 * and compliance information.
 *
 * @package GermanLocalizations\Legal
 */

namespace GermanLocalizations\Legal;

defined( 'ABSPATH' ) || exit;

final class Shortcodes {

    public function __construct() {
        // Legal / informational shortcodes.
        add_shortcode( 'grloc_unit_price', [ $this, 'render_unit_price' ] );
        add_shortcode( 'grloc_delivery_time', [ $this, 'render_delivery_time' ] );
        add_shortcode( 'grloc_manufacturer', [ $this, 'render_manufacturer' ] );
        add_shortcode( 'grloc_responsible_person', [ $this, 'render_responsible_person' ] );
        add_shortcode( 'grloc_imprint', [ $this, 'render_imprint' ] );
        add_shortcode( 'grloc_payment_methods', [ $this, 'render_payment_methods' ] );
        add_shortcode( 'grloc_shipping_costs', [ $this, 'render_shipping_costs' ] );
        add_shortcode( 'grloc_tax_info', [ $this, 'render_tax_info' ] );

        // Note: [grloc_revocation_form] is registered by RevocationForm class.
    }

    /**
     * [grloc_unit_price] - Display the unit price for a product.
     *
     * Attributes:
     *   product_id (int) - Product ID. Defaults to current product.
     *
     * @param array<string, string>|string $atts
     */
    public function render_unit_price( array|string $atts = [] ): string {
        $atts    = shortcode_atts( [ 'product_id' => '' ], $atts, 'grloc_unit_price' );
        $product = $this->get_product( $atts['product_id'] );

        if ( ! $product ) {
            return '';
        }

        $unit_price = (float) $product->get_meta( '_grloc_unit_price' );
        $unit_base  = (float) $product->get_meta( '_grloc_unit_price_base' );
        $unit       = $this->get_product_taxonomy_name( $product, 'grloc_unit' );

        if ( $unit_price <= 0 || '' === $unit ) {
            return '';
        }

        $formatted_price = wc_price( $unit_price );
        $base_display    = $unit_base > 0 ? number_format( $unit_base, 0 ) . ' ' : '';

        return sprintf(
            '<span class="grloc-unit-price">(%s / %s%s)</span>',
            wp_kses_post( $formatted_price ),
            esc_html( $base_display ),
            esc_html( $unit ),
        );
    }

    /**
     * [grloc_delivery_time] - Display the delivery time for a product.
     *
     * Attributes:
     *   product_id (int) - Product ID. Defaults to current product.
     *
     * @param array<string, string>|string $atts
     */
    public function render_delivery_time( array|string $atts = [] ): string {
        $atts    = shortcode_atts( [ 'product_id' => '' ], $atts, 'grloc_delivery_time' );
        $product = $this->get_product( $atts['product_id'] );

        if ( ! $product ) {
            return '';
        }

        $delivery_time = $this->get_product_taxonomy_name( $product, 'grloc_delivery_time' );

        if ( '' === $delivery_time ) {
            // Fallback to product meta.
            $delivery_time = $product->get_meta( '_grloc_delivery_time_text' );
        }

        if ( '' === $delivery_time ) {
            return '';
        }

        return sprintf(
            '<span class="grloc-delivery-time">Delivery time: %s</span>',
            esc_html( $delivery_time ),
        );
    }

    /**
     * [grloc_manufacturer] - Display manufacturer information.
     *
     * Attributes:
     *   product_id (int) - Product ID. Defaults to current product.
     *
     * @param array<string, string>|string $atts
     */
    public function render_manufacturer( array|string $atts = [] ): string {
        $atts    = shortcode_atts( [ 'product_id' => '' ], $atts, 'grloc_manufacturer' );
        $product = $this->get_product( $atts['product_id'] );

        if ( ! $product ) {
            return '';
        }

        $manufacturer = $this->get_product_taxonomy_name( $product, 'grloc_manufacturer' );

        if ( '' === $manufacturer ) {
            $manufacturer = $product->get_meta( '_grloc_manufacturer_name' );
        }

        if ( '' === $manufacturer ) {
            return '';
        }

        $output = '<span class="grloc-manufacturer">';
        $output .= '<strong>Manufacturer:</strong> ' . esc_html( $manufacturer );

        // Include address if available.
        $address = $product->get_meta( '_grloc_manufacturer_address' );
        if ( $address ) {
            $output .= '<br>' . nl2br( esc_html( $address ) );
        }

        $output .= '</span>';

        return $output;
    }

    /**
     * [grloc_responsible_person] - Display the EU responsible person (GPSR).
     *
     * Attributes:
     *   product_id (int) - Product ID. Defaults to current product.
     *
     * @param array<string, string>|string $atts
     */
    public function render_responsible_person( array|string $atts = [] ): string {
        $atts    = shortcode_atts( [ 'product_id' => '' ], $atts, 'grloc_responsible_person' );
        $product = $this->get_product( $atts['product_id'] );

        if ( ! $product ) {
            return '';
        }

        $name    = $product->get_meta( '_grloc_responsible_person_name' );
        $address = $product->get_meta( '_grloc_responsible_person_address' );
        $email   = $product->get_meta( '_grloc_responsible_person_email' );
        $url     = $product->get_meta( '_grloc_responsible_person_url' );

        if ( '' === $name ) {
            // Fall back to global defaults.
            $name    = get_option( 'grloc_company_name', '' );
            $address = get_option( 'grloc_company_address', '' );
            $email   = get_option( 'grloc_company_email', '' );
        }

        if ( '' === $name ) {
            return '';
        }

        $output  = '<div class="grloc-responsible-person">';
        $output .= '<strong>EU Responsible Person:</strong><br>';
        $output .= esc_html( $name );

        if ( $address ) {
            $output .= '<br>' . nl2br( esc_html( $address ) );
        }

        if ( $email ) {
            $output .= '<br>Email: <a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
        }

        if ( $url ) {
            $output .= '<br><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>';
        }

        $output .= '</div>';

        return $output;
    }

    /**
     * [grloc_imprint] - Display imprint data from stored business details.
     *
     * @param array<string, string>|string $atts
     */
    public function render_imprint( array|string $atts = [] ): string {
        return ImprintFields::render_imprint();
    }

    /**
     * [grloc_payment_methods] - List all active WooCommerce payment methods.
     *
     * Attributes:
     *   show_icons (bool) - Whether to show gateway icons. Default: true.
     *
     * @param array<string, string>|string $atts
     */
    public function render_payment_methods( array|string $atts = [] ): string {
        $atts = shortcode_atts( [ 'show_icons' => 'true' ], $atts, 'grloc_payment_methods' );

        if ( ! function_exists( 'WC' ) ) {
            return '';
        }

        $gateways = WC()->payment_gateways()->get_available_payment_gateways();

        if ( empty( $gateways ) ) {
            return '<p class="grloc-payment-methods--empty">No payment methods are currently available.</p>';
        }

        $show_icons = filter_var( $atts['show_icons'], FILTER_VALIDATE_BOOLEAN );
        $output     = '<div class="grloc-payment-methods"><ul>';

        foreach ( $gateways as $gateway ) {
            $output .= '<li class="grloc-payment-method">';

            if ( $show_icons && $gateway->icon ) {
                $output .= '<span class="grloc-payment-method__icon">' . wp_kses_post( $gateway->get_icon() ) . '</span> ';
            }

            $output .= '<span class="grloc-payment-method__title">' . esc_html( $gateway->get_title() ) . '</span>';

            $description = $gateway->get_description();
            if ( $description ) {
                $output .= '<p class="grloc-payment-method__description">' . wp_kses_post( $description ) . '</p>';
            }

            $output .= '</li>';
        }

        $output .= '</ul></div>';

        return $output;
    }

    /**
     * [grloc_shipping_costs] - Display shipping costs notice with link.
     *
     * Attributes:
     *   text     (string) - Custom text. Supports {link} placeholder.
     *   page_key (string) - Legal page key. Default: 'shipping_costs'.
     *
     * @param array<string, string>|string $atts
     */
    public function render_shipping_costs( array|string $atts = [] ): string {
        $atts = shortcode_atts( [
            'text'     => '',
            'page_key' => 'shipping_costs',
        ], $atts, 'grloc_shipping_costs' );

        $pages = new Pages();
        $url   = $pages->get_url( $atts['page_key'] );

        if ( '' !== $atts['text'] ) {
            $text = str_replace(
                '{link}',
                $url ? '<a href="' . esc_url( $url ) . '">' : '',
                $atts['text'],
            );
            $text = str_replace( '{/link}', $url ? '</a>' : '', $text );

            return '<span class="grloc-shipping-costs">' . wp_kses_post( $text ) . '</span>';
        }

        // Default text.
        if ( $url ) {
            return sprintf(
                '<span class="grloc-shipping-costs">plus <a href="%s">shipping costs</a></span>',
                esc_url( $url ),
            );
        }

        return '<span class="grloc-shipping-costs">plus shipping costs</span>';
    }

    /**
     * [grloc_tax_info] - Display tax notice (incl/excl VAT).
     *
     * Attributes:
     *   product_id (int)    - Product ID. Defaults to current product.
     *   text_incl  (string) - Text when prices include tax.
     *   text_excl  (string) - Text when prices exclude tax.
     *
     * @param array<string, string>|string $atts
     */
    public function render_tax_info( array|string $atts = [] ): string {
        $atts = shortcode_atts( [
            'product_id' => '',
            'text_incl'  => 'incl. VAT',
            'text_excl'  => 'excl. VAT',
        ], $atts, 'grloc_tax_info' );

        if ( ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() ) {
            return '';
        }

        $product = $this->get_product( $atts['product_id'] );

        // Determine if prices include tax.
        $prices_include_tax = wc_prices_include_tax();

        if ( $product && 'yes' === $product->get_meta( '_grloc_tax_exempt' ) ) {
            return '';
        }

        $text = $prices_include_tax ? $atts['text_incl'] : $atts['text_excl'];

        // Append VAT rate if available.
        if ( $product ) {
            $tax_rates = \WC_Tax::get_rates( $product->get_tax_class() );
            if ( $tax_rates ) {
                $rate = reset( $tax_rates );
                if ( isset( $rate['rate'] ) && (float) $rate['rate'] > 0 ) {
                    $percentage  = number_format( (float) $rate['rate'], 0 );
                    $text       .= ' (' . $percentage . '%)';
                }
            }
        }

        return sprintf( '<span class="grloc-tax-info">%s</span>', esc_html( $text ) );
    }

    /* ------------------------------------------------------------------
     * Helper methods
     * ----------------------------------------------------------------*/

    /**
     * Get a WC_Product from ID or global context.
     */
    private function get_product( string|int $product_id = '' ): ?\WC_Product {
        if ( $product_id ) {
            $product = wc_get_product( (int) $product_id );
            return $product instanceof \WC_Product ? $product : null;
        }

        global $product;
        return $product instanceof \WC_Product ? $product : null;
    }

    /**
     * Get the first taxonomy term name for a product.
     */
    private function get_product_taxonomy_name( \WC_Product $product, string $taxonomy ): string {
        $terms = wp_get_post_terms( $product->get_id(), $taxonomy, [ 'fields' => 'names' ] );

        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return '';
        }

        return (string) $terms[0];
    }
}
