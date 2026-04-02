<?php
/**
 * REST API product field extensions.
 *
 * Registers additional grloc fields on the WooCommerce product REST API
 * endpoints so all German compliance data is available via the API.
 *
 * @package GermanLocalizations\API
 */

namespace GermanLocalizations\API;

use GermanLocalizations\Product\Decorator;
use GermanLocalizations\Product\Factory;
use GermanLocalizations\Product\DeliveryTime;

defined( 'ABSPATH' ) || exit;

final class ProductFields {

    /**
     * Field definitions: rest_field_name => [ meta_key (without _grloc_ prefix), type, description, readonly ].
     *
     * @var array<string, array{string, string, string, bool}>
     */
    private const FIELDS = [
        // Unit pricing.
        'grloc_unit'                    => [ 'unit',                    'string',  'Unit slug for unit pricing (e.g. kg, l, m).', false ],
        'grloc_product_quantity'        => [ 'product_quantity',        'number',  'Product quantity in the given unit.',          false ],
        'grloc_base_quantity'           => [ 'base_quantity',           'number',  'Base quantity for unit price calculation.',    false ],
        'grloc_unit_price_regular'      => [ 'unit_price_regular',      'number',  'Manual regular unit price.',                  false ],
        'grloc_unit_price_sale'         => [ 'unit_price_sale',         'number',  'Manual sale unit price.',                     false ],
        'grloc_unit_price_auto'         => [ 'unit_price_auto',         'boolean', 'Whether unit price is auto-calculated.',      false ],

        // Delivery & shipping.
        'grloc_delivery_time'           => [ 'delivery_time',           'integer', 'Delivery time taxonomy term ID.',             false ],
        'grloc_free_shipping'           => [ 'free_shipping',           'boolean', 'Whether product qualifies for free shipping.', false ],

        // Tax / legal flags.
        'grloc_is_service'              => [ 'is_service',              'boolean', 'Whether product is a service.',               false ],
        'grloc_is_used_good'            => [ 'is_used_good',            'boolean', 'Whether product is a used good.',             false ],
        'grloc_differential_taxation'   => [ 'differential_taxation',   'boolean', 'Subject to differential taxation (section 25a UStG).', false ],
        'grloc_is_defective_copy'       => [ 'is_defective_copy',       'boolean', 'Whether product is a defective copy.',       false ],
        'grloc_defect_description'      => [ 'defect_description',      'string',  'Description of defects for used/defective goods.', false ],
        'grloc_min_age'                 => [ 'min_age',                 'integer', 'Minimum age required to purchase (0 = none).', false ],
        'grloc_is_photovoltaic'         => [ 'is_photovoltaic',         'boolean', 'Whether product is a photovoltaic system (0% VAT eligible).', false ],

        // Food data.
        'grloc_is_food'                 => [ 'is_food',                 'boolean', 'Whether product is a food item.',             false ],
        'grloc_nutrients'               => [ 'nutrients',               'array',   'Nutritional data array.',                     false ],
        'grloc_allergens'               => [ 'allergens',               'array',   'Allergen term IDs.',                          false ],
        'grloc_ingredients'             => [ 'ingredients',             'string',  'Ingredients list text.',                      false ],
        'grloc_nutri_score'             => [ 'nutri_score',             'string',  'Nutri-Score rating (A-E).',                   false ],
        'grloc_drained_weight'          => [ 'drained_weight',          'string',  'Drained weight for food items.',              false ],
        'grloc_net_filling_quantity'    => [ 'net_filling_quantity',    'string',  'Net filling quantity.',                       false ],
        'grloc_alcohol_content'         => [ 'alcohol_content',         'string',  'Alcohol content percentage.',                 false ],
        'grloc_food_distributor'        => [ 'food_distributor',        'string',  'Food distributor name and address.',          false ],
        'grloc_place_of_origin'         => [ 'place_of_origin',         'string',  'Place of origin / country of origin.',        false ],

        // Deposit.
        'grloc_deposit_type'            => [ 'deposit_type',            'string',  'Deposit type slug.',                          false ],
        'grloc_deposit_amount'          => [ 'deposit_amount',          'number',  'Deposit amount in shop currency.',            false ],

        // Manufacturer / GPSR.
        'grloc_manufacturer_id'         => [ 'manufacturer_id',         'integer', 'Manufacturer taxonomy term ID.',              false ],
        'grloc_responsible_person_name' => [ 'responsible_person_name', 'string',  'GPSR responsible person name.',               false ],
        'grloc_responsible_person_address' => [ 'responsible_person_address', 'string', 'GPSR responsible person address.',       false ],
        'grloc_responsible_person_email' => [ 'responsible_person_email', 'string', 'GPSR responsible person email.',             false ],

        // Identifiers.
        'grloc_gtin'                    => [ 'gtin',                    'string',  'Global Trade Item Number (EAN/UPC).',         false ],
        'grloc_mpn'                     => [ 'mpn',                     'string',  'Manufacturer Part Number.',                   false ],
        'grloc_batch_number'            => [ 'batch_number',            'string',  'Batch/lot number.',                           false ],
        'grloc_serial_number'           => [ 'serial_number',           'string',  'Serial number.',                              false ],

        // Packaging / EPR.
        'grloc_packaging_weight_g'      => [ 'packaging_weight_g',      'number',  'Packaging weight in grams.',                  false ],
        'grloc_packaging_material'      => [ 'packaging_material',      'string',  'Primary packaging material slug.',            false ],
        'grloc_packaging_type'          => [ 'packaging_type',          'string',  'Packaging type slug.',                        false ],
    ];

    /**
     * Register hooks.
     */
    public static function init(): void {
        add_action( 'rest_api_init', [ self::class, 'register_fields' ] );
    }

    /**
     * Register all REST fields on the product resource.
     */
    public static function register_fields(): void {
        foreach ( self::FIELDS as $field_name => [ $meta_field, $type, $description, $readonly ] ) {
            register_rest_field( 'product', $field_name, [
                'get_callback'    => self::make_get_callback( $meta_field ),
                'update_callback' => $readonly ? null : self::make_update_callback( $meta_field, $type ),
                'schema'          => self::build_schema( $type, $description, $readonly ),
            ] );
        }

        // Computed read-only fields.
        register_rest_field( 'product', 'grloc_unit_price', [
            'get_callback'    => [ self::class, 'get_computed_unit_price' ],
            'update_callback' => null,
            'schema'          => self::build_schema( 'number', 'Computed effective unit price.', true ),
        ] );

        register_rest_field( 'product', 'grloc_delivery_time_text', [
            'get_callback'    => [ self::class, 'get_delivery_time_text' ],
            'update_callback' => null,
            'schema'          => self::build_schema( 'string', 'Delivery time display text from taxonomy term.', true ),
        ] );
    }

    /**
     * Build a get_callback closure for a given meta field.
     */
    private static function make_get_callback( string $meta_field ): \Closure {
        return static function ( array $object ) use ( $meta_field ): mixed {
            $product = wc_get_product( $object['id'] ?? 0 );
            if ( ! $product instanceof \WC_Product ) {
                return null;
            }

            $decorator = Factory::create( $product );
            $getter    = 'get_' . $meta_field;

            return $decorator->$getter();
        };
    }

    /**
     * Build an update_callback closure for a given meta field.
     */
    private static function make_update_callback( string $meta_field, string $type ): \Closure {
        return static function ( mixed $value, \WC_Product $product ) use ( $meta_field, $type ): void {
            $decorator = Factory::create( $product );
            $setter    = 'set_' . $meta_field;

            $sanitized = match ( $type ) {
                'string'  => sanitize_text_field( (string) $value ),
                'number'  => (float) $value,
                'integer' => (int) $value,
                'boolean' => (bool) $value,
                'array'   => is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : [],
            };

            $decorator->$setter( $sanitized );
            $decorator->save();
        };
    }

    /**
     * Build a JSON Schema definition for a field.
     *
     * @return array<string, mixed>
     */
    private static function build_schema( string $type, string $description, bool $readonly ): array {
        $schema = [
            'description' => $description,
            'type'        => $type,
            'context'     => [ 'view', 'edit' ],
        ];

        if ( $readonly ) {
            $schema['readonly'] = true;
        }

        if ( 'array' === $type ) {
            $schema['items'] = [ 'type' => 'string' ];
        }

        return $schema;
    }

    /**
     * Get the computed effective unit price for a product.
     *
     * @param array<string, mixed> $object REST API object.
     */
    public static function get_computed_unit_price( array $object ): float {
        $product = wc_get_product( $object['id'] ?? 0 );
        if ( ! $product instanceof \WC_Product ) {
            return 0.0;
        }

        $decorator        = Factory::create( $product );
        $unit             = $decorator->get_unit();
        $product_quantity = $decorator->get_product_quantity();
        $base_quantity    = $decorator->get_base_quantity();

        if ( '' === $unit || $product_quantity <= 0.0 ) {
            return 0.0;
        }

        $active_price = (float) $product->get_price( 'edit' );

        return \GermanLocalizations\Product\UnitPrice::calculate( $active_price, $product_quantity, $base_quantity );
    }

    /**
     * Get the delivery time display text for a product.
     *
     * @param array<string, mixed> $object REST API object.
     */
    public static function get_delivery_time_text( array $object ): string {
        $product = wc_get_product( $object['id'] ?? 0 );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        $term = DeliveryTime::get_delivery_time( $product );

        return $term instanceof \WP_Term ? $term->name : '';
    }
}
