<?php
/**
 * Structured Data (Schema.org) enrichment.
 *
 * Filters WooCommerce's structured data output to add German-compliance
 * relevant Schema.org properties: manufacturer, GTIN, MPN, delivery time,
 * nutritional information, packaging weight, etc.
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class StructuredData {

    /**
     * Register hooks.
     */
    public static function init(): void {
        add_filter( 'woocommerce_structured_data_product', [ self::class, 'enrich_product_data' ], 20, 2 );
    }

    /**
     * Filter: enrich WooCommerce product structured data.
     *
     * @param array<string, mixed> $data    The existing structured data.
     * @param \WC_Product          $product The product.
     * @return array<string, mixed> Enriched structured data.
     */
    public static function enrich_product_data( array $data, \WC_Product $product ): array {
        $decorator = Factory::create( $product );

        $data = self::add_identifiers( $data, $decorator );
        $data = self::add_manufacturer( $data, $decorator );
        $data = self::add_delivery_time( $data, $product );
        $data = self::add_packaging_weight( $data, $decorator );
        $data = self::add_offers_enrichment( $data, $product );
        $data = self::add_nutritional_info( $data, $decorator, $product->get_id() );
        $data = self::add_country_of_origin( $data, $decorator );

        return $data;
    }

    /**
     * Add GTIN and MPN identifiers.
     *
     * @param array<string, mixed> $data      Structured data.
     * @param Decorator            $decorator Product decorator.
     * @return array<string, mixed>
     */
    private static function add_identifiers( array $data, Decorator $decorator ): array {
        $gtin = $decorator->get_gtin();
        if ( '' !== $gtin ) {
            // Determine the correct GTIN property based on length.
            $gtin_property = match ( strlen( $gtin ) ) {
                8       => 'gtin8',
                12      => 'gtin12',
                13      => 'gtin13',
                14      => 'gtin14',
                default => 'gtin',
            };
            $data[ $gtin_property ] = $gtin;
        }

        $mpn = $decorator->get_mpn();
        if ( '' !== $mpn ) {
            $data['mpn'] = $mpn;
        }

        return $data;
    }

    /**
     * Add manufacturer / responsible person as Schema.org Organization.
     *
     * @param array<string, mixed> $data      Structured data.
     * @param Decorator            $decorator Product decorator.
     * @return array<string, mixed>
     */
    private static function add_manufacturer( array $data, Decorator $decorator ): array {
        $name = $decorator->get_responsible_person_name();
        if ( '' === $name ) {
            return $data;
        }

        $manufacturer = [
            '@type' => 'Organization',
            'name'  => $name,
        ];

        $address = $decorator->get_responsible_person_address();
        if ( '' !== $address ) {
            $manufacturer['address'] = [
                '@type'          => 'PostalAddress',
                'streetAddress'  => $address,
            ];
        }

        $email = $decorator->get_responsible_person_email();
        if ( '' !== $email ) {
            $manufacturer['email'] = $email;
        }

        $data['manufacturer'] = $manufacturer;

        // Also set brand if not already set.
        if ( ! isset( $data['brand'] ) ) {
            $data['brand'] = [
                '@type' => 'Brand',
                'name'  => $name,
            ];
        }

        return $data;
    }

    /**
     * Add delivery time as shippingDetails with deliveryLeadTime.
     *
     * @param array<string, mixed> $data    Structured data.
     * @param \WC_Product          $product The product.
     * @return array<string, mixed>
     */
    private static function add_delivery_time( array $data, \WC_Product $product ): array {
        $term = DeliveryTime::get_delivery_time( $product );
        if ( ! $term instanceof \WP_Term ) {
            return $data;
        }

        // Try to parse "X-Y business days" from term name or description.
        $delivery_text = $term->name;
        $min_days      = 0;
        $max_days      = 0;

        // Parse patterns like "1-3", "2-5 business days", "3 business days".
        if ( preg_match( '/(\d+)\s*-\s*(\d+)/', $delivery_text, $matches ) ) {
            $min_days = (int) $matches[1];
            $max_days = (int) $matches[2];
        } elseif ( preg_match( '/(\d+)/', $delivery_text, $matches ) ) {
            $min_days = (int) $matches[1];
            $max_days = $min_days;
        }

        if ( $min_days <= 0 && $max_days <= 0 ) {
            return $data;
        }

        // Add to offers if present, otherwise to top level.
        $shipping_details = [
            '@type'        => 'OfferShippingDetails',
            'deliveryTime' => [
                '@type'          => 'ShippingDeliveryTime',
                'handlingTime'   => [
                    '@type'    => 'QuantitativeValue',
                    'minValue' => 0,
                    'maxValue' => 1,
                    'unitCode' => 'd',
                ],
                'transitTime'    => [
                    '@type'    => 'QuantitativeValue',
                    'minValue' => $min_days,
                    'maxValue' => $max_days,
                    'unitCode' => 'd',
                ],
            ],
        ];

        if ( isset( $data['offers'] ) && is_array( $data['offers'] ) ) {
            // Single offer.
            if ( isset( $data['offers']['@type'] ) ) {
                $data['offers']['shippingDetails'] = $shipping_details;
            } else {
                // Array of offers.
                foreach ( $data['offers'] as &$offer ) {
                    if ( is_array( $offer ) ) {
                        $offer['shippingDetails'] = $shipping_details;
                    }
                }
                unset( $offer );
            }
        }

        return $data;
    }

    /**
     * Add packaging weight.
     *
     * @param array<string, mixed> $data      Structured data.
     * @param Decorator            $decorator Product decorator.
     * @return array<string, mixed>
     */
    private static function add_packaging_weight( array $data, Decorator $decorator ): array {
        $weight_g = $decorator->get_packaging_weight_g();
        if ( $weight_g <= 0.0 ) {
            return $data;
        }

        // Convert to kg for Schema.org.
        $weight_kg = $weight_g / 1000.0;

        $data['weight'] = [
            '@type'    => 'QuantitativeValue',
            'value'    => round( $weight_kg, 3 ),
            'unitCode' => 'KGM',
        ];

        return $data;
    }

    /**
     * Enrich offers with priceValidUntil.
     *
     * @param array<string, mixed> $data    Structured data.
     * @param \WC_Product          $product The product.
     * @return array<string, mixed>
     */
    private static function add_offers_enrichment( array $data, \WC_Product $product ): array {
        if ( ! isset( $data['offers'] ) ) {
            return $data;
        }

        $sale_end = $product->get_date_on_sale_to();
        $price_valid_until = null;

        if ( $sale_end instanceof \WC_DateTime ) {
            $price_valid_until = $sale_end->date( 'Y-m-d' );
        } elseif ( $product->is_on_sale() ) {
            // Default: price valid until end of current year.
            $price_valid_until = gmdate( 'Y-12-31' );
        }

        if ( null === $price_valid_until ) {
            return $data;
        }

        if ( isset( $data['offers']['@type'] ) ) {
            $data['offers']['priceValidUntil'] = $price_valid_until;
        } else {
            foreach ( $data['offers'] as &$offer ) {
                if ( is_array( $offer ) ) {
                    $offer['priceValidUntil'] = $price_valid_until;
                }
            }
            unset( $offer );
        }

        return $data;
    }

    /**
     * Add nutritional information for food products.
     *
     * Uses Schema.org NutritionInformation type.
     *
     * @param array<string, mixed> $data       Structured data.
     * @param Decorator            $decorator  Product decorator.
     * @param int                  $product_id Product ID.
     * @return array<string, mixed>
     */
    private static function add_nutritional_info( array $data, Decorator $decorator, int $product_id ): array {
        if ( ! $decorator->get_is_food() ) {
            return $data;
        }

        $nutrients = FoodData::get_nutrients( $product_id );
        if ( [] === $nutrients ) {
            return $data;
        }

        $nutrition = [ '@type' => 'NutritionInformation' ];

        // Map our nutrient keys to Schema.org NutritionInformation properties.
        $schema_map = [
            'energy_kcal'        => 'calories',
            'fat'                => 'fatContent',
            'fat_saturated'      => 'saturatedFatContent',
            'carbohydrate'       => 'carbohydrateContent',
            'carbohydrate_sugar' => 'sugarContent',
            'fibre'              => 'fiberContent',
            'protein'            => 'proteinContent',
            'salt'               => 'sodiumContent',
        ];

        foreach ( $nutrients as $nutrient ) {
            $schema_prop = $schema_map[ $nutrient['key'] ] ?? null;
            if ( null === $schema_prop || '' === $nutrient['value'] ) {
                continue;
            }

            $unit = match ( $schema_prop ) {
                'calories' => 'kcal',
                default    => $nutrient['unit'],
            };

            $nutrition[ $schema_prop ] = $nutrient['value'] . ' ' . $unit;
        }

        // Only add if we have actual data beyond @type.
        if ( count( $nutrition ) > 1 ) {
            $data['nutrition'] = $nutrition;
        }

        return $data;
    }

    /**
     * Add countryOfOrigin for food products.
     *
     * @param array<string, mixed> $data      Structured data.
     * @param Decorator            $decorator Product decorator.
     * @return array<string, mixed>
     */
    private static function add_country_of_origin( array $data, Decorator $decorator ): array {
        $origin = $decorator->get_place_of_origin();
        if ( '' === $origin ) {
            return $data;
        }

        $data['countryOfOrigin'] = [
            '@type' => 'Country',
            'name'  => $origin,
        ];

        return $data;
    }
}
