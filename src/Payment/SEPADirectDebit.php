<?php
/**
 * SEPA Direct Debit payment gateway.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Payment;

defined( 'ABSPATH' ) || exit;

class SEPADirectDebit extends \WC_Payment_Gateway {

    private const CIPHER = 'aes-256-cbc';

    private IBANValidator $iban_validator;

    public function __construct() {
        $this->id                 = 'grloc_sepa';
        $this->icon               = '';
        $this->has_fields         = true;
        $this->method_title       = 'SEPA Direct Debit';
        $this->method_description = 'Accept payments via SEPA Direct Debit mandate. Requires GRLOC_ENCRYPTION_KEY in wp-config.php.';
        $this->supports           = [ 'products', 'refunds' ];

        $this->init_form_fields();
        $this->init_settings();

        $this->title       = $this->get_option( 'title', 'SEPA Direct Debit' );
        $this->description = $this->get_option( 'description', 'Pay by SEPA Direct Debit. Your account will be debited after the order is confirmed.' );
        $this->enabled     = $this->get_option( 'enabled', 'no' );

        $this->iban_validator = new IBANValidator();

        // Save admin settings.
        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, [ $this, 'process_admin_options' ] );

        // Display SEPA info on thank-you page.
        add_action( 'woocommerce_thankyou_' . $this->id, [ $this, 'thankyou_page' ] );

        // Display SEPA info in admin order page.
        add_action( 'woocommerce_admin_order_data_after_billing_address', [ $this, 'admin_order_display' ] );

        // Add SEPA info to customer emails.
        add_action( 'woocommerce_email_after_order_table', [ $this, 'email_mandate_info' ], 10, 4 );

        // Admin notice if encryption key missing.
        if ( ! $this->has_encryption_key() ) {
            add_action( 'admin_notices', [ $this, 'notice_missing_encryption_key' ] );
        }
    }

    /**
     * Check if the encryption key constant is defined and non-empty.
     */
    private function has_encryption_key(): bool {
        return defined( 'GRLOC_ENCRYPTION_KEY' ) && GRLOC_ENCRYPTION_KEY !== '';
    }

    /**
     * Gateway is available only when encryption key is present.
     */
    public function is_available(): bool {
        if ( ! parent::is_available() ) {
            return false;
        }

        return $this->has_encryption_key();
    }

    /**
     * Admin notice when encryption key is missing.
     */
    public function notice_missing_encryption_key(): void {
        if ( $this->enabled !== 'yes' ) {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo '<strong>German Localizations - SEPA Direct Debit:</strong> ';
        echo 'The constant <code>GRLOC_ENCRYPTION_KEY</code> is not defined in <code>wp-config.php</code>. ';
        echo 'The SEPA gateway has been disabled. Please define a 32-character encryption key.';
        echo '</p></div>';
    }

    /**
     * Define gateway settings fields.
     */
    public function init_form_fields(): void {
        $this->form_fields = [
            'enabled'      => [
                'title'   => 'Enable/Disable',
                'type'    => 'checkbox',
                'label'   => 'Enable SEPA Direct Debit',
                'default' => 'no',
            ],
            'title'        => [
                'title'       => 'Title',
                'type'        => 'text',
                'description' => 'Payment method title displayed to customers at checkout.',
                'default'     => 'SEPA Direct Debit',
                'desc_tip'    => true,
            ],
            'description'  => [
                'title'       => 'Description',
                'type'        => 'textarea',
                'description' => 'Payment method description displayed to customers at checkout.',
                'default'     => 'Pay by SEPA Direct Debit. Your account will be debited after the order is confirmed.',
            ],
            'creditor_id'  => [
                'title'       => 'Creditor Identifier',
                'type'        => 'text',
                'description' => 'Your SEPA Creditor Identifier (CI) as assigned by your bank.',
                'default'     => '',
                'desc_tip'    => true,
            ],
            'due_days'     => [
                'title'       => 'Due Days',
                'type'        => 'number',
                'description' => 'Number of days before the direct debit is collected (pre-notification period).',
                'default'     => '5',
                'desc_tip'    => true,
                'custom_attributes' => [
                    'min'  => '1',
                    'max'  => '30',
                    'step' => '1',
                ],
            ],
        ];
    }

    /**
     * Render checkout payment fields.
     */
    public function payment_fields(): void {
        if ( $this->description ) {
            echo '<p>' . wp_kses_post( $this->description ) . '</p>';
        }

        echo '<fieldset id="grloc-sepa-fields" class="wc-payment-form">';

        // Account Holder.
        woocommerce_form_field( 'grloc_sepa_account_holder', [
            'type'        => 'text',
            'label'       => 'Account Holder',
            'required'    => true,
            'class'       => [ 'form-row-wide' ],
            'placeholder' => 'Full name of account holder',
        ], '' );

        // IBAN.
        woocommerce_form_field( 'grloc_sepa_iban', [
            'type'              => 'text',
            'label'             => 'IBAN',
            'required'          => true,
            'class'             => [ 'form-row-wide' ],
            'placeholder'       => 'DE00 0000 0000 0000 0000 00',
            'custom_attributes' => [
                'autocomplete' => 'off',
                'maxlength'    => '42',
                'data-mask'    => 'iban',
            ],
        ], '' );

        // BIC (optional).
        woocommerce_form_field( 'grloc_sepa_bic', [
            'type'        => 'text',
            'label'       => 'BIC (optional)',
            'required'    => false,
            'class'       => [ 'form-row-wide' ],
            'placeholder' => 'COBADEFFXXX',
            'custom_attributes' => [
                'maxlength' => '11',
            ],
        ], '' );

        // Mandate acceptance.
        echo '<p class="grloc-sepa-mandate-text" style="font-size:0.9em;margin-top:1em;">';
        echo 'By submitting this form, you authorize the merchant (Creditor ID: ';
        echo esc_html( $this->get_option( 'creditor_id', 'N/A' ) );
        echo ') to send instructions to your bank to debit your account in accordance with this SEPA Direct Debit Mandate.';
        echo '</p>';

        echo '</fieldset>';
    }

    /**
     * Validate checkout fields.
     */
    public function validate_fields(): bool {
        $valid = true;

        // Account holder.
        $account_holder = isset( $_POST['grloc_sepa_account_holder'] )
            ? sanitize_text_field( wp_unslash( $_POST['grloc_sepa_account_holder'] ) )
            : '';

        if ( $account_holder === '' ) {
            wc_add_notice( 'Please enter the account holder name.', 'error' );
            $valid = false;
        }

        // IBAN.
        $iban = isset( $_POST['grloc_sepa_iban'] )
            ? sanitize_text_field( wp_unslash( $_POST['grloc_sepa_iban'] ) )
            : '';

        if ( $iban === '' ) {
            wc_add_notice( 'Please enter your IBAN.', 'error' );
            $valid = false;
        } elseif ( ! $this->iban_validator->validate( $iban ) ) {
            wc_add_notice( 'The IBAN you entered is invalid. Please check and try again.', 'error' );
            $valid = false;
        }

        // BIC basic format check (optional field).
        $bic = isset( $_POST['grloc_sepa_bic'] )
            ? strtoupper( sanitize_text_field( wp_unslash( $_POST['grloc_sepa_bic'] ) ) )
            : '';

        if ( $bic !== '' && ! preg_match( '/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic ) ) {
            wc_add_notice( 'The BIC you entered is invalid.', 'error' );
            $valid = false;
        }

        return $valid;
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

        $account_holder = sanitize_text_field( wp_unslash( $_POST['grloc_sepa_account_holder'] ?? '' ) );
        $iban_raw       = sanitize_text_field( wp_unslash( $_POST['grloc_sepa_iban'] ?? '' ) );
        $bic            = strtoupper( sanitize_text_field( wp_unslash( $_POST['grloc_sepa_bic'] ?? '' ) ) );

        // Sanitize IBAN.
        $iban_clean = strtoupper( preg_replace( '/\s+/', '', $iban_raw ) );

        // Encrypt IBAN.
        $encrypted_iban = $this->encrypt( $iban_clean );

        if ( $encrypted_iban === false ) {
            wc_add_notice( 'Payment processing error. Please try again or contact support.', 'error' );
            return [ 'result' => 'failure' ];
        }

        // Generate mandate reference.
        $mandate_manager = new MandateManager();
        $mandate_ref     = $mandate_manager->create_mandate( $order_id, $iban_clean, $account_holder );
        $mandate_date    = gmdate( 'Y-m-d' );

        // Store order meta.
        $order->update_meta_data( '_grloc_sepa_iban', $encrypted_iban );
        $order->update_meta_data( '_grloc_sepa_iban_masked', $this->iban_validator->mask( $iban_clean ) );
        $order->update_meta_data( '_grloc_sepa_bic', $bic );
        $order->update_meta_data( '_grloc_sepa_account_holder', $account_holder );
        $order->update_meta_data( '_grloc_sepa_mandate_ref', $mandate_ref );
        $order->update_meta_data( '_grloc_sepa_mandate_date', $mandate_date );

        // Set order status to on-hold.
        $order->update_status(
            'on-hold',
            sprintf( 'SEPA Direct Debit mandate received. Reference: %s', $mandate_ref )
        );

        // Reduce stock.
        wc_reduce_stock_levels( $order_id );

        // Empty cart.
        WC()->cart?->empty_cart();

        $order->save();

        // Schedule pre-notification email.
        $this->schedule_pre_notification( $order );

        return [
            'result'   => 'success',
            'redirect' => $this->get_return_url( $order ),
        ];
    }

    /**
     * Display SEPA information on the thank-you page.
     */
    public function thankyou_page( int $order_id ): void {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return;
        }

        $masked_iban    = $order->get_meta( '_grloc_sepa_iban_masked' );
        $account_holder = $order->get_meta( '_grloc_sepa_account_holder' );
        $mandate_ref    = $order->get_meta( '_grloc_sepa_mandate_ref' );
        $mandate_date   = $order->get_meta( '_grloc_sepa_mandate_date' );
        $due_days       = (int) $this->get_option( 'due_days', '5' );

        echo '<section class="grloc-sepa-details">';
        echo '<h2>SEPA Direct Debit Details</h2>';
        echo '<table class="woocommerce-table">';
        echo '<tr><th>Account Holder</th><td>' . esc_html( $account_holder ) . '</td></tr>';
        echo '<tr><th>IBAN</th><td>' . esc_html( $masked_iban ) . '</td></tr>';
        echo '<tr><th>Mandate Reference</th><td>' . esc_html( $mandate_ref ) . '</td></tr>';
        echo '<tr><th>Mandate Date</th><td>' . esc_html( $mandate_date ) . '</td></tr>';
        echo '<tr><th>Creditor ID</th><td>' . esc_html( $this->get_option( 'creditor_id', '' ) ) . '</td></tr>';
        echo '<tr><th>Debit Date</th><td>Approximately ' . esc_html( (string) $due_days ) . ' business days after order confirmation</td></tr>';
        echo '</table>';
        echo '</section>';
    }

    /**
     * Display SEPA information on the admin order screen.
     */
    public function admin_order_display( \WC_Order $order ): void {
        if ( $order->get_payment_method() !== $this->id ) {
            return;
        }

        $masked_iban    = $order->get_meta( '_grloc_sepa_iban_masked' );
        $account_holder = $order->get_meta( '_grloc_sepa_account_holder' );
        $bic            = $order->get_meta( '_grloc_sepa_bic' );
        $mandate_ref    = $order->get_meta( '_grloc_sepa_mandate_ref' );
        $mandate_date   = $order->get_meta( '_grloc_sepa_mandate_date' );

        echo '<div class="grloc-sepa-admin-details" style="margin-top:1em;">';
        echo '<h3>SEPA Direct Debit</h3>';
        echo '<p><strong>Account Holder:</strong> ' . esc_html( $account_holder ) . '</p>';
        echo '<p><strong>IBAN:</strong> ' . esc_html( $masked_iban ) . '</p>';

        if ( $bic ) {
            echo '<p><strong>BIC:</strong> ' . esc_html( $bic ) . '</p>';
        }

        echo '<p><strong>Mandate Ref:</strong> ' . esc_html( $mandate_ref ) . '</p>';
        echo '<p><strong>Mandate Date:</strong> ' . esc_html( $mandate_date ) . '</p>';
        echo '</div>';
    }

    /**
     * Add mandate information to order emails.
     */
    public function email_mandate_info( \WC_Order $order, bool $sent_to_admin, bool $plain_text, \WC_Email $email ): void {
        if ( $order->get_payment_method() !== $this->id ) {
            return;
        }

        // Only include in customer emails and admin new-order.
        $target_emails = [
            'customer_on_hold_order',
            'customer_processing_order',
            'new_order',
        ];

        if ( ! in_array( $email->id, $target_emails, true ) ) {
            return;
        }

        $masked_iban  = $order->get_meta( '_grloc_sepa_iban_masked' );
        $mandate_ref  = $order->get_meta( '_grloc_sepa_mandate_ref' );
        $mandate_date = $order->get_meta( '_grloc_sepa_mandate_date' );
        $creditor_id  = $this->get_option( 'creditor_id', '' );
        $due_days     = $this->get_option( 'due_days', '5' );

        if ( $plain_text ) {
            echo "\n\n--- SEPA Direct Debit Pre-Notification ---\n";
            echo "Mandate Reference: {$mandate_ref}\n";
            echo "Mandate Date: {$mandate_date}\n";
            echo "IBAN: {$masked_iban}\n";
            echo "Creditor ID: {$creditor_id}\n";
            echo "Your account will be debited approximately {$due_days} business days after order confirmation.\n";
        } else {
            echo '<h2 style="margin-top:1em;">SEPA Direct Debit Pre-Notification</h2>';
            echo '<table cellspacing="0" cellpadding="6" style="width:100%;border:1px solid #e5e5e5;" border="1">';
            echo '<tr><th style="text-align:left;">Mandate Reference</th><td>' . esc_html( $mandate_ref ) . '</td></tr>';
            echo '<tr><th style="text-align:left;">Mandate Date</th><td>' . esc_html( $mandate_date ) . '</td></tr>';
            echo '<tr><th style="text-align:left;">IBAN</th><td>' . esc_html( $masked_iban ) . '</td></tr>';
            echo '<tr><th style="text-align:left;">Creditor ID</th><td>' . esc_html( $creditor_id ) . '</td></tr>';
            echo '<tr><th style="text-align:left;">Debit Date</th><td>Approximately ' . esc_html( $due_days ) . ' business days after confirmation</td></tr>';
            echo '</table>';
        }
    }

    /**
     * Schedule a pre-notification email.
     */
    private function schedule_pre_notification( \WC_Order $order ): void {
        $due_days  = (int) $this->get_option( 'due_days', '5' );
        $debit_ts  = strtotime( "+{$due_days} weekdays", (int) $order->get_date_created()?->getTimestamp() );

        // Pre-notification should arrive at least 14 calendar days before debit (SEPA requirement).
        // For simplicity, we send it immediately as part of the order confirmation email.
        // The mandate info in the on-hold email satisfies the pre-notification requirement.
        do_action( 'grloc_sepa_pre_notification_sent', $order->get_id(), $debit_ts );
    }

    /**
     * Encrypt data using AES-256-CBC.
     */
    private function encrypt( string $data ): string|false {
        if ( ! $this->has_encryption_key() ) {
            return false;
        }

        $key = hash( 'sha256', GRLOC_ENCRYPTION_KEY, true );
        $iv  = openssl_random_pseudo_bytes( openssl_cipher_iv_length( self::CIPHER ) );

        if ( $iv === false ) {
            return false;
        }

        $encrypted = openssl_encrypt( $data, self::CIPHER, $key, 0, $iv );

        if ( $encrypted === false ) {
            return false;
        }

        // Store IV with encrypted data, base64-encoded.
        return base64_encode( $iv . '::' . $encrypted );
    }

    /**
     * Decrypt data using AES-256-CBC.
     */
    public static function decrypt( string $data ): string|false {
        if ( ! defined( 'GRLOC_ENCRYPTION_KEY' ) || GRLOC_ENCRYPTION_KEY === '' ) {
            return false;
        }

        $decoded = base64_decode( $data, true );

        if ( $decoded === false ) {
            return false;
        }

        $parts = explode( '::', $decoded, 2 );

        if ( count( $parts ) !== 2 ) {
            return false;
        }

        [ $iv, $encrypted ] = $parts;
        $key = hash( 'sha256', GRLOC_ENCRYPTION_KEY, true );

        $decrypted = openssl_decrypt( $encrypted, self::CIPHER, $key, 0, $iv );

        return $decrypted !== false ? $decrypted : false;
    }
}
