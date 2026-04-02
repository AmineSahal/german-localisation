<?php
/**
 * German "button solution" (Buttonloesung) for WooCommerce checkout.
 *
 * Ensures the order submit button is labeled correctly and accompanied by
 * an order summary as required by German consumer-protection law.
 *
 * @package GermanLocalizations\Checkout
 */

namespace GermanLocalizations\Checkout;

defined( 'ABSPATH' ) || exit;

final class ButtonSolution {

    private string $button_text;

    public function __construct() {
        $this->button_text = (string) get_option( 'grloc_order_button_text', 'Zahlungspflichtig bestellen' );

        // Filter button text.
        add_filter( 'woocommerce_order_button_text', [ $this, 'filter_button_text' ] );

        // Override the order submit template.
        add_filter( 'wc_get_template', [ $this, 'override_submit_template' ], 10, 5 );
    }

    /**
     * Return the configured button text.
     */
    public function filter_button_text( string $text ): string {
        return $this->button_text ?: $text;
    }

    /**
     * Override checkout/payment.php or order-submit template to use our custom one
     * that wraps the button in a summary section.
     *
     * @param string $template      Full path to the template being loaded.
     * @param string $template_name Template name relative to the templates directory.
     * @param array  $args          Template arguments.
     * @param string $template_path Template directory path.
     * @param string $default_path  Default template path.
     */
    public function override_submit_template(
        string $template,
        string $template_name,
        array $args,
        string $template_path,
        string $default_path,
    ): string {
        if ( 'checkout/payment.php' !== $template_name ) {
            return $template;
        }

        // Check theme override first.
        $theme_template = get_stylesheet_directory() . '/german-localizations/checkout/order-submit.php';
        if ( file_exists( $theme_template ) ) {
            return $theme_template;
        }

        $plugin_template = GRLOC_PATH . 'templates/checkout/order-submit.php';
        if ( file_exists( $plugin_template ) ) {
            return $plugin_template;
        }

        return $template;
    }

    /**
     * Get the number of items in the cart.
     */
    public static function get_cart_item_count(): int {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
            return 0;
        }

        return WC()->cart->get_cart_contents_count();
    }

    /**
     * Get the formatted cart total.
     */
    public static function get_cart_total(): string {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
            return '';
        }

        return WC()->cart->get_total();
    }

    /**
     * Render the order summary block shown above the submit button.
     */
    public static function render_order_summary(): void {
        $count = self::get_cart_item_count();
        $total = self::get_cart_total();

        echo '<div class="grloc-order-summary">';

        if ( $count > 0 ) {
            printf(
                '<p class="grloc-order-summary__items">Your order contains %d %s</p>',
                $count,
                $count === 1 ? 'item' : 'items',
            );
        }

        if ( $total ) {
            printf(
                '<p class="grloc-order-summary__total"><strong>Order total: %s</strong></p>',
                wp_kses_post( $total ),
            );
        }

        echo '</div>';
    }
}
