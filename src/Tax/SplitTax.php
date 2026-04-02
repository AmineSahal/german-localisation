<?php
/**
 * Split tax display for shipping costs and fees.
 *
 * Shows individual tax rates applied to shipping and fees in cart and
 * checkout totals, rather than a single aggregated tax line.
 *
 * @package GermanLocalizations\Tax
 */

namespace GermanLocalizations\Tax;

defined( 'ABSPATH' ) || exit;

final class SplitTax {

    public function __construct() {
        // Replace the default order-total HTML in cart.
        add_filter( 'woocommerce_cart_totals_order_total_html', [ $this, 'cart_order_total_html' ] );

        // Add split tax breakdown after the tax total rows.
        add_action( 'woocommerce_cart_totals_after_order_total', [ $this, 'render_split_tax_rows' ] );
        add_action( 'woocommerce_review_order_after_order_total', [ $this, 'render_split_tax_rows' ] );

        // Add split tax info to order details (thank-you, my-account).
        add_action( 'woocommerce_order_details_after_order_table', [ $this, 'render_order_split_tax' ] );

        // Add split tax to emails.
        add_action( 'woocommerce_email_after_order_table', [ $this, 'render_email_split_tax' ], 15, 4 );
    }

    /**
     * Modify the cart order total HTML to include tax breakdown hint.
     *
     * @param string $value Current total HTML.
     * @return string Modified total HTML.
     */
    public function cart_order_total_html( string $value ): string {
        $cart = WC()->cart;
        if ( ! $cart instanceof \WC_Cart ) {
            return $value;
        }

        $breakdown = $this->get_cart_tax_breakdown( $cart );
        if ( count( $breakdown ) <= 1 ) {
            return $value;
        }

        // Append a note that tax details are shown below.
        return $value . '<small class="grloc-split-tax-hint"> (tax breakdown below)</small>';
    }

    /**
     * Render split tax rows in the cart/checkout totals table.
     */
    public function render_split_tax_rows(): void {
        $cart = WC()->cart;
        if ( ! $cart instanceof \WC_Cart ) {
            return;
        }

        $breakdown = $this->get_cart_tax_breakdown( $cart );
        if ( count( $breakdown ) <= 1 ) {
            return;
        }

        echo '<tr class="grloc-split-tax-header"><th colspan="2"><strong>Tax breakdown</strong></th></tr>';

        foreach ( $breakdown as $entry ) {
            $rate_label = sprintf( '%s%%', $entry['rate'] );
            $source     = $entry['source'] !== '' ? " ({$entry['source']})" : '';
            ?>
            <tr class="grloc-split-tax-row">
                <th><?php echo esc_html( $rate_label . $source ); ?></th>
                <td><?php echo wc_price( $entry['tax_amount'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
            </tr>
            <?php
        }
    }

    /**
     * Render split tax breakdown below order details on front-end.
     *
     * @param \WC_Order $order Order instance.
     */
    public function render_order_split_tax( \WC_Order $order ): void {
        $breakdown = $this->get_order_tax_breakdown( $order );
        if ( count( $breakdown ) <= 1 ) {
            return;
        }

        echo '<table class="grloc-split-tax-table"><thead><tr><th colspan="2">Tax breakdown</th></tr></thead><tbody>';
        foreach ( $breakdown as $entry ) {
            $rate_label = sprintf( '%s%%', $entry['rate'] );
            $source     = $entry['source'] !== '' ? " ({$entry['source']})" : '';
            echo '<tr><td>' . esc_html( $rate_label . $source ) . '</td>';
            echo '<td>' . wc_price( $entry['tax_amount'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        echo '</tbody></table>';
    }

    /**
     * Render split tax breakdown in order emails.
     *
     * @param \WC_Order $order         Order instance.
     * @param bool      $sent_to_admin Whether email is for admin.
     * @param bool      $plain_text    Whether plain text email.
     * @param mixed     $email         Email instance.
     */
    public function render_email_split_tax( \WC_Order $order, bool $sent_to_admin, bool $plain_text, $email ): void {
        $breakdown = $this->get_order_tax_breakdown( $order );
        if ( count( $breakdown ) <= 1 ) {
            return;
        }

        if ( $plain_text ) {
            echo "\nTax breakdown:\n";
            foreach ( $breakdown as $entry ) {
                $source = $entry['source'] !== '' ? " ({$entry['source']})" : '';
                echo sprintf(
                    "  %s%%%s: %s\n",
                    $entry['rate'],
                    $source,
                    strip_tags( wc_price( $entry['tax_amount'] ) )
                );
            }
            return;
        }

        echo '<table cellspacing="0" cellpadding="4" style="width:100%;margin-top:8px;" class="grloc-split-tax-email">';
        echo '<tr><th colspan="2" style="text-align:left;border-bottom:1px solid #e4e4e4;">Tax breakdown</th></tr>';
        foreach ( $breakdown as $entry ) {
            $source = $entry['source'] !== '' ? " ({$entry['source']})" : '';
            echo '<tr>';
            echo '<td style="padding:4px;">' . esc_html( $entry['rate'] . '%' . $source ) . '</td>';
            echo '<td style="padding:4px;text-align:right;">' . wc_price( $entry['tax_amount'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '</tr>';
        }
        echo '</table>';
    }

    /**
     * Build a tax breakdown from the current WC_Cart.
     *
     * Groups taxes by rate and source (items, shipping, fees).
     *
     * @param \WC_Cart $cart Cart instance.
     * @return array<int, array{rate: string, tax_amount: float, source: string}>
     */
    private function get_cart_tax_breakdown( \WC_Cart $cart ): array {
        $breakdown = [];

        // Item taxes grouped by rate ID.
        foreach ( $cart->get_tax_totals() as $code => $tax_total ) {
            $rate_id    = $tax_total->tax_rate_id;
            $rate_data  = \WC_Tax::_get_tax_rate( $rate_id );
            $rate_pct   = $rate_data ? (string) round( (float) $rate_data['tax_rate'], 1 ) : '0';

            $breakdown[] = [
                'rate'       => $rate_pct,
                'tax_amount' => (float) $tax_total->amount,
                'source'     => $this->determine_tax_source_cart( $cart, $rate_id ),
            ];
        }

        return $breakdown;
    }

    /**
     * Determine whether a given tax rate in the cart comes from items, shipping, or fees.
     *
     * @param \WC_Cart $cart    Cart instance.
     * @param int      $rate_id Tax rate ID.
     * @return string Source label: 'items', 'shipping', 'fees', or ''.
     */
    private function determine_tax_source_cart( \WC_Cart $cart, int $rate_id ): string {
        $sources = [];

        $item_taxes = $cart->get_cart_contents_taxes();
        if ( isset( $item_taxes[ $rate_id ] ) && (float) $item_taxes[ $rate_id ] > 0 ) {
            $sources[] = 'items';
        }

        $shipping_taxes = $cart->get_shipping_taxes();
        if ( isset( $shipping_taxes[ $rate_id ] ) && (float) $shipping_taxes[ $rate_id ] > 0 ) {
            $sources[] = 'shipping';
        }

        $fee_taxes = $cart->get_fee_taxes();
        foreach ( $fee_taxes as $fee_tax ) {
            if ( isset( $fee_tax[ $rate_id ] ) && (float) $fee_tax[ $rate_id ] > 0 ) {
                $sources[] = 'fees';
                break;
            }
        }

        return implode( ', ', $sources );
    }

    /**
     * Build a tax breakdown from a completed WC_Order.
     *
     * @param \WC_Order $order Order instance.
     * @return array<int, array{rate: string, tax_amount: float, source: string}>
     */
    private function get_order_tax_breakdown( \WC_Order $order ): array {
        $breakdown = [];

        foreach ( $order->get_items( 'tax' ) as $item ) {
            /** @var \WC_Order_Item_Tax $item */
            $rate_id   = $item->get_rate_id();
            $rate_pct  = $item->get_rate_percent();
            $tax_total = (float) $item->get_tax_total();
            $ship_tax  = (float) $item->get_shipping_tax_total();

            if ( $tax_total > 0 ) {
                $breakdown[] = [
                    'rate'       => (string) round( $rate_pct, 1 ),
                    'tax_amount' => $tax_total,
                    'source'     => 'items',
                ];
            }

            if ( $ship_tax > 0 ) {
                $breakdown[] = [
                    'rate'       => (string) round( $rate_pct, 1 ),
                    'tax_amount' => $ship_tax,
                    'source'     => 'shipping',
                ];
            }
        }

        return $breakdown;
    }
}
