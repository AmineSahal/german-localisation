<?php
/**
 * WooCommerce Block Checkout Store API extension.
 *
 * Extends the Store API with German compliance data for the block-based
 * checkout: legal checkboxes, unit prices, delivery times, and tax notices.
 *
 * Only loaded when the WooCommerce StoreApi classes are available.
 *
 * @package GermanLocalizations\API
 */

namespace GermanLocalizations\API;

use GermanLocalizations\Checkout\CheckboxManager;
use GermanLocalizations\Product\Factory;
use GermanLocalizations\Product\UnitPrice;
use GermanLocalizations\Product\DeliveryTime;

defined( 'ABSPATH' ) || exit;

final class StoreAPIExtension {

    private const NAMESPACE = 'grloc';

    /**
     * Register hooks. Only proceeds if the Store API is available.
     */
    public static function init(): void {
        if ( ! class_exists( \Automattic\WooCommerce\StoreApi\StoreApi::class ) ) {
            return;
        }

        add_action( 'woocommerce_blocks_loaded', [ self::class, 'register_extensions' ] );
    }

    /**
     * Register all Store API endpoint extensions.
     */
    public static function register_extensions(): void {
        if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
            return;
        }

        self::register_cart_item_extension();
        self::register_checkout_extension();
    }

    /* ------------------------------------------------------------------
     * Cart Item Extension
     * ----------------------------------------------------------------*/

    /**
     * Register cart item data extensions (unit price, delivery time, tax notices).
     */
    private static function register_cart_item_extension(): void {
        woocommerce_store_api_register_endpoint_data( [
            'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER,
            'namespace'       => self::NAMESPACE,
            'data_callback'   => [ self::class, 'get_cart_item_data' ],
            'schema_callback' => [ self::class, 'get_cart_item_schema' ],
            'schema_type'     => ARRAY_A,
        ] );
    }

    /**
     * Provide grloc data for each cart item.
     *
     * @return array<string, mixed>
     */
    public static function get_cart_item_data(): array {
        // This is called per cart item via the schema extension.
        // The product is injected by the Store API framework.
        // We return defaults here; the filter below enriches per item.
        return [
            'unit_price_html'        => '',
            'delivery_time_html'     => '',
            'delivery_time_text'     => '',
            'tax_notice'             => '',
            'deposit_amount'         => 0.0,
            'deposit_html'           => '',
            'is_differential_taxed'  => false,
            'is_service'             => false,
            'defect_description'     => '',
            'free_shipping'          => false,
        ];
    }

    /**
     * Schema for cart item extension data.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_cart_item_schema(): array {
        return [
            'unit_price_html' => [
                'description' => 'Formatted unit price HTML for PAngV compliance.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'delivery_time_html' => [
                'description' => 'Delivery time display HTML.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'delivery_time_text' => [
                'description' => 'Plain-text delivery time label.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'tax_notice' => [
                'description' => 'Tax display notice (e.g. "incl. VAT").',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'deposit_amount' => [
                'description' => 'Deposit amount in shop currency.',
                'type'        => 'number',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'deposit_html' => [
                'description' => 'Formatted deposit amount HTML.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'is_differential_taxed' => [
                'description' => 'Whether item is subject to differential taxation.',
                'type'        => 'boolean',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'is_service' => [
                'description' => 'Whether item is a service (affects delivery time display).',
                'type'        => 'boolean',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'defect_description' => [
                'description' => 'Defect description for used/defective items.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'free_shipping' => [
                'description' => 'Whether item qualifies for free shipping.',
                'type'        => 'boolean',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
        ];
    }

    /* ------------------------------------------------------------------
     * Checkout Extension
     * ----------------------------------------------------------------*/

    /**
     * Register checkout endpoint data (legal checkboxes and global notices).
     */
    private static function register_checkout_extension(): void {
        woocommerce_store_api_register_endpoint_data( [
            'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
            'namespace'       => self::NAMESPACE,
            'data_callback'   => [ self::class, 'get_checkout_data' ],
            'schema_callback' => [ self::class, 'get_checkout_schema' ],
            'schema_type'     => ARRAY_A,
        ] );

        // Register update callback for receiving checkbox state from the client.
        woocommerce_store_api_register_update_callback( [
            'namespace' => self::NAMESPACE,
            'callback'  => [ self::class, 'handle_checkout_update' ],
        ] );

        // Validate checkbox submissions on order placement.
        add_action(
            'woocommerce_store_api_checkout_update_order_from_request',
            [ self::class, 'validate_checkout_submission' ],
            10,
            2,
        );
    }

    /**
     * Provide checkout-level compliance data to the Store API.
     *
     * @return array<string, mixed>
     */
    public static function get_checkout_data(): array {
        $manager    = CheckboxManager::instance();
        $checkboxes = $manager->get_visible( 'checkout' );

        $checkbox_data = [];
        foreach ( $checkboxes as $checkbox ) {
            $checkbox_data[] = [
                'id'           => $checkbox->id,
                'name'         => $checkbox->name,
                'label'        => $checkbox->get_rendered_label(),
                'is_mandatory' => $checkbox->is_mandatory,
                'priority'     => $checkbox->priority,
            ];
        }

        $is_small_business = get_option( 'grloc_small_business_enabled', 'no' ) === 'yes'
                          || get_option( 'grloc_small_business', 'no' ) === 'yes';

        $tax_display = get_option( 'woocommerce_tax_display_shop' );
        $tax_notice  = match ( true ) {
            $is_small_business => (string) get_option(
                'grloc_small_business_notice',
                'VAT exempt pursuant to section 19 para. 1 UStG.'
            ),
            'incl' === $tax_display => 'incl. VAT',
            default                 => 'excl. VAT',
        };

        return [
            'checkboxes'           => $checkbox_data,
            'button_text'          => (string) get_option( 'grloc_order_button_text', 'Place binding order' ),
            'tax_notice'           => $tax_notice,
            'is_small_business'    => $is_small_business,
            'shipping_costs_text'  => (string) get_option( 'grloc_shipping_costs_text', 'plus shipping costs' ),
            'free_shipping_text'   => (string) get_option( 'grloc_free_shipping_text', 'Free shipping' ),
        ];
    }

    /**
     * Schema for checkout extension data.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_checkout_schema(): array {
        return [
            'checkboxes' => [
                'description' => 'German compliance checkboxes for checkout.',
                'type'        => 'array',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
                'items'       => [
                    'type'       => 'object',
                    'properties' => [
                        'id'           => [ 'type' => 'string', 'description' => 'Checkbox identifier.' ],
                        'name'         => [ 'type' => 'string', 'description' => 'Checkbox display name.' ],
                        'label'        => [ 'type' => 'string', 'description' => 'Rendered label HTML with links.' ],
                        'is_mandatory' => [ 'type' => 'boolean', 'description' => 'Whether checkbox must be checked.' ],
                        'priority'     => [ 'type' => 'integer', 'description' => 'Sort order priority.' ],
                    ],
                ],
            ],
            'button_text' => [
                'description' => 'Order submit button text.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'tax_notice' => [
                'description' => 'Global tax display notice text.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'is_small_business' => [
                'description' => 'Whether shop operates under small business regulation.',
                'type'        => 'boolean',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'shipping_costs_text' => [
                'description' => 'Shipping costs link text.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'free_shipping_text' => [
                'description' => 'Free shipping notice text.',
                'type'        => 'string',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'checked_checkboxes' => [
                'description' => 'Checkbox IDs that the customer has checked (submitted from client).',
                'type'        => 'array',
                'context'     => [ 'edit' ],
                'items'       => [ 'type' => 'string' ],
            ],
        ];
    }

    /**
     * Handle incoming update callback from the block checkout client.
     *
     * @param array<string, mixed> $data Data payload from client.
     */
    public static function handle_checkout_update( array $data ): void {
        if ( ! isset( $data['grloc_checkboxes'] ) || ! is_array( $data['grloc_checkboxes'] ) ) {
            return;
        }

        // Store in WC session for later validation during order placement.
        if ( function_exists( 'WC' ) && WC()->session ) {
            WC()->session->set( 'grloc_block_checkboxes', array_map( 'sanitize_key', $data['grloc_checkboxes'] ) );
        }
    }

    /**
     * Validate checkbox data when order is placed via the Store API.
     *
     * @param \WC_Order        $order   The order being created.
     * @param \WP_REST_Request $request The Store API request.
     *
     * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException On validation failure.
     */
    public static function validate_checkout_submission( \WC_Order $order, \WP_REST_Request $request ): void {
        $extensions  = $request->get_param( 'extensions' );
        $grloc_data  = $extensions[ self::NAMESPACE ] ?? [];
        $checked_ids = array_map( 'sanitize_key', (array) ( $grloc_data['checked_checkboxes'] ?? [] ) );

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

        // Persist agreement records.
        if ( $agreed ) {
            $order->update_meta_data( '_grloc_agreed_checkboxes', $agreed );
            $order->update_meta_data( '_grloc_agreed_checkboxes_date', current_time( 'mysql' ) );
        }

        // Store packaging data snapshot.
        self::snapshot_packaging_data( $order );
    }

    /**
     * Snapshot packaging data from cart items onto the order.
     */
    private static function snapshot_packaging_data( \WC_Order $order ): void {
        $total_weight = 0.0;
        $materials    = [];

        foreach ( $order->get_items() as $item ) {
            $product = $item->get_product();
            if ( ! $product instanceof \WC_Product ) {
                continue;
            }

            $qty      = max( 1, $item->get_quantity() );
            $weight   = (float) $product->get_meta( '_grloc_packaging_weight_g', true );
            $material = (string) $product->get_meta( '_grloc_packaging_material', true );

            if ( $weight > 0.0 ) {
                $line_weight   = $weight * $qty;
                $total_weight += $line_weight;

                if ( '' !== $material ) {
                    $materials[ $material ] = ( $materials[ $material ] ?? 0.0 ) + $line_weight;
                }
            }
        }

        if ( $total_weight > 0.0 ) {
            $order->update_meta_data( '_grloc_packaging_data', [
                'total_weight_g' => $total_weight,
                'materials'      => $materials,
            ] );
        }
    }

    /**
     * Enrich a single cart item response with grloc product data.
     *
     * Called by the Store API cart item schema extension framework.
     * This method can be hooked to provide per-item data.
     *
     * @param \WC_Product $product The cart item product.
     * @return array<string, mixed>
     */
    public static function enrich_cart_item( \WC_Product $product ): array {
        $decorator = Factory::create( $product );

        // Unit price.
        $unit_price_html = UnitPrice::get_unit_price_html( $decorator );

        // Delivery time.
        $delivery_time_html = '';
        $delivery_time_text = '';
        if ( ! $product->is_virtual() && ! $product->is_downloadable() ) {
            $term = DeliveryTime::get_delivery_time( $product );
            if ( $term instanceof \WP_Term ) {
                $delivery_time_text = $term->name;
                $delivery_time_html = sprintf(
                    '<span class="grloc-delivery-time">Delivery time: %s</span>',
                    esc_html( $term->name )
                );
            }
        }

        // Tax notice.
        $is_small_business = get_option( 'grloc_small_business_enabled', 'no' ) === 'yes'
                          || get_option( 'grloc_small_business', 'no' ) === 'yes';
        $tax_display = get_option( 'woocommerce_tax_display_shop' );

        $tax_notice = match ( true ) {
            $is_small_business              => '',
            $decorator->get_differential_taxation() => 'Differential taxation per section 25a UStG. VAT is included and cannot be shown separately.',
            'incl' === $tax_display         => 'incl. VAT',
            default                         => 'excl. VAT',
        };

        // Deposit.
        $deposit_amount = $decorator->get_deposit_amount();
        $deposit_html   = $deposit_amount > 0.0
            ? sprintf( 'plus %s deposit', wp_strip_all_tags( wc_price( $deposit_amount ) ) )
            : '';

        return [
            'unit_price_html'       => $unit_price_html,
            'delivery_time_html'    => $delivery_time_html,
            'delivery_time_text'    => $delivery_time_text,
            'tax_notice'            => $tax_notice,
            'deposit_amount'        => $deposit_amount,
            'deposit_html'          => $deposit_html,
            'is_differential_taxed' => $decorator->get_differential_taxation(),
            'is_service'            => $decorator->get_is_service(),
            'defect_description'    => $decorator->get_defect_description(),
            'free_shipping'         => $decorator->get_free_shipping(),
        ];
    }
}
