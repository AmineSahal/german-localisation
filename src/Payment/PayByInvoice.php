<?php
/**
 * Pay by Invoice (Kauf auf Rechnung) payment gateway.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Payment;

defined( 'ABSPATH' ) || exit;

class PayByInvoice extends \WC_Payment_Gateway {

    public function __construct() {
        $this->id                 = 'grloc_invoice';
        $this->icon               = '';
        $this->has_fields         = false;
        $this->method_title       = 'Pay by Invoice';
        $this->method_description = 'Allow customers to pay via invoice after receiving their order. Suitable for trusted or logged-in customers.';
        $this->supports           = [ 'products' ];

        $this->init_form_fields();
        $this->init_settings();

        $this->title        = $this->get_option( 'title', 'Pay by Invoice (Kauf auf Rechnung)' );
        $this->description  = $this->get_option( 'description', 'You will receive an invoice with your order. Please transfer the amount within the payment term.' );
        $this->instructions = $this->get_option( 'instructions', '' );
        $this->enabled      = $this->get_option( 'enabled', 'no' );

        // Save admin settings.
        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, [ $this, 'process_admin_options' ] );

        // Display instructions on thank-you page.
        add_action( 'woocommerce_thankyou_' . $this->id, [ $this, 'thankyou_page' ] );

        // Add payment instructions to customer emails.
        add_action( 'woocommerce_email_before_order_table', [ $this, 'email_instructions' ], 10, 3 );
    }

    /** @var string Payment instructions displayed on thank-you page and in emails. */
    private string $instructions = '';

    /**
     * Define gateway settings fields.
     */
    public function init_form_fields(): void {
        $this->form_fields = [
            'enabled'          => [
                'title'   => 'Enable/Disable',
                'type'    => 'checkbox',
                'label'   => 'Enable Pay by Invoice',
                'default' => 'no',
            ],
            'title'            => [
                'title'       => 'Title',
                'type'        => 'text',
                'description' => 'Payment method title displayed to customers at checkout.',
                'default'     => 'Pay by Invoice (Kauf auf Rechnung)',
                'desc_tip'    => true,
            ],
            'description'      => [
                'title'       => 'Description',
                'type'        => 'textarea',
                'description' => 'Payment method description displayed to customers at checkout.',
                'default'     => 'You will receive an invoice with your order. Please transfer the amount within the payment term.',
            ],
            'instructions'     => [
                'title'       => 'Instructions',
                'type'        => 'textarea',
                'description' => 'Instructions shown on the thank-you page and in the order confirmation email. Include your bank details here.',
                'default'     => '',
            ],
            'allowed_roles'    => [
                'title'       => 'Allowed Customer Roles',
                'type'        => 'multiselect',
                'description' => 'Only customers with these roles can use this payment method. Leave empty to allow all roles.',
                'options'     => self::get_wp_roles(),
                'default'     => [],
                'desc_tip'    => true,
                'class'       => 'wc-enhanced-select',
            ],
            'min_order_amount' => [
                'title'             => 'Minimum Order Amount',
                'type'              => 'number',
                'description'       => 'Minimum order total required to use this payment method. Set to 0 to disable.',
                'default'           => '0',
                'desc_tip'          => true,
                'custom_attributes' => [
                    'min'  => '0',
                    'step' => '0.01',
                ],
            ],
            'require_login'    => [
                'title'   => 'Require Login',
                'type'    => 'checkbox',
                'label'   => 'Only available for logged-in customers',
                'default' => 'yes',
            ],
        ];
    }

    /**
     * Check if gateway is available based on configured restrictions.
     */
    public function is_available(): bool {
        if ( ! parent::is_available() ) {
            return false;
        }

        // Admin context (settings page) - always show as available.
        if ( is_admin() && ! wp_doing_ajax() ) {
            return true;
        }

        // Require login check.
        if ( $this->get_option( 'require_login', 'yes' ) === 'yes' && ! is_user_logged_in() ) {
            return false;
        }

        // Role restriction check.
        $allowed_roles = $this->get_option( 'allowed_roles', [] );

        if ( ! empty( $allowed_roles ) && is_array( $allowed_roles ) ) {
            if ( ! is_user_logged_in() ) {
                return false;
            }

            $user  = wp_get_current_user();
            $match = array_intersect( $allowed_roles, $user->roles );

            if ( empty( $match ) ) {
                return false;
            }
        }

        // Minimum order amount check.
        $min_amount = (float) $this->get_option( 'min_order_amount', '0' );

        if ( $min_amount > 0 && WC()->cart ) {
            $cart_total = (float) WC()->cart->get_total( 'edit' );

            if ( $cart_total < $min_amount ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Process the payment.
     */
    public function process_payment( $order_id ): array {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            wc_add_notice( 'Order not found.', 'error' );
            return [ 'result' => 'failure' ];
        }

        // Set order status to on-hold (awaiting invoice payment).
        $order->update_status( 'on-hold', 'Awaiting payment by invoice.' );

        // Reduce stock levels.
        wc_reduce_stock_levels( $order_id );

        // Empty cart.
        WC()->cart?->empty_cart();

        return [
            'result'   => 'success',
            'redirect' => $this->get_return_url( $order ),
        ];
    }

    /**
     * Display instructions on the thank-you page.
     */
    public function thankyou_page( int $order_id ): void {
        if ( $this->instructions ) {
            echo '<section class="grloc-invoice-instructions">';
            echo '<h2>Payment Instructions</h2>';
            echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) );
            echo '</section>';
        }
    }

    /**
     * Add payment instructions to customer order emails.
     */
    public function email_instructions( \WC_Order $order, bool $sent_to_admin, bool $plain_text = false ): void {
        if ( $sent_to_admin ) {
            return;
        }

        if ( $order->get_payment_method() !== $this->id ) {
            return;
        }

        if ( ! $this->instructions ) {
            return;
        }

        // Only include in on-hold and processing emails.
        if ( ! in_array( $order->get_status(), [ 'on-hold', 'processing' ], true ) ) {
            return;
        }

        if ( $plain_text ) {
            echo "\n\n--- Payment Instructions ---\n";
            echo wp_strip_all_tags( $this->instructions ) . "\n";
        } else {
            echo '<h2>Payment Instructions</h2>';
            echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) );
        }
    }

    /**
     * Get all WordPress roles for the multi-select setting.
     *
     * @return array<string, string>
     */
    private static function get_wp_roles(): array {
        $roles  = [];
        $wp_roles = wp_roles();

        foreach ( $wp_roles->roles as $slug => $role ) {
            $roles[ $slug ] = $role['name'];
        }

        return $roles;
    }
}
