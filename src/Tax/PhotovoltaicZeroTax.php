<?php
/**
 * Zero-rate VAT for photovoltaic systems.
 *
 * Implements section 12(3) UStG (effective 1 January 2023) which allows
 * a 0% VAT rate for photovoltaic systems and their essential components
 * when the buyer provides an eligible declaration.
 *
 * @package GermanLocalizations\Tax
 */

namespace GermanLocalizations\Tax;

defined( 'ABSPATH' ) || exit;

final class PhotovoltaicZeroTax {

    /** Zero-rate tax class slug used in WooCommerce. */
    private const ZERO_RATE_CLASS = 'zero-rate';

    private string $product_notice;
    private string $declaration_label;

    public function __construct() {
        $this->product_notice = (string) get_option(
            'grloc_photovoltaic_notice',
            'This product may qualify for 0% VAT under &sect;12(3) UStG for photovoltaic systems. '
            . 'Please confirm eligibility at checkout.'
        );

        $this->declaration_label = (string) get_option(
            'grloc_photovoltaic_declaration_label',
            'I confirm that this photovoltaic system (including essential components) will be installed '
            . 'on or near a dwelling, or on a building used for activities serving the public good, '
            . 'and qualifies for 0% VAT under &sect;12(3) UStG.'
        );

        // Display notice on product page.
        add_action( 'woocommerce_single_product_summary', [ $this, 'render_product_notice' ], 36 );

        // Append notice to price HTML.
        add_filter( 'woocommerce_get_price_html', [ $this, 'modify_price_html' ], 110, 2 );

        // Add checkout declaration field.
        add_action( 'woocommerce_review_order_before_submit', [ $this, 'render_checkout_declaration' ] );

        // Validate declaration on checkout.
        add_action( 'woocommerce_checkout_process', [ $this, 'validate_declaration' ] );

        // Save declaration to order meta.
        add_action( 'woocommerce_checkout_create_order', [ $this, 'save_declaration_to_order' ], 10, 2 );

        // Apply zero rate when declaration is given (via session flag).
        add_filter( 'woocommerce_product_get_tax_class', [ $this, 'maybe_apply_zero_rate' ], 100, 2 );
        add_filter( 'woocommerce_product_variation_get_tax_class', [ $this, 'maybe_apply_zero_rate' ], 100, 2 );

        // Handle AJAX update when declaration checkbox is toggled.
        add_action( 'wp_ajax_grloc_pv_declaration_toggle', [ $this, 'ajax_declaration_toggle' ] );
        add_action( 'wp_ajax_nopriv_grloc_pv_declaration_toggle', [ $this, 'ajax_declaration_toggle' ] );

        // Enqueue inline script for checkout declaration toggle.
        add_action( 'woocommerce_after_checkout_form', [ $this, 'enqueue_checkout_script' ] );

        // Add product meta box field in admin.
        add_action( 'woocommerce_product_options_tax', [ $this, 'render_product_option' ] );
        add_action( 'woocommerce_process_product_meta', [ $this, 'save_product_option' ] );
    }

    /**
     * Check whether a product is marked as a photovoltaic system.
     *
     * @param \WC_Product $product Product instance.
     */
    public function is_photovoltaic( \WC_Product $product ): bool {
        $product_id = $product->get_parent_id() ?: $product->get_id();
        return $product->get_meta( '_grloc_is_photovoltaic' ) === 'yes'
            || get_post_meta( $product_id, '_grloc_is_photovoltaic', true ) === 'yes';
    }

    /**
     * Check whether the buyer has confirmed the PV declaration in the current session.
     */
    public function has_declaration(): bool {
        if ( ! WC()->session instanceof \WC_Session ) {
            return false;
        }

        return WC()->session->get( 'grloc_pv_declaration' ) === 'yes';
    }

    /**
     * Render the zero-rate eligibility notice on the single product page.
     */
    public function render_product_notice(): void {
        global $product;
        if ( ! $product instanceof \WC_Product || ! $this->is_photovoltaic( $product ) ) {
            return;
        }

        echo '<div class="grloc-photovoltaic-notice">';
        echo '<p>' . wp_kses_post( $this->product_notice ) . '</p>';
        echo '</div>';
    }

    /**
     * Append a PV-eligible note to the price HTML.
     *
     * @param string      $price_html Current price HTML.
     * @param \WC_Product $product    Product instance.
     */
    public function modify_price_html( string $price_html, \WC_Product $product ): string {
        if ( ! $this->is_photovoltaic( $product ) ) {
            return $price_html;
        }

        $badge = $this->has_declaration()
            ? '<span class="grloc-pv-zero-rate-badge">0% VAT applied</span>'
            : '<span class="grloc-pv-eligible-badge">Eligible for 0% VAT</span>';

        return $price_html . ' ' . $badge;
    }

    /**
     * Render the buyer declaration checkbox at checkout.
     */
    public function render_checkout_declaration(): void {
        if ( ! $this->cart_contains_photovoltaic() ) {
            return;
        }

        $checked = $this->has_declaration();

        echo '<div class="grloc-pv-declaration-wrapper" style="margin-bottom:16px;">';
        woocommerce_form_field( 'grloc_pv_declaration', [
            'type'     => 'checkbox',
            'class'    => [ 'grloc-pv-declaration-field' ],
            'label'    => wp_kses_post( $this->declaration_label ),
            'required' => false,
        ], $checked ? '1' : '' );
        echo '<input type="hidden" name="grloc_pv_declaration_nonce" '
            . 'value="' . esc_attr( wp_create_nonce( 'grloc_pv_declaration' ) ) . '">';
        echo '</div>';
    }

    /**
     * Validate that the declaration is acknowledged if PV products are in the cart
     * and the customer wants the zero rate.
     */
    public function validate_declaration(): void {
        // Declaration is optional. If not checked, standard tax applies.
        // No validation error needed; we simply do not apply zero rate.
        $nonce = sanitize_text_field( $_POST['grloc_pv_declaration_nonce'] ?? '' );
        if ( ! wp_verify_nonce( $nonce, 'grloc_pv_declaration' ) ) {
            return;
        }

        $declared = ! empty( $_POST['grloc_pv_declaration'] );
        if ( WC()->session instanceof \WC_Session ) {
            WC()->session->set( 'grloc_pv_declaration', $declared ? 'yes' : 'no' );
        }
    }

    /**
     * Save the buyer declaration to order meta.
     *
     * @param \WC_Order $order Order instance.
     * @param array     $data  Posted checkout data.
     */
    public function save_declaration_to_order( \WC_Order $order, array $data ): void {
        if ( $this->has_declaration() && $this->cart_contains_photovoltaic() ) {
            $order->update_meta_data( '_grloc_pv_declaration', 'yes' );
            $order->update_meta_data( '_grloc_pv_declaration_date', current_time( 'mysql' ) );
        }
    }

    /**
     * Apply zero-rate tax class for photovoltaic products when declaration is given.
     *
     * @param string      $tax_class Current tax class.
     * @param \WC_Product $product   Product instance.
     * @return string Modified tax class.
     */
    public function maybe_apply_zero_rate( string $tax_class, \WC_Product $product ): string {
        if ( ! $this->is_photovoltaic( $product ) ) {
            return $tax_class;
        }

        if ( ! $this->has_declaration() ) {
            return $tax_class;
        }

        return self::ZERO_RATE_CLASS;
    }

    /**
     * AJAX handler for toggling the PV declaration at checkout.
     *
     * Called when the buyer checks/unchecks the declaration checkbox,
     * so taxes can be recalculated in real-time.
     */
    public function ajax_declaration_toggle(): void {
        check_ajax_referer( 'grloc_pv_declaration', 'nonce' );

        $declared = sanitize_text_field( $_POST['declared'] ?? 'no' );

        if ( WC()->session instanceof \WC_Session ) {
            WC()->session->set( 'grloc_pv_declaration', $declared === 'yes' ? 'yes' : 'no' );
        }

        wp_send_json_success( [ 'declared' => $declared ] );
    }

    /**
     * Enqueue inline JavaScript to handle PV declaration checkbox toggle at checkout.
     */
    public function enqueue_checkout_script(): void {
        if ( ! $this->cart_contains_photovoltaic() ) {
            return;
        }

        $nonce = wp_create_nonce( 'grloc_pv_declaration' );
        ?>
        <script>
        (function() {
            var checkbox = document.getElementById('grloc_pv_declaration');
            if (!checkbox) return;
            checkbox.addEventListener('change', function() {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>');
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onload = function() {
                    if (typeof jQuery !== 'undefined') {
                        jQuery('body').trigger('update_checkout');
                    }
                };
                xhr.send(
                    'action=grloc_pv_declaration_toggle'
                    + '&nonce=<?php echo esc_js( $nonce ); ?>'
                    + '&declared=' + (checkbox.checked ? 'yes' : 'no')
                );
            });
        })();
        </script>
        <?php
    }

    /**
     * Check whether the current cart contains any photovoltaic products.
     */
    private function cart_contains_photovoltaic(): bool {
        $cart = WC()->cart;
        if ( ! $cart instanceof \WC_Cart ) {
            return false;
        }

        foreach ( $cart->get_cart() as $cart_item ) {
            $product = $cart_item['data'] ?? null;
            if ( $product instanceof \WC_Product && $this->is_photovoltaic( $product ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Render the photovoltaic checkbox in the product data > Tax tab.
     */
    public function render_product_option(): void {
        woocommerce_wp_checkbox( [
            'id'          => '_grloc_is_photovoltaic',
            'label'       => 'Photovoltaic system',
            'description' => 'Enable 0% VAT eligibility under &sect;12(3) UStG for this product.',
        ] );
    }

    /**
     * Save the photovoltaic product option.
     *
     * @param int $post_id Product (post) ID.
     */
    public function save_product_option( int $post_id ): void {
        $value = isset( $_POST['_grloc_is_photovoltaic'] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification
        update_post_meta( $post_id, '_grloc_is_photovoltaic', $value );
    }

    /**
     * Get the product notice text.
     */
    public function get_product_notice(): string {
        return $this->product_notice;
    }

    /**
     * Get the declaration label text.
     */
    public function get_declaration_label(): string {
        return $this->declaration_label;
    }
}
