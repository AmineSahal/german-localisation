<?php
/**
 * Product Decorator Factory.
 *
 * Creates and caches Decorator instances keyed by product ID so the same
 * product is never wrapped twice in a single request.
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class Factory {

    /** @var array<int, Decorator> */
    private static array $cache = [];

    /**
     * Wrap a WC_Product in a Decorator, returning a cached instance when available.
     *
     * @param \WC_Product $product The WooCommerce product.
     * @return Decorator
     */
    public static function create( \WC_Product $product ): Decorator {
        $id = $product->get_id();

        if ( isset( self::$cache[ $id ] ) ) {
            return self::$cache[ $id ];
        }

        $decorator = new Decorator( $product );
        self::$cache[ $id ] = $decorator;

        return $decorator;
    }

    /**
     * Remove a specific product from the cache.
     */
    public static function evict( int $product_id ): void {
        unset( self::$cache[ $product_id ] );
    }

    /**
     * Flush the entire cache. Useful during bulk operations or testing.
     */
    public static function flush(): void {
        self::$cache = [];
    }
}
