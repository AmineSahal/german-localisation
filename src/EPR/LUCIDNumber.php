<?php
/**
 * LUCID packaging register number management.
 *
 * Stores, validates, and displays the LUCID registration number
 * required under the German Packaging Act (VerpackG).
 *
 * @package GermanLocalizations\EPR
 */

namespace GermanLocalizations\EPR;

defined( 'ABSPATH' ) || exit;

final class LUCIDNumber {

    /** Option key for the LUCID number. */
    private const OPTION_KEY = 'grloc_lucid_number';

    /** LUCID format: DE followed by digits (typically 13 digits). */
    private const PATTERN = '/^DE\d{10,15}$/';

    public function __construct() {
        $this->register_hooks();
    }

    private function register_hooks(): void {
        // Shortcode for displaying LUCID number on imprint/legal pages.
        add_shortcode( 'grloc_lucid_number', [ $this, 'shortcode_output' ] );

        // Validate on settings save.
        add_action( 'woocommerce_admin_field_text', [ $this, 'maybe_add_validation_error' ], 10, 1 );
        add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::OPTION_KEY, [ $this, 'sanitize_on_save' ], 10, 3 );
    }

    /**
     * Get the stored LUCID registration number.
     */
    public function get_lucid_number(): string {
        return (string) get_option( self::OPTION_KEY, '' );
    }

    /**
     * Validate a LUCID number format.
     *
     * LUCID numbers follow the pattern DEXXXXXXXXXXXX where X are digits.
     * The total length after DE is typically 10-15 digits.
     */
    public function is_valid( string $number ): bool {
        if ( '' === $number ) {
            return false;
        }

        return (bool) preg_match( self::PATTERN, $number );
    }

    /**
     * Shortcode handler: [grloc_lucid_number]
     *
     * Renders the LUCID number wrapped in a semantic span.
     *
     * @param array<string, string>|string $atts Shortcode attributes.
     */
    public function shortcode_output( array|string $atts = [] ): string {
        $atts = shortcode_atts( [
            'label' => 'LUCID Registration Number',
        ], $atts, 'grloc_lucid_number' );

        $number = $this->get_lucid_number();
        if ( '' === $number ) {
            return '';
        }

        $label = esc_html( $atts['label'] );

        return sprintf(
            '<span class="grloc-lucid-number"><span class="grloc-lucid-label">%s:</span> <span class="grloc-lucid-value">%s</span></span>',
            $label,
            esc_html( $number )
        );
    }

    /**
     * Sanitize and validate the LUCID number when saving settings.
     *
     * If the value is non-empty and invalid, an admin error notice is added
     * and the previous valid value is preserved.
     *
     * @param mixed                $value     The submitted value.
     * @param array<string,mixed>  $option    The option definition array.
     * @param mixed                $raw_value The raw (unsanitized) value.
     * @return string The sanitized value or previous value on error.
     */
    public function sanitize_on_save( mixed $value, array $option, mixed $raw_value ): string {
        $value = strtoupper( trim( (string) $value ) );

        if ( '' === $value ) {
            return '';
        }

        if ( ! $this->is_valid( $value ) ) {
            \WC_Admin_Settings::add_error(
                'Invalid LUCID registration number format. Expected format: DE followed by 10-15 digits (e.g., DE1234567890123). The previous value has been preserved.'
            );
            return $this->get_lucid_number();
        }

        return $value;
    }

    /**
     * Conditionally add a visual validation hint for the LUCID field in admin.
     *
     * @param array<string, mixed> $value The field definition.
     */
    public function maybe_add_validation_error( array $value ): void {
        if ( ( $value['id'] ?? '' ) !== self::OPTION_KEY ) {
            return;
        }

        $current = $this->get_lucid_number();
        if ( '' !== $current && ! $this->is_valid( $current ) ) {
            echo '<tr valign="top"><th></th><td>';
            echo '<p class="description" style="color:#d63638;">';
            echo 'The current LUCID number does not match the expected format (DE + 10-15 digits).';
            echo '</p></td></tr>';
        }
    }
}
