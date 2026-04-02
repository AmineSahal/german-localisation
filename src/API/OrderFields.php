<?php
/**
 * REST API order field extensions.
 *
 * Exposes grloc compliance data on WooCommerce order REST API endpoints.
 * All fields are read-only to prevent tampering with compliance records.
 *
 * @package GermanLocalizations\API
 */

namespace GermanLocalizations\API;

defined( 'ABSPATH' ) || exit;

final class OrderFields {

    /**
     * Register hooks.
     */
    public static function init(): void {
        add_action( 'rest_api_init', [ self::class, 'register_fields' ] );
    }

    /**
     * Register all REST fields on the shop_order resource.
     */
    public static function register_fields(): void {
        $fields = self::get_field_definitions();

        foreach ( $fields as $field_name => $config ) {
            register_rest_field( 'shop_order', $field_name, [
                'get_callback'    => $config['get_callback'],
                'update_callback' => null,
                'schema'          => $config['schema'],
            ] );
        }
    }

    /**
     * Return all field definitions with callbacks and schema.
     *
     * @return array<string, array{get_callback: callable, schema: array<string, mixed>}>
     */
    private static function get_field_definitions(): array {
        return [
            'grloc_checkbox_agreements' => [
                'get_callback' => [ self::class, 'get_checkbox_agreements' ],
                'schema'       => [
                    'description' => 'Legal checkbox agreements recorded at checkout.',
                    'type'        => 'object',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                    'properties'  => [
                        'checkboxes' => [
                            'type'        => 'array',
                            'description' => 'List of agreed checkbox IDs.',
                            'items'       => [ 'type' => 'string' ],
                        ],
                        'agreed_date' => [
                            'type'        => 'string',
                            'description' => 'Timestamp when checkboxes were agreed to.',
                            'format'      => 'date-time',
                        ],
                    ],
                ],
            ],

            'grloc_packaging_data' => [
                'get_callback' => [ self::class, 'get_packaging_data' ],
                'schema'       => [
                    'description' => 'Aggregated packaging data for this order (EPR/VerpackG).',
                    'type'        => 'object',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                    'properties'  => [
                        'total_weight_g' => [
                            'type'        => 'number',
                            'description' => 'Total packaging weight in grams.',
                        ],
                        'materials' => [
                            'type'        => 'object',
                            'description' => 'Weight in grams per packaging material type.',
                            'additionalProperties' => [ 'type' => 'number' ],
                        ],
                    ],
                ],
            ],

            'grloc_sepa_mandate_ref' => [
                'get_callback' => [ self::class, 'get_sepa_mandate_ref' ],
                'schema'       => [
                    'description' => 'SEPA direct debit mandate reference (no sensitive IBAN data).',
                    'type'        => [ 'string', 'null' ],
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                ],
            ],

            'grloc_photovoltaic_status' => [
                'get_callback' => [ self::class, 'get_photovoltaic_status' ],
                'schema'       => [
                    'description' => 'Photovoltaic zero-tax eligibility status for this order.',
                    'type'        => 'object',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                    'properties'  => [
                        'has_pv_items'       => [ 'type' => 'boolean', 'description' => 'Whether order contains photovoltaic items.' ],
                        'operator_confirmed' => [ 'type' => 'boolean', 'description' => 'Whether customer confirmed PV operator status.' ],
                    ],
                ],
            ],

            'grloc_min_age_verified' => [
                'get_callback' => [ self::class, 'get_min_age_verified' ],
                'schema'       => [
                    'description' => 'Whether the customer confirmed meeting the minimum age requirement.',
                    'type'        => 'boolean',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                ],
            ],

            'grloc_billing_title' => [
                'get_callback' => [ self::class, 'get_billing_title' ],
                'schema'       => [
                    'description' => 'Customer salutation/title (e.g. Herr, Frau).',
                    'type'        => [ 'string', 'null' ],
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                ],
            ],

            'grloc_small_business_notice' => [
                'get_callback' => [ self::class, 'get_small_business_notice' ],
                'schema'       => [
                    'description' => 'Whether this order was placed under small business regulation (section 19 UStG).',
                    'type'        => 'boolean',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                ],
            ],

            'grloc_differential_tax_items' => [
                'get_callback' => [ self::class, 'get_differential_tax_items' ],
                'schema'       => [
                    'description' => 'Line item IDs subject to differential taxation.',
                    'type'        => 'array',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                    'items'       => [ 'type' => 'integer' ],
                ],
            ],
        ];
    }

    /**
     * Get checkbox agreements stored on the order.
     *
     * @param array<string, mixed> $object REST API order object.
     * @return array<string, mixed>
     */
    public static function get_checkbox_agreements( array $object ): array {
        $order = wc_get_order( $object['id'] ?? 0 );
        if ( ! $order instanceof \WC_Order ) {
            return [ 'checkboxes' => [], 'agreed_date' => null ];
        }

        $checkboxes = $order->get_meta( '_grloc_agreed_checkboxes', true );
        $date       = $order->get_meta( '_grloc_agreed_checkboxes_date', true );

        return [
            'checkboxes' => is_array( $checkboxes ) ? $checkboxes : [],
            'agreed_date' => is_string( $date ) && '' !== $date ? $date : null,
        ];
    }

    /**
     * Get aggregated packaging data for the order.
     *
     * @param array<string, mixed> $object REST API order object.
     * @return array<string, mixed>
     */
    public static function get_packaging_data( array $object ): array {
        $order = wc_get_order( $object['id'] ?? 0 );
        if ( ! $order instanceof \WC_Order ) {
            return [ 'total_weight_g' => 0.0, 'materials' => [] ];
        }

        $packaging = $order->get_meta( '_grloc_packaging_data', true );
        if ( ! is_array( $packaging ) ) {
            // Compute from line items on-the-fly if not pre-aggregated.
            return self::compute_packaging_from_items( $order );
        }

        return [
            'total_weight_g' => (float) ( $packaging['total_weight_g'] ?? 0.0 ),
            'materials'      => is_array( $packaging['materials'] ?? null ) ? $packaging['materials'] : [],
        ];
    }

    /**
     * Compute packaging data from individual order line items.
     *
     * @return array<string, mixed>
     */
    private static function compute_packaging_from_items( \WC_Order $order ): array {
        $total_weight = 0.0;
        $materials    = [];

        foreach ( $order->get_items() as $item ) {
            $product = $item->get_product();
            if ( ! $product instanceof \WC_Product ) {
                continue;
            }

            $qty      = max( 1, $item->get_quantity() );
            $weight   = (float) $product->get_meta( '_grloc_packaging_weight_g', true );
            $material = (string) $product->get_meta( '_grloc_packaging_material', true );

            if ( $weight > 0.0 ) {
                $line_weight   = $weight * $qty;
                $total_weight += $line_weight;

                if ( '' !== $material ) {
                    $materials[ $material ] = ( $materials[ $material ] ?? 0.0 ) + $line_weight;
                }
            }
        }

        return [
            'total_weight_g' => $total_weight,
            'materials'      => $materials,
        ];
    }

    /**
     * Get SEPA mandate reference (no sensitive data).
     *
     * @param array<string, mixed> $object REST API order object.
     */
    public static function get_sepa_mandate_ref( array $object ): ?string {
        $order = wc_get_order( $object['id'] ?? 0 );
        if ( ! $order instanceof \WC_Order ) {
            return null;
        }

        $ref = $order->get_meta( '_grloc_sepa_mandate_ref', true );

        return is_string( $ref ) && '' !== $ref ? $ref : null;
    }

    /**
     * Get photovoltaic zero-tax status.
     *
     * @param array<string, mixed> $object REST API order object.
     * @return array<string, bool>
     */
    public static function get_photovoltaic_status( array $object ): array {
        $order = wc_get_order( $object['id'] ?? 0 );
        if ( ! $order instanceof \WC_Order ) {
            return [ 'has_pv_items' => false, 'operator_confirmed' => false ];
        }

        return [
            'has_pv_items'       => $order->get_meta( '_grloc_has_pv_items', true ) === 'yes',
            'operator_confirmed' => $order->get_meta( '_grloc_pv_operator_confirmed', true ) === 'yes',
        ];
    }

    /**
     * Get whether minimum age was verified at checkout.
     *
     * @param array<string, mixed> $object REST API order object.
     */
    public static function get_min_age_verified( array $object ): bool {
        $order = wc_get_order( $object['id'] ?? 0 );
        if ( ! $order instanceof \WC_Order ) {
            return false;
        }

        $agreed = $order->get_meta( '_grloc_agreed_checkboxes', true );

        return is_array( $agreed ) && in_array( 'age_verification', $agreed, true );
    }

    /**
     * Get the billing title / salutation.
     *
     * @param array<string, mixed> $object REST API order object.
     */
    public static function get_billing_title( array $object ): ?string {
        $order = wc_get_order( $object['id'] ?? 0 );
        if ( ! $order instanceof \WC_Order ) {
            return null;
        }

        $title = $order->get_meta( '_grloc_billing_title', true );
        if ( '' === $title || ! is_string( $title ) ) {
            // Block checkout stores it differently.
            $title = $order->get_meta( '_wc_billing_grloc/billing_title', true );
        }

        return is_string( $title ) && '' !== $title ? $title : null;
    }

    /**
     * Get whether this order was placed under small business regulation.
     *
     * @param array<string, mixed> $object REST API order object.
     */
    public static function get_small_business_notice( array $object ): bool {
        $order = wc_get_order( $object['id'] ?? 0 );
        if ( ! $order instanceof \WC_Order ) {
            return false;
        }

        return $order->get_meta( '_grloc_small_business', true ) === 'yes';
    }

    /**
     * Get line item IDs that are subject to differential taxation.
     *
     * @param array<string, mixed> $object REST API order object.
     * @return int[]
     */
    public static function get_differential_tax_items( array $object ): array {
        $order = wc_get_order( $object['id'] ?? 0 );
        if ( ! $order instanceof \WC_Order ) {
            return [];
        }

        $items = $order->get_meta( '_grloc_differential_tax_items', true );

        return is_array( $items ) ? array_map( 'intval', $items ) : [];
    }
}
