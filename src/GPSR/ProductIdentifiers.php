<?php
/**
 * GPSR product identifiers (GTIN, MPN, batch/serial numbers).
 *
 * Manages product-level identifier meta fields required by GPSR and
 * related regulations (ElektroG WEEE number, BattG registration).
 * Includes GTIN check-digit validation for EAN-8, EAN-13, UPC-A, and GTIN-14.
 *
 * @package GermanLocalizations\GPSR
 */

namespace GermanLocalizations\GPSR;

defined( 'ABSPATH' ) || exit;

final class ProductIdentifiers {

    /** Product meta keys. */
    private const META_GTIN                = '_grloc_gtin';
    private const META_MPN                 = '_grloc_mpn';
    private const META_BATCH               = '_grloc_batch_number';
    private const META_SERIAL              = '_grloc_serial_number';
    private const META_WEEE                = '_grloc_weee_number';
    private const META_BATTERY_REG         = '_grloc_battery_registration';

    /** Valid GTIN lengths. */
    private const GTIN_LENGTHS = [ 8, 12, 13, 14 ];

    /**
     * Save product identifier meta from POST data.
     *
     * Called by the GPSR Controller's on_product_save handler.
     *
     * @param \WC_Product          $product  The product being saved.
     * @param array<string, mixed> $post_data POST data.
     */
    public function save_product_meta( \WC_Product $product, array $post_data ): void {
        $gtin   = sanitize_text_field( $post_data[ self::META_GTIN ] ?? '' );
        $mpn    = sanitize_text_field( $post_data[ self::META_MPN ] ?? '' );
        $batch  = sanitize_text_field( $post_data[ self::META_BATCH ] ?? '' );
        $serial = sanitize_text_field( $post_data[ self::META_SERIAL ] ?? '' );
        $weee   = sanitize_text_field( $post_data[ self::META_WEEE ] ?? '' );
        $battry = sanitize_text_field( $post_data[ self::META_BATTERY_REG ] ?? '' );

        // Validate GTIN if provided.
        if ( '' !== $gtin && ! $this->validate_gtin( $gtin ) ) {
            // Store it anyway but add a notice.
            if ( is_admin() ) {
                \WC_Admin_Settings::add_error(
                    sprintf( 'The GTIN "%s" failed check-digit validation. Please verify the number.', $gtin )
                );
            }
        }

        $product->update_meta_data( self::META_GTIN, $gtin );
        $product->update_meta_data( self::META_MPN, $mpn );
        $product->update_meta_data( self::META_BATCH, $batch );
        $product->update_meta_data( self::META_SERIAL, $serial );
        $product->update_meta_data( self::META_WEEE, $weee );
        $product->update_meta_data( self::META_BATTERY_REG, $battry );
    }

    /**
     * Validate a GTIN (EAN-8, EAN-13, UPC-A, GTIN-14) using check digit.
     *
     * The check digit is the last digit and is calculated as:
     * 10 - (weighted_sum mod 10), where weights alternate 1,3,1,3... from right.
     */
    public function validate_gtin( string $gtin ): bool {
        // Remove any whitespace or hyphens.
        $gtin = preg_replace( '/[\s\-]/', '', $gtin );

        if ( null === $gtin || '' === $gtin ) {
            return false;
        }

        // Must be all digits.
        if ( ! ctype_digit( $gtin ) ) {
            return false;
        }

        $length = strlen( $gtin );
        if ( ! in_array( $length, self::GTIN_LENGTHS, true ) ) {
            return false;
        }

        // Check digit validation.
        $digits = array_map( 'intval', str_split( $gtin ) );
        $check  = array_pop( $digits ); // Remove the check digit.

        $sum = 0;
        // Weight from the right: positions alternate 3, 1, 3, 1...
        $reversed = array_reverse( $digits );
        foreach ( $reversed as $index => $digit ) {
            $weight = ( $index % 2 === 0 ) ? 3 : 1;
            $sum   += $digit * $weight;
        }

        $calculated_check = ( 10 - ( $sum % 10 ) ) % 10;

        return $calculated_check === $check;
    }

    /**
     * Get all identifiers for a product.
     *
     * @return array{gtin: string, mpn: string, batch_number: string, serial_number: string, weee_number: string, battery_registration: string}
     */
    public function get_identifiers( \WC_Product $product ): array {
        return [
            'gtin'                  => (string) $product->get_meta( self::META_GTIN ),
            'mpn'                   => (string) $product->get_meta( self::META_MPN ),
            'batch_number'          => (string) $product->get_meta( self::META_BATCH ),
            'serial_number'         => (string) $product->get_meta( self::META_SERIAL ),
            'weee_number'           => (string) $product->get_meta( self::META_WEEE ),
            'battery_registration'  => (string) $product->get_meta( self::META_BATTERY_REG ),
        ];
    }

    /**
     * Render product identifiers on the frontend product page.
     */
    public function render_identifiers( \WC_Product $product ): void {
        $identifiers = $this->get_identifiers( $product );

        // Filter out empty values.
        $identifiers = array_filter( $identifiers, static fn( string $v ): bool => '' !== $v );

        if ( empty( $identifiers ) ) {
            return;
        }

        $labels = [
            'gtin'                  => 'GTIN/EAN',
            'mpn'                   => 'MPN',
            'batch_number'          => 'Batch Number',
            'serial_number'         => 'Serial Number',
            'weee_number'           => 'WEEE Reg. No.',
            'battery_registration'  => 'Battery Reg. No.',
        ];

        echo '<div class="grloc-product-identifiers">';
        echo '<strong>Product Identifiers:</strong>';
        echo '<dl class="grloc-identifiers-list">';

        foreach ( $identifiers as $key => $value ) {
            $label = $labels[ $key ] ?? ucfirst( str_replace( '_', ' ', $key ) );
            echo '<dt>' . esc_html( $label ) . '</dt>';
            echo '<dd>' . esc_html( $value ) . '</dd>';
        }

        echo '</dl>';
        echo '</div>';
    }

    /**
     * Render admin product editor fields for GPSR identifiers.
     *
     * Should be called within the GPSR product data accordion panel.
     */
    public function render_admin_fields( \WC_Product $product ): void {
        $identifiers = $this->get_identifiers( $product );

        $fields = [
            self::META_GTIN        => [ 'label' => 'GTIN / EAN / UPC', 'desc' => 'Global Trade Item Number (EAN-8, EAN-13, UPC-A, or GTIN-14).' ],
            self::META_MPN         => [ 'label' => 'MPN', 'desc' => 'Manufacturer Part Number.' ],
            self::META_BATCH       => [ 'label' => 'Batch Number', 'desc' => 'Product batch or lot number.' ],
            self::META_SERIAL      => [ 'label' => 'Serial Number', 'desc' => 'Individual product serial number.' ],
            self::META_WEEE        => [ 'label' => 'WEEE Registration (ElektroG)', 'desc' => 'Registration number at stiftung EAR.' ],
            self::META_BATTERY_REG => [ 'label' => 'Battery Registration (BattG)', 'desc' => 'Battery registration number.' ],
        ];

        foreach ( $fields as $meta_key => $config ) {
            $field_key = ltrim( $meta_key, '_' );
            $value     = $identifiers[ str_replace( '_grloc_', '', $meta_key ) ] ?? '';

            woocommerce_wp_text_input( [
                'id'          => $meta_key,
                'label'       => $config['label'],
                'description' => $config['desc'],
                'desc_tip'    => true,
                'value'       => $value,
            ] );
        }
    }
}
