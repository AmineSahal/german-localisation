<?php
/**
 * Revocation / Withdrawal form shortcode and processing.
 *
 * Renders and processes the model revocation form per the EU Consumer Rights Directive.
 *
 * @package GermanLocalizations\Legal
 */

namespace GermanLocalizations\Legal;

defined( 'ABSPATH' ) || exit;

final class RevocationForm {

    public function __construct() {
        add_shortcode( 'grloc_revocation_form', [ $this, 'render_shortcode' ] );

        // Process form submission early.
        add_action( 'template_redirect', [ $this, 'process_submission' ] );
    }

    /**
     * Render the revocation form shortcode.
     *
     * @param array<string, string>|string $atts Shortcode attributes.
     */
    public function render_shortcode( array|string $atts = [] ): string {
        $atts = shortcode_atts( [
            'order_field' => 'true',
        ], $atts, 'grloc_revocation_form' );

        $user = is_user_logged_in() ? wp_get_current_user() : null;

        $success_message = '';
        $error_message   = '';

        // Check for flash messages in query args.
        if ( isset( $_GET['grloc_revocation'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            $success_message = match ( sanitize_key( $_GET['grloc_revocation'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
                'success' => 'Your revocation has been submitted successfully. You will receive a confirmation email.',
                'error'   => 'There was an error submitting your revocation. Please try again or contact us directly.',
                default   => '',
            };
        }

        if ( isset( $_GET['grloc_revocation_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            $error_message = sanitize_text_field( urldecode( $_GET['grloc_revocation_error'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
        }

        // Theme override check.
        $template = $this->locate_template();

        ob_start();

        $args = [
            'success_message' => $success_message,
            'error_message'   => $error_message,
            'form_action'     => '',
            'user'            => $user,
        ];

        if ( file_exists( $template ) ) {
            include $template;
        } else {
            $this->render_fallback_form( $args );
        }

        return ob_get_clean();
    }

    /**
     * Process the form submission and send the revocation email.
     */
    public function process_submission(): void {
        if ( empty( $_POST['grloc_submit_revocation'] ) ) {
            return;
        }

        if ( ! wp_verify_nonce( $_POST['grloc_revocation_nonce'] ?? '', 'grloc_revocation_form' ) ) {
            $this->redirect_with_error( 'Security check failed. Please try again.' );
            return;
        }

        // Collect and sanitize form data.
        $data = [
            'name'         => sanitize_text_field( $_POST['grloc_revocation_name'] ?? '' ),
            'address'      => sanitize_textarea_field( $_POST['grloc_revocation_address'] ?? '' ),
            'order_number' => sanitize_text_field( $_POST['grloc_revocation_order_number'] ?? '' ),
            'order_date'   => sanitize_text_field( $_POST['grloc_revocation_order_date'] ?? '' ),
            'items'        => sanitize_textarea_field( $_POST['grloc_revocation_items'] ?? '' ),
            'date'         => sanitize_text_field( $_POST['grloc_revocation_date'] ?? '' ),
            'signature'    => sanitize_text_field( $_POST['grloc_revocation_signature'] ?? '' ),
        ];

        // Validate required fields.
        if ( '' === $data['name'] || '' === $data['address'] || '' === $data['date'] || '' === $data['signature'] ) {
            $this->redirect_with_error( 'Please fill in all required fields.' );
            return;
        }

        // Build the email body.
        $body = $this->build_email_body( $data );

        // Send to admin.
        $admin_email = get_option( 'grloc_company_email', get_option( 'admin_email' ) );
        $subject     = sprintf( 'Revocation Request from %s', $data['name'] );
        $headers     = [ 'Content-Type: text/html; charset=UTF-8' ];

        // Include customer email as Reply-To if logged in.
        $current_user = wp_get_current_user();
        if ( $current_user->ID > 0 && $current_user->user_email ) {
            $headers[] = sprintf( 'Reply-To: %s <%s>', $data['name'], $current_user->user_email );
        }

        $sent = wp_mail( $admin_email, $subject, $body, $headers );

        // Send confirmation to customer if logged in.
        if ( $sent && $current_user->ID > 0 && $current_user->user_email ) {
            $confirmation_subject = 'Confirmation: Your revocation has been received';
            $confirmation_body    = '<p>We have received your revocation request. Below is a copy for your records:</p>' . $body;
            wp_mail( $current_user->user_email, $confirmation_subject, $confirmation_body, $headers );
        }

        // Store revocation in order meta if order number provided.
        if ( '' !== $data['order_number'] ) {
            $this->attach_to_order( $data );
        }

        // Redirect with success.
        $redirect_url = add_query_arg( 'grloc_revocation', 'success', wp_get_referer() ?: home_url() );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    /**
     * Build the HTML email body from form data.
     *
     * @param array<string, string> $data
     */
    private function build_email_body( array $data ): string {
        $shop_name = get_bloginfo( 'name' );
        $company   = get_option( 'grloc_company_name', $shop_name );
        $address   = get_option( 'grloc_company_address', '' );

        $html  = '<div style="font-family:sans-serif;max-width:600px;margin:0 auto;">';
        $html .= '<h2 style="color:#333;">Revocation / Withdrawal Declaration</h2>';
        $html .= '<p>To:<br><strong>' . esc_html( $company ) . '</strong>';
        if ( $address ) {
            $html .= '<br>' . nl2br( esc_html( $address ) );
        }
        $html .= '</p>';
        $html .= '<hr style="border:none;border-top:1px solid #ddd;margin:20px 0;">';
        $html .= '<p>I/We hereby give notice that I/we withdraw from my/our contract of sale of the following goods/services:</p>';

        $html .= '<table style="width:100%;border-collapse:collapse;margin:15px 0;">';
        $html .= $this->email_row( 'Name', $data['name'] );
        $html .= $this->email_row( 'Address', nl2br( esc_html( $data['address'] ) ) );

        if ( $data['order_number'] ) {
            $html .= $this->email_row( 'Order Number', $data['order_number'] );
        }
        if ( $data['order_date'] ) {
            $html .= $this->email_row( 'Order Date', $data['order_date'] );
        }
        if ( $data['items'] ) {
            $html .= $this->email_row( 'Items / Services', nl2br( esc_html( $data['items'] ) ) );
        }

        $html .= $this->email_row( 'Date of Withdrawal', $data['date'] );
        $html .= $this->email_row( 'Signature', $data['signature'] );
        $html .= '</table>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Build an HTML table row for the email.
     */
    private function email_row( string $label, string $value ): string {
        return sprintf(
            '<tr><td style="padding:8px;border-bottom:1px solid #eee;font-weight:bold;vertical-align:top;width:35%%;">%s</td>'
            . '<td style="padding:8px;border-bottom:1px solid #eee;">%s</td></tr>',
            esc_html( $label ),
            wp_kses_post( $value ),
        );
    }

    /**
     * Store revocation data on the matching WooCommerce order.
     *
     * @param array<string, string> $data
     */
    private function attach_to_order( array $data ): void {
        // Try to find the order by number.
        $order_id = absint( $data['order_number'] );
        $order    = wc_get_order( $order_id );

        if ( ! $order ) {
            // Try searching by order number meta (some plugins use custom order numbers).
            $orders = wc_get_orders( [
                'limit'      => 1,
                'meta_key'   => '_order_number',
                'meta_value' => $data['order_number'],
            ] );
            $order = $orders[0] ?? null;
        }

        if ( ! $order ) {
            return;
        }

        $order->update_meta_data( '_grloc_revocation_date', $data['date'] );
        $order->update_meta_data( '_grloc_revocation_data', $data );
        $order->add_order_note( sprintf(
            'Revocation/withdrawal request received from %s on %s.',
            $data['name'],
            $data['date'],
        ) );
        $order->save();
    }

    /**
     * Redirect back with an error message.
     */
    private function redirect_with_error( string $message ): void {
        $url = add_query_arg( [
            'grloc_revocation'       => 'error',
            'grloc_revocation_error' => urlencode( $message ),
        ], wp_get_referer() ?: home_url() );

        wp_safe_redirect( $url );
        exit;
    }

    /**
     * Locate the template file, checking theme overrides first.
     */
    private function locate_template(): string {
        $theme_path = get_stylesheet_directory() . '/german-localizations/global/revocation-form.php';
        if ( file_exists( $theme_path ) ) {
            return $theme_path;
        }

        return GRLOC_PATH . 'templates/global/revocation-form.php';
    }

    /**
     * Render a fallback form if no template file is found.
     *
     * @param array<string, mixed> $args
     */
    private function render_fallback_form( array $args ): void {
        $user = $args['user'];
        ?>
        <div class="grloc-revocation-form-wrap">
            <form method="post" class="grloc-revocation-form">
                <?php wp_nonce_field( 'grloc_revocation_form', 'grloc_revocation_nonce' ); ?>
                <h3>Revocation / Withdrawal Form</h3>
                <p>
                    <label>Full Name *<br>
                    <input type="text" name="grloc_revocation_name" value="<?php echo esc_attr( $user ? $user->display_name : '' ); ?>" required /></label>
                </p>
                <p>
                    <label>Address *<br>
                    <textarea name="grloc_revocation_address" rows="3" required></textarea></label>
                </p>
                <p>
                    <label>Order Number<br>
                    <input type="text" name="grloc_revocation_order_number" /></label>
                </p>
                <p>
                    <label>Date of Withdrawal *<br>
                    <input type="date" name="grloc_revocation_date" value="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>" required /></label>
                </p>
                <p>
                    <label>Digital Signature *<br>
                    <input type="text" name="grloc_revocation_signature" required /></label>
                </p>
                <p><button type="submit" name="grloc_submit_revocation" value="1" class="button">Submit Revocation</button></p>
            </form>
        </div>
        <?php
    }
}
