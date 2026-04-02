<?php
/**
 * Product editor compliance tab.
 *
 * Adds a "Compliance" tab to the WooCommerce product data meta box with
 * accordion sections for German legal fields. Supports simple and variable products.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Admin;

defined( 'ABSPATH' ) || exit;

final class ProductEditor {

    /** @var array<string,array{label:string,type:string,desc:string,options?:array}> All meta field definitions. */
    private array $fields;

    public function __construct() {
        $this->fields = $this->define_fields();

        // Product data tabs.
        add_filter( 'woocommerce_product_data_tabs', [ $this, 'add_tab' ] );
        add_action( 'woocommerce_product_data_panels', [ $this, 'render_panel' ] );

        // Save.
        add_action( 'woocommerce_process_product_meta', [ $this, 'save_fields' ] );

        // Variation support.
        add_action( 'woocommerce_product_after_variable_attributes', [ $this, 'render_variation_fields' ], 10, 3 );
        add_action( 'woocommerce_save_product_variation', [ $this, 'save_variation_fields' ], 10, 2 );
    }

    /* ------------------------------------------------------------------
     * Tab
     * ----------------------------------------------------------------*/

    public function add_tab( array $tabs ): array {
        $tabs['grloc_compliance'] = [
            'label'    => 'Compliance',
            'target'   => 'grloc_compliance_data',
            'class'    => [ 'show_if_simple', 'show_if_variable', 'show_if_external' ],
            'priority' => 80,
        ];
        return $tabs;
    }

    /* ------------------------------------------------------------------
     * Panel rendering
     * ----------------------------------------------------------------*/

    public function render_panel(): void {
        global $post;
        $product_id = $post->ID ?? 0;

        echo '<div id="grloc_compliance_data" class="panel woocommerce_options_panel">';
        echo '<div class="grloc-accordions">';

        $this->render_accordion( 'Price & Units', 'price_units', $product_id, [
            '_grloc_unit_price',
            '_grloc_unit_price_base',
            '_grloc_unit',
            '_grloc_price_label',
            '_grloc_sale_price_label',
            '_grloc_differential_tax',
        ] );

        $this->render_accordion( 'Delivery', 'delivery', $product_id, [
            '_grloc_delivery_time',
            '_grloc_delivery_time_backorder',
            '_grloc_free_shipping',
        ] );

        $this->render_accordion( 'Tax & Legal', 'tax_legal', $product_id, [
            '_grloc_tax_notice',
            '_grloc_minimum_age',
            '_grloc_cart_notice',
        ] );

        $this->render_accordion( 'Food', 'food', $product_id, [
            '_grloc_is_food',
            '_grloc_ingredients',
            '_grloc_nutrition_info',
            '_grloc_allergens',
            '_grloc_alcohol_content',
            '_grloc_net_fill_quantity',
            '_grloc_food_distributor',
            '_grloc_country_of_origin',
            '_grloc_drain_weight',
        ] );

        $this->render_accordion( 'GPSR', 'gpsr', $product_id, [
            '_grloc_gpsr_manufacturer',
            '_grloc_gpsr_eu_responsible',
            '_grloc_gpsr_safety_info',
        ] );

        $this->render_accordion( 'Packaging (EPR)', 'packaging', $product_id, [
            '_grloc_deposit_type',
            '_grloc_deposit_amount',
            '_grloc_packaging_weight',
            '_grloc_packaging_material',
        ] );

        echo '</div></div>';
    }

    /**
     * Render a single accordion section with its fields.
     *
     * @param string   $title      Section heading.
     * @param string   $slug       CSS class slug.
     * @param int      $product_id Product post ID.
     * @param string[] $field_keys Meta keys to render in this section.
     */
    private function render_accordion( string $title, string $slug, int $product_id, array $field_keys ): void {
        echo '<div class="grloc-accordion" data-section="' . esc_attr( $slug ) . '">';
        echo '<h4 class="grloc-accordion-toggle">' . esc_html( $title ) . '<span class="grloc-accordion-arrow dashicons dashicons-arrow-down-alt2"></span></h4>';
        echo '<div class="grloc-accordion-content options_group">';

        foreach ( $field_keys as $key ) {
            if ( ! isset( $this->fields[ $key ] ) ) {
                continue;
            }

            $field = $this->fields[ $key ];
            $value = get_post_meta( $product_id, $key, true );

            $this->render_field( $key, $field, $value );
        }

        echo '</div></div>';
    }

    /**
     * Render a single WooCommerce-style field.
     */
    private function render_field( string $key, array $field, mixed $value ): void {
        $common = [
            'id'          => $key,
            'label'       => $field['label'],
            'description' => $field['desc'],
            'desc_tip'    => true,
            'value'       => $value,
        ];

        match ( $field['type'] ) {
            'text'     => woocommerce_wp_text_input( $common ),
            'textarea' => woocommerce_wp_textarea_input( $common + [ 'rows' => 4 ] ),
            'checkbox' => woocommerce_wp_checkbox( array_merge( $common, [
                'cbvalue' => 'yes',
                'value'   => $value ?: 'no',
            ] ) ),
            'select'   => woocommerce_wp_select( array_merge( $common, [
                'options' => $field['options'] ?? [],
            ] ) ),
            'number'   => woocommerce_wp_text_input( array_merge( $common, [
                'type'              => 'number',
                'custom_attributes' => [ 'step' => 'any', 'min' => '0' ],
            ] ) ),
            default    => woocommerce_wp_text_input( $common ),
        };
    }

    /* ------------------------------------------------------------------
     * Save simple product fields
     * ----------------------------------------------------------------*/

    public function save_fields( int $product_id ): void {
        if ( ! current_user_can( 'edit_product', $product_id ) ) {
            return;
        }

        foreach ( $this->fields as $key => $field ) {
            if ( $field['type'] === 'checkbox' ) {
                // phpcs:ignore WordPress.Security.NonceVerification
                $val = isset( $_POST[ $key ] ) ? 'yes' : 'no';
            } else {
                // phpcs:ignore WordPress.Security.NonceVerification
                $val = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
            }
            update_post_meta( $product_id, $key, $val );
        }
    }

    /* ------------------------------------------------------------------
     * Variation support
     * ----------------------------------------------------------------*/

    /**
     * Render fields inside each variation panel.
     */
    public function render_variation_fields( int $loop, array $variation_data, \WP_Post $variation ): void {
        $variation_id = $variation->ID;

        // Only show a subset of fields for variations.
        $variation_keys = [
            '_grloc_unit_price',
            '_grloc_unit_price_base',
            '_grloc_delivery_time',
            '_grloc_deposit_amount',
            '_grloc_packaging_weight',
        ];

        echo '<div class="grloc-variation-fields">';
        echo '<h4>Compliance</h4>';

        foreach ( $variation_keys as $key ) {
            if ( ! isset( $this->fields[ $key ] ) ) {
                continue;
            }

            $field       = $this->fields[ $key ];
            $value       = get_post_meta( $variation_id, $key, true );
            $var_key     = $key . '[' . $loop . ']';

            $common = [
                'id'            => $var_key,
                'name'          => $var_key,
                'label'         => $field['label'],
                'description'   => $field['desc'],
                'desc_tip'      => true,
                'value'         => $value,
                'wrapper_class' => 'form-row form-row-full',
            ];

            match ( $field['type'] ) {
                'text'   => woocommerce_wp_text_input( $common ),
                'number' => woocommerce_wp_text_input( array_merge( $common, [
                    'type'              => 'number',
                    'custom_attributes' => [ 'step' => 'any', 'min' => '0' ],
                ] ) ),
                default  => woocommerce_wp_text_input( $common ),
            };
        }

        echo '</div>';
    }

    /**
     * Save variation-level fields.
     */
    public function save_variation_fields( int $variation_id, int $loop ): void {
        $variation_keys = [
            '_grloc_unit_price',
            '_grloc_unit_price_base',
            '_grloc_delivery_time',
            '_grloc_deposit_amount',
            '_grloc_packaging_weight',
        ];

        foreach ( $variation_keys as $key ) {
            $post_key = $key . '[' . $loop . ']';
            // phpcs:ignore WordPress.Security.NonceVerification
            if ( isset( $_POST[ $key ][ $loop ] ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification
                $val = sanitize_text_field( wp_unslash( $_POST[ $key ][ $loop ] ) );
                update_post_meta( $variation_id, $key, $val );
            }
        }
    }

    /* ------------------------------------------------------------------
     * Field definitions
     * ----------------------------------------------------------------*/

    /**
     * @return array<string,array{label:string,type:string,desc:string,options?:array}>
     */
    private function define_fields(): array {
        return [
            // -- Price & Units --
            '_grloc_unit_price'          => [
                'label' => 'Unit Price',
                'type'  => 'number',
                'desc'  => 'Base/unit price (PAngV). Leave empty to auto-calculate.',
            ],
            '_grloc_unit_price_base'     => [
                'label' => 'Unit Price Base Amount',
                'type'  => 'number',
                'desc'  => 'Reference amount for unit price (e.g., 100 for 100ml).',
            ],
            '_grloc_unit'                => [
                'label'   => 'Unit',
                'type'    => 'select',
                'desc'    => 'Measurement unit for the product.',
                'options' => [
                    ''    => 'Select...',
                    'kg'  => 'kg',
                    'g'   => 'g',
                    'l'   => 'l',
                    'ml'  => 'ml',
                    'm'   => 'm',
                    'cm'  => 'cm',
                    'sqm' => 'm&sup2;',
                    'pc'  => 'piece(s)',
                ],
            ],
            '_grloc_price_label'         => [
                'label'   => 'Price Label',
                'type'    => 'select',
                'desc'    => 'Label shown before the price (e.g., "from", "RRP").',
                'options' => [
                    ''        => 'None',
                    'from'    => 'from',
                    'rrp'     => 'RRP',
                    'was'     => 'was',
                    'new'     => 'new',
                ],
            ],
            '_grloc_sale_price_label'    => [
                'label'   => 'Sale Price Label',
                'type'    => 'select',
                'desc'    => 'Label for the sale price.',
                'options' => [
                    ''        => 'None',
                    'now'     => 'now',
                    'reduced' => 'reduced',
                    'special' => 'special',
                ],
            ],
            '_grloc_differential_tax'    => [
                'label' => 'Differential Taxation',
                'type'  => 'checkbox',
                'desc'  => 'This product is subject to differential taxation (&sect;25a UStG).',
            ],

            // -- Delivery --
            '_grloc_delivery_time'            => [
                'label' => 'Delivery Time',
                'type'  => 'text',
                'desc'  => 'Delivery time text or select from taxonomy. e.g., "1-3 business days".',
            ],
            '_grloc_delivery_time_backorder'  => [
                'label' => 'Delivery Time (Backorder)',
                'type'  => 'text',
                'desc'  => 'Delivery time shown when product is on backorder.',
            ],
            '_grloc_free_shipping'            => [
                'label' => 'Free Shipping',
                'type'  => 'checkbox',
                'desc'  => 'This product ships for free.',
            ],

            // -- Tax & Legal --
            '_grloc_tax_notice'               => [
                'label' => 'Custom Tax Notice',
                'type'  => 'text',
                'desc'  => 'Override the default tax notice for this product.',
            ],
            '_grloc_minimum_age'              => [
                'label'   => 'Minimum Age',
                'type'    => 'select',
                'desc'    => 'Age verification required for this product.',
                'options' => [
                    ''   => 'None',
                    '16' => '16+',
                    '18' => '18+',
                ],
            ],
            '_grloc_cart_notice'              => [
                'label' => 'Cart Notice',
                'type'  => 'textarea',
                'desc'  => 'Custom legal notice displayed in cart for this product.',
            ],

            // -- Food --
            '_grloc_is_food'                  => [
                'label' => 'Is Food Product',
                'type'  => 'checkbox',
                'desc'  => 'Enable food-specific labeling fields (EU 1169/2011).',
            ],
            '_grloc_ingredients'              => [
                'label' => 'Ingredients',
                'type'  => 'textarea',
                'desc'  => 'Full ingredients list. Allergens should be bold.',
            ],
            '_grloc_nutrition_info'           => [
                'label' => 'Nutrition Information',
                'type'  => 'textarea',
                'desc'  => 'Nutrition declaration per 100g/ml.',
            ],
            '_grloc_allergens'                => [
                'label' => 'Allergens',
                'type'  => 'text',
                'desc'  => 'Comma-separated allergen list.',
            ],
            '_grloc_alcohol_content'          => [
                'label' => 'Alcohol Content (%)',
                'type'  => 'number',
                'desc'  => 'Alcohol percentage by volume.',
            ],
            '_grloc_net_fill_quantity'         => [
                'label' => 'Net Fill Quantity',
                'type'  => 'text',
                'desc'  => 'Net quantity including unit (e.g., "750ml", "500g").',
            ],
            '_grloc_food_distributor'          => [
                'label' => 'Food Distributor',
                'type'  => 'textarea',
                'desc'  => 'Name and address of the food business operator.',
            ],
            '_grloc_country_of_origin'        => [
                'label' => 'Country of Origin',
                'type'  => 'text',
                'desc'  => 'Country or place of origin (where required).',
            ],
            '_grloc_drain_weight'             => [
                'label' => 'Drain Weight',
                'type'  => 'text',
                'desc'  => 'Drained net weight for products in liquid (e.g., "220g").',
            ],

            // -- GPSR --
            '_grloc_gpsr_manufacturer'        => [
                'label' => 'Manufacturer',
                'type'  => 'textarea',
                'desc'  => 'Manufacturer name and address. Leave empty to use the global default.',
            ],
            '_grloc_gpsr_eu_responsible'      => [
                'label' => 'EU Responsible Person',
                'type'  => 'textarea',
                'desc'  => 'EU responsible person name and address. Required for non-EU manufacturers.',
            ],
            '_grloc_gpsr_safety_info'         => [
                'label' => 'Safety Information',
                'type'  => 'textarea',
                'desc'  => 'Product safety warnings and instructions.',
            ],

            // -- Packaging (EPR) --
            '_grloc_deposit_type'             => [
                'label'   => 'Deposit Type',
                'type'    => 'select',
                'desc'    => 'Applicable deposit type (Pfand).',
                'options' => [
                    ''            => 'None',
                    'disposable'  => 'Disposable (Einweg) 0.25 EUR',
                    'reusable'    => 'Reusable (Mehrweg)',
                    'custom'      => 'Custom amount',
                ],
            ],
            '_grloc_deposit_amount'           => [
                'label' => 'Deposit Amount',
                'type'  => 'number',
                'desc'  => 'Custom deposit amount in EUR (only used when "Custom" is selected).',
            ],
            '_grloc_packaging_weight'         => [
                'label' => 'Packaging Weight (g)',
                'type'  => 'number',
                'desc'  => 'Weight of packaging in grams for EPR reporting.',
            ],
            '_grloc_packaging_material'       => [
                'label'   => 'Packaging Material',
                'type'    => 'select',
                'desc'    => 'Primary packaging material for EPR classification.',
                'options' => [
                    ''          => 'Select...',
                    'paper'     => 'Paper / Cardboard',
                    'plastic'   => 'Plastic',
                    'glass'     => 'Glass',
                    'metal'     => 'Metal (Tinplate / Aluminium)',
                    'wood'      => 'Wood',
                    'textile'   => 'Textile',
                    'composite' => 'Composite',
                    'other'     => 'Other',
                ],
            ],
        ];
    }
}
