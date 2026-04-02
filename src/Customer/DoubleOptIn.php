<?php
/**
 * Double Opt-In for customer registration.
 *
 * Requires email verification before accounts become active.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Customer;

defined( 'ABSPATH' ) || exit;

final class DoubleOptIn {

    private const META_ACTIVE = '_grloc_account_active';
    private const META_HASH   = '_grloc_activation_hash';
    private const OPTION_ENABLED = 'grloc_doi_enabled';
    private const OPTION_BLOCK_CHECKOUT = 'grloc_doi_block_checkout';

    private static ?self $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        if ( ! $this->is_enabled() ) {
            return;
        }

        // Set new customers as inactive after registration.
        add_action( 'woocommerce_created_customer', [ $this, 'on_customer_created' ], 10, 3 );

        // Block login for inactive accounts.
        add_filter( 'authenticate', [ $this, 'check_activation_on_login' ], 30, 3 );

        // Handle activation URL.
        add_action( 'init', [ $this, 'handle_activation_request' ] );

        // Optionally block checkout for unactivated accounts.
        if ( get_option( self::OPTION_BLOCK_CHECKOUT, false ) ) {
            add_action( 'woocommerce_check_cart_items', [ $this, 'block_checkout_for_inactive' ] );
        }

        // Add resend activation link to login form.
        add_action( 'woocommerce_login_form_end', [ $this, 'render_resend_link' ] );

        // Handle resend activation email request.
        add_action( 'init', [ $this, 'handle_resend_request' ] );

        // Display success message after activation.
        add_action( 'woocommerce_before_customer_login_form', [ $this, 'display_activation_messages' ] );
    }

    /**
     * Check if Double Opt-In is enabled.
     */
    public function is_enabled(): bool {
        return (bool) get_option( self::OPTION_ENABLED, false );
    }

    /**
     * Handle new customer registration.
     *
     * @param int   $customer_id   New customer user ID.
     * @param array $new_customer_data Customer data.
     * @param bool  $password_generated Whether password was auto-generated.
     */
    public function on_customer_created( int $customer_id, array $new_customer_data, bool $password_generated ): void {
        // Generate activation token.
        $token = wp_generate_password( 32, false );
        $hash  = wp_hash( $token );

        // Store activation data.
        update_user_meta( $customer_id, self::META_ACTIVE, '0' );
        update_user_meta( $customer_id, self::META_HASH, $hash );

        // Build activation URL.
        $activation_url = $this->build_activation_url( $customer_id, $token );

        // Send activation email.
        $this->send_activation_email( $customer_id, $activation_url );
    }

    /**
     * Block login for inactive accounts.
     *
     * @param \WP_User|\WP_Error|null $user
     */
    public function check_activation_on_login( \WP_User|\WP_Error|null $user, string $username, string $password ): \WP_User|\WP_Error|null {
        if ( $user instanceof \WP_Error ) {
            return $user;
        }

        if ( ! $user instanceof \WP_User ) {
            return $user;
        }

        // Only check customer role.
        if ( ! in_array( 'customer', $user->roles, true ) ) {
            return $user;
        }

        $is_active = get_user_meta( $user->ID, self::META_ACTIVE, true );

        // If meta does not exist, account was created before DOI was enabled.
        if ( $is_active === '' ) {
            return $user;
        }

        if ( $is_active === '0' ) {
            return new \WP_Error(
                'account_not_activated',
                'Your account has not been activated yet. Please check your email for the activation link. '
                . '<a href="' . esc_url( $this->build_resend_url( $user->user_login ) ) . '">Resend activation email</a>'
            );
        }

        return $user;
    }

    /**
     * Handle activation URL requests.
     */
    public function handle_activation_request(): void {
        if ( ! isset( $_GET['grloc_activate'], $_GET['user'] ) ) {
            return;
        }

        $token   = sanitize_text_field( wp_unslash( $_GET['grloc_activate'] ) );
        $user_id = absint( $_GET['user'] );

        if ( ! $token || ! $user_id ) {
            $this->redirect_with_message( 'invalid_activation', 'error' );
            return;
        }

        $stored_hash = get_user_meta( $user_id, self::META_HASH, true );

        if ( ! $stored_hash ) {
            $this->redirect_with_message( 'already_activated', 'notice' );
            return;
        }

        // Verify the token against the stored hash.
        if ( ! hash_equals( $stored_hash, wp_hash( $token ) ) ) {
            $this->redirect_with_message( 'invalid_activation', 'error' );
            return;
        }

        // Activate the account.
        update_user_meta( $user_id, self::META_ACTIVE, '1' );
        delete_user_meta( $user_id, self::META_HASH );

        $this->redirect_with_message( 'activation_success', 'success' );
    }

    /**
     * Block checkout for inactive accounts.
     */
    public function block_checkout_for_inactive(): void {
        if ( ! is_user_logged_in() ) {
            return;
        }

        $is_active = get_user_meta( get_current_user_id(), self::META_ACTIVE, true );

        if ( $is_active === '0' ) {
            wc_add_notice(
                'Your account has not been activated yet. Please check your email for the activation link before placing an order.',
                'error'
            );
        }
    }

    /**
     * Render resend activation email link on the login form.
     */
    public function render_resend_link(): void {
        echo '<p class="grloc-resend-activation" style="margin-top:0.5em;font-size:0.9em;">';
        echo 'Did not receive your activation email? ';
        echo '<a href="#" id="grloc-resend-activation-trigger">Resend activation email</a>';
        echo '</p>';

        // Inline script for resend form.
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var trigger = document.getElementById('grloc-resend-activation-trigger');
            if (!trigger) return;
            trigger.addEventListener('click', function(e) {
                e.preventDefault();
                var email = prompt('Please enter your email address:');
                if (email) {
                    window.location.href = '<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>'
                        + '?grloc_resend_activation=' + encodeURIComponent(email)
                        + '&_wpnonce=<?php echo wp_create_nonce( 'grloc_resend_activation' ); ?>';
                }
            });
        });
        </script>
        <?php
    }

    /**
     * Handle resend activation email request.
     */
    public function handle_resend_request(): void {
        if ( ! isset( $_GET['grloc_resend_activation'], $_GET['_wpnonce'] ) ) {
            return;
        }

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'grloc_resend_activation' ) ) {
            return;
        }

        $email = sanitize_email( wp_unslash( $_GET['grloc_resend_activation'] ) );
        $user  = get_user_by( 'email', $email );

        if ( ! $user ) {
            // Do not reveal whether the email exists (security).
            $this->redirect_with_message( 'resend_sent', 'success' );
            return;
        }

        $is_active = get_user_meta( $user->ID, self::META_ACTIVE, true );

        if ( $is_active !== '0' ) {
            $this->redirect_with_message( 'already_activated', 'notice' );
            return;
        }

        // Generate new token.
        $token = wp_generate_password( 32, false );
        $hash  = wp_hash( $token );
        update_user_meta( $user->ID, self::META_HASH, $hash );

        $activation_url = $this->build_activation_url( $user->ID, $token );
        $this->send_activation_email( $user->ID, $activation_url );

        $this->redirect_with_message( 'resend_sent', 'success' );
    }

    /**
     * Display activation-related messages on the login form.
     */
    public function display_activation_messages(): void {
        if ( ! isset( $_GET['grloc_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }

        $message = sanitize_text_field( wp_unslash( $_GET['grloc_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification

        $messages = [
            'activation_success'  => [ 'Your account has been successfully activated. You can now log in.', 'success' ],
            'invalid_activation'  => [ 'The activation link is invalid or has expired.', 'error' ],
            'already_activated'   => [ 'This account has already been activated.', 'notice' ],
            'resend_sent'         => [ 'If an account exists with that email address, a new activation email has been sent.', 'success' ],
        ];

        if ( isset( $messages[ $message ] ) ) {
            [ $text, $type ] = $messages[ $message ];
            wc_add_notice( $text, $type );
        }
    }

    /**
     * Build activation URL.
     */
    private function build_activation_url( int $user_id, string $token ): string {
        return add_query_arg(
            [
                'grloc_activate' => $token,
                'user'           => $user_id,
            ],
            home_url( '/' )
        );
    }

    /**
     * Build resend URL.
     */
    private function build_resend_url( string $login ): string {
        $user = get_user_by( 'login', $login );

        return add_query_arg(
            [
                'grloc_resend_activation' => $user ? $user->user_email : '',
                '_wpnonce'                => wp_create_nonce( 'grloc_resend_activation' ),
            ],
            wc_get_page_permalink( 'myaccount' )
        );
    }

    /**
     * Send the activation email via WooCommerce email system.
     */
    private function send_activation_email( int $user_id, string $activation_url ): void {
        $mailer = WC()->mailer();
        $emails = $mailer->get_emails();

        if ( isset( $emails['grloc_customer_activation'] ) && $emails['grloc_customer_activation'] instanceof ActivationEmail ) {
            $emails['grloc_customer_activation']->trigger( $user_id, $activation_url );
        }
    }

    /**
     * Redirect to my-account with a message parameter.
     */
    private function redirect_with_message( string $message_key, string $type ): void {
        $url = add_query_arg( 'grloc_msg', $message_key, wc_get_page_permalink( 'myaccount' ) );
        wp_safe_redirect( $url );
        exit;
    }
}
