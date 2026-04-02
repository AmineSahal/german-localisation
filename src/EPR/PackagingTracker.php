<?php
/**
 * Packaging data tracker for VerpackG compliance.
 *
 * Stores per-product packaging weight/material/type and aggregates
 * totals onto completed orders for reporting.
 *
 * @package GermanLocalizations\EPR
 */

namespace GermanLocalizations\EPR;

defined( 'ABSPATH' ) || exit;

final class PackagingTracker {

    /** Valid packaging material types. */
    public const MATERIALS = [
        'paper',
        'plastic',
        'glass',
        'metal',
        'wood',
        'composite',
    ];

    /** Valid packaging type classifications. */
    public const PACKAGING_TYPES = [
        'transport',
        'sales',
        'service',
    ];

    /**
     * Aggregate packaging data from all line items onto the order.
     *
     * Called on `woocommerce_order_status_completed`. Sums packaging weight
     * per material across every line item and stores totals on the order
     * using HPOS-compatible meta API.
     */
    public function aggregate_order_packaging( \WC_Order $order ): void {
        // Skip if already aggregated.
        $existing = $order->get_meta( '_grloc_order_packaging_weight' );
        if ( '' !== $existing && false !== $existing ) {
            return;
        }

        $total_weight = 0;
        /** @var array<string, int> $materials_breakdown */
        $materials_breakdown = array_fill_keys( self::MATERIALS, 0 );

        foreach ( $order->get_items() as $item ) {
            if ( ! $item instanceof \WC_Order_Item_Product ) {
                continue;
            }

            $product = $item->get_product();
            if ( ! $product instanceof \WC_Product ) {
                continue;
            }

            $quantity = max( 1, $item->get_quantity() );
            $weight   = (int) $product->get_meta( '_grloc_packaging_weight_g' );
            $material = (string) $product->get_meta( '_grloc_packaging_material' );

            if ( $weight <= 0 ) {
                continue;
            }

            $item_total_weight = $weight * $quantity;
            $total_weight     += $item_total_weight;

            if ( in_array( $material, self::MATERIALS, true ) ) {
                $materials_breakdown[ $material ] += $item_total_weight;
            }
        }

        // Remove zero-value materials from the breakdown.
        $materials_breakdown = array_filter( $materials_breakdown, static fn( int $v ): bool => $v > 0 );

        $order->update_meta_data( '_grloc_order_packaging_weight', $total_weight );
        $order->update_meta_data( '_grloc_order_packaging_materials', wp_json_encode( $materials_breakdown ) );
        $order->save_meta_data();
    }

    /**
     * Get the packaging weight for a single product in grams.
     */
    public function get_product_weight( \WC_Product $product ): int {
        return (int) $product->get_meta( '_grloc_packaging_weight_g' );
    }

    /**
     * Get the packaging material for a single product.
     */
    public function get_product_material( \WC_Product $product ): string {
        $material = (string) $product->get_meta( '_grloc_packaging_material' );
        return in_array( $material, self::MATERIALS, true ) ? $material : '';
    }

    /**
     * Get the packaging type for a single product.
     */
    public function get_product_type( \WC_Product $product ): string {
        $type = (string) $product->get_meta( '_grloc_packaging_type' );
        return in_array( $type, self::PACKAGING_TYPES, true ) ? $type : '';
    }

    /**
     * Get the aggregated packaging weight for an order in grams.
     */
    public function get_order_weight( \WC_Order $order ): int {
        return (int) $order->get_meta( '_grloc_order_packaging_weight' );
    }

    /**
     * Get the aggregated packaging materials breakdown for an order.
     *
     * @return array<string, int> Material => weight in grams.
     */
    public function get_order_materials( \WC_Order $order ): array {
        $json = (string) $order->get_meta( '_grloc_order_packaging_materials' );
        if ( '' === $json ) {
            return [];
        }

        $decoded = json_decode( $json, true );
        return is_array( $decoded ) ? array_map( 'intval', $decoded ) : [];
    }
}
