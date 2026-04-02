<?php
/**
 * Price Labels.
 *
 * Uses the `grloc_price_label` taxonomy to provide custom sale price label
 * texts such as "Old price:", "New price:", "RRP:" etc.
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class PriceLabels {

    public const TAXONOMY = 'grloc_price_label';

    /** Meta key for the label type (sale_label or regular_label). */
    private const META_SALE_LABEL    = '_grloc_sale_price_label';
    private const META_REGULAR_LABEL = '_grloc_regular_price_label';

    /**
     * Register taxonomy and hooks.
     */
    public static function init(): void {
        add_action( 'init', [ self::class, 'register_taxonomy' ], 5 );
        add_filter( 'woocommerce_get_price_html', [ self::class, 'filter_price_html' ], 30, 2 );
    }

    /**
     * Register the price label taxonomy.
     */
    public static function register_taxonomy(): void {
        if ( taxonomy_exists( self::TAXONOMY ) ) {
            return;
        }

        register_taxonomy( self::TAXONOMY, 'product', [
            'labels' => [
                'name'          => 'Price Labels',
                'singular_name' => 'Price Label',
                'search_items'  => 'Search Price Labels',
                'all_items'     => 'All Price Labels',
                'edit_item'     => 'Edit Price Label',
                'update_item'   => 'Update Price Label',
                'add_new_item'  => 'Add New Price Label',
                'new_item_name' => 'New Price Label Name',
                'menu_name'     => 'Price Labels',
            ],
            'hierarchical'      => false,
            'public'            => false,
            'show_ui'           => true,
            'show_admin_column' => false,
            'show_in_rest'      => true,
            'query_var'         => false,
            'rewrite'           => false,
        ] );
    }

    /**
     * Filter the WooCommerce price HTML to prepend/append price labels.
     *
     * When a product is on sale and has price labels assigned, the output
     * becomes: "{regular_label} {regular_price} {sale_label} {sale_price}".
     *
     * @param string      $price_html The existing price HTML.
     * @param \WC_Product $product    The product.
     * @return string Modified price HTML.
     */
    public static function filter_price_html( string $price_html, \WC_Product $product ): string {
        if ( ! $product->is_on_sale() ) {
            return $price_html;
        }

        // Skip variable parent display (variations handle their own).
        if ( $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) ) {
            return $price_html;
        }

        $regular_label = self::get_regular_price_label( $product );
        $sale_label    = self::get_sale_price_label( $product );

        if ( '' === $regular_label && '' === $sale_label ) {
            return $price_html;
        }

        // Build custom price HTML with labels.
        $regular_price = wc_price( wc_get_price_to_display( $product, [ 'price' => $product->get_regular_price() ] ) );
        $sale_price    = wc_price( wc_get_price_to_display( $product, [ 'price' => $product->get_sale_price() ] ) );

        $html = '<span class="grloc-price-labels">';

        if ( '' !== $regular_label ) {
            $html .= sprintf(
                '<span class="grloc-price-label grloc-regular-price-label">%s</span> ',
                esc_html( $regular_label )
            );
        }

        $html .= sprintf(
            '<del aria-hidden="true">%s</del> ',
            wp_kses_post( $regular_price )
        );

        if ( '' !== $sale_label ) {
            $html .= sprintf(
                '<span class="grloc-price-label grloc-sale-price-label">%s</span> ',
                esc_html( $sale_label )
            );
        }

        $html .= sprintf(
            '<ins>%s</ins>',
            wp_kses_post( $sale_price )
        );

        $html .= '</span>';

        return $html;
    }

    /**
     * Get the regular price label text for a product.
     *
     * First checks product-level meta, then falls back to assigned taxonomy
     * terms, then to the global default.
     */
    public static function get_regular_price_label( \WC_Product $product ): string {
        // Product-level meta override.
        $label_term_id = (int) $product->get_meta( self::META_REGULAR_LABEL, true );
        if ( $label_term_id > 0 ) {
            $term = get_term( $label_term_id, self::TAXONOMY );
            if ( $term instanceof \WP_Term ) {
                return $term->name;
            }
        }

        // Global default.
        $default_id = (int) get_option( 'grloc_default_regular_price_label', 0 );
        if ( $default_id > 0 ) {
            $term = get_term( $default_id, self::TAXONOMY );
            if ( $term instanceof \WP_Term ) {
                return $term->name;
            }
        }

        return '';
    }

    /**
     * Get the sale price label text for a product.
     */
    public static function get_sale_price_label( \WC_Product $product ): string {
        $label_term_id = (int) $product->get_meta( self::META_SALE_LABEL, true );
        if ( $label_term_id > 0 ) {
            $term = get_term( $label_term_id, self::TAXONOMY );
            if ( $term instanceof \WP_Term ) {
                return $term->name;
            }
        }

        $default_id = (int) get_option( 'grloc_default_sale_price_label', 0 );
        if ( $default_id > 0 ) {
            $term = get_term( $default_id, self::TAXONOMY );
            if ( $term instanceof \WP_Term ) {
                return $term->name;
            }
        }

        return '';
    }

    /**
     * Set the regular price label for a product.
     *
     * @param \WC_Product $product  The product.
     * @param int         $term_id  The price label term ID, or 0 to clear.
     */
    public static function set_regular_price_label( \WC_Product $product, int $term_id ): void {
        if ( $term_id <= 0 ) {
            $product->delete_meta_data( self::META_REGULAR_LABEL );
        } else {
            $product->update_meta_data( self::META_REGULAR_LABEL, $term_id );
        }
        $product->save_meta_data();
    }

    /**
     * Set the sale price label for a product.
     *
     * @param \WC_Product $product  The product.
     * @param int         $term_id  The price label term ID, or 0 to clear.
     */
    public static function set_sale_price_label( \WC_Product $product, int $term_id ): void {
        if ( $term_id <= 0 ) {
            $product->delete_meta_data( self::META_SALE_LABEL );
        } else {
            $product->update_meta_data( self::META_SALE_LABEL, $term_id );
        }
        $product->save_meta_data();
    }
}
