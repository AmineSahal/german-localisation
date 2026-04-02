<?php
/**
 * IBAN validation, formatting and masking.
 *
 * Pure PHP MOD-97 implementation per ISO 13616.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Payment;

defined( 'ABSPATH' ) || exit;

final class IBANValidator {

    /**
     * SEPA country IBAN lengths (ISO 13616).
     */
    private const COUNTRY_LENGTHS = [
        'AL' => 28, 'AD' => 24, 'AT' => 20, 'AZ' => 28, 'BH' => 22,
        'BY' => 28, 'BE' => 16, 'BA' => 20, 'BR' => 29, 'BG' => 22,
        'CR' => 22, 'HR' => 21, 'CY' => 28, 'CZ' => 24, 'DK' => 18,
        'DO' => 28, 'TL' => 23, 'EE' => 20, 'FO' => 18, 'FI' => 18,
        'FR' => 27, 'GE' => 22, 'DE' => 22, 'GI' => 23, 'GR' => 27,
        'GL' => 18, 'GT' => 28, 'HU' => 28, 'IS' => 26, 'IQ' => 23,
        'IE' => 22, 'IL' => 23, 'IT' => 27, 'JO' => 30, 'KZ' => 20,
        'XK' => 20, 'KW' => 30, 'LV' => 21, 'LB' => 28, 'LI' => 21,
        'LT' => 20, 'LU' => 20, 'MT' => 31, 'MR' => 27, 'MU' => 30,
        'MC' => 27, 'MD' => 24, 'ME' => 22, 'NL' => 18, 'MK' => 19,
        'NO' => 15, 'PK' => 24, 'PS' => 29, 'PL' => 28, 'PT' => 25,
        'QA' => 29, 'RO' => 24, 'SM' => 27, 'SA' => 24, 'RS' => 22,
        'SC' => 31, 'SK' => 24, 'SI' => 19, 'ES' => 24, 'SE' => 24,
        'CH' => 21, 'TN' => 24, 'TR' => 26, 'UA' => 29, 'AE' => 23,
        'GB' => 22, 'VA' => 22, 'VG' => 24,
    ];

    /**
     * Validate an IBAN using MOD-97 (ISO 7064).
     */
    public function validate( string $iban ): bool {
        $iban = $this->sanitize( $iban );

        if ( $iban === '' ) {
            return false;
        }

        $country = substr( $iban, 0, 2 );

        if ( ! isset( self::COUNTRY_LENGTHS[ $country ] ) ) {
            return false;
        }

        if ( strlen( $iban ) !== self::COUNTRY_LENGTHS[ $country ] ) {
            return false;
        }

        // Move first 4 chars to end.
        $rearranged = substr( $iban, 4 ) . substr( $iban, 0, 4 );

        // Replace letters with numbers (A=10 ... Z=35).
        $numeric = '';
        for ( $i = 0, $len = strlen( $rearranged ); $i < $len; $i++ ) {
            $char = $rearranged[ $i ];
            if ( ctype_alpha( $char ) ) {
                $numeric .= (string) ( ord( $char ) - 55 );
            } else {
                $numeric .= $char;
            }
        }

        // MOD-97 using string-based modulo for arbitrary-length integers.
        return $this->mod97( $numeric ) === 1;
    }

    /**
     * Format IBAN with spaces every 4 characters.
     */
    public function format( string $iban ): string {
        $iban = $this->sanitize( $iban );

        return trim( chunk_split( $iban, 4, ' ' ) );
    }

    /**
     * Mask IBAN: show country code + ** + last 4 digits.
     *
     * Example: DE89370400440532013000 -> DE**...3000
     */
    public function mask( string $iban ): string {
        $iban = $this->sanitize( $iban );

        if ( strlen( $iban ) < 6 ) {
            return '****';
        }

        return substr( $iban, 0, 2 ) . '**...' . substr( $iban, -4 );
    }

    /**
     * Get the list of supported country codes.
     *
     * @return array<string, int>
     */
    public function get_country_lengths(): array {
        return self::COUNTRY_LENGTHS;
    }

    /**
     * Remove whitespace and convert to uppercase.
     */
    private function sanitize( string $iban ): string {
        return strtoupper( preg_replace( '/\s+/', '', $iban ) );
    }

    /**
     * Compute number mod 97 using iterative string-based approach.
     *
     * Works without bcmath extension by processing 7 digits at a time.
     */
    private function mod97( string $numeric ): int {
        // If bcmod is available, prefer it.
        if ( function_exists( 'bcmod' ) ) {
            return (int) bcmod( $numeric, '97' );
        }

        // Iterative approach: take 9 digits at a time (safe for 32-bit int).
        $remainder = 0;

        for ( $i = 0, $len = strlen( $numeric ); $i < $len; $i += 7 ) {
            $chunk     = (int) ( (string) $remainder . substr( $numeric, $i, 7 ) );
            $remainder = $chunk % 97;
        }

        return $remainder;
    }
}
