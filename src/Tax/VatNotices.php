<?php
/**
 * VAT notice formatting for product prices.
 *
 * Appends "incl. X% VAT" or "plus X% VAT" (depending on the WooCommerce
 * tax display setting) and an optional "plus shipping costs" link to all
 * product prices.
 *
 * @package GermanLocalizations\Tax
 */

namespace GermanLocalizations\Tax;

defined( 'ABSPATH' ) || exit;

final class VatNotices {

    private string $incl_text;
    private string $excl_text;
    private string $shipping_text;
    private string $free_shipping_text;
    private int $shipping_page_id;

    public function __construct() {
        $this->incl_text          = (string) get_option( 'grloc_tax_info_text_incl', 'Includes {tax_rate}% VAT' );
        $this->excl_text          = (string) get_option( 'grloc_tax_info_text_excl', 'Excl. {tax_rate}% VAT' );
        $this->shipping_text      = (string) get_option( 'grloc_shipping_info_text', 'plus <a href="{url}">shipping costs</a>' );
        $this->free_shipping_text = (string) get_option( 'grloc_free_shipping_text', 'Free shipping' );
        $this->shipping_page_id   = (int) get_option( 'grloc_shipping_costs_page_id', 0 );

        // Replace WooCommerce's default price suffix.
        add_filter( 'woocommerce_get_price_suffix', [ $this, 'price_suffix' ], 50, 4 );

        // Filter the "Tax" / "VAT" label.
        add_filter( 'woocommerce_countries_tax_or_vat', [ $this, 'tax_or_vat_label' ] );

        // Add shipping notice below product price on single product pages.
        add_action( 'woocommerce_single_product_summary', [ $this, 'render_shipping_notice' ], 11 );

        // Add shipping notice in loops (shop/archive pages).
        add_action( 'woocommerce_after_shop_loop_item_title', [ $this, 'render_shipping_notice_loop' ], 15 );
    }

    /**
     * Build the price suffix string.
     *
     * @param string      $suffix  Current suffix.
     * @param \WC_Product $product Product instance.
     * @param string      $price   Formatted price.
     * @param int         $qty     Quantity.
     * @return string New suffix HTML.
     */
    public function price_suffix( string $suffix, \WC_Product $product, string $price, int $qty ): string {
        // Skip for products with differential taxation (handled by DifferentialTax).
        if ( $product->get_meta( '_grloc_differential_taxation' ) === 'yes' ) {
            return $suffix;
        }

        // Skip for products with photovoltaic zero rate when declaration is active.
        if ( $product->get_meta( '_grloc_is_photovoltaic' ) === 'yes' ) {
            return $suffix;
        }

        $tax_rate     = $this->get_product_tax_rate( $product );
        $display_mode = get_option( 'woocommerce_tax_display_shop', 'incl' );

        $tax_notice = match ( $display_mode ) {
            'excl' => str_replace( '{tax_rate}', $tax_rate, $this->excl_text ),
            default => str_replace( '{tax_rate}', $tax_rate, $this->incl_text ),
        };

        return ' <span class="grloc-tax-notice">' . wp_kses_post( $tax_notice ) . '</span>';
    }

    /**
     * Return "VAT" instead of the default WooCommerce label.
     *
     * @param string $label Default label.
     * @return string Custom label.
     */
    public function tax_or_vat_label( string $label ): string {
        return 'VAT';
    }

    /**
     * Render the shipping cost notice on single product pages.
     */
    public function render_shipping_notice(): void {
        global $product;
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        echo '<span class="grloc-shipping-notice">';
        echo wp_kses_post( $this->build_shipping_notice( $product ) );
        echo '</span>';
    }

    /**
     * Render the shipping cost notice in shop loops.
     */
    public function render_shipping_notice_loop(): void {
        global $product;
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        echo '<span class="grloc-shipping-notice grloc-shipping-notice--loop">';
        echo wp_kses_post( $this->build_shipping_notice( $product ) );
        echo '</span>';
    }

    /**
     * Build the shipping notice HTML for a given product.
     *
     * @param \WC_Product $product Product instance.
     * @return string HTML string.
     */
    private function build_shipping_notice( \WC_Product $product ): string {
        // Virtual products never ship.
        if ( $product->is_virtual() ) {
            return '';
        }

        // Check if free shipping applies.
        if ( $this->product_has_free_shipping( $product ) ) {
            return $this->free_shipping_text;
        }

        // Build the "plus shipping costs" link.
        $url = '';
        if ( $this->shipping_page_id > 0 ) {
            $url = get_permalink( $this->shipping_page_id );
        }

        if ( $url ) {
            return str_replace( '{url}', esc_url( $url ), $this->shipping_text );
        }

        // Fallback: plain text without link.
        return wp_strip_all_tags( str_replace( [ '<a href="{url}">', '</a>' ], '', $this->shipping_text ) );
    }

    /**
     * Determine the applicable tax rate percentage for a product.
     *
     * Returns the highest applicable rate when multiple rates exist.
     *
     * @param \WC_Product $product Product instance.
     * @return string Tax rate as a display string (e.g., "19", "7").
     */
    private function get_product_tax_rate( \WC_Product $product ): string {
        $tax_class = $product->get_tax_class();

        // Get the base-country tax rates for this class.
        $base_location = wc_get_base_location();
        $rates = \WC_Tax::find_rates( [
            'country'   => $base_location['country'] ?? 'DE',
            'state'     => $base_location['state'] ?? '',
            'tax_class' => $tax_class,
        ] );

        if ( empty( $rates ) ) {
            return '0';
        }

        // Use the highest rate (most common scenario: single rate per class).
        $highest = 0.0;
        foreach ( $rates as $rate ) {
            $rate_value = (float) ( $rate['rate'] ?? 0 );
            if ( $rate_value > $highest ) {
                $highest = $rate_value;
            }
        }

        // Format: remove trailing zeros (19.000 -> 19, 7.500 -> 7.5).
        $formatted = rtrim( rtrim( number_format( $highest, 3, '.', '' ), '0' ), '.' );

        return $formatted;
    }

    /**
     * Check whether a product qualifies for free shipping.
     *
     * Checks product-level meta and active free-shipping methods.
     *
     * @param \WC_Product $product Product instance.
     */
    private function product_has_free_shipping( \WC_Product $product ): bool {
        // Product-level free shipping flag.
        if ( $product->get_meta( '_grloc_free_shipping' ) === 'yes' ) {
            return true;
        }

        // Check if a WooCommerce free-shipping method is active and product qualifies.
        $shipping_zones = \WC_Shipping_Zones::get_zones();
        foreach ( $shipping_zones as $zone_data ) {
            foreach ( $zone_data['shipping_methods'] as $method ) {
                if (
                    $method instanceof \WC_Shipping_Free_Shipping
                    && $method->is_enabled()
                    && $method->get_option( 'requires', '' ) === ''
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Get the configured text templates (for settings preview).
     *
     * @return array{incl: string, excl: string, shipping: string, free_shipping: string}
     */
    public function get_text_templates(): array {
        return [
            'incl'          => $this->incl_text,
            'excl'          => $this->excl_text,
            'shipping'      => $this->shipping_text,
            'free_shipping' => $this->free_shipping_text,
        ];
    }
}
