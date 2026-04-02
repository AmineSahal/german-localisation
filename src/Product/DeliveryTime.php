<?php
/**
 * Delivery Time handling.
 *
 * Uses the `grloc_delivery_time` taxonomy to manage delivery time terms and
 * supports per-country overrides stored as product meta.
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class DeliveryTime {

    public const TAXONOMY = 'grloc_delivery_time';

    /**
     * Register taxonomy and hooks.
     */
    public static function init(): void {
        add_action( 'init', [ self::class, 'register_taxonomy' ], 5 );
        add_action( 'woocommerce_single_product_summary', [ self::class, 'display_delivery_time' ], 21 );
    }

    /**
     * Register the delivery time taxonomy.
     */
    public static function register_taxonomy(): void {
        if ( taxonomy_exists( self::TAXONOMY ) ) {
            return;
        }

        register_taxonomy( self::TAXONOMY, 'product', [
            'labels' => [
                'name'          => 'Delivery Times',
                'singular_name' => 'Delivery Time',
                'search_items'  => 'Search Delivery Times',
                'all_items'     => 'All Delivery Times',
                'edit_item'     => 'Edit Delivery Time',
                'update_item'   => 'Update Delivery Time',
                'add_new_item'  => 'Add New Delivery Time',
                'new_item_name' => 'New Delivery Time Name',
                'menu_name'     => 'Delivery Times',
            ],
            'hierarchical'      => false,
            'public'            => false,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'query_var'         => false,
            'rewrite'           => false,
        ] );
    }

    /**
     * Get the effective delivery time term for a product.
     *
     * Checks for a country-specific override first, then falls back to the
     * default delivery time assigned via taxonomy.
     *
     * @param \WC_Product $product The product.
     * @param string      $country ISO 3166-1 alpha-2 country code. Empty = auto-detect.
     * @return \WP_Term|null The delivery time term, or null.
     */
    public static function get_delivery_time( \WC_Product $product, string $country = '' ): ?\WP_Term {
        if ( '' === $country ) {
            $country = self::get_customer_country();
        }

        // Per-country override stored as _grloc_delivery_time_countries meta.
        $country_overrides = $product->get_meta( '_grloc_delivery_time_countries', true );
        if ( is_array( $country_overrides ) && '' !== $country ) {
            $term_id = $country_overrides[ $country ] ?? 0;
            if ( $term_id > 0 ) {
                $term = get_term( (int) $term_id, self::TAXONOMY );
                if ( $term instanceof \WP_Term ) {
                    return $term;
                }
            }
        }

        // Default: term assigned via taxonomy on the product.
        $terms = get_the_terms( $product->get_id(), self::TAXONOMY );
        if ( is_array( $terms ) && [] !== $terms ) {
            return $terms[0];
        }

        // Fallback to the per-product meta term ID.
        $decorator = Factory::create( $product );
        $term_id   = $decorator->get_delivery_time();
        if ( $term_id > 0 ) {
            $term = get_term( $term_id, self::TAXONOMY );
            if ( $term instanceof \WP_Term ) {
                return $term;
            }
        }

        return null;
    }

    /**
     * Get the delivery time HTML string for a product.
     *
     * @param \WC_Product $product The product.
     * @param string      $country Optional country code.
     * @return string HTML string or empty.
     */
    public static function get_delivery_time_html( \WC_Product $product, string $country = '' ): string {
        // Do not show delivery time for virtual/downloadable products.
        if ( $product->is_virtual() || $product->is_downloadable() ) {
            return '';
        }

        $term = self::get_delivery_time( $product, $country );
        if ( ! $term instanceof \WP_Term ) {
            return '';
        }

        $label = $term->name;

        // Allow theme/plugin customisation.
        $html = sprintf(
            '<p class="grloc-delivery-time delivery-time-info"><span class="grloc-delivery-time-label">Delivery time: </span><span class="grloc-delivery-time-value">%s</span></p>',
            esc_html( $label )
        );

        /**
         * Filter the delivery time HTML.
         *
         * @param string      $html    The rendered HTML.
         * @param \WP_Term    $term    The delivery time term.
         * @param \WC_Product $product The product.
         */
        return (string) apply_filters( 'grloc_delivery_time_html', $html, $term, $product );
    }

    /**
     * Action callback: display delivery time on the single product page.
     */
    public static function display_delivery_time(): void {
        global $product;

        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        echo self::get_delivery_time_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_delivery_time_html.
    }

    /**
     * Set per-country delivery time overrides for a product.
     *
     * @param \WC_Product          $product   The product.
     * @param array<string, int>   $overrides Associative array of country => term_id.
     */
    public static function set_country_overrides( \WC_Product $product, array $overrides ): void {
        // Validate term IDs.
        $clean = [];
        foreach ( $overrides as $country_code => $term_id ) {
            $country_code = strtoupper( trim( (string) $country_code ) );
            $term_id      = (int) $term_id;

            if ( 2 !== strlen( $country_code ) || $term_id <= 0 ) {
                continue;
            }

            $term = get_term( $term_id, self::TAXONOMY );
            if ( $term instanceof \WP_Term ) {
                $clean[ $country_code ] = $term_id;
            }
        }

        $product->update_meta_data( '_grloc_delivery_time_countries', $clean );
        $product->save_meta_data();
    }

    /**
     * Detect the current customer's shipping country.
     */
    private static function get_customer_country(): string {
        if ( function_exists( 'WC' ) && WC()->customer instanceof \WC_Customer ) {
            $country = WC()->customer->get_shipping_country();
            if ( '' !== $country ) {
                return $country;
            }
            return WC()->customer->get_billing_country();
        }

        return '';
    }
}
