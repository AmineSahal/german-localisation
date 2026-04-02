<?php
/**
 * Checkout order submit template (German Button Solution).
 *
 * Replaces the default checkout/payment.php to show an order summary
 * above the submit button as required by German law.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/checkout/order-submit.php
 *
 * @package GermanLocalizations\Templates
 */

defined( 'ABSPATH' ) || exit;

$order_button_text = apply_filters( 'woocommerce_order_button_text', 'Zahlungspflichtig bestellen' );
?>

<div id="payment" class="woocommerce-checkout-payment">

    <?php if ( WC()->cart->needs_payment() ) : ?>
        <ul class="wc_payment_methods payment_methods methods">
            <?php
            if ( ! empty( $available_gateways ) ) {
                foreach ( $available_gateways as $gateway ) {
                    wc_get_template( 'checkout/payment-method.php', [ 'gateway' => $gateway ] );
                }
            } else {
                echo '<li>';
                wc_print_notice(
                    apply_filters( 'woocommerce_no_available_payment_methods_message',
                        WC()->customer->get_billing_country()
                            ? 'Sorry, it seems that there are no available payment methods. Please contact us if you require assistance or wish to make alternate arrangements.'
                            : 'Please fill in your details above to see available payment methods.'
                    ),
                    'notice'
                );
                echo '</li>';
            }
            ?>
        </ul>
    <?php endif; ?>

    <div class="form-row place-order grloc-place-order">

        <noscript>
            <?php
            printf(
                '<p>Since your browser does not support JavaScript, or it is disabled, please ensure you click the <em>%s</em> button only once. Submitting the form twice may result in a double charge.</p>',
                esc_html( $order_button_text )
            );
            ?>
        </noscript>

        <?php wc_get_template( 'checkout/terms.php' ); ?>

        <?php
        // Render the order summary (item count + total) above the button.
        \GermanLocalizations\Checkout\ButtonSolution::render_order_summary();
        ?>

        <?php do_action( 'woocommerce_review_order_before_submit' ); ?>

        <div class="grloc-submit-button-wrap">
            <?php
            echo apply_filters( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                'woocommerce_order_button_html',
                sprintf(
                    '<button type="submit" class="button alt wp-element-button grloc-order-button" name="woocommerce_checkout_place_order" id="place_order" value="%s" data-value="%s">%s</button>',
                    esc_attr( $order_button_text ),
                    esc_attr( $order_button_text ),
                    esc_html( $order_button_text )
                )
            );
            ?>
        </div>

        <?php do_action( 'woocommerce_review_order_after_submit' ); ?>

        <?php wp_nonce_field( 'woocommerce-process_checkout', 'woocommerce-process-checkout-nonce' ); ?>

    </div>

</div>
