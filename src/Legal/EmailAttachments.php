<?php
/**
 * Legal page content attachments for WooCommerce emails.
 *
 * Appends legal page content (Terms, Revocation, Privacy, etc.) to
 * WooCommerce transactional emails based on a configurable matrix.
 *
 * @package GermanLocalizations\Legal
 */

namespace GermanLocalizations\Legal;

defined( 'ABSPATH' ) || exit;

final class EmailAttachments {

    /** @var string[] Supported WooCommerce email IDs. */
    private const SUPPORTED_EMAILS = [
        'new_order',
        'cancelled_order',
        'customer_processing_order',
        'customer_completed_order',
        'customer_refunded_order',
        'customer_on_hold_order',
        'customer_invoice',
        'customer_note',
    ];

    /** @var array<string, array<string, bool>>|null Cached attachment matrix. */
    private ?array $matrix = null;

    public function __construct() {
        add_action( 'woocommerce_email_footer', [ $this, 'append_legal_content' ], 5 );

        // Provide the default matrix on option registration.
        add_filter( 'default_option_grloc_email_legal_matrix', [ $this, 'get_default_matrix' ] );
    }

    /**
     * Append legal page content after the email footer.
     *
     * WooCommerce passes the current email object (or null) to this hook indirectly
     * via the $email property. We use the current filter's second argument when available.
     *
     * @param \WC_Email|mixed $email The email object.
     */
    public function append_legal_content( mixed $email = null ): void {
        // Determine the email ID.
        $email_id = '';

        if ( $email instanceof \WC_Email ) {
            $email_id = $email->id;
        }

        if ( '' === $email_id ) {
            return;
        }

        $matrix   = $this->get_matrix();
        $page_keys = $matrix[ $email_id ] ?? [];

        if ( ! $page_keys ) {
            return;
        }

        $pages = new Pages();

        foreach ( $page_keys as $page_key => $enabled ) {
            if ( ! $enabled ) {
                continue;
            }

            $content = $pages->get_content( $page_key );

            if ( '' === $content ) {
                continue;
            }

            $definition = Pages::get_definition( $page_key );
            $title      = $definition ? $definition['title'] : ucfirst( str_replace( '_', ' ', $page_key ) );

            echo '<div class="grloc-email-legal-attachment grloc-email-legal-attachment--' . esc_attr( $page_key ) . '">';
            echo '<h2 style="margin-top:30px;font-size:18px;color:#7f54b3;">' . esc_html( $title ) . '</h2>';
            echo wp_kses_post( $content );
            echo '</div>';
        }
    }

    /**
     * Get the attachment matrix from options.
     *
     * @return array<string, array<string, bool>>
     */
    public function get_matrix(): array {
        if ( null !== $this->matrix ) {
            return $this->matrix;
        }

        $stored = get_option( 'grloc_email_legal_matrix', [] );

        if ( ! is_array( $stored ) ) {
            $stored = [];
        }

        $this->matrix = $stored;
        return $this->matrix;
    }

    /**
     * Update the attachment matrix.
     *
     * @param array<string, array<string, bool>> $matrix
     */
    public function set_matrix( array $matrix ): bool {
        $this->matrix = $matrix;
        return update_option( 'grloc_email_legal_matrix', $matrix );
    }

    /**
     * Return the default matrix: customer-facing emails get terms, revocation, privacy.
     *
     * @return array<string, array<string, bool>>
     */
    public function get_default_matrix(): array {
        $customer_emails = [
            'customer_processing_order',
            'customer_completed_order',
            'customer_on_hold_order',
            'customer_invoice',
        ];

        $matrix = [];

        foreach ( self::SUPPORTED_EMAILS as $email_id ) {
            $is_customer = in_array( $email_id, $customer_emails, true );

            $matrix[ $email_id ] = [
                'terms'           => $is_customer,
                'revocation'      => $is_customer,
                'privacy'         => $is_customer,
                'imprint'         => false,
                'shipping_costs'  => false,
                'payment_methods' => false,
            ];
        }

        return $matrix;
    }

    /**
     * Get all supported email IDs.
     *
     * @return string[]
     */
    public static function get_supported_emails(): array {
        return self::SUPPORTED_EMAILS;
    }

    /**
     * Get human-readable labels for email IDs.
     *
     * @return array<string, string>
     */
    public static function get_email_labels(): array {
        return [
            'new_order'                  => 'New Order (Admin)',
            'cancelled_order'            => 'Cancelled Order (Admin)',
            'customer_processing_order'  => 'Processing Order',
            'customer_completed_order'   => 'Completed Order',
            'customer_refunded_order'    => 'Refunded Order',
            'customer_on_hold_order'     => 'On-Hold Order',
            'customer_invoice'           => 'Customer Invoice / Order Details',
            'customer_note'              => 'Customer Note',
        ];
    }
}
