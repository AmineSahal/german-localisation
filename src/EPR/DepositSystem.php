<?php
/**
 * Einwegpfand (single-use deposit) cart integration.
 *
 * Adds deposit fees to the WooCommerce cart, checkout, and order totals.
 * Each product can carry a `_grloc_deposit_amount` and `_grloc_deposit_type`
 * meta. The total deposit is shown as a separate fee line.
 *
 * @package GermanLocalizations\EPR
 */

namespace GermanLocalizations\EPR;

defined( 'ABSPATH' ) || exit;

final class DepositSystem {

    /** Common deposit amounts (EUR) by container type. */
    public const DEPOSIT_AMOUNTS = [
        'can_small_pet'   => 0.25,
        'large_pet'       => 0.25,
        'glass_reusable'  => 0.15,
        'glass_disposable'=> 0.25,
        'bottle_reusable' => 0.08,
    ];

    /** Option key to enable/disable the deposit system. */
    private const OPTION_ENABLED = 'grloc_deposit_enabled';

    public function __construct() {
        if ( get_option( self::OPTION_ENABLED, 'no' ) !== 'yes' ) {
            return;
        }

        $this->register_hooks();
    }

    private function register_hooks(): void {
        // Add deposit fee to cart totals.
        add_action( 'woocommerce_cart_calculate_fees', [ $this, 'add_deposit_fee' ], 10, 1 );

        // Display deposit info on single product page.
        add_action( 'woocommerce_single_product_summary', [ $this, 'display_product_deposit' ], 24 );

        // Display deposit info in loop.
        add_action( 'woocommerce_after_shop_loop_item_title', [ $this, 'display_loop_deposit' ], 15 );
    }

    /**
     * Calculate total deposit from all cart items and add as a fee.
     *
     * Iterates over each cart item, reads the product-level deposit amount,
     * and multiplies by quantity. The sum is added as a non-taxable fee.
     */
    public function add_deposit_fee( \WC_Cart $cart ): void {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
            return;
        }

        $total_deposit = 0.0;

        foreach ( $cart->get_cart() as $cart_item ) {
            $product = $cart_item['data'] ?? null;
            if ( ! $product instanceof \WC_Product ) {
                continue;
            }

            $deposit_amount = (float) $product->get_meta( '_grloc_deposit_amount' );
            if ( $deposit_amount <= 0.0 ) {
                continue;
            }

            $quantity       = max( 1, (int) ( $cart_item['quantity'] ?? 1 ) );
            $total_deposit += $deposit_amount * $quantity;
        }

        if ( $total_deposit > 0.0 ) {
            $cart->add_fee( 'Pfand (Deposit)', $total_deposit, false );
        }
    }

    /**
     * Display the deposit amount on the single product page.
     *
     * Uses the template at templates/single-product/deposit-info.php if it
     * exists, otherwise renders inline HTML.
     */
    public function display_product_deposit(): void {
        global $product;
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        $amount = $this->get_deposit_amount( $product );
        if ( $amount <= 0.0 ) {
            return;
        }

        $deposit_type = $this->get_deposit_type( $product );
        $template     = GRLOC_PATH . 'templates/single-product/deposit-info.php';

        if ( file_exists( $template ) ) {
            // Allow theme override.
            $theme_template = get_stylesheet_directory() . '/german-localizations/single-product/deposit-info.php';
            $load_template  = file_exists( $theme_template ) ? $theme_template : $template;
            include $load_template;
        } else {
            $this->render_deposit_html( $amount, $deposit_type );
        }
    }

    /**
     * Display deposit info in the product loop.
     */
    public function display_loop_deposit(): void {
        global $product;
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        $amount = $this->get_deposit_amount( $product );
        if ( $amount <= 0.0 ) {
            return;
        }

        $deposit_type = $this->get_deposit_type( $product );
        $this->render_deposit_html( $amount, $deposit_type );
    }

    /**
     * Get the deposit amount for a product.
     */
    public function get_deposit_amount( \WC_Product $product ): float {
        return max( 0.0, (float) $product->get_meta( '_grloc_deposit_amount' ) );
    }

    /**
     * Get the deposit type for a product.
     */
    public function get_deposit_type( \WC_Product $product ): string {
        return (string) $product->get_meta( '_grloc_deposit_type' );
    }

    /**
     * Check if a product has a deposit.
     */
    public function has_deposit( \WC_Product $product ): bool {
        return $this->get_deposit_amount( $product ) > 0.0;
    }

    /**
     * Get the label for a deposit type.
     */
    public function get_deposit_type_label( string $type ): string {
        return match ( $type ) {
            'can_small_pet'    => 'Single-use deposit (can/small PET)',
            'large_pet'        => 'Single-use deposit (large PET)',
            'glass_reusable'   => 'Reusable deposit (glass)',
            'glass_disposable' => 'Single-use deposit (glass)',
            'bottle_reusable'  => 'Reusable deposit (bottle)',
            default            => 'Deposit',
        };
    }

    /**
     * Render deposit HTML for a product.
     */
    private function render_deposit_html( float $amount, string $deposit_type ): void {
        $label = $this->get_deposit_type_label( $deposit_type );

        printf(
            '<div class="grloc-deposit-info"><span class="grloc-deposit-label">%s:</span> <span class="grloc-deposit-amount">plus %s</span></div>',
            esc_html( $label ),
            wp_kses_post( wc_price( $amount ) )
        );
    }
}
