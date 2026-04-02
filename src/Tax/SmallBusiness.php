<?php
/**
 * Section 19 UStG Kleinunternehmer (small business) regulation.
 *
 * When enabled, hides all tax displays and adds the statutory notice
 * that the seller is VAT-exempt under section 19 UStG.
 *
 * @package GermanLocalizations\Tax
 */

namespace GermanLocalizations\Tax;

defined( 'ABSPATH' ) || exit;

final class SmallBusiness {

    private string $notice_text;

    public function __construct() {
        $this->notice_text = (string) get_option(
            'grloc_small_business_text',
            'VAT-exempt small business pursuant to &sect;19 UStG'
        );

        // Disable WooCommerce tax calculation entirely.
        add_filter( 'woocommerce_calc_tax', [ $this, 'disable_tax_calculation' ], 10, 3 );
        add_filter( 'woocommerce_product_tax_class', [ $this, 'force_empty_tax_class' ], 200 );

        // Hide tax-related strings.
        add_filter( 'woocommerce_countries_tax_or_vat', [ $this, 'remove_tax_label' ] );

        // Replace price suffix with small business notice on product pages.
        add_filter( 'woocommerce_get_price_suffix', [ $this, 'price_suffix' ], 200, 4 );

        // Remove tax totals from cart and checkout.
        add_filter( 'woocommerce_cart_tax_totals', [ $this, 'remove_cart_taxes' ] );
        add_filter( 'woocommerce_order_tax_totals', [ $this, 'remove_order_taxes' ], 10, 2 );

        // Add notice to cart totals.
        add_action( 'woocommerce_cart_totals_after_order_total', [ $this, 'render_cart_notice' ] );
        add_action( 'woocommerce_review_order_after_order_total', [ $this, 'render_cart_notice' ] );

        // Add notice to emails.
        add_action( 'woocommerce_email_after_order_table', [ $this, 'render_email_notice' ], 10, 4 );

        // Add notice to order details (thank-you page and my-account).
        add_action( 'woocommerce_order_details_after_order_table', [ $this, 'render_order_notice' ] );

        // Ensure tax display is suppressed in admin order screens.
        add_filter( 'woocommerce_order_hide_zero_taxes', '__return_true' );
    }

    /**
     * Return zero tax for all calculations.
     *
     * @param array  $taxes     Calculated taxes.
     * @param string $price     The price being taxed.
     * @param array  $rates     Tax rates.
     * @return array Empty array so no tax is applied.
     */
    public function disable_tax_calculation( array $taxes, string $price, array $rates ): array {
        return [];
    }

    /**
     * Force an empty tax class so WooCommerce does not look up rates.
     */
    public function force_empty_tax_class( string $tax_class ): string {
        return 'zero-rate';
    }

    /**
     * Replace "Tax" / "VAT" label with an empty string.
     */
    public function remove_tax_label( string $label ): string {
        return '';
    }

    /**
     * Replace the price suffix with the small business notice.
     *
     * @param string      $suffix  Current suffix HTML.
     * @param \WC_Product $product Product instance.
     * @param string      $price   Formatted price.
     * @param int         $qty     Quantity.
     */
    public function price_suffix( string $suffix, \WC_Product $product, string $price, int $qty ): string {
        return ' <span class="grloc-small-business-notice">' . wp_kses_post( $this->notice_text ) . '</span>';
    }

    /**
     * Remove all tax lines from cart totals display.
     *
     * @param array $tax_totals Cart tax totals.
     * @return array Empty array.
     */
    public function remove_cart_taxes( array $tax_totals ): array {
        return [];
    }

    /**
     * Remove all tax lines from order totals display.
     *
     * @param array     $tax_totals Order tax totals.
     * @param \WC_Order $order      Order instance.
     * @return array Empty array.
     */
    public function remove_order_taxes( array $tax_totals, \WC_Order $order ): array {
        return [];
    }

    /**
     * Render the small business notice row in cart/checkout totals table.
     */
    public function render_cart_notice(): void {
        ?>
        <tr class="grloc-small-business-notice-row">
            <th>&nbsp;</th>
            <td><?php echo wp_kses_post( $this->notice_text ); ?></td>
        </tr>
        <?php
    }

    /**
     * Render the small business notice in order confirmation emails.
     *
     * @param \WC_Order $order         Order instance.
     * @param bool      $sent_to_admin Whether the email is sent to admin.
     * @param bool      $plain_text    Whether this is a plain-text email.
     * @param \WC_Email $email         Email instance.
     */
    public function render_email_notice( \WC_Order $order, bool $sent_to_admin, bool $plain_text, $email ): void {
        if ( $plain_text ) {
            echo "\n" . wp_strip_all_tags( $this->notice_text ) . "\n";
            return;
        }

        echo '<p class="grloc-small-business-notice" style="margin-top:8px;font-size:12px;color:#636c72;">';
        echo wp_kses_post( $this->notice_text );
        echo '</p>';
    }

    /**
     * Render the small business notice below order details on front-end.
     *
     * @param \WC_Order $order Order instance.
     */
    public function render_order_notice( \WC_Order $order ): void {
        echo '<p class="grloc-small-business-notice">' . wp_kses_post( $this->notice_text ) . '</p>';
    }

    /**
     * Get the notice text (useful for invoices or external integrations).
     */
    public function get_notice_text(): string {
        return $this->notice_text;
    }
}
