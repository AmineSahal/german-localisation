<?php
/**
 * Checkout module orchestrator.
 *
 * Initializes all checkout sub-modules and hooks them into WooCommerce.
 *
 * @package GermanLocalizations\Checkout
 */

namespace GermanLocalizations\Checkout;

defined( 'ABSPATH' ) || exit;

final class Controller {

    private ButtonSolution $button_solution;
    private CheckboxManager $checkbox_manager;
    private CustomFields $custom_fields;
    private ?BlocksIntegration $blocks_integration = null;

    public function __construct() {
        // Initialize sub-modules.
        $this->button_solution  = new ButtonSolution();
        $this->checkbox_manager = CheckboxManager::instance();
        $this->custom_fields    = new CustomFields();

        // Boot the checkbox manager hooks.
        $this->checkbox_manager->init();

        // Conditionally load Block Checkout integration.
        if ( $this->is_block_checkout_available() ) {
            $this->blocks_integration = new BlocksIntegration();
        }

        // Enqueue checkout-specific assets.
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_checkout_assets' ] );

        // Pay-for-order page checkbox rendering and validation.
        add_action( 'woocommerce_pay_order_before_submit', [ $this, 'render_pay_order_checkboxes' ], 10 );
        add_action( 'woocommerce_before_pay_action', [ $this, 'validate_pay_order_checkboxes' ] );

        // Add order meta display in admin.
        add_action( 'woocommerce_admin_order_data_after_billing_address', [ $this, 'display_admin_checkbox_meta' ] );
    }

    /**
     * Get the ButtonSolution instance.
     */
    public function get_button_solution(): ButtonSolution {
        return $this->button_solution;
    }

    /**
     * Get the CheckboxManager instance.
     */
    public function get_checkbox_manager(): CheckboxManager {
        return $this->checkbox_manager;
    }

    /**
     * Get the CustomFields instance.
     */
    public function get_custom_fields(): CustomFields {
        return $this->custom_fields;
    }

    /**
     * Get the BlocksIntegration instance (null if not available).
     */
    public function get_blocks_integration(): ?BlocksIntegration {
        return $this->blocks_integration;
    }

    /**
     * Enqueue checkout-specific CSS and JS.
     */
    public function enqueue_checkout_assets(): void {
        if ( ! is_checkout() && ! is_wc_endpoint_url( 'order-pay' ) ) {
            return;
        }

        $css_file = GRLOC_PATH . 'assets/css/checkout.css';
        if ( file_exists( $css_file ) ) {
            wp_enqueue_style(
                'grloc-checkout',
                GRLOC_URL . 'assets/css/checkout.css',
                [ 'grloc-frontend' ],
                GRLOC_VERSION,
            );
        }

        $js_file = GRLOC_PATH . 'assets/js/checkout.js';
        if ( file_exists( $js_file ) ) {
            wp_enqueue_script(
                'grloc-checkout',
                GRLOC_URL . 'assets/js/checkout.js',
                [ 'jquery', 'wc-checkout' ],
                GRLOC_VERSION,
                true,
            );
        }
    }

    /**
     * Render checkboxes on the pay-for-order page.
     */
    public function render_pay_order_checkboxes(): void {
        $checkboxes = $this->checkbox_manager->get_visible( 'pay-for-order' );

        if ( ! $checkboxes ) {
            return;
        }

        echo '<div class="grloc-checkout-checkboxes grloc-checkout-checkboxes--pay-order">';

        foreach ( $checkboxes as $checkbox ) {
            $field_name = 'grloc_checkbox_' . esc_attr( $checkbox->id );
            $required   = $checkbox->is_mandatory ? ' <abbr class="required" title="required">*</abbr>' : '';

            printf(
                '<p class="form-row grloc-checkbox grloc-checkbox--%s">'
                . '<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">'
                . '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" '
                . 'name="%s" id="%s" value="1" /> '
                . '<span class="woocommerce-terms-and-conditions-checkbox-text">%s%s</span>'
                . '</label></p>',
                esc_attr( $checkbox->id ),
                esc_attr( $field_name ),
                esc_attr( $field_name ),
                wp_kses_post( $checkbox->get_rendered_label() ),
                $required,
            );
        }

        echo '</div>';
    }

    /**
     * Validate checkboxes on pay-for-order submission.
     *
     * @param \WC_Order $order
     */
    public function validate_pay_order_checkboxes( \WC_Order $order ): void {
        $checkboxes = $this->checkbox_manager->get_visible( 'pay-for-order' );

        foreach ( $checkboxes as $checkbox ) {
            $field_name = 'grloc_checkbox_' . $checkbox->id;
            $checked    = ! empty( $_POST[ $field_name ] ); // phpcs:ignore WordPress.Security.NonceVerification
            $result     = $checkbox->validate( $checked );

            if ( is_wp_error( $result ) ) {
                wc_add_notice( $result->get_error_message(), 'error' );
            }
        }
    }

    /**
     * Display agreed checkboxes in the admin order screen.
     */
    public function display_admin_checkbox_meta( \WC_Order $order ): void {
        $agreed = $order->get_meta( '_grloc_agreed_checkboxes' );
        $date   = $order->get_meta( '_grloc_agreed_checkboxes_date' );

        if ( ! $agreed || ! is_array( $agreed ) ) {
            return;
        }

        echo '<div class="grloc-order-checkboxes">';
        echo '<h3>Legal Checkboxes Accepted</h3>';
        echo '<ul>';

        foreach ( $agreed as $id ) {
            $checkbox = $this->checkbox_manager->get( $id );
            $name     = $checkbox ? esc_html( $checkbox->name ) : esc_html( $id );
            printf( '<li>%s</li>', $name );
        }

        echo '</ul>';

        if ( $date ) {
            printf( '<p class="description">Accepted on: %s</p>', esc_html( $date ) );
        }

        echo '</div>';
    }

    /**
     * Check if the WooCommerce Block Checkout is available.
     */
    private function is_block_checkout_available(): bool {
        return class_exists( \Automattic\WooCommerce\Blocks\Package::class )
            || class_exists( \Automattic\WooCommerce\StoreApi\StoreApi::class );
    }
}
