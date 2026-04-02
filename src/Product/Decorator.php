<?php
/**
 * Product Decorator.
 *
 * Wraps a WC_Product instance and provides type-safe accessors for all
 * grloc_ custom meta fields used by the German Localizations plugin.
 *
 * All meta keys are stored with the `_grloc_` prefix.
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class Decorator {

    private const META_PREFIX = '_grloc_';

    /**
     * Meta field definitions: field_name => [ type, default ].
     *
     * Types: 'string', 'float', 'int', 'bool', 'array'.
     */
    private const FIELDS = [
        // Unit pricing.
        'unit'                     => [ 'string', '' ],
        'product_quantity'         => [ 'float',  1.0 ],
        'base_quantity'            => [ 'float',  1.0 ],
        'unit_price_regular'       => [ 'float',  0.0 ],
        'unit_price_sale'          => [ 'float',  0.0 ],
        'unit_price_auto'          => [ 'bool',   true ],

        // Delivery & shipping.
        'delivery_time'            => [ 'int',    0 ],
        'free_shipping'            => [ 'bool',   false ],

        // Tax / legal flags.
        'differential_taxation'    => [ 'bool',   false ],
        'is_service'               => [ 'bool',   false ],
        'is_used_good'             => [ 'bool',   false ],
        'is_defective_copy'        => [ 'bool',   false ],
        'defect_description'       => [ 'string', '' ],
        'min_age'                  => [ 'int',    0 ],
        'is_photovoltaic'          => [ 'bool',   false ],

        // Food data.
        'is_food'                  => [ 'bool',   false ],
        'nutrients'                => [ 'array',  [] ],
        'allergens'                => [ 'array',  [] ],
        'ingredients'              => [ 'string', '' ],
        'nutri_score'              => [ 'string', '' ],
        'drained_weight'           => [ 'string', '' ],
        'net_filling_quantity'     => [ 'string', '' ],
        'alcohol_content'          => [ 'string', '' ],
        'food_distributor'         => [ 'string', '' ],
        'place_of_origin'          => [ 'string', '' ],

        // Deposit.
        'deposit_type'             => [ 'string', '' ],
        'deposit_amount'           => [ 'float',  0.0 ],

        // Manufacturer / GPSR.
        'manufacturer_id'          => [ 'int',    0 ],
        'responsible_person_name'  => [ 'string', '' ],
        'responsible_person_address' => [ 'string', '' ],
        'responsible_person_email' => [ 'string', '' ],

        // Identifiers.
        'gtin'                     => [ 'string', '' ],
        'mpn'                      => [ 'string', '' ],
        'batch_number'             => [ 'string', '' ],
        'serial_number'            => [ 'string', '' ],

        // Packaging / EPR.
        'packaging_weight_g'       => [ 'float',  0.0 ],
        'packaging_material'       => [ 'string', '' ],
        'packaging_type'           => [ 'string', '' ],
    ];

    public function __construct(
        private readonly \WC_Product $product,
    ) {}

    /**
     * Access the underlying WC_Product.
     */
    public function get_product(): \WC_Product {
        return $this->product;
    }

    /**
     * Proxy to WC_Product::get_id().
     */
    public function get_id(): int {
        return $this->product->get_id();
    }

    // -------------------------------------------------------------------------
    // Dynamic getter / setter via __call.
    // -------------------------------------------------------------------------

    /**
     * Magic method to handle get_* and set_* calls for all defined fields.
     *
     * @param string       $name      Method name (e.g. 'get_unit', 'set_unit').
     * @param array<mixed> $arguments Method arguments.
     * @return mixed
     *
     * @throws \BadMethodCallException If the method does not match a known field.
     */
    public function __call( string $name, array $arguments ): mixed {
        if ( str_starts_with( $name, 'get_' ) ) {
            $field = substr( $name, 4 );
            if ( isset( self::FIELDS[ $field ] ) ) {
                return $this->get_meta_value( $field );
            }
        }

        if ( str_starts_with( $name, 'set_' ) ) {
            $field = substr( $name, 4 );
            if ( isset( self::FIELDS[ $field ] ) ) {
                $this->set_meta_value( $field, $arguments[0] ?? self::FIELDS[ $field ][1] );
                return null;
            }
        }

        throw new \BadMethodCallException(
            sprintf( 'Call to undefined method %s::%s()', self::class, $name )
        );
    }

    // -------------------------------------------------------------------------
    // Generic meta read / write.
    // -------------------------------------------------------------------------

    /**
     * Read a typed meta value.
     */
    private function get_meta_value( string $field ): mixed {
        [ $type, $default ] = self::FIELDS[ $field ];
        $meta_key = self::META_PREFIX . $field;
        $raw      = $this->product->get_meta( $meta_key, true );

        if ( '' === $raw || null === $raw || false === $raw ) {
            return $default;
        }

        return match ( $type ) {
            'string' => (string) $raw,
            'float'  => (float) $raw,
            'int'    => (int) $raw,
            'bool'   => self::to_bool( $raw ),
            'array'  => is_array( $raw ) ? $raw : (array) maybe_unserialize( $raw ),
        };
    }

    /**
     * Write a meta value.
     */
    private function set_meta_value( string $field, mixed $value ): void {
        $meta_key = self::META_PREFIX . $field;
        [ $type ] = self::FIELDS[ $field ];

        $stored = match ( $type ) {
            'string' => (string) $value,
            'float'  => (float) $value,
            'int'    => (int) $value,
            'bool'   => $value ? 'yes' : 'no',
            'array'  => is_array( $value ) ? $value : [ $value ],
        };

        $this->product->update_meta_data( $meta_key, $stored );
    }

    /**
     * Persist all pending meta changes.
     */
    public function save(): void {
        $this->product->save_meta_data();
    }

    // -------------------------------------------------------------------------
    // Helpers.
    // -------------------------------------------------------------------------

    /**
     * Convert various truthy representations to bool.
     */
    private static function to_bool( mixed $value ): bool {
        if ( is_bool( $value ) ) {
            return $value;
        }

        return in_array( $value, [ 'yes', '1', 1, true ], true );
    }

    /**
     * Check whether a given field name is defined.
     */
    public static function has_field( string $field ): bool {
        return isset( self::FIELDS[ $field ] );
    }

    /**
     * Return all defined field names.
     *
     * @return string[]
     */
    public static function field_names(): array {
        return array_keys( self::FIELDS );
    }
}
