<?php
/**
 * Custom checkout fields for German compliance.
 *
 * Adds a title/salutation field (Herr/Frau) to the checkout billing form.
 *
 * @package GermanLocalizations\Checkout
 */

namespace GermanLocalizations\Checkout;

defined( 'ABSPATH' ) || exit;

final class CustomFields {

    public function __construct() {
        if ( ! $this->is_title_field_enabled() ) {
            return;
        }

        // Add billing_title to checkout fields.
        add_filter( 'woocommerce_billing_fields', [ $this, 'add_title_field' ] );

        // Save to order meta.
        add_action( 'woocommerce_checkout_create_order', [ $this, 'save_title_to_order' ], 10, 2 );

        // Save to user meta.
        add_action( 'woocommerce_checkout_update_customer', [ $this, 'save_title_to_customer' ], 10, 2 );

        // Display in admin order details.
        add_filter( 'woocommerce_admin_billing_fields', [ $this, 'add_admin_billing_field' ] );

        // Display in order emails.
        add_filter( 'woocommerce_order_formatted_billing_address', [ $this, 'add_to_formatted_address' ], 10, 2 );
        add_filter( 'woocommerce_formatted_address_replacements', [ $this, 'format_address_replacements' ], 10, 2 );
        add_filter( 'woocommerce_localisation_address_formats', [ $this, 'modify_address_format' ] );
    }

    /**
     * Add title field as the first billing field.
     *
     * @param array<string, array<string, mixed>> $fields
     * @return array<string, array<string, mixed>>
     */
    public function add_title_field( array $fields ): array {
        $title_field = [
            'billing_title' => [
                'type'     => 'select',
                'label'    => 'Title',
                'required' => false,
                'class'    => [ 'form-row-wide', 'grloc-title-field' ],
                'options'  => [
                    ''     => 'Please select...',
                    'Herr' => 'Herr',
                    'Frau' => 'Frau',
                ],
                'priority' => 1,
            ],
        ];

        return $title_field + $fields;
    }

    /**
     * Save the title to order meta.
     */
    public function save_title_to_order( \WC_Order $order, array $data ): void {
        $title = sanitize_text_field( $_POST['billing_title'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification

        if ( '' !== $title ) {
            $order->update_meta_data( '_billing_title', $title );
        }
    }

    /**
     * Save the title to customer user meta.
     */
    public function save_title_to_customer( \WC_Customer $customer, array $data ): void {
        $title = sanitize_text_field( $_POST['billing_title'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification

        if ( '' !== $title ) {
            $customer->update_meta_data( 'billing_title', $title );
        }
    }

    /**
     * Add title to admin order billing fields.
     *
     * @param array<string, array<string, mixed>> $fields
     * @return array<string, array<string, mixed>>
     */
    public function add_admin_billing_field( array $fields ): array {
        $title_field = [
            'title' => [
                'label'   => 'Title',
                'show'    => true,
                'wrapper_class' => 'form-field-wide',
            ],
        ];

        return $title_field + $fields;
    }

    /**
     * Add title to the formatted billing address array.
     *
     * @param array<string, string> $address
     * @param \WC_Order             $order
     * @return array<string, string>
     */
    public function add_to_formatted_address( array $address, \WC_Order $order ): array {
        $address['title'] = $order->get_meta( '_billing_title' ) ?: '';
        return $address;
    }

    /**
     * Replace {title} placeholder in formatted address.
     *
     * @param array<string, string> $replacements
     * @param array<string, string> $args
     * @return array<string, string>
     */
    public function format_address_replacements( array $replacements, array $args ): array {
        $replacements['{title}'] = $args['title'] ?? '';
        return $replacements;
    }

    /**
     * Prepend {title} to the DE address format.
     *
     * @param array<string, string> $formats
     * @return array<string, string>
     */
    public function modify_address_format( array $formats ): array {
        if ( isset( $formats['DE'] ) ) {
            $formats['DE'] = "{title}\n" . $formats['DE'];
        } else {
            $formats['DE'] = "{title}\n{name}\n{company}\n{address_1}\n{address_2}\n{postcode} {city}\n{country}";
        }

        return $formats;
    }

    private function is_title_field_enabled(): bool {
        return (bool) get_option( 'grloc_enable_title_field', false );
    }
}
