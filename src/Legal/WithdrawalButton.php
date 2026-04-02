<?php
/**
 * EU 2023/2673 easy withdrawal button for digital services and subscriptions.
 *
 * Adds a "Withdraw from contract" button to My Account > Orders for orders
 * within the 14-day withdrawal/cooling-off period.
 *
 * @package GermanLocalizations\Legal
 */

namespace GermanLocalizations\Legal;

defined( 'ABSPATH' ) || exit;

final class WithdrawalButton {

    /** @var int Withdrawal period in days (EU default). */
    private const WITHDRAWAL_PERIOD_DAYS = 14;

    public function __construct() {
        // Add button to the My Account order actions.
        add_filter( 'woocommerce_my_account_my_orders_actions', [ $this, 'add_withdrawal_action' ], 10, 2 );

        // Render withdrawal button in order details.
        add_action( 'woocommerce_order_details_after_order_table', [ $this, 'render_withdrawal_button' ] );

        // Handle the withdrawal request.
        add_action( 'template_redirect', [ $this, 'process_withdrawal' ] );

        // Add admin order note column info.
        add_action( 'woocommerce_admin_order_data_after_order_details', [ $this, 'display_withdrawal_status' ] );
    }

    /**
     * Add a "Withdraw" action to the My Account orders table.
     *
     * @param array<string, array<string, string>> $actions
     * @param \WC_Order                             $order
     * @return array<string, array<string, string>>
     */
    public function add_withdrawal_action( array $actions, \WC_Order $order ): array {
        if ( ! $this->is_eligible( $order ) ) {
            return $actions;
        }

        $actions['grloc_withdraw'] = [
            'url'  => $this->get_withdrawal_url( $order ),
            'name' => 'Withdraw from contract',
        ];

        return $actions;
    }

    /**
     * Render the withdrawal button on the order details page.
     *
     * @param \WC_Order $order
     */
    public function render_withdrawal_button( \WC_Order $order ): void {
        if ( ! $this->is_eligible( $order ) ) {
            return;
        }

        $url            = $this->get_withdrawal_url( $order );
        $days_remaining = $this->get_days_remaining( $order );

        // Check theme override first.
        $template = get_stylesheet_directory() . '/german-localizations/global/withdrawal-button.php';
        if ( ! file_exists( $template ) ) {
            $template = GRLOC_PATH . 'templates/global/withdrawal-button.php';
        }

        if ( file_exists( $template ) ) {
            include $template;
        } else {
            printf(
                '<p><a href="%s" class="button grloc-withdrawal-button" onclick="return confirm(\'Are you sure you want to withdraw from this contract?\');">Withdraw from contract</a>'
                . ' <small>%d day(s) remaining to withdraw.</small></p>',
                esc_url( $url ),
                $days_remaining,
            );
        }
    }

    /**
     * Process a withdrawal request.
     */
    public function process_withdrawal(): void {
        if ( ! isset( $_GET['grloc_action'], $_GET['order_id'], $_GET['_wpnonce'] ) ) {
            return;
        }

        if ( 'withdraw' !== sanitize_key( $_GET['grloc_action'] ) ) {
            return;
        }

        $order_id = absint( $_GET['order_id'] );
        $order    = wc_get_order( $order_id );

        if ( ! $order ) {
            wc_add_notice( 'Invalid order.', 'error' );
            return;
        }

        // Verify nonce.
        if ( ! wp_verify_nonce( $_GET['_wpnonce'], 'grloc_withdraw_' . $order_id ) ) {
            wc_add_notice( 'Security check failed.', 'error' );
            return;
        }

        // Verify order belongs to current user.
        if ( $order->get_customer_id() !== get_current_user_id() ) {
            wc_add_notice( 'You do not have permission to withdraw from this order.', 'error' );
            return;
        }

        // Verify eligibility.
        if ( ! $this->is_eligible( $order ) ) {
            wc_add_notice( 'This order is no longer eligible for withdrawal.', 'error' );
            return;
        }

        // Process the withdrawal.
        $this->execute_withdrawal( $order );

        // Redirect back with success notice.
        wc_add_notice( 'Your withdrawal request has been processed. You will receive a confirmation email.', 'success' );
        wp_safe_redirect( $order->get_view_order_url() );
        exit;
    }

    /**
     * Display withdrawal status in the admin order screen.
     *
     * @param \WC_Order $order
     */
    public function display_withdrawal_status( \WC_Order $order ): void {
        $withdrawn_date = $order->get_meta( '_grloc_withdrawal_date' );

        if ( ! $withdrawn_date ) {
            return;
        }

        printf(
            '<p class="form-field form-field-wide"><strong>Withdrawal:</strong> Requested on %s</p>',
            esc_html( $withdrawn_date ),
        );
    }

    /**
     * Check whether an order is eligible for withdrawal.
     */
    private function is_eligible( \WC_Order $order ): bool {
        // Already withdrawn.
        if ( $order->get_meta( '_grloc_withdrawal_date' ) ) {
            return false;
        }

        // Only for completed or processing orders.
        $eligible_statuses = [ 'completed', 'processing', 'on-hold' ];
        if ( ! in_array( $order->get_status(), $eligible_statuses, true ) ) {
            return false;
        }

        // Check the 14-day period.
        $days_remaining = $this->get_days_remaining( $order );
        if ( $days_remaining <= 0 ) {
            return false;
        }

        // Check if the customer explicitly waived withdrawal right (e.g., digital goods).
        if ( $order->get_meta( '_grloc_withdrawal_waived' ) ) {
            return false;
        }

        return true;
    }

    /**
     * Get the number of days remaining in the withdrawal period.
     */
    private function get_days_remaining( \WC_Order $order ): int {
        $date_completed = $order->get_date_completed() ?? $order->get_date_created();

        if ( ! $date_completed ) {
            return 0;
        }

        $deadline  = (clone $date_completed)->modify( '+' . self::WITHDRAWAL_PERIOD_DAYS . ' days' );
        $now       = new \DateTimeImmutable( 'now', $date_completed->getTimezone() );
        $remaining = $now->diff( $deadline->getTimestamp() < $now->getTimestamp()
            ? $now
            : $deadline
        );

        if ( $deadline->getTimestamp() <= $now->getTimestamp() ) {
            return 0;
        }

        return (int) $remaining->days;
    }

    /**
     * Execute the withdrawal: update status, save meta, send emails.
     */
    private function execute_withdrawal( \WC_Order $order ): void {
        $withdrawal_date = current_time( 'mysql' );

        // Update order meta.
        $order->update_meta_data( '_grloc_withdrawal_date', $withdrawal_date );
        $order->update_meta_data( '_grloc_withdrawal_requested_by', get_current_user_id() );

        // Add order note.
        $order->add_order_note(
            sprintf(
                'Customer requested withdrawal from contract on %s (EU Directive 2023/2673 - Easy Withdrawal).',
                $withdrawal_date,
            ),
            true, // Notify customer.
        );

        // Update order status to refunded or cancelled depending on payment.
        if ( $order->get_total_refunded() > 0 || $order->get_remaining_refund_amount() <= 0 ) {
            $order->update_status( 'cancelled', 'Withdrawal processed.' );
        } else {
            $order->update_status( 'refunded', 'Withdrawal processed. Refund initiated.' );
        }

        $order->save();

        // Send notification to admin.
        $this->send_admin_notification( $order );
    }

    /**
     * Send withdrawal notification email to the shop admin.
     */
    private function send_admin_notification( \WC_Order $order ): void {
        $admin_email = get_option( 'grloc_company_email', get_option( 'admin_email' ) );
        $subject     = sprintf( 'Withdrawal Request - Order #%s', $order->get_order_number() );

        $body  = '<h2>Withdrawal Request</h2>';
        $body .= sprintf( '<p>Customer <strong>%s</strong> has requested withdrawal from order #%s.</p>',
            esc_html( $order->get_formatted_billing_full_name() ),
            esc_html( $order->get_order_number() ),
        );
        $body .= sprintf( '<p>Order total: %s</p>', wp_kses_post( $order->get_formatted_order_total() ) );
        $body .= sprintf(
            '<p><a href="%s">View Order in Admin</a></p>',
            esc_url( $order->get_edit_order_url() ),
        );

        $headers = [ 'Content-Type: text/html; charset=UTF-8' ];

        wp_mail( $admin_email, $subject, $body, $headers );
    }

    /**
     * Build the withdrawal URL with nonce.
     */
    private function get_withdrawal_url( \WC_Order $order ): string {
        return wp_nonce_url(
            add_query_arg( [
                'grloc_action' => 'withdraw',
                'order_id'     => $order->get_id(),
            ], wc_get_endpoint_url( 'view-order', (string) $order->get_id(), wc_get_page_permalink( 'myaccount' ) ) ),
            'grloc_withdraw_' . $order->get_id(),
        );
    }
}
