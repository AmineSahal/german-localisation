<?php
/**
 * Price History tracking.
 *
 * Records price changes over time and exposes the lowest price within the
 * last 30 days, as required by the EU Omnibus Directive (§11 PAngV).
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class PriceHistory {

    private const META_KEY   = '_grloc_price_history';
    private const CRON_HOOK  = 'grloc_prune_price_history';

    /** Number of days for the "lowest price" lookback window. */
    private const LOOKBACK_DAYS = 30;

    /** Number of days after which old entries are pruned. */
    private const PRUNE_DAYS = 90;

    /**
     * Register hooks.
     */
    public static function init(): void {
        // Track price changes via WooCommerce product save.
        add_action( 'woocommerce_before_product_object_save', [ self::class, 'on_product_save' ], 10, 1 );

        // Cron job for pruning old entries.
        add_action( self::CRON_HOOK, [ self::class, 'prune_all' ] );

        // Schedule the cron if not already scheduled.
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time(), 'daily', self::CRON_HOOK );
        }

        // Filter sale price HTML to show 30-day lowest price.
        add_filter( 'woocommerce_get_price_html', [ self::class, 'filter_price_html' ], 60, 2 );
    }

    /**
     * Hook: before product save, detect and record price changes.
     *
     * @param \WC_Product $product The product being saved.
     */
    public static function on_product_save( \WC_Product $product ): void {
        $changes = $product->get_changes();

        $prices_to_track = [ 'regular_price', 'sale_price' ];
        $now             = time();

        foreach ( $prices_to_track as $price_key ) {
            if ( ! isset( $changes[ $price_key ] ) ) {
                continue;
            }

            $new_price = (string) $changes[ $price_key ];
            if ( '' === $new_price ) {
                continue;
            }

            self::record_price( $product->get_id(), (float) $new_price, $now, $price_key );
        }
    }

    /**
     * Record a price entry in the product's price history.
     *
     * @param int    $product_id The product ID.
     * @param float  $price      The price value.
     * @param int    $timestamp  Unix timestamp of the change.
     * @param string $type       Price type: 'regular_price' or 'sale_price'.
     */
    public static function record_price( int $product_id, float $price, int $timestamp, string $type = 'regular_price' ): void {
        $history = self::get_history( $product_id );

        $history[] = [
            'price'     => $price,
            'timestamp' => $timestamp,
            'type'      => $type,
        ];

        update_post_meta( $product_id, self::META_KEY, $history );
    }

    /**
     * Get the full price history for a product.
     *
     * @param int $product_id The product ID.
     * @return array<int, array{price: float, timestamp: int, type: string}>
     */
    public static function get_history( int $product_id ): array {
        $history = get_post_meta( $product_id, self::META_KEY, true );

        if ( ! is_array( $history ) ) {
            return [];
        }

        return $history;
    }

    /**
     * Get the lowest price recorded in the last 30 days.
     *
     * Only considers 'regular_price' entries (the reference price before any
     * sale, per Omnibus Directive).
     *
     * @param int $product_id The product ID.
     * @return float The lowest price, or 0.0 if no history exists.
     */
    public static function get_lowest_30_day_price( int $product_id ): float {
        $history  = self::get_history( $product_id );
        $cutoff   = time() - ( self::LOOKBACK_DAYS * DAY_IN_SECONDS );
        $lowest   = 0.0;
        $found    = false;

        foreach ( $history as $entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }

            $timestamp = (int) ( $entry['timestamp'] ?? 0 );
            $price     = (float) ( $entry['price'] ?? 0.0 );
            $type      = (string) ( $entry['type'] ?? 'regular_price' );

            // Only consider regular price for Omnibus lowest price.
            if ( 'regular_price' !== $type ) {
                continue;
            }

            if ( $timestamp < $cutoff || $price <= 0.0 ) {
                continue;
            }

            if ( ! $found || $price < $lowest ) {
                $lowest = $price;
                $found  = true;
            }
        }

        // If no history in the window, use the current regular price.
        if ( ! $found ) {
            $product = wc_get_product( $product_id );
            if ( $product instanceof \WC_Product ) {
                $regular = (float) $product->get_regular_price( 'edit' );
                if ( $regular > 0.0 ) {
                    return $regular;
                }
            }
        }

        return $lowest;
    }

    /**
     * Filter: append 30-day lowest price note to sale price HTML.
     *
     * Only shown when the product is on sale, per §11 PAngV / Omnibus Directive.
     *
     * @param string      $price_html The existing price HTML.
     * @param \WC_Product $product    The product.
     * @return string Modified price HTML.
     */
    public static function filter_price_html( string $price_html, \WC_Product $product ): string {
        if ( ! $product->is_on_sale() ) {
            return $price_html;
        }

        // Skip types that don't apply.
        if ( $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) || $product->is_type( 'external' ) ) {
            return $price_html;
        }

        // Check if Omnibus display is enabled.
        if ( 'yes' !== get_option( 'grloc_omnibus_enabled', 'yes' ) ) {
            return $price_html;
        }

        $lowest = self::get_lowest_30_day_price( $product->get_id() );
        if ( $lowest <= 0.0 ) {
            return $price_html;
        }

        $formatted = wc_price(
            wc_get_price_to_display( $product, [ 'price' => $lowest ] )
        );

        $omnibus_html = sprintf(
            '<span class="grloc-omnibus-info price-history-info"><span class="grloc-omnibus-label">Lowest price in the last 30 days: </span>%s</span>',
            wp_kses_post( $formatted )
        );

        return $price_html . ' ' . $omnibus_html;
    }

    /**
     * Prune old price history entries (> 90 days) for all products.
     *
     * Called by the daily cron job.
     */
    public static function prune_all(): void {
        global $wpdb;

        $cutoff = time() - ( self::PRUNE_DAYS * DAY_IN_SECONDS );

        // Find all products that have price history meta.
        $product_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
                self::META_KEY
            )
        );

        foreach ( $product_ids as $product_id ) {
            self::prune_product( (int) $product_id, $cutoff );
        }
    }

    /**
     * Prune old entries for a single product.
     *
     * @param int $product_id The product ID.
     * @param int $cutoff     Unix timestamp; entries older than this are removed.
     */
    public static function prune_product( int $product_id, int $cutoff = 0 ): void {
        if ( 0 === $cutoff ) {
            $cutoff = time() - ( self::PRUNE_DAYS * DAY_IN_SECONDS );
        }

        $history = self::get_history( $product_id );
        if ( [] === $history ) {
            return;
        }

        $pruned = array_values(
            array_filter(
                $history,
                static fn( array $entry ): bool => ( (int) ( $entry['timestamp'] ?? 0 ) ) >= $cutoff,
            )
        );

        if ( count( $pruned ) === count( $history ) ) {
            return; // Nothing changed.
        }

        update_post_meta( $product_id, self::META_KEY, $pruned );
    }
}
