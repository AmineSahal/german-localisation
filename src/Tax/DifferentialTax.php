<?php
/**
 * Differential taxation per section 25a UStG.
 *
 * Used for second-hand goods, works of art, collectors' items, and antiques.
 * When a product carries the `_grloc_differential_taxation` meta, VAT is
 * included in the price but must not be shown separately.
 *
 * @package GermanLocalizations\Tax
 */

namespace GermanLocalizations\Tax;

defined( 'ABSPATH' ) || exit;

final class DifferentialTax {

    private string $notice_text;

    public function __construct() {
        $this->notice_text = (string) get_option(
            'grloc_differential_tax_text',
            'Differential taxation pursuant to &sect;25a UStG. VAT included &mdash; not shown separately.'
        );

        // Modify price HTML for affected products.
        add_filter( 'woocommerce_get_price_html', [ $this, 'modify_price_html' ], 100, 2 );

        // Replace price suffix for affected products.
        add_filter( 'woocommerce_get_price_suffix', [ $this, 'modify_price_suffix' ], 100, 4 );

        // Hide tax line for affected items in cart.
        add_filter( 'woocommerce_cart_tax_totals', [ $this, 'adjust_cart_tax_totals' ], 100 );

        // Add notice to single product page.
        add_action( 'woocommerce_single_product_summary', [ $this, 'render_single_product_notice' ], 35 );

        // Add notice to cart item meta display.
        add_filter( 'woocommerce_get_item_data', [ $this, 'add_cart_item_notice' ], 10, 2 );

        // Store the differential tax flag on order items for later reference.
        add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'save_order_item_meta' ], 10, 4 );

        // Add product meta box field in admin.
        add_action( 'woocommerce_product_options_tax', [ $this, 'render_product_option' ] );
        add_action( 'woocommerce_process_product_meta', [ $this, 'save_product_option' ] );
    }

    /**
     * Check whether a product uses differential taxation.
     *
     * @param \WC_Product $product Product instance.
     */
    public function is_differential( \WC_Product $product ): bool {
        $product_id = $product->get_parent_id() ?: $product->get_id();
        return $product->get_meta( '_grloc_differential_taxation' ) === 'yes'
            || get_post_meta( $product_id, '_grloc_differential_taxation', true ) === 'yes';
    }

    /**
     * Append the differential tax notice to price HTML.
     *
     * @param string      $price_html Current price HTML.
     * @param \WC_Product $product    Product instance.
     */
    public function modify_price_html( string $price_html, \WC_Product $product ): string {
        if ( ! $this->is_differential( $product ) ) {
            return $price_html;
        }

        return $price_html . '<br><small class="grloc-differential-tax-notice">'
            . wp_kses_post( $this->notice_text ) . '</small>';
    }

    /**
     * Replace price suffix for differential-taxed products.
     *
     * @param string      $suffix  Current suffix.
     * @param \WC_Product $product Product.
     * @param string      $price   Formatted price.
     * @param int         $qty     Quantity.
     */
    public function modify_price_suffix( string $suffix, \WC_Product $product, string $price, int $qty ): string {
        if ( ! $this->is_differential( $product ) ) {
            return $suffix;
        }

        // Remove any default tax suffix; the notice is shown separately.
        return '';
    }

    /**
     * Adjust cart tax totals to account for differential-taxed items.
     *
     * Items under section 25a must not contribute a visible tax line.
     * We recalculate by subtracting the tax from differential items.
     *
     * @param array $tax_totals Tax totals keyed by code.
     * @return array Modified tax totals.
     */
    public function adjust_cart_tax_totals( array $tax_totals ): array {
        $cart = WC()->cart;
        if ( ! $cart instanceof \WC_Cart ) {
            return $tax_totals;
        }

        $differential_tax_by_rate = [];

        foreach ( $cart->get_cart() as $cart_item ) {
            /** @var \WC_Product $product */
            $product = $cart_item['data'] ?? null;
            if ( ! $product instanceof \WC_Product || ! $this->is_differential( $product ) ) {
                continue;
            }

            $line_taxes = $cart_item['line_tax_data']['total'] ?? [];
            foreach ( $line_taxes as $rate_id => $tax_amount ) {
                $tax_amount = (float) $tax_amount;
                if ( $tax_amount > 0 ) {
                    $differential_tax_by_rate[ $rate_id ] = ( $differential_tax_by_rate[ $rate_id ] ?? 0.0 ) + $tax_amount;
                }
            }
        }

        if ( empty( $differential_tax_by_rate ) ) {
            return $tax_totals;
        }

        // Subtract differential tax amounts from visible totals.
        foreach ( $tax_totals as $code => &$tax_total ) {
            $rate_id = $tax_total->tax_rate_id;
            if ( isset( $differential_tax_by_rate[ $rate_id ] ) ) {
                $tax_total->amount -= $differential_tax_by_rate[ $rate_id ];
                $tax_total->formatted_amount = wc_price( $tax_total->amount );

                // Remove the line entirely if no tax remains.
                if ( $tax_total->amount <= 0 ) {
                    unset( $tax_totals[ $code ] );
                }
            }
        }

        return $tax_totals;
    }

    /**
     * Render the differential tax notice on the single product page.
     */
    public function render_single_product_notice(): void {
        global $product;
        if ( ! $product instanceof \WC_Product || ! $this->is_differential( $product ) ) {
            return;
        }

        echo '<p class="grloc-differential-tax-notice">' . wp_kses_post( $this->notice_text ) . '</p>';
    }

    /**
     * Add differential tax notice to cart item data display.
     *
     * @param array $item_data Existing item display data.
     * @param array $cart_item Cart item.
     * @return array Modified item data.
     */
    public function add_cart_item_notice( array $item_data, array $cart_item ): array {
        /** @var \WC_Product|null $product */
        $product = $cart_item['data'] ?? null;
        if ( ! $product instanceof \WC_Product || ! $this->is_differential( $product ) ) {
            return $item_data;
        }

        $item_data[] = [
            'key'   => 'Tax',
            'value' => wp_strip_all_tags( $this->notice_text ),
        ];

        return $item_data;
    }

    /**
     * Persist the differential taxation flag on order line items.
     *
     * @param \WC_Order_Item_Product $item      Order item.
     * @param string                 $cart_key  Cart item key.
     * @param array                  $values    Cart item values.
     * @param \WC_Order              $order     Order instance.
     */
    public function save_order_item_meta(
        \WC_Order_Item_Product $item,
        string $cart_key,
        array $values,
        \WC_Order $order
    ): void {
        /** @var \WC_Product|null $product */
        $product = $values['data'] ?? null;
        if ( ! $product instanceof \WC_Product || ! $this->is_differential( $product ) ) {
            return;
        }

        $item->add_meta_data( '_grloc_differential_taxation', 'yes', true );
    }

    /**
     * Render the differential taxation checkbox in the product data > Tax tab.
     */
    public function render_product_option(): void {
        woocommerce_wp_checkbox( [
            'id'          => '_grloc_differential_taxation',
            'label'       => 'Differential taxation',
            'description' => 'Enable differential taxation per &sect;25a UStG for this product.',
        ] );
    }

    /**
     * Save the differential taxation product option.
     *
     * @param int $post_id Product (post) ID.
     */
    public function save_product_option( int $post_id ): void {
        $value = isset( $_POST['_grloc_differential_taxation'] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification
        update_post_meta( $post_id, '_grloc_differential_taxation', $value );
    }

    /**
     * Get the notice text (for use in invoices or external integrations).
     */
    public function get_notice_text(): string {
        return $this->notice_text;
    }
}
