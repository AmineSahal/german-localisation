<?php
/**
 * OSS report generator.
 *
 * Generates structured revenue reports grouped by destination country
 * and tax rate for a given date range. Supports period shortcuts for
 * quarterly, monthly, and yearly reporting.
 *
 * @package GermanLocalizations\OSS
 */

namespace GermanLocalizations\OSS;

defined( 'ABSPATH' ) || exit;

final class ReportGenerator {

    /** Base country (shop location). */
    private string $base_country;

    public function __construct() {
        $this->base_country = wc_get_base_location()['country'] ?? 'DE';
    }

    /**
     * Generate a revenue report for a given date range.
     *
     * @param string $date_from Start date (Y-m-d format) or period shortcut.
     * @param string $date_to   End date (Y-m-d format). Ignored when $date_from is a shortcut.
     * @return array<string, array<string, array{
     *     country: string,
     *     country_code: string,
     *     tax_rate: float,
     *     net_amount: float,
     *     tax_amount: float,
     *     gross_amount: float,
     *     currency: string,
     *     order_count: int
     * }>>
     */
    public function generate( string $date_from, string $date_to = '' ): array {
        [ $start, $end ] = $this->resolve_dates( $date_from, $date_to );

        $eu_countries = ThresholdMonitor::get_eu_countries();
        $eu_countries = array_filter(
            $eu_countries,
            fn( string $code ): bool => $code !== $this->base_country
        );

        $report = [];

        foreach ( $eu_countries as $country_code ) {
            $orders = wc_get_orders( [
                'status'          => [ 'wc-completed', 'wc-processing', 'wc-refunded' ],
                'date_created'    => $start . '...' . $end,
                'billing_country' => $country_code,
                'limit'           => -1,
                'return'          => 'ids',
            ] );

            if ( empty( $orders ) ) {
                continue;
            }

            foreach ( $orders as $order_id ) {
                $order = wc_get_order( $order_id );
                if ( ! $order instanceof \WC_Order ) {
                    continue;
                }

                $this->process_order( $order, $country_code, $report );
            }
        }

        // Sort by country code.
        ksort( $report );

        return $report;
    }

    /**
     * Generate a report using a period shortcut.
     *
     * @param string   $period Period: 'Q1', 'Q2', 'Q3', 'Q4', 'monthly', 'yearly'.
     * @param int|null $year   Year (defaults to current year).
     * @param int|null $month  Month (required for 'monthly' period).
     * @return array Report data.
     */
    public function generate_for_period( string $period, ?int $year = null, ?int $month = null ): array {
        $year ??= (int) gmdate( 'Y' );

        [ $start, $end ] = match ( strtoupper( $period ) ) {
            'Q1'      => [ "{$year}-01-01", "{$year}-03-31" ],
            'Q2'      => [ "{$year}-04-01", "{$year}-06-30" ],
            'Q3'      => [ "{$year}-07-01", "{$year}-09-30" ],
            'Q4'      => [ "{$year}-10-01", "{$year}-12-31" ],
            'MONTHLY' => $this->monthly_dates( $year, $month ?? (int) gmdate( 'n' ) ),
            'YEARLY'  => [ "{$year}-01-01", "{$year}-12-31" ],
            default   => [ "{$year}-01-01", "{$year}-12-31" ],
        };

        return $this->generate( $start, $end );
    }

    /**
     * Get a flat array suitable for display or CSV export.
     *
     * @param array $report_data Grouped report from generate().
     * @return array<int, array{
     *     country: string,
     *     country_code: string,
     *     tax_rate: float,
     *     net_amount: float,
     *     tax_amount: float,
     *     gross_amount: float,
     *     currency: string,
     *     order_count: int
     * }>
     */
    public function flatten( array $report_data ): array {
        $rows = [];

        foreach ( $report_data as $country_code => $rates ) {
            foreach ( $rates as $entry ) {
                $rows[] = $entry;
            }
        }

        return $rows;
    }

    /**
     * Get a summary with totals per country.
     *
     * @param array $report_data Grouped report from generate().
     * @return array<string, array{
     *     country: string,
     *     country_code: string,
     *     total_net: float,
     *     total_tax: float,
     *     total_gross: float,
     *     order_count: int
     * }>
     */
    public function summarize_by_country( array $report_data ): array {
        $summary = [];

        foreach ( $report_data as $country_code => $rates ) {
            $total_net   = 0.0;
            $total_tax   = 0.0;
            $total_gross = 0.0;
            $count       = 0;
            $country     = '';

            foreach ( $rates as $entry ) {
                $total_net   += $entry['net_amount'];
                $total_tax   += $entry['tax_amount'];
                $total_gross += $entry['gross_amount'];
                $count       += $entry['order_count'];
                $country      = $entry['country'];
            }

            $summary[ $country_code ] = [
                'country'      => $country,
                'country_code' => $country_code,
                'total_net'    => round( $total_net, 2 ),
                'total_tax'    => round( $total_tax, 2 ),
                'total_gross'  => round( $total_gross, 2 ),
                'order_count'  => $count,
            ];
        }

        return $summary;
    }

    /**
     * Process a single order and add its data to the report.
     *
     * @param \WC_Order $order        Order instance.
     * @param string    $country_code Billing country code.
     * @param array     &$report      Report array (by reference).
     */
    private function process_order( \WC_Order $order, string $country_code, array &$report ): void {
        $currency     = $order->get_currency();
        $country_name = WC()->countries->get_countries()[ $country_code ] ?? $country_code;

        // Process each tax item on the order.
        $tax_items = $order->get_items( 'tax' );

        if ( empty( $tax_items ) ) {
            // Order with no tax (e.g., exempt) -- still record it at 0% rate.
            $key = $country_code . '_0.0';
            if ( ! isset( $report[ $country_code ][ $key ] ) ) {
                $report[ $country_code ][ $key ] = [
                    'country'      => $country_name,
                    'country_code' => $country_code,
                    'tax_rate'     => 0.0,
                    'net_amount'   => 0.0,
                    'tax_amount'   => 0.0,
                    'gross_amount' => 0.0,
                    'currency'     => $currency,
                    'order_count'  => 0,
                ];
            }

            $gross = (float) $order->get_total();
            $report[ $country_code ][ $key ]['gross_amount'] += $gross;
            $report[ $country_code ][ $key ]['net_amount']   += $gross;
            $report[ $country_code ][ $key ]['order_count']++;
            return;
        }

        foreach ( $tax_items as $tax_item ) {
            /** @var \WC_Order_Item_Tax $tax_item */
            $rate_percent = (float) $tax_item->get_rate_percent();
            $tax_total    = (float) $tax_item->get_tax_total() + (float) $tax_item->get_shipping_tax_total();

            $key = $country_code . '_' . number_format( $rate_percent, 1, '.', '' );

            if ( ! isset( $report[ $country_code ][ $key ] ) ) {
                $report[ $country_code ][ $key ] = [
                    'country'      => $country_name,
                    'country_code' => $country_code,
                    'tax_rate'     => $rate_percent,
                    'net_amount'   => 0.0,
                    'tax_amount'   => 0.0,
                    'gross_amount' => 0.0,
                    'currency'     => $currency,
                    'order_count'  => 0,
                ];
            }

            // Calculate net from the tax amount and rate.
            $net = $rate_percent > 0 ? round( $tax_total / ( $rate_percent / 100 ), 2 ) : 0.0;

            $report[ $country_code ][ $key ]['tax_amount']   += round( $tax_total, 2 );
            $report[ $country_code ][ $key ]['net_amount']   += $net;
            $report[ $country_code ][ $key ]['gross_amount'] += round( $net + $tax_total, 2 );
        }

        // Increment order count once per order (on the first tax rate entry).
        $first_key = array_key_first( $report[ $country_code ] );
        if ( $first_key !== null ) {
            $report[ $country_code ][ $first_key ]['order_count']++;
        }
    }

    /**
     * Resolve date parameters, supporting period shortcuts.
     *
     * @param string $date_from Start date or period shortcut.
     * @param string $date_to   End date.
     * @return array{string, string} Resolved [start, end] dates.
     */
    private function resolve_dates( string $date_from, string $date_to ): array {
        $year = (int) gmdate( 'Y' );

        return match ( strtoupper( $date_from ) ) {
            'Q1'      => [ "{$year}-01-01", "{$year}-03-31" ],
            'Q2'      => [ "{$year}-04-01", "{$year}-06-30" ],
            'Q3'      => [ "{$year}-07-01", "{$year}-09-30" ],
            'Q4'      => [ "{$year}-10-01", "{$year}-12-31" ],
            'YEARLY'  => [ "{$year}-01-01", "{$year}-12-31" ],
            'MONTHLY' => $this->monthly_dates( $year, (int) gmdate( 'n' ) ),
            default   => [ $date_from, $date_to ?: $date_from ],
        };
    }

    /**
     * Get start and end dates for a given month.
     *
     * @param int $year  Year.
     * @param int $month Month (1-12).
     * @return array{string, string} [start, end] dates.
     */
    private function monthly_dates( int $year, int $month ): array {
        $month     = max( 1, min( 12, $month ) );
        $start     = sprintf( '%04d-%02d-01', $year, $month );
        $last_day  = (int) gmdate( 't', mktime( 0, 0, 0, $month, 1, $year ) );
        $end       = sprintf( '%04d-%02d-%02d', $year, $month, $last_day );

        return [ $start, $end ];
    }
}
