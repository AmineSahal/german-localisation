<?php
/**
 * Unit Price handling.
 *
 * Calculates, formats, and displays the per-unit price (Grundpreis) as
 * required by German price indication regulations (PAngV).
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class UnitPrice {

    /**
     * Register WooCommerce hooks.
     */
    public static function init(): void {
        add_filter( 'woocommerce_get_price_html', [ self::class, 'filter_price_html' ], 50, 2 );
        add_filter( 'woocommerce_available_variation', [ self::class, 'add_variation_unit_price' ], 10, 3 );
    }

    /**
     * Calculate the unit price.
     *
     * Formula: (product_price / product_quantity) * base_quantity
     *
     * @param float $product_price    The current product price.
     * @param float $product_quantity The quantity the product is sold in (e.g. 500 for 500g).
     * @param float $base_quantity    The base quantity to normalise to (e.g. 1000 for 1kg).
     * @return float The calculated unit price, or 0.0 on invalid input.
     */
    public static function calculate( float $product_price, float $product_quantity, float $base_quantity ): float {
        if ( $product_quantity <= 0.0 || $base_quantity <= 0.0 ) {
            return 0.0;
        }

        if ( $product_price <= 0.0 ) {
            return 0.0;
        }

        return ( $product_price / $product_quantity ) * $base_quantity;
    }

    /**
     * Format a unit price for display.
     *
     * @param float  $unit_price The calculated unit price.
     * @param string $unit_slug  The unit slug/label (e.g. 'kg', 'l', 'm').
     * @param float  $base_quantity The base quantity (e.g. 1, 100).
     * @return string Formatted string like "€9.98 / 1 kg" or empty if not applicable.
     */
    public static function format( float $unit_price, string $unit_slug, float $base_quantity = 1.0 ): string {
        if ( $unit_price <= 0.0 || '' === $unit_slug ) {
            return '';
        }

        $formatted_price = wc_price( $unit_price );
        $base_display    = self::format_base_quantity( $base_quantity );

        return sprintf(
            '<span class="grloc-unit-price unit-price">(%s / %s%s)</span>',
            wp_kses_post( $formatted_price ),
            esc_html( $base_display ),
            esc_html( $unit_slug )
        );
    }

    /**
     * Generate the complete unit price HTML for a decorated product.
     *
     * @param Decorator $decorator The product decorator.
     * @return string HTML string, or empty if unit price is not applicable.
     */
    public static function get_unit_price_html( Decorator $decorator ): string {
        $unit = $decorator->get_unit();
        if ( '' === $unit ) {
            return '';
        }

        $product_quantity = $decorator->get_product_quantity();
        $base_quantity    = $decorator->get_base_quantity();

        if ( $product_quantity <= 0.0 ) {
            return '';
        }

        // Determine which unit price to use.
        $unit_price = self::resolve_unit_price( $decorator );

        if ( $unit_price <= 0.0 ) {
            return '';
        }

        return self::format( $unit_price, $unit, $base_quantity );
    }

    /**
     * Filter: append unit price to the WooCommerce price HTML.
     *
     * Hooked to `woocommerce_get_price_html`.
     *
     * @param string      $price_html The existing price HTML.
     * @param \WC_Product $product    The product.
     * @return string Modified price HTML with unit price appended.
     */
    public static function filter_price_html( string $price_html, \WC_Product $product ): string {
        // Skip grouped/external products.
        if ( $product->is_type( 'grouped' ) || $product->is_type( 'external' ) ) {
            return $price_html;
        }

        // Variable products show unit price per variation; skip the parent.
        if ( $product->is_type( 'variable' ) ) {
            return $price_html;
        }

        $decorator  = Factory::create( $product );
        $unit_html  = self::get_unit_price_html( $decorator );

        if ( '' === $unit_html ) {
            return $price_html;
        }

        return $price_html . ' ' . $unit_html;
    }

    /**
     * Filter: add unit price data to variation response for JavaScript rendering.
     *
     * Hooked to `woocommerce_available_variation`.
     *
     * @param array<string, mixed> $variation_data The variation data array.
     * @param \WC_Product_Variable $parent         The parent variable product.
     * @param \WC_Product_Variation $variation     The variation product.
     * @return array<string, mixed> Modified variation data.
     */
    public static function add_variation_unit_price( array $variation_data, \WC_Product_Variable $parent, \WC_Product_Variation $variation ): array {
        $decorator = Factory::create( $variation );
        $unit      = $decorator->get_unit();

        // Fall back to parent's unit data if variation has none.
        if ( '' === $unit ) {
            $decorator = Factory::create( $parent );
            $unit      = $decorator->get_unit();
        }

        if ( '' === $unit ) {
            $variation_data['grloc_unit_price_html'] = '';
            return $variation_data;
        }

        $product_quantity = $decorator->get_product_quantity();
        $base_quantity    = $decorator->get_base_quantity();

        // Calculate unit price from the variation's display price.
        $display_price = (float) ( $variation_data['display_price'] ?? 0.0 );

        if ( $display_price <= 0.0 || $product_quantity <= 0.0 ) {
            $variation_data['grloc_unit_price_html'] = '';
            return $variation_data;
        }

        $calculated = self::calculate( $display_price, $product_quantity, $base_quantity );

        $variation_data['grloc_unit_price']      = $calculated;
        $variation_data['grloc_unit_price_html']  = self::format( $calculated, $unit, $base_quantity );
        $variation_data['grloc_unit']             = $unit;
        $variation_data['grloc_base_quantity']    = $base_quantity;
        $variation_data['grloc_product_quantity'] = $product_quantity;

        return $variation_data;
    }

    /**
     * Resolve the effective unit price for a product.
     *
     * Priority:
     *   1. Manual sale unit price (if product is on sale).
     *   2. Manual regular unit price.
     *   3. Auto-calculated from the product's active price.
     */
    private static function resolve_unit_price( Decorator $decorator ): float {
        $product          = $decorator->get_product();
        $product_quantity = $decorator->get_product_quantity();
        $base_quantity    = $decorator->get_base_quantity();

        // If on sale and a manual sale unit price is set, use it.
        if ( $product->is_on_sale() ) {
            $sale_unit = $decorator->get_unit_price_sale();
            if ( $sale_unit > 0.0 ) {
                return $sale_unit;
            }
        }

        // Manual regular unit price.
        $regular_unit = $decorator->get_unit_price_regular();
        if ( $regular_unit > 0.0 && ! $decorator->get_unit_price_auto() ) {
            return $regular_unit;
        }

        // Auto-calculate from active price.
        $active_price = (float) $product->get_price( 'edit' );

        return self::calculate( $active_price, $product_quantity, $base_quantity );
    }

    /**
     * Format the base quantity for display.
     *
     * Omits "1 " when the base quantity is exactly 1 to produce cleaner output
     * like "€9.98 / kg" instead of "€9.98 / 1 kg".
     */
    private static function format_base_quantity( float $base_quantity ): string {
        if ( abs( $base_quantity - 1.0 ) < 0.0001 ) {
            return '';
        }

        // Show as integer if it has no decimal part.
        if ( abs( $base_quantity - round( $base_quantity ) ) < 0.0001 ) {
            return (int) $base_quantity . ' ';
        }

        return rtrim( rtrim( number_format( $base_quantity, 2, '.', '' ), '0' ), '.' ) . ' ';
    }
}
