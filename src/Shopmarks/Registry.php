<?php
/**
 * Shopmark Registry.
 *
 * Central registry for all shopmarks. Reads saved options to configure each
 * shopmark's hook, priority, and enabled state, then wires them into
 * WooCommerce via add_action().
 *
 * @package GermanLocalizations\Shopmarks
 */

namespace GermanLocalizations\Shopmarks;

defined( 'ABSPATH' ) || exit;

final class Registry {

    /** @var Shopmark[] */
    private static array $shopmarks = [];

    /** @var bool */
    private static bool $initialized = false;

    /**
     * Available shopmark types with their default configurations.
     *
     * Structure: type => [ default_hook, default_priority, template ].
     */
    private const DEFAULTS = [
        'unit_price'          => [
            'single_product' => [ 'woocommerce_single_product_summary', 7,  'single-product/unit-price.php' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 11, 'loop/unit-price.php' ],
            'cart'           => [ 'woocommerce_cart_item_price', 10, '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 10, '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_price', 10, '' ],
        ],
        'delivery_time'       => [
            'single_product' => [ 'woocommerce_single_product_summary', 21, 'single-product/delivery-time.php' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 12, 'loop/delivery-time.php' ],
            'cart'           => [ 'woocommerce_cart_item_name', 10, '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 11, '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_name', 10, '' ],
        ],
        'tax_info'            => [
            'single_product' => [ 'woocommerce_single_product_summary', 22, 'single-product/tax-info.php' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 13, 'loop/tax-info.php' ],
            'cart'           => [ 'woocommerce_cart_item_subtotal', 10, '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 12, '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_price', 11, '' ],
        ],
        'shipping_costs_info' => [
            'single_product' => [ 'woocommerce_single_product_summary', 23, 'single-product/shipping-costs-info.php' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 14, 'loop/shipping-costs-info.php' ],
            'cart'           => [ 'woocommerce_cart_item_subtotal', 11, '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 13, '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_price', 12, '' ],
        ],
        'deposit_info'        => [
            'single_product' => [ 'woocommerce_single_product_summary', 24, 'single-product/deposit-info.php' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 15, 'loop/deposit-info.php' ],
            'cart'           => [ 'woocommerce_cart_item_subtotal', 12, '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 14, '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_price', 13, '' ],
        ],
        'nutrients'           => [
            'single_product' => [ 'woocommerce_single_product_summary', 33, 'single-product/nutrients.php' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 16, '' ],
            'cart'           => [ 'woocommerce_cart_item_name', 12, '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 15, '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_name', 12, '' ],
        ],
        'manufacturer_info'   => [
            'single_product' => [ 'woocommerce_single_product_summary', 25, 'single-product/manufacturer-info.php' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 17, '' ],
            'cart'           => [ 'woocommerce_cart_item_name', 13, '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 16, '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_name', 13, '' ],
        ],
        'defect_description'  => [
            'single_product' => [ 'woocommerce_single_product_summary', 26, 'single-product/defect-description.php' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 18, '' ],
            'cart'           => [ 'woocommerce_cart_item_name', 14, '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 17, '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_name', 14, '' ],
        ],
        'price_labels'        => [
            'single_product' => [ 'woocommerce_single_product_summary', 6,  '' ],
            'loop'           => [ 'woocommerce_after_shop_loop_item_title', 9,  '' ],
            'cart'           => [ 'woocommerce_cart_item_price', 9,  '' ],
            'checkout'       => [ 'woocommerce_checkout_cart_item_quantity', 9,  '' ],
            'mini_cart'      => [ 'woocommerce_mini_cart_item_price', 9,  '' ],
        ],
    ];

    /** Valid location identifiers. */
    private const LOCATIONS = [ 'single_product', 'loop', 'cart', 'checkout', 'mini_cart' ];

    /**
     * Register a shopmark in the registry.
     */
    public static function register( Shopmark $shopmark ): void {
        $key = $shopmark->get_type() . '::' . $shopmark->get_location();
        self::$shopmarks[ $key ] = $shopmark;
    }

    /**
     * Remove all registered shopmarks. Useful for testing.
     */
    public static function reset(): void {
        self::$shopmarks  = [];
        self::$initialized = false;
    }

    /**
     * Return all shopmarks registered for a given location.
     *
     * @param string $location One of: single_product, loop, cart, checkout, mini_cart.
     * @return Shopmark[]
     */
    public static function get( string $location ): array {
        return array_filter(
            self::$shopmarks,
            static fn( Shopmark $s ): bool => $s->get_location() === $location,
        );
    }

    /**
     * Return all shopmark instances matching the given type across all locations.
     *
     * @return Shopmark[]
     */
    public static function get_by_type( string $type ): array {
        return array_filter(
            self::$shopmarks,
            static fn( Shopmark $s ): bool => $s->get_type() === $type,
        );
    }

    /**
     * Return every registered shopmark.
     *
     * @return Shopmark[]
     */
    public static function all(): array {
        return self::$shopmarks;
    }

    /**
     * Initialise all default shopmarks, reading saved option overrides, then
     * attach enabled shopmarks to their WooCommerce hooks.
     */
    public static function init(): void {
        if ( self::$initialized ) {
            return;
        }

        self::$initialized = true;

        $saved = get_option( 'grloc_shopmarks', [] );
        if ( ! is_array( $saved ) ) {
            $saved = [];
        }

        foreach ( self::DEFAULTS as $type => $locations ) {
            foreach ( $locations as $location => $defaults ) {
                [ $default_hook, $default_priority, $default_template ] = $defaults;

                // Read per-type-per-location overrides from saved options.
                $option_key = $type . '_' . $location;
                $override   = $saved[ $option_key ] ?? [];

                $hook     = ! empty( $override['hook'] )     ? (string) $override['hook']     : $default_hook;
                $priority = isset( $override['priority'] )   ? (int) $override['priority']    : $default_priority;
                $enabled  = isset( $override['enabled'] )    ? (bool) $override['enabled']    : true;
                $template = ! empty( $override['template'] ) ? (string) $override['template'] : $default_template;

                $callback = self::build_callback( $type );

                $shopmark = new Shopmark(
                    type:       $type,
                    location:   $location,
                    hook:       $hook,
                    priority:   $priority,
                    callback:   $callback,
                    template:   $template,
                    is_enabled: $enabled,
                );

                self::register( $shopmark );

                if ( $shopmark->is_enabled() ) {
                    self::attach( $shopmark );
                }
            }
        }
    }

    /**
     * Build the render callback for a shopmark type.
     *
     * Returns a closure that delegates to the appropriate Product module class.
     */
    private static function build_callback( string $type ): callable {
        return match ( $type ) {
            'unit_price'          => static function ( ?\WC_Product $product = null ): void {
                if ( ! $product ) {
                    global $product;
                }
                if ( $product instanceof \WC_Product ) {
                    $decorator = \GermanLocalizations\Product\Factory::create( $product );
                    echo \GermanLocalizations\Product\UnitPrice::get_unit_price_html( $decorator );
                }
            },
            'delivery_time'       => static function ( ?\WC_Product $product = null ): void {
                if ( ! $product ) {
                    global $product;
                }
                if ( $product instanceof \WC_Product ) {
                    echo \GermanLocalizations\Product\DeliveryTime::get_delivery_time_html( $product );
                }
            },
            'tax_info'            => static function ( ?\WC_Product $product = null ): void {
                if ( ! $product ) {
                    global $product;
                }
                if ( $product instanceof \WC_Product ) {
                    $tax_display = get_option( 'woocommerce_tax_display_shop' );
                    $label       = 'incl' === $tax_display ? 'incl. VAT' : 'excl. VAT';
                    printf(
                        '<span class="grloc-tax-info tax-info">%s</span>',
                        esc_html( $label )
                    );
                }
            },
            'shipping_costs_info' => static function ( ?\WC_Product $product = null ): void {
                if ( ! $product ) {
                    global $product;
                }
                if ( $product instanceof \WC_Product ) {
                    $decorator = \GermanLocalizations\Product\Factory::create( $product );
                    if ( $decorator->get_free_shipping() ) {
                        echo '<span class="grloc-shipping-costs-info shipping-costs-info">Free shipping</span>';
                    } else {
                        $page_id = (int) get_option( 'grloc_shipping_costs_page_id', 0 );
                        $url     = $page_id > 0 ? get_permalink( $page_id ) : '';
                        if ( '' !== $url ) {
                            printf(
                                '<span class="grloc-shipping-costs-info shipping-costs-info">plus <a href="%s" target="_blank" rel="noopener">shipping costs</a></span>',
                                esc_url( $url )
                            );
                        } else {
                            echo '<span class="grloc-shipping-costs-info shipping-costs-info">plus shipping costs</span>';
                        }
                    }
                }
            },
            'deposit_info'        => static function ( ?\WC_Product $product = null ): void {
                if ( ! $product ) {
                    global $product;
                }
                if ( $product instanceof \WC_Product ) {
                    $decorator = \GermanLocalizations\Product\Factory::create( $product );
                    $amount    = $decorator->get_deposit_amount();
                    if ( $amount > 0.0 ) {
                        printf(
                            '<span class="grloc-deposit-info deposit-info">plus %s deposit</span>',
                            wp_kses_post( wc_price( $amount ) )
                        );
                    }
                }
            },
            'nutrients'           => static function ( ?\WC_Product $product = null ): void {
                if ( ! $product ) {
                    global $product;
                }
                if ( $product instanceof \WC_Product ) {
                    \GermanLocalizations\Product\FoodData::render_nutrients_table( $product->get_id() );
                }
            },
            'manufacturer_info'   => static function ( ?\WC_Product $product = null ): void {
                if ( ! $product ) {
                    global $product;
                }
                if ( $product instanceof \WC_Product ) {
                    $decorator = \GermanLocalizations\Product\Factory::create( $product );
                    $name      = $decorator->get_responsible_person_name();
                    $address   = $decorator->get_responsible_person_address();
                    if ( '' !== $name ) {
                        echo '<div class="grloc-manufacturer-info manufacturer-info">';
                        echo '<span class="grloc-manufacturer-label">Responsible person: </span>';
                        echo '<span class="grloc-manufacturer-name">' . esc_html( $name ) . '</span>';
                        if ( '' !== $address ) {
                            echo ', <span class="grloc-manufacturer-address">' . esc_html( $address ) . '</span>';
                        }
                        echo '</div>';
                    }
                }
            },
            'defect_description'  => static function ( ?\WC_Product $product = null ): void {
                if ( ! $product ) {
                    global $product;
                }
                if ( $product instanceof \WC_Product ) {
                    \GermanLocalizations\Product\DefectDescription::render( $product->get_id() );
                }
            },
            'price_labels'        => static function ( ?\WC_Product $product = null ): void {
                // Price labels are handled via woocommerce_get_price_html filter.
                // This callback is a no-op for direct hook attachment.
            },
            default               => static function (): void {},
        };
    }

    /**
     * Wire a shopmark into its WooCommerce hook.
     *
     * For filter-style hooks (those containing 'price' or 'subtotal' or 'quantity'),
     * the callback is wrapped to append output. For action hooks, it is attached directly.
     */
    private static function attach( Shopmark $shopmark ): void {
        $hook     = $shopmark->get_hook();
        $priority = $shopmark->get_priority();
        $cb       = $shopmark->get_callback();

        // Hooks that are WooCommerce filters (return modified HTML).
        $filter_hooks = [
            'woocommerce_cart_item_price',
            'woocommerce_cart_item_subtotal',
            'woocommerce_checkout_cart_item_quantity',
            'woocommerce_mini_cart_item_price',
            'woocommerce_mini_cart_item_name',
            'woocommerce_cart_item_name',
        ];

        if ( in_array( $hook, $filter_hooks, true ) ) {
            add_filter( $hook, static function ( string $html, array $cart_item ) use ( $cb ): string {
                $product = $cart_item['data'] ?? null;
                if ( ! $product instanceof \WC_Product ) {
                    return $html;
                }
                ob_start();
                $cb( $product );
                $appended = ob_get_clean();
                return $html . $appended;
            }, $priority, 2 );
        } else {
            add_action( $hook, static function () use ( $cb ): void {
                global $product;
                $cb( $product );
            }, $priority );
        }
    }
}
