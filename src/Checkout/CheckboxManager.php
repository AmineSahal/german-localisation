<?php
/**
 * Manages all checkout checkboxes (registration, rendering, validation, persistence).
 *
 * @package GermanLocalizations\Checkout
 */

namespace GermanLocalizations\Checkout;

defined( 'ABSPATH' ) || exit;

final class CheckboxManager {

    private static ?self $instance = null;

    /** @var array<string, Checkbox> */
    private array $checkboxes = [];

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    /**
     * Boot all hooks. Called once from Controller.
     */
    public function init(): void {
        $this->register_builtin_checkboxes();
        $this->register_custom_checkboxes();

        // Classic checkout rendering.
        add_action( 'woocommerce_review_order_before_submit', [ $this, 'render_checkboxes' ], 10 );

        // Validation.
        add_action( 'woocommerce_checkout_process', [ $this, 'validate_checkboxes' ] );

        // Persist to order meta.
        add_action( 'woocommerce_checkout_create_order', [ $this, 'save_to_order' ], 10, 2 );

        // AJAX fragment refresh.
        add_filter( 'woocommerce_update_order_review_fragments', [ $this, 'add_checkbox_fragment' ] );

        // Admin AJAX for checkbox CRUD.
        add_action( 'wp_ajax_grloc_save_checkbox', [ $this, 'ajax_save_checkbox' ] );
        add_action( 'wp_ajax_grloc_delete_checkbox', [ $this, 'ajax_delete_checkbox' ] );
        add_action( 'wp_ajax_grloc_get_checkboxes', [ $this, 'ajax_get_checkboxes' ] );
    }

    /**
     * Register a checkbox instance.
     */
    public function register( Checkbox $checkbox ): void {
        $this->checkboxes[ $checkbox->id ] = $checkbox;
    }

    /**
     * Retrieve a single checkbox by ID.
     */
    public function get( string $id ): ?Checkbox {
        return $this->checkboxes[ $id ] ?? null;
    }

    /**
     * Get all registered checkboxes.
     *
     * @return array<string, Checkbox>
     */
    public function get_all(): array {
        return $this->checkboxes;
    }

    /**
     * Get checkboxes visible for the given location and context, sorted by priority.
     *
     * @param string               $location 'checkout', 'pay-for-order', 'registration'
     * @param array<string, mixed> $context  Additional context (payment_method, product_types, category_ids).
     * @return Checkbox[]
     */
    public function get_visible( string $location, array $context = [] ): array {
        $context['location'] = $location;

        if ( ! isset( $context['payment_method'] ) && function_exists( 'WC' ) ) {
            $context['payment_method'] = WC()->session?->get( 'chosen_payment_method', '' ) ?? '';
        }

        if ( ! isset( $context['product_types'] ) && function_exists( 'WC' ) && WC()->cart ) {
            $types      = [];
            $categories = [];
            foreach ( WC()->cart->get_cart() as $item ) {
                $product = $item['data'] ?? null;
                if ( $product instanceof \WC_Product ) {
                    $types[] = $product->get_type();
                    $categories = array_merge( $categories, $product->get_category_ids() );
                }
            }
            $context['product_types'] = array_unique( $types );
            $context['category_ids']  = array_unique( $categories );
        }

        $visible = array_filter(
            $this->checkboxes,
            static fn( Checkbox $cb ) => $cb->is_visible( $context ),
        );

        uasort( $visible, static fn( Checkbox $a, Checkbox $b ) => $a->priority <=> $b->priority );

        return $visible;
    }

    /**
     * Render checkboxes in the classic checkout.
     */
    public function render_checkboxes(): void {
        $checkboxes = $this->get_visible( 'checkout' );

        if ( ! $checkboxes ) {
            return;
        }

        echo '<div id="grloc-checkout-checkboxes" class="grloc-checkout-checkboxes">';

        foreach ( $checkboxes as $checkbox ) {
            $field_name  = 'grloc_checkbox_' . esc_attr( $checkbox->id );
            $is_checked  = isset( $_POST[ $field_name ] ); // phpcs:ignore WordPress.Security.NonceVerification
            $required    = $checkbox->is_mandatory ? ' <abbr class="required" title="required">*</abbr>' : '';

            printf(
                '<p class="form-row grloc-checkbox grloc-checkbox--%s">'
                . '<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">'
                . '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" '
                . 'name="%s" id="%s" value="1"%s /> '
                . '<span class="woocommerce-terms-and-conditions-checkbox-text">%s%s</span>'
                . '</label></p>',
                esc_attr( $checkbox->id ),
                esc_attr( $field_name ),
                esc_attr( $field_name ),
                $is_checked ? ' checked="checked"' : '',
                wp_kses_post( $checkbox->get_rendered_label() ),
                $required,
            );
        }

        echo '</div>';
    }

    /**
     * Validate all mandatory checkboxes during checkout processing.
     */
    public function validate_checkboxes(): void {
        $checkboxes = $this->get_visible( 'checkout' );

        foreach ( $checkboxes as $checkbox ) {
            $field_name = 'grloc_checkbox_' . $checkbox->id;
            $checked    = ! empty( $_POST[ $field_name ] ); // phpcs:ignore WordPress.Security.NonceVerification
            $result     = $checkbox->validate( $checked );

            if ( is_wp_error( $result ) ) {
                wc_add_notice( $result->get_error_message(), 'error' );
            }
        }
    }

    /**
     * Save checked checkboxes as order meta.
     *
     * @param \WC_Order             $order
     * @param array<string, mixed>  $data  Posted checkout data.
     */
    public function save_to_order( \WC_Order $order, array $data ): void {
        $checkboxes = $this->get_visible( 'checkout' );
        $agreed     = [];

        foreach ( $checkboxes as $checkbox ) {
            $field_name = 'grloc_checkbox_' . $checkbox->id;
            if ( ! empty( $_POST[ $field_name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
                $agreed[] = $checkbox->id;
            }
        }

        if ( $agreed ) {
            $order->update_meta_data( '_grloc_agreed_checkboxes', $agreed );
            $order->update_meta_data( '_grloc_agreed_checkboxes_date', current_time( 'mysql' ) );
        }
    }

    /**
     * Provide checkbox HTML as an AJAX fragment so it refreshes with payment method changes.
     *
     * @param array<string, string> $fragments
     * @return array<string, string>
     */
    public function add_checkbox_fragment( array $fragments ): array {
        ob_start();
        $this->render_checkboxes();
        $html = ob_get_clean();

        if ( $html ) {
            $fragments['div.grloc-checkout-checkboxes'] = $html;
        }

        return $fragments;
    }

    /* ------------------------------------------------------------------
     * Admin AJAX handlers for checkbox CRUD
     * ----------------------------------------------------------------*/

    /**
     * Save (create or update) a custom checkbox.
     */
    public function ajax_save_checkbox(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Insufficient permissions.' ], 403 );
        }

        $data = [
            'id'                         => sanitize_key( $_POST['id'] ?? '' ),
            'name'                       => sanitize_text_field( $_POST['name'] ?? '' ),
            'label'                      => wp_kses_post( $_POST['label'] ?? '' ),
            'error_message'              => sanitize_text_field( $_POST['error_message'] ?? '' ),
            'is_mandatory'               => ! empty( $_POST['is_mandatory'] ),
            'is_enabled'                 => ! empty( $_POST['is_enabled'] ),
            'locations'                  => array_map( 'sanitize_key', (array) ( $_POST['locations'] ?? [ 'checkout' ] ) ),
            'product_type_conditions'    => array_map( 'sanitize_key', (array) ( $_POST['product_type_conditions'] ?? [] ) ),
            'payment_method_conditions'  => array_map( 'sanitize_key', (array) ( $_POST['payment_method_conditions'] ?? [] ) ),
            'category_conditions'        => array_map( 'absint', (array) ( $_POST['category_conditions'] ?? [] ) ),
            'priority'                   => absint( $_POST['priority'] ?? 10 ),
        ];

        if ( '' === $data['id'] || '' === $data['name'] ) {
            wp_send_json_error( [ 'message' => 'ID and Name are required.' ], 400 );
        }

        $custom = get_option( 'grloc_custom_checkboxes', [] );
        $custom[ $data['id'] ] = $data;
        update_option( 'grloc_custom_checkboxes', $custom );

        wp_send_json_success( [ 'checkbox' => $data ] );
    }

    /**
     * Delete a custom checkbox.
     */
    public function ajax_delete_checkbox(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Insufficient permissions.' ], 403 );
        }

        $id = sanitize_key( $_POST['id'] ?? '' );

        if ( '' === $id ) {
            wp_send_json_error( [ 'message' => 'Checkbox ID is required.' ], 400 );
        }

        $custom = get_option( 'grloc_custom_checkboxes', [] );
        unset( $custom[ $id ] );
        update_option( 'grloc_custom_checkboxes', $custom );

        wp_send_json_success();
    }

    /**
     * Return all registered checkboxes as JSON.
     */
    public function ajax_get_checkboxes(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Insufficient permissions.' ], 403 );
        }

        $list = array_map(
            static fn( Checkbox $cb ) => $cb->to_array(),
            $this->checkboxes,
        );

        wp_send_json_success( [ 'checkboxes' => $list ] );
    }

    /* ------------------------------------------------------------------
     * Built-in checkbox registration
     * ----------------------------------------------------------------*/

    private function register_builtin_checkboxes(): void {
        $defaults = [
            'terms' => [
                'name'          => 'Terms and Conditions',
                'label'         => 'I have read and accept the {link url="{terms_url}"}terms and conditions{/link}.',
                'error_message' => 'Please accept the terms and conditions to place your order.',
                'is_mandatory'  => true,
                'is_enabled'    => (bool) get_option( 'grloc_checkout_checkbox_terms', true ),
                'locations'     => [ 'checkout', 'pay-for-order' ],
                'priority'      => 1,
            ],
            'revocation' => [
                'name'          => 'Revocation Policy',
                'label'         => 'I have read the {link url="{revocation_url}"}revocation policy{/link}.',
                'error_message' => 'Please acknowledge the revocation policy.',
                'is_mandatory'  => true,
                'is_enabled'    => (bool) get_option( 'grloc_checkout_checkbox_revocation', true ),
                'locations'     => [ 'checkout', 'pay-for-order' ],
                'priority'      => 2,
            ],
            'privacy' => [
                'name'          => 'Privacy Policy',
                'label'         => 'I have read and accept the {link url="{privacy_url}"}privacy policy{/link}.',
                'error_message' => 'Please accept the privacy policy.',
                'is_mandatory'  => true,
                'is_enabled'    => (bool) get_option( 'grloc_checkout_checkbox_privacy', true ),
                'locations'     => [ 'checkout', 'pay-for-order', 'registration' ],
                'priority'      => 3,
            ],
            'age_verification' => [
                'name'          => 'Age Verification',
                'label'         => 'I confirm that I am at least 18 years old.',
                'error_message' => 'You must confirm that you are at least 18 years old.',
                'is_mandatory'  => true,
                'is_enabled'    => (bool) get_option( 'grloc_checkout_checkbox_age', false ),
                'locations'     => [ 'checkout' ],
                'priority'      => 4,
            ],
            'data_sharing' => [
                'name'          => 'Data Sharing',
                'label'         => 'I agree that my data may be shared with shipping and payment providers to process my order.',
                'error_message' => 'Please agree to the data sharing terms.',
                'is_mandatory'  => true,
                'is_enabled'    => (bool) get_option( 'grloc_checkout_checkbox_data_sharing', false ),
                'locations'     => [ 'checkout' ],
                'priority'      => 5,
            ],
            'newsletter' => [
                'name'          => 'Newsletter',
                'label'         => 'I would like to subscribe to the newsletter.',
                'error_message' => '',
                'is_mandatory'  => false,
                'is_enabled'    => (bool) get_option( 'grloc_checkout_checkbox_newsletter', false ),
                'locations'     => [ 'checkout', 'registration' ],
                'priority'      => 6,
            ],
        ];

        foreach ( $defaults as $id => $config ) {
            // Allow overriding built-in checkbox options.
            $saved = get_option( "grloc_checkbox_{$id}", [] );
            if ( is_array( $saved ) && $saved ) {
                $config = array_merge( $config, $saved );
            }

            $this->register( new Checkbox(
                id:            $id,
                name:          $config['name'],
                label:         $config['label'],
                error_message: $config['error_message'],
                is_mandatory:  $config['is_mandatory'],
                is_enabled:    $config['is_enabled'],
                locations:     $config['locations'],
                priority:      $config['priority'],
                product_type_conditions:   $config['product_type_conditions'] ?? [],
                payment_method_conditions: $config['payment_method_conditions'] ?? [],
                category_conditions:       $config['category_conditions'] ?? [],
            ) );
        }
    }

    /**
     * Load custom user-created checkboxes from options.
     */
    private function register_custom_checkboxes(): void {
        $custom = get_option( 'grloc_custom_checkboxes', [] );

        if ( ! is_array( $custom ) ) {
            return;
        }

        foreach ( $custom as $data ) {
            if ( ! is_array( $data ) || empty( $data['id'] ) ) {
                continue;
            }

            $this->register( Checkbox::from_array( $data ) );
        }
    }
}
