<?php
/**
 * Packaging report generator for VerpackG annual declarations.
 *
 * Aggregates packaging data from completed orders within a date range,
 * produces totals by material type, and exports to CSV for submission
 * to the dual system and LUCID register.
 *
 * @package GermanLocalizations\EPR
 */

namespace GermanLocalizations\EPR;

defined( 'ABSPATH' ) || exit;

final class PackagingReport {

    /**
     * Generate a packaging report for the given date range.
     *
     * Queries all completed orders within the date range and sums their
     * stored packaging material breakdowns.
     *
     * @param string $date_from Start date (Y-m-d format).
     * @param string $date_to   End date (Y-m-d format).
     * @return array{paper: float, plastic: float, glass: float, metal: float, wood: float, composite: float, total: float}
     *         Weight totals in kilograms.
     */
    public function generate( string $date_from, string $date_to ): array {
        $totals = array_fill_keys( PackagingTracker::MATERIALS, 0 );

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

            $materials_json = (string) $order->get_meta( '_grloc_order_packaging_materials' );
            if ( '' === $materials_json ) {
                continue;
            }

            $materials = json_decode( $materials_json, true );
            if ( ! is_array( $materials ) ) {
                continue;
            }

            foreach ( $materials as $material => $grams ) {
                if ( isset( $totals[ $material ] ) ) {
                    $totals[ $material ] += (int) $grams;
                }
            }
        }

        // Convert grams to kilograms.
        $totals_kg = array_map(
            static fn( int $grams ): float => round( $grams / 1000, 3 ),
            $totals
        );

        $totals_kg['total'] = round( array_sum( $totals_kg ), 3 );

        return $totals_kg;
    }

    /**
     * Export report data as a CSV string.
     *
     * Columns: Material Type, Weight (kg), Weight (g), Percentage of Total
     *
     * @param array{paper: float, plastic: float, glass: float, metal: float, wood: float, composite: float, total: float} $report_data
     *        Report data as returned by generate().
     * @return string CSV content with BOM for Excel compatibility.
     */
    public function export_csv( array $report_data ): string {
        $total_kg = $report_data['total'] ?? 0.0;

        $handle = fopen( 'php://temp', 'r+' );
        if ( false === $handle ) {
            return '';
        }

        // UTF-8 BOM for Excel.
        fwrite( $handle, "\xEF\xBB\xBF" );

        // Header row.
        fputcsv( $handle, [ 'Material Type', 'Weight (kg)', 'Weight (g)', 'Percentage of Total' ] );

        foreach ( PackagingTracker::MATERIALS as $material ) {
            $kg         = $report_data[ $material ] ?? 0.0;
            $grams      = (int) round( $kg * 1000 );
            $percentage = $total_kg > 0 ? round( ( $kg / $total_kg ) * 100, 2 ) : 0.0;

            fputcsv( $handle, [
                ucfirst( $material ),
                number_format( $kg, 3, '.', '' ),
                $grams,
                number_format( $percentage, 2, '.', '' ) . '%',
            ] );
        }

        // Total row.
        fputcsv( $handle, [
            'TOTAL',
            number_format( $total_kg, 3, '.', '' ),
            (int) round( $total_kg * 1000 ),
            '100.00%',
        ] );

        rewind( $handle );
        $csv = stream_get_contents( $handle );
        fclose( $handle );

        return is_string( $csv ) ? $csv : '';
    }

    /**
     * Get the number of orders with packaging data in a date range.
     *
     * Useful for admin dashboard summary.
     */
    public function count_tracked_orders( string $date_from, string $date_to ): int {
        $orders = wc_get_orders( [
            'status'       => 'completed',
            'date_created' => $date_from . '...' . $date_to,
            'limit'        => -1,
            'return'       => 'ids',
            'meta_query'   => [
                [
                    'key'     => '_grloc_order_packaging_weight',
                    'compare' => '>',
                    'value'   => '0',
                    'type'    => 'NUMERIC',
                ],
            ],
        ] );

        return count( $orders );
    }
}
