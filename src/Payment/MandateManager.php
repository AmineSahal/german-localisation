<?php
/**
 * SEPA mandate management.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Payment;

defined( 'ABSPATH' ) || exit;

final class MandateManager {

    private const OPTION_KEY = 'grloc_sepa_mandates';

    /**
     * Mandate statuses.
     */
    private const STATUS_ACTIVE  = 'active';
    private const STATUS_REVOKED = 'revoked';
    private const STATUS_EXPIRED = 'expired';

    /**
     * Create a new mandate and store it.
     *
     * Format: GRLOC-{YYYYMMDD}-{sequential}
     */
    public function create_mandate( int $order_id, string $iban, string $account_holder ): string {
        $reference = $this->generate_reference();

        $mandate = [
            'reference'      => $reference,
            'order_id'       => $order_id,
            'iban_masked'    => ( new IBANValidator() )->mask( $iban ),
            'account_holder' => $account_holder,
            'status'         => self::STATUS_ACTIVE,
            'created_at'     => gmdate( 'Y-m-d H:i:s' ),
            'revoked_at'     => null,
        ];

        $mandates = $this->get_all_mandates();
        $mandates[ $reference ] = $mandate;
        update_option( self::OPTION_KEY, $mandates, false );

        // Also store reference on the order.
        $order = wc_get_order( $order_id );

        if ( $order ) {
            $order->update_meta_data( '_grloc_sepa_mandate_ref', $reference );
            $order->update_meta_data( '_grloc_sepa_mandate_date', gmdate( 'Y-m-d' ) );
            $order->save();
        }

        return $reference;
    }

    /**
     * Retrieve a mandate by reference.
     *
     * @return array{reference: string, order_id: int, iban_masked: string, account_holder: string, status: string, created_at: string, revoked_at: ?string}|null
     */
    public function get_mandate( string $reference ): ?array {
        $mandates = $this->get_all_mandates();

        return $mandates[ $reference ] ?? null;
    }

    /**
     * Revoke a mandate.
     */
    public function revoke_mandate( string $reference ): bool {
        $mandates = $this->get_all_mandates();

        if ( ! isset( $mandates[ $reference ] ) ) {
            return false;
        }

        if ( $mandates[ $reference ]['status'] === self::STATUS_REVOKED ) {
            return false;
        }

        $mandates[ $reference ]['status']     = self::STATUS_REVOKED;
        $mandates[ $reference ]['revoked_at'] = gmdate( 'Y-m-d H:i:s' );

        update_option( self::OPTION_KEY, $mandates, false );

        return true;
    }

    /**
     * Get all mandates for a specific customer by checking their orders.
     *
     * @return array<string, array>
     */
    public function get_customer_mandates( int $customer_id ): array {
        $orders = wc_get_orders( [
            'customer_id'    => $customer_id,
            'payment_method' => 'grloc_sepa',
            'limit'          => -1,
            'return'         => 'ids',
        ] );

        $mandates   = $this->get_all_mandates();
        $result     = [];

        foreach ( $mandates as $ref => $mandate ) {
            if ( in_array( $mandate['order_id'], $orders, true ) ) {
                $result[ $ref ] = $mandate;
            }
        }

        return $result;
    }

    /**
     * Determine sequence type for SEPA XML.
     *
     * Returns FRST if the customer has no previous SEPA orders, RCUR otherwise.
     */
    public function get_sequence_type( int $order_id ): string {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return 'FRST';
        }

        $customer_id = $order->get_customer_id();

        if ( $customer_id === 0 ) {
            return 'FRST';
        }

        $previous_orders = wc_get_orders( [
            'customer_id'    => $customer_id,
            'payment_method' => 'grloc_sepa',
            'status'         => [ 'wc-processing', 'wc-completed' ],
            'exclude'        => [ $order_id ],
            'limit'          => 1,
            'return'         => 'ids',
        ] );

        return count( $previous_orders ) > 0 ? 'RCUR' : 'FRST';
    }

    /**
     * Display mandate information on order detail page via hook.
     */
    public static function register_order_display(): void {
        add_action( 'woocommerce_admin_order_data_after_billing_address', [ new self(), 'render_mandate_metabox' ] );
    }

    /**
     * Render mandate details in admin order view.
     */
    public function render_mandate_metabox( \WC_Order $order ): void {
        if ( $order->get_payment_method() !== 'grloc_sepa' ) {
            return;
        }

        $reference = $order->get_meta( '_grloc_sepa_mandate_ref' );

        if ( ! $reference ) {
            return;
        }

        $mandate = $this->get_mandate( $reference );

        if ( ! $mandate ) {
            return;
        }

        $status_label = match ( $mandate['status'] ) {
            self::STATUS_ACTIVE  => '<span style="color:green;">Active</span>',
            self::STATUS_REVOKED => '<span style="color:red;">Revoked</span>',
            self::STATUS_EXPIRED => '<span style="color:orange;">Expired</span>',
            default              => esc_html( $mandate['status'] ),
        };

        echo '<div class="grloc-mandate-info" style="margin-top:1em;">';
        echo '<h3>SEPA Mandate</h3>';
        echo '<p><strong>Reference:</strong> ' . esc_html( $mandate['reference'] ) . '</p>';
        echo '<p><strong>Status:</strong> ' . wp_kses_post( $status_label ) . '</p>';
        echo '<p><strong>Created:</strong> ' . esc_html( $mandate['created_at'] ) . '</p>';

        if ( $mandate['revoked_at'] ) {
            echo '<p><strong>Revoked:</strong> ' . esc_html( $mandate['revoked_at'] ) . '</p>';
        }

        echo '</div>';
    }

    /**
     * Generate a unique mandate reference.
     *
     * Format: GRLOC-{YYYYMMDD}-{sequential}
     */
    private function generate_reference(): string {
        $date    = gmdate( 'Ymd' );
        $counter = (int) get_option( 'grloc_sepa_mandate_counter', 0 );
        $counter++;
        update_option( 'grloc_sepa_mandate_counter', $counter, false );

        return sprintf( 'GRLOC-%s-%06d', $date, $counter );
    }

    /**
     * Get all stored mandates.
     *
     * @return array<string, array>
     */
    private function get_all_mandates(): array {
        $mandates = get_option( self::OPTION_KEY, [] );

        return is_array( $mandates ) ? $mandates : [];
    }
}
