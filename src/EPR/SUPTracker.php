<?php
/**
 * Single-Use Plastics fund tracker (EWKFondsG).
 *
 * Tracks SUP items per order, calculates fund contributions based on
 * legislated per-unit rates, and generates annual reports for SUP fund
 * declaration (Einwegkunststofffonds).
 *
 * @package GermanLocalizations\EPR
 */

namespace GermanLocalizations\EPR;

defined( 'ABSPATH' ) || exit;

final class SUPTracker {

    /**
     * SUP fund rates per category (EUR per unit).
     * Source: EWKFondsG / Einwegkunststofffondsgesetz.
     */
    public const FUND_RATES = [
        'food_containers'   => 0.000177,
        'beverage_cups'     => 0.000156,
        'lightweight_bags'  => 0.000087,
        'wet_wipes'         => 0.000051,
        'balloons'          => 0.000043,
        'tobacco_filters'   => 0.000089,
        'packets_wrappers'  => 0.000067,
    ];

    /** Human-readable labels for SUP categories. */
    private const CATEGORY_LABELS = [
        'food_containers'   => 'Food containers',
        'beverage_cups'     => 'Beverage cups',
        'lightweight_bags'  => 'Lightweight plastic bags',
        'wet_wipes'         => 'Wet wipes',
        'balloons'          => 'Balloons',
        'tobacco_filters'   => 'Tobacco product filters',
        'packets_wrappers'  => 'Packets and wrappers',
    ];

    /**
     * Aggregate SUP data from order line items and store on the order.
     *
     * Stores:
     * - `_grloc_order_sup_items`: JSON array of {category, quantity, rate, contribution}
     * - `_grloc_order_sup_total`: Total EUR contribution for the order.
     */
    public function aggregate_order_sup( \WC_Order $order ): void {
        // Skip if already aggregated.
        $existing = $order->get_meta( '_grloc_order_sup_total' );
        if ( '' !== $existing && false !== $existing ) {
            return;
        }

        $sup_items    = [];
        $total_amount = 0.0;

        foreach ( $order->get_items() as $item ) {
            if ( ! $item instanceof \WC_Order_Item_Product ) {
                continue;
            }

            $product = $item->get_product();
            if ( ! $product instanceof \WC_Product ) {
                continue;
            }

            $is_sup   = $product->get_meta( '_grloc_is_sup' );
            $category = (string) $product->get_meta( '_grloc_sup_category' );

            if ( 'yes' !== $is_sup || '' === $category ) {
                continue;
            }

            if ( ! isset( self::FUND_RATES[ $category ] ) ) {
                continue;
            }

            $quantity     = max( 1, $item->get_quantity() );
            $rate         = self::FUND_RATES[ $category ];
            $contribution = round( $rate * $quantity, 6 );

            $sup_items[] = [
                'category'     => $category,
                'quantity'     => $quantity,
                'rate'         => $rate,
                'contribution' => $contribution,
            ];

            $total_amount += $contribution;
        }

        $order->update_meta_data( '_grloc_order_sup_items', wp_json_encode( $sup_items ) );
        $order->update_meta_data( '_grloc_order_sup_total', round( $total_amount, 6 ) );
        $order->save_meta_data();
    }

    /**
     * Generate an annual SUP fund report for the given date range.
     *
     * Aggregates all completed orders and sums SUP contributions by category.
     *
     * @param string $date_from Start date (Y-m-d).
     * @param string $date_to   End date (Y-m-d).
     * @return array{categories: array<string, array{quantity: int, rate: float, contribution: float}>, total_units: int, total_contribution: float}
     */
    public function generate_annual_report( string $date_from, string $date_to ): array {
        $categories = [];
        foreach ( array_keys( self::FUND_RATES ) as $cat ) {
            $categories[ $cat ] = [
                'quantity'     => 0,
                'rate'         => self::FUND_RATES[ $cat ],
                'contribution' => 0.0,
            ];
        }

        $orders = wc_get_orders( [
            'status'       => 'completed',
            'date_created' => $date_from . '...' . $date_to,
            'limit'        => -1,
            'return'       => 'ids',
        ] );

        foreach ( $orders as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order instanceof \WC_Order ) {
                continue;
            }

            $sup_json = (string) $order->get_meta( '_grloc_order_sup_items' );
            if ( '' === $sup_json ) {
                continue;
            }

            $sup_items = json_decode( $sup_json, true );
            if ( ! is_array( $sup_items ) ) {
                continue;
            }

            foreach ( $sup_items as $item ) {
                $cat = $item['category'] ?? '';
                if ( ! isset( $categories[ $cat ] ) ) {
                    continue;
                }

                $categories[ $cat ]['quantity']     += (int) ( $item['quantity'] ?? 0 );
                $categories[ $cat ]['contribution'] += (float) ( $item['contribution'] ?? 0.0 );
            }
        }

        // Round contributions.
        foreach ( $categories as &$cat_data ) {
            $cat_data['contribution'] = round( $cat_data['contribution'], 6 );
        }
        unset( $cat_data );

        $total_units        = array_sum( array_column( $categories, 'quantity' ) );
        $total_contribution = round( array_sum( array_column( $categories, 'contribution' ) ), 2 );

        return [
            'categories'         => $categories,
            'total_units'        => $total_units,
            'total_contribution' => $total_contribution,
        ];
    }

    /**
     * Export SUP report to CSV.
     *
     * @param array{categories: array<string, array{quantity: int, rate: float, contribution: float}>, total_units: int, total_contribution: float} $report
     * @return string CSV content.
     */
    public function export_csv( array $report ): string {
        $handle = fopen( 'php://temp', 'r+' );
        if ( false === $handle ) {
            return '';
        }

        // UTF-8 BOM for Excel.
        fwrite( $handle, "\xEF\xBB\xBF" );

        fputcsv( $handle, [ 'SUP Category', 'Label', 'Quantity (units)', 'Rate (EUR/unit)', 'Contribution (EUR)' ] );

        foreach ( $report['categories'] as $category => $data ) {
            $label = self::CATEGORY_LABELS[ $category ] ?? ucfirst( str_replace( '_', ' ', $category ) );

            fputcsv( $handle, [
                $category,
                $label,
                $data['quantity'],
                number_format( $data['rate'], 6, '.', '' ),
                number_format( $data['contribution'], 2, '.', '' ),
            ] );
        }

        fputcsv( $handle, [
            'TOTAL',
            '',
            $report['total_units'],
            '',
            number_format( $report['total_contribution'], 2, '.', '' ),
        ] );

        rewind( $handle );
        $csv = stream_get_contents( $handle );
        fclose( $handle );

        return is_string( $csv ) ? $csv : '';
    }

    /**
     * Get a human-readable label for a SUP category.
     */
    public function get_category_label( string $category ): string {
        return self::CATEGORY_LABELS[ $category ] ?? ucfirst( str_replace( '_', ' ', $category ) );
    }

    /**
     * Check if a product is a SUP item.
     */
    public function is_sup_product( \WC_Product $product ): bool {
        return 'yes' === $product->get_meta( '_grloc_is_sup' );
    }

    /**
     * Get the SUP category for a product.
     */
    public function get_product_category( \WC_Product $product ): string {
        $category = (string) $product->get_meta( '_grloc_sup_category' );
        return isset( self::FUND_RATES[ $category ] ) ? $category : '';
    }

    /**
     * Calculate the SUP fund rate for a single unit of a product.
     */
    public function get_product_rate( \WC_Product $product ): float {
        $category = $this->get_product_category( $product );
        return self::FUND_RATES[ $category ] ?? 0.0;
    }
}
