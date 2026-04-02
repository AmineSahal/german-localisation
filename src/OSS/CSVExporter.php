<?php
/**
 * OSS CSV exporter.
 *
 * Generates CSV output in standard and BOP (BZSt Online Portal) formats
 * from OSS report data. Includes an AJAX handler for admin downloads.
 *
 * @package GermanLocalizations\OSS
 */

namespace GermanLocalizations\OSS;

defined( 'ABSPATH' ) || exit;

final class CSVExporter {

    /** AJAX action for CSV download. */
    private const AJAX_ACTION = 'grloc_oss_csv_download';

    /**
     * BOP country code mapping (ISO alpha-2 to BZSt numeric codes).
     *
     * @var array<string, string>
     */
    private const BOP_COUNTRY_CODES = [
        'AT' => '040', 'BE' => '056', 'BG' => '100', 'HR' => '191',
        'CY' => '196', 'CZ' => '203', 'DK' => '208', 'EE' => '233',
        'FI' => '246', 'FR' => '250', 'GR' => '300', 'HU' => '348',
        'IE' => '372', 'IT' => '380', 'LV' => '428', 'LT' => '440',
        'LU' => '442', 'MT' => '470', 'NL' => '528', 'PL' => '616',
        'PT' => '620', 'RO' => '642', 'SK' => '703', 'SI' => '705',
        'ES' => '724', 'SE' => '752',
    ];

    public function __construct() {
        add_action( 'wp_ajax_' . self::AJAX_ACTION, [ $this, 'handle_download' ] );
    }

    /**
     * Export report data in standard CSV format.
     *
     * Columns: Country, Country Code, Tax Rate, Net Amount, Tax Amount, Gross Amount, Currency
     *
     * @param array $report_data Report data from ReportGenerator::generate().
     * @return string CSV content.
     */
    public function export_standard( array $report_data ): string {
        $output = fopen( 'php://temp', 'r+' );
        if ( $output === false ) {
            return '';
        }

        // Header row.
        fputcsv( $output, [
            'Country',
            'Country Code',
            'Tax Rate',
            'Net Amount',
            'Tax Amount',
            'Gross Amount',
            'Currency',
        ], ';' );

        // Data rows.
        foreach ( $report_data as $country_code => $rates ) {
            foreach ( $rates as $entry ) {
                fputcsv( $output, [
                    $entry['country'],
                    $entry['country_code'],
                    number_format( $entry['tax_rate'], 2, '.', '' ),
                    number_format( $entry['net_amount'], 2, '.', '' ),
                    number_format( $entry['tax_amount'], 2, '.', '' ),
                    number_format( $entry['gross_amount'], 2, '.', '' ),
                    $entry['currency'] ?? get_woocommerce_currency(),
                ], ';' );
            }
        }

        // Totals row.
        $totals = $this->calculate_totals( $report_data );
        fputcsv( $output, [
            'TOTAL',
            '',
            '',
            number_format( $totals['net'], 2, '.', '' ),
            number_format( $totals['tax'], 2, '.', '' ),
            number_format( $totals['gross'], 2, '.', '' ),
            get_woocommerce_currency(),
        ], ';' );

        rewind( $output );
        $csv = stream_get_contents( $output );
        fclose( $output );

        return $csv !== false ? $csv : '';
    }

    /**
     * Export report data in BOP format for the German BZSt portal.
     *
     * The BOP format uses semicolons as delimiters and specific column ordering
     * required by the BZSt OSS portal for tax declaration import.
     *
     * Columns: Country Code (numeric), Country Code (alpha-2), Tax Type,
     *          Tax Rate, Net Amount (cents), Tax Amount (cents)
     *
     * @param array $report_data Report data from ReportGenerator::generate().
     * @return string CSV content in BOP format.
     */
    public function export_bop( array $report_data ): string {
        $output = fopen( 'php://temp', 'r+' );
        if ( $output === false ) {
            return '';
        }

        // BOP header.
        fputcsv( $output, [
            'Laendercode_numerisch',
            'Laendercode_alpha2',
            'Umsatzart',
            'Steuersatz',
            'Bemessungsgrundlage',
            'Steuerbetrag',
        ], ';' );

        foreach ( $report_data as $country_code => $rates ) {
            $bop_code = self::BOP_COUNTRY_CODES[ $country_code ] ?? '000';

            foreach ( $rates as $entry ) {
                $tax_rate = $entry['tax_rate'];

                // BOP tax type: 1 = standard rate, 2 = reduced rate.
                $tax_type = $this->determine_bop_tax_type( $country_code, $tax_rate );

                // BOP expects amounts in cents (integer).
                $net_cents = (int) round( $entry['net_amount'] * 100 );
                $tax_cents = (int) round( $entry['tax_amount'] * 100 );

                // BOP tax rate format: percentage * 100 (e.g., 19% = 1900).
                $bop_rate = (int) round( $tax_rate * 100 );

                fputcsv( $output, [
                    $bop_code,
                    $country_code,
                    $tax_type,
                    $bop_rate,
                    $net_cents,
                    $tax_cents,
                ], ';' );
            }
        }

        rewind( $output );
        $csv = stream_get_contents( $output );
        fclose( $output );

        return $csv !== false ? $csv : '';
    }

    /**
     * AJAX handler for CSV download.
     *
     * Expects POST parameters:
     * - nonce: Security nonce.
     * - format: 'standard' or 'bop'.
     * - date_from: Start date (Y-m-d) or period shortcut.
     * - date_to: End date (Y-m-d), optional.
     */
    public function handle_download(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Insufficient permissions.', 403 );
        }

        $format    = sanitize_text_field( $_POST['format'] ?? 'standard' );
        $date_from = sanitize_text_field( $_POST['date_from'] ?? '' );
        $date_to   = sanitize_text_field( $_POST['date_to'] ?? '' );

        if ( $date_from === '' ) {
            wp_send_json_error( [ 'message' => 'Start date is required.' ] );
        }

        $oss_controller = Controller::instance();
        $generator      = $oss_controller->get_report_generator();

        if ( ! $generator instanceof ReportGenerator ) {
            wp_send_json_error( [ 'message' => 'Report generator is not available. Ensure OSS is in participating mode.' ] );
        }

        $report_data = $generator->generate( $date_from, $date_to );

        $csv = match ( $format ) {
            'bop'   => $this->export_bop( $report_data ),
            default => $this->export_standard( $report_data ),
        };

        $filename = match ( $format ) {
            'bop'   => sprintf( 'oss-bop-report-%s.csv', gmdate( 'Y-m-d' ) ),
            default => sprintf( 'oss-report-%s.csv', gmdate( 'Y-m-d' ) ),
        };

        // Clear any output buffering.
        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }

        // Send download headers.
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . strlen( $csv ) );
        header( 'Cache-Control: no-cache, no-store, must-revalidate' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        // BOM for Excel UTF-8 compatibility.
        echo "\xEF\xBB\xBF";
        echo $csv;

        exit;
    }

    /**
     * Determine the BOP tax type code for a given country and rate.
     *
     * 1 = Standard rate
     * 2 = Reduced rate
     * 3 = Second reduced rate (not commonly used)
     *
     * @param string $country_code Country code.
     * @param float  $tax_rate     Tax rate percentage.
     * @return int BOP tax type code.
     */
    private function determine_bop_tax_type( string $country_code, float $tax_rate ): int {
        $rate_manager = Controller::instance()->get_tax_rate_manager();
        if ( ! $rate_manager instanceof TaxRateManager ) {
            return 1;
        }

        $rates = $rate_manager->get_rate_for_country( $country_code );

        // Compare with a small tolerance for floating-point issues.
        if ( abs( $tax_rate - $rates['standard'] ) < 0.01 ) {
            return 1;
        }

        if ( abs( $tax_rate - $rates['reduced'] ) < 0.01 ) {
            return 2;
        }

        // Default to standard if no match.
        return 1;
    }

    /**
     * Calculate totals across all countries and rates.
     *
     * @param array $report_data Report data.
     * @return array{net: float, tax: float, gross: float}
     */
    private function calculate_totals( array $report_data ): array {
        $net   = 0.0;
        $tax   = 0.0;
        $gross = 0.0;

        foreach ( $report_data as $rates ) {
            foreach ( $rates as $entry ) {
                $net   += $entry['net_amount'];
                $tax   += $entry['tax_amount'];
                $gross += $entry['gross_amount'];
            }
        }

        return [
            'net'   => round( $net, 2 ),
            'tax'   => round( $tax, 2 ),
            'gross' => round( $gross, 2 ),
        ];
    }

    /**
     * Get the AJAX action name for use in frontend forms.
     */
    public static function get_ajax_action(): string {
        return self::AJAX_ACTION;
    }
}
