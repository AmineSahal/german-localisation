<?php
/**
 * WooCommerce Block Checkout integration.
 *
 * Registers checkout fields and checkbox validation for the block-based checkout.
 * Only loaded when Block Checkout classes are available.
 *
 * @package GermanLocalizations\Checkout
 */

namespace GermanLocalizations\Checkout;

defined( 'ABSPATH' ) || exit;

final class BlocksIntegration {

    public function __construct() {
        // Register with the Store API when available.
        add_action( 'woocommerce_blocks_loaded', [ $this, 'register_blocks_integration' ] );
    }

    /**
     * Register our integration once WC Blocks is fully loaded.
     */
    public function register_blocks_integration(): void {
        if ( ! class_exists( \Automattic\WooCommerce\StoreApi\StoreApi::class ) ) {
            return;
        }

        // Extend the checkout schema with checkbox data.
        $this->register_checkout_data();

        // Register additional checkout fields (title field).
        $this->register_additional_fields();

        // Enqueue block-side scripts.
        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );
    }

    /**
     * Register checkbox data with the Store API via ExtendSchema.
     */
    private function register_checkout_data(): void {
        if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
            return;
        }

        woocommerce_store_api_register_endpoint_data( [
            'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
            'namespace'       => 'grloc',
            'data_callback'   => [ $this, 'get_checkout_data' ],
            'schema_callback' => [ $this, 'get_checkout_schema' ],
            'schema_type'     => ARRAY_A,
        ] );

        // Register update callback to receive checkbox values.
        woocommerce_store_api_register_update_callback( [
            'namespace' => 'grloc',
            'callback'  => [ $this, 'handle_checkout_update' ],
        ] );

        // Validate checkboxes in the Store API context.
        add_action(
            'woocommerce_store_api_checkout_update_order_from_request',
            [ $this, 'validate_store_api_checkboxes' ],
            10,
            2,
        );
    }

    /**
     * Provide checkbox data to the Store API response.
     *
     * @return array<string, mixed>
     */
    public function get_checkout_data(): array {
        $manager    = CheckboxManager::instance();
        $checkboxes = $manager->get_visible( 'checkout' );

        $data = [];
        foreach ( $checkboxes as $checkbox ) {
            $data[] = [
                'id'           => $checkbox->id,
                'name'         => $checkbox->name,
                'label'        => $checkbox->get_rendered_label(),
                'is_mandatory' => $checkbox->is_mandatory,
                'priority'     => $checkbox->priority,
            ];
        }

        return [
            'checkboxes'  => $data,
            'button_text' => (string) get_option( 'grloc_order_button_text', 'Zahlungspflichtig bestellen' ),
        ];
    }

    /**
     * Schema for the checkout data endpoint.
     *
     * @return array<string, array<string, mixed>>
     */
    public function get_checkout_schema(): array {
        return [
            'checkboxes' => [
                'description' => 'German compliance checkboxes.',
                'type'        => 'array',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
                'items'       => [
                    'type'       => 'object',
                    'properties' => [
                        'id'           => [ 'type' => 'string' ],
                        'name'         => [ 'type' => 'string' ],
                        'label'        => [ 'type' => 'string' ],
                        'is_mandatory' => [ 'type' => 'boolean' ],
                        'priority'     => [ 'type' => 'integer' ],
                    ],
                ],
            ],
            'button_text' => [
                'description' => 'Text for the order submit button.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
        ];
    }

    /**
     * Handle incoming checkbox data from the block checkout.
     *
     * @param array<string, mixed> $data Data from the client.
     */
    public function handle_checkout_update( array $data ): void {
        if ( ! isset( $data['grloc_checkboxes'] ) || ! is_array( $data['grloc_checkboxes'] ) ) {
            return;
        }

        // Store in session for later validation.
        if ( function_exists( 'WC' ) && WC()->session ) {
            WC()->session->set( 'grloc_block_checkboxes', $data['grloc_checkboxes'] );
        }
    }

    /**
     * Validate checkboxes when order is placed via the Store API.
     *
     * @param \WC_Order               $order
     * @param \WP_REST_Request        $request
     */
    public function validate_store_api_checkboxes( \WC_Order $order, \WP_REST_Request $request ): void {
        $extensions = $request->get_param( 'extensions' );
        $grloc_data = $extensions['grloc'] ?? [];
        $checked_ids = (array) ( $grloc_data['checked_checkboxes'] ?? [] );

        $manager    = CheckboxManager::instance();
        $checkboxes = $manager->get_visible( 'checkout' );
        $agreed     = [];

        foreach ( $checkboxes as $checkbox ) {
            $is_checked = in_array( $checkbox->id, $checked_ids, true );
            $result     = $checkbox->validate( $is_checked );

            if ( is_wp_error( $result ) ) {
                throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                    'grloc_checkbox_' . $checkbox->id,
                    $result->get_error_message(),
                    400,
                );
            }

            if ( $is_checked ) {
                $agreed[] = $checkbox->id;
            }
        }

        if ( $agreed ) {
            $order->update_meta_data( '_grloc_agreed_checkboxes', $agreed );
            $order->update_meta_data( '_grloc_agreed_checkboxes_date', current_time( 'mysql' ) );
        }
    }

    /**
     * Register additional checkout fields for the block checkout (e.g., title).
     */
    private function register_additional_fields(): void {
        if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
            return;
        }

        if ( ! get_option( 'grloc_enable_title_field', false ) ) {
            return;
        }

        woocommerce_register_additional_checkout_field( [
            'id'            => 'grloc/billing_title',
            'label'         => 'Title',
            'location'      => 'address',
            'type'          => 'select',
            'options'       => [
                [ 'value' => '',     'label' => 'Please select...' ],
                [ 'value' => 'Herr', 'label' => 'Herr' ],
                [ 'value' => 'Frau', 'label' => 'Frau' ],
            ],
            'required'      => false,
        ] );
    }

    /**
     * Enqueue editor assets for the Block Checkout integration.
     */
    public function enqueue_editor_assets(): void {
        $asset_file = GRLOC_PATH . 'assets/js/blocks/checkout.asset.php';

        if ( ! file_exists( $asset_file ) ) {
            return;
        }

        $asset = require $asset_file;

        wp_enqueue_script(
            'grloc-blocks-checkout',
            GRLOC_URL . 'assets/js/blocks/checkout.js',
            $asset['dependencies'] ?? [],
            $asset['version'] ?? GRLOC_VERSION,
            true,
        );
    }
}
