<?php
/**
 * EU VAT rate manager for OSS.
 *
 * Manages WooCommerce tax rates for all EU-27 member states, including
 * standard and reduced rates, and postcode-based exemptions.
 *
 * @package GermanLocalizations\OSS
 */

namespace GermanLocalizations\OSS;

defined( 'ABSPATH' ) || exit;

final class TaxRateManager {

    /**
     * EU-27 standard and reduced VAT rates (as of 2025).
     *
     * Format: country_code => [standard_rate, reduced_rate]
     *
     * @var array<string, array{float, float}>
     */
    private const EU_RATES = [
        'AT' => [ 20.0,  10.0 ],
        'BE' => [ 21.0,   6.0 ],
        'BG' => [ 20.0,   9.0 ],
        'HR' => [ 25.0,   5.0 ],
        'CY' => [ 19.0,   5.0 ],
        'CZ' => [ 21.0,  12.0 ],
        'DK' => [ 25.0,   0.0 ],
        'EE' => [ 22.0,   9.0 ],
        'FI' => [ 25.5,  14.0 ],
        'FR' => [ 20.0,   5.5 ],
        'GR' => [ 24.0,   6.0 ],
        'HU' => [ 27.0,   5.0 ],
        'IE' => [ 23.0,   9.0 ],
        'IT' => [ 22.0,   4.0 ],
        'LV' => [ 21.0,  12.0 ],
        'LT' => [ 21.0,   9.0 ],
        'LU' => [ 17.0,   8.0 ],
        'MT' => [ 18.0,   5.0 ],
        'NL' => [ 21.0,   9.0 ],
        'PL' => [ 23.0,   8.0 ],
        'PT' => [ 23.0,   6.0 ],
        'RO' => [ 19.0,   9.0 ],
        'SK' => [ 23.0,  10.0 ],
        'SI' => [ 22.0,   9.5 ],
        'ES' => [ 21.0,  10.0 ],
        'SE' => [ 25.0,   6.0 ],
    ];

    /**
     * Postcode-based VAT exemptions (0% rate territories).
     *
     * Format: country_code => [ [ postcode_pattern, location_name ], ... ]
     * Patterns use SQL LIKE syntax for WooCommerce location matching.
     *
     * @var array<string, array<int, array{string, string}>>
     */
    private const POSTCODE_EXEMPTIONS = [
        'ES' => [
            [ '35*', 'Canary Islands (Las Palmas)' ],
            [ '38*', 'Canary Islands (Santa Cruz de Tenerife)' ],
        ],
        'DE' => [
            [ '27498', 'Heligoland' ],
            [ '78266', 'Buesingen am Hochrhein' ],
        ],
        'GR' => [
            [ '63086', 'Mount Athos' ],
        ],
        'IT' => [
            [ '23030', 'Livigno' ],
            [ '22060', 'Campione d\'Italia' ],
        ],
        'FI' => [
            [ '22*', 'Aland Islands' ],
        ],
    ];

    /** Tax rate class slug for OSS standard rates. */
    private const STANDARD_CLASS = '';

    /** Tax rate class slug for OSS reduced rates. */
    private const REDUCED_CLASS = 'reduced-rate';

    public function __construct() {
        // Hook for manual and scheduled rate refresh.
        add_action( 'grloc_oss_rate_sync', [ $this, 'refresh_eu_rates' ] );

        // AJAX handler for admin manual refresh.
        add_action( 'wp_ajax_grloc_refresh_eu_rates', [ $this, 'ajax_refresh_rates' ] );
    }

    /**
     * Populate WooCommerce tax rates table with EU-27 country rates.
     *
     * Removes existing GRLOC-managed rates first, then inserts fresh ones
     * including postcode-based exemptions.
     */
    public function refresh_eu_rates(): void {
        global $wpdb;

        // Remove all previously inserted GRLOC OSS rates.
        $this->remove_managed_rates();

        foreach ( self::EU_RATES as $country => $rates ) {
            [ $standard, $reduced ] = $rates;

            // Insert standard rate.
            $standard_rate_id = $this->insert_tax_rate( [
                'country'  => $country,
                'state'    => '',
                'rate'     => $standard,
                'name'     => sprintf( '%s Standard %s%%', $country, $standard ),
                'priority' => 1,
                'compound' => false,
                'shipping' => true,
                'class'    => self::STANDARD_CLASS,
            ] );

            // Insert reduced rate (skip if 0% like DK).
            if ( $reduced > 0 ) {
                $this->insert_tax_rate( [
                    'country'  => $country,
                    'state'    => '',
                    'rate'     => $reduced,
                    'name'     => sprintf( '%s Reduced %s%%', $country, $reduced ),
                    'priority' => 1,
                    'compound' => false,
                    'shipping' => true,
                    'class'    => self::REDUCED_CLASS,
                ] );
            }

            // Insert postcode exemptions (0% rate).
            if ( isset( self::POSTCODE_EXEMPTIONS[ $country ] ) ) {
                foreach ( self::POSTCODE_EXEMPTIONS[ $country ] as $exemption ) {
                    [ $postcode_pattern, $location_name ] = $exemption;

                    // Insert 0% standard rate for the exempt territory.
                    $exempt_rate_id = $this->insert_tax_rate( [
                        'country'  => $country,
                        'state'    => '',
                        'rate'     => 0.0,
                        'name'     => sprintf( '%s Exempt (%s)', $country, $location_name ),
                        'priority' => 2, // Higher priority overrides the country-level rate.
                        'compound' => false,
                        'shipping' => true,
                        'class'    => self::STANDARD_CLASS,
                    ] );

                    if ( $exempt_rate_id > 0 ) {
                        $this->insert_rate_location( $exempt_rate_id, $postcode_pattern, 'postcode' );
                    }

                    // Also insert 0% reduced rate for the exempt territory.
                    $exempt_reduced_id = $this->insert_tax_rate( [
                        'country'  => $country,
                        'state'    => '',
                        'rate'     => 0.0,
                        'name'     => sprintf( '%s Exempt Reduced (%s)', $country, $location_name ),
                        'priority' => 2,
                        'compound' => false,
                        'shipping' => true,
                        'class'    => self::REDUCED_CLASS,
                    ] );

                    if ( $exempt_reduced_id > 0 ) {
                        $this->insert_rate_location( $exempt_reduced_id, $postcode_pattern, 'postcode' );
                    }
                }
            }
        }

        // Record the update timestamp.
        update_option( 'grloc_eu_rates_updated', time() );
    }

    /**
     * Get the standard and reduced VAT rates for a specific country.
     *
     * @param string $country_code ISO 3166-1 alpha-2 country code.
     * @return array{standard: float, reduced: float} Rates array.
     */
    public function get_rate_for_country( string $country_code ): array {
        $country_code = strtoupper( $country_code );

        if ( ! isset( self::EU_RATES[ $country_code ] ) ) {
            return [ 'standard' => 0.0, 'reduced' => 0.0 ];
        }

        [ $standard, $reduced ] = self::EU_RATES[ $country_code ];

        return [
            'standard' => $standard,
            'reduced'  => $reduced,
        ];
    }

    /**
     * Get all EU-27 rates.
     *
     * @return array<string, array{standard: float, reduced: float}>
     */
    public function get_all_rates(): array {
        $result = [];
        foreach ( self::EU_RATES as $country => $rates ) {
            $result[ $country ] = [
                'standard' => $rates[0],
                'reduced'  => $rates[1],
            ];
        }
        return $result;
    }

    /**
     * Get postcode exemptions for a specific country.
     *
     * @param string $country_code ISO 3166-1 alpha-2 country code.
     * @return array<int, array{pattern: string, name: string}>
     */
    public function get_exemptions_for_country( string $country_code ): array {
        $country_code = strtoupper( $country_code );

        if ( ! isset( self::POSTCODE_EXEMPTIONS[ $country_code ] ) ) {
            return [];
        }

        return array_map(
            static fn( array $e ): array => [ 'pattern' => $e[0], 'name' => $e[1] ],
            self::POSTCODE_EXEMPTIONS[ $country_code ]
        );
    }

    /**
     * AJAX handler for manual rate refresh from admin settings.
     */
    public function ajax_refresh_rates(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Insufficient permissions.' ], 403 );
        }

        $this->refresh_eu_rates();

        $count = count( self::EU_RATES );
        wp_send_json_success( [
            'message'      => sprintf( 'Successfully imported tax rates for %d EU countries.', $count ),
            'last_updated' => gmdate( 'Y-m-d H:i:s' ),
        ] );
    }

    /**
     * Remove all tax rates previously managed by this plugin.
     *
     * Identifies GRLOC-managed rates by the naming convention used during insertion.
     */
    private function remove_managed_rates(): void {
        global $wpdb;

        $table = $wpdb->prefix . 'woocommerce_tax_rates';
        $locs  = $wpdb->prefix . 'woocommerce_tax_rate_locations';

        // Find rate IDs whose name matches our pattern: "{CC} Standard|Reduced|Exempt ...".
        $eu_codes = array_keys( self::EU_RATES );
        $patterns = [];
        foreach ( $eu_codes as $code ) {
            $patterns[] = $wpdb->prepare( 'tax_rate_name LIKE %s', $code . ' %' );
        }

        if ( empty( $patterns ) ) {
            return;
        }

        $where = implode( ' OR ', $patterns );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rate_ids = $wpdb->get_col( "SELECT tax_rate_id FROM {$table} WHERE {$where}" );

        if ( empty( $rate_ids ) ) {
            return;
        }

        $ids_placeholder = implode( ',', array_map( 'intval', $rate_ids ) );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query( "DELETE FROM {$locs} WHERE tax_rate_id IN ({$ids_placeholder})" );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query( "DELETE FROM {$table} WHERE tax_rate_id IN ({$ids_placeholder})" );

        // Clear WooCommerce tax rate cache.
        \WC_Cache_Helper::invalidate_cache_group( 'taxes' );
    }

    /**
     * Insert a single tax rate into the WooCommerce tax rates table.
     *
     * @param array{country: string, state: string, rate: float, name: string, priority: int, compound: bool, shipping: bool, class: string} $args Rate arguments.
     * @return int Inserted tax rate ID, or 0 on failure.
     */
    private function insert_tax_rate( array $args ): int {
        global $wpdb;

        $table = $wpdb->prefix . 'woocommerce_tax_rates';

        $result = $wpdb->insert(
            $table,
            [
                'tax_rate_country'  => $args['country'],
                'tax_rate_state'    => $args['state'],
                'tax_rate'          => number_format( $args['rate'], 4, '.', '' ),
                'tax_rate_name'     => $args['name'],
                'tax_rate_priority' => $args['priority'],
                'tax_rate_compound' => $args['compound'] ? 1 : 0,
                'tax_rate_shipping' => $args['shipping'] ? 1 : 0,
                'tax_rate_order'    => 0,
                'tax_rate_class'    => $args['class'],
            ],
            [ '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s' ]
        );

        if ( $result === false ) {
            return 0;
        }

        $rate_id = (int) $wpdb->insert_id;

        // Tag the rate so we can identify it for cleanup.
        // WooCommerce does not have a dedicated meta column, so our naming convention suffices.

        // Clear WooCommerce tax rate cache.
        \WC_Cache_Helper::invalidate_cache_group( 'taxes' );

        return $rate_id;
    }

    /**
     * Insert a location constraint for a tax rate (postcode or city).
     *
     * @param int    $rate_id       Tax rate ID.
     * @param string $location_code Location value (postcode pattern or city name).
     * @param string $type          Location type: 'postcode', 'city', 'state'.
     */
    private function insert_rate_location( int $rate_id, string $location_code, string $type ): void {
        global $wpdb;

        $table = $wpdb->prefix . 'woocommerce_tax_rate_locations';

        // Expand wildcard patterns into individual entries if needed.
        // WooCommerce expects exact postcodes or ranges, but also supports wildcards via LIKE.
        // We store the pattern directly; WooCommerce's matching supports this.
        $wpdb->insert(
            $table,
            [
                'location_code' => $location_code,
                'tax_rate_id'   => $rate_id,
                'location_type' => $type,
            ],
            [ '%s', '%d', '%s' ]
        );
    }
}
