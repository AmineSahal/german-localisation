<?php
/**
 * WPML Compatibility.
 *
 * Registers grloc custom taxonomies with WPML for translation, and
 * makes configurable text strings (button text, notices) translatable
 * through WPML's String Translation module.
 *
 * @package GermanLocalizations\Compatibility
 */

namespace GermanLocalizations\Compatibility;

defined( 'ABSPATH' ) || exit;

final class WPMLCompat {

    /**
     * String translation context used for WPML's wpml-config.xml equivalent.
     */
    private const STRING_DOMAIN = 'german-localizations';

    /**
     * grloc taxonomies that should be registered for WPML translation.
     */
    private const TRANSLATABLE_TAXONOMIES = [
        'grloc_delivery_time',
        'grloc_unit',
        'grloc_price_label',
        'grloc_manufacturer',
        'grloc_deposit_type',
        'grloc_nutrient',
        'grloc_allergen',
    ];

    /**
     * Option keys whose values are user-facing text and should be translatable.
     * Key: option name. Value: description for translators.
     */
    private const TRANSLATABLE_OPTIONS = [
        'grloc_order_button_text'       => 'Order submit button text',
        'grloc_small_business_notice'   => 'Small business VAT exemption notice',
        'grloc_shipping_costs_text'     => 'Shipping costs link text',
        'grloc_free_shipping_text'      => 'Free shipping notice text',
        'grloc_differential_tax_notice' => 'Differential taxation notice',
        'grloc_revocation_notice'       => 'Revocation notice text',
        'grloc_delivery_time_text'      => 'Delivery time label text',
        'grloc_unit_price_text'         => 'Unit price label text',
        'grloc_tax_info_text_incl'      => 'Tax info text (incl. VAT)',
        'grloc_tax_info_text_excl'      => 'Tax info text (excl. VAT)',
        'grloc_photovoltaic_notice'     => 'Photovoltaic eligibility notice text',
    ];

    /**
     * Initialize WPML compatibility hooks.
     */
    public function init(): void {
        // Register taxonomies for translation.
        add_filter( 'wpml_custom_taxonomies_sync_option', [ $this, 'register_taxonomies_for_translation' ] );

        // Register translatable strings once WPML is ready.
        add_action( 'wpml_loaded', [ $this, 'register_translatable_strings' ] );

        // Filter option values through WPML string translation.
        add_action( 'init', [ $this, 'attach_option_filters' ], 20 );

        // Register shopmark text for translation.
        add_action( 'grloc_shopmarks_initialized', [ $this, 'register_shopmark_strings' ] );

        // Ensure checkbox labels are translatable.
        add_action( 'init', [ $this, 'register_checkbox_strings' ], 20 );

        // Sync product meta across translations.
        add_action( 'wpml_after_copy_custom_field', [ $this, 'sync_product_meta' ], 10, 3 );
    }

    /**
     * Register grloc taxonomies with WPML's taxonomy sync mechanism.
     *
     * @param array<string, int> $sync_options Taxonomy slug => sync mode (1 = translate).
     * @return array<string, int>
     */
    public function register_taxonomies_for_translation( array $sync_options ): array {
        foreach ( self::TRANSLATABLE_TAXONOMIES as $taxonomy ) {
            // 1 = translate, 2 = translate & sync, 0 = do not translate.
            if ( ! isset( $sync_options[ $taxonomy ] ) ) {
                $sync_options[ $taxonomy ] = 1;
            }
        }

        return $sync_options;
    }

    /**
     * Register all translatable option strings with WPML String Translation.
     */
    public function register_translatable_strings(): void {
        foreach ( self::TRANSLATABLE_OPTIONS as $option_name => $description ) {
            $value = get_option( $option_name, '' );
            if ( '' === $value || ! is_string( $value ) ) {
                continue;
            }

            /**
             * Register a string for translation in WPML.
             *
             * @param string $domain   Translation domain.
             * @param string $name     String identifier.
             * @param string $value    Default value.
             */
            do_action( 'wpml_register_single_string', self::STRING_DOMAIN, $option_name, $value );
        }
    }

    /**
     * Attach filters to translate option values at runtime.
     */
    public function attach_option_filters(): void {
        foreach ( array_keys( self::TRANSLATABLE_OPTIONS ) as $option_name ) {
            add_filter( "option_{$option_name}", function ( mixed $value ) use ( $option_name ): mixed {
                if ( ! is_string( $value ) || '' === $value ) {
                    return $value;
                }

                return $this->translate_string( $option_name, $value );
            } );
        }
    }

    /**
     * Register shopmark display texts for translation.
     *
     * Called when shopmarks have been fully initialized.
     */
    public function register_shopmark_strings(): void {
        $shopmark_texts = [
            'delivery_time_label'     => 'Delivery time: ',
            'unit_price_format'       => '(%s / %s%s)',
            'free_shipping_label'     => 'Free shipping',
            'shipping_costs_label'    => 'plus shipping costs',
            'deposit_label'           => 'plus %s deposit',
            'responsible_person_label' => 'Responsible person: ',
        ];

        foreach ( $shopmark_texts as $name => $default ) {
            do_action( 'wpml_register_single_string', self::STRING_DOMAIN, 'shopmark_' . $name, $default );
        }
    }

    /**
     * Register checkout checkbox labels for translation.
     */
    public function register_checkbox_strings(): void {
        $checkboxes = get_option( 'grloc_custom_checkboxes', [] );
        if ( ! is_array( $checkboxes ) ) {
            return;
        }

        foreach ( $checkboxes as $data ) {
            if ( ! is_array( $data ) || empty( $data['id'] ) ) {
                continue;
            }

            $id = sanitize_key( $data['id'] );

            if ( ! empty( $data['label'] ) ) {
                do_action(
                    'wpml_register_single_string',
                    self::STRING_DOMAIN,
                    'checkbox_label_' . $id,
                    $data['label']
                );
            }

            if ( ! empty( $data['error_message'] ) ) {
                do_action(
                    'wpml_register_single_string',
                    self::STRING_DOMAIN,
                    'checkbox_error_' . $id,
                    $data['error_message']
                );
            }
        }

        // Built-in checkboxes.
        $builtins = [ 'terms', 'revocation', 'privacy', 'age_verification', 'data_sharing', 'newsletter' ];
        foreach ( $builtins as $id ) {
            $saved = get_option( "grloc_checkbox_{$id}", [] );
            if ( is_array( $saved ) ) {
                if ( ! empty( $saved['label'] ) ) {
                    do_action( 'wpml_register_single_string', self::STRING_DOMAIN, 'checkbox_label_' . $id, $saved['label'] );
                }
                if ( ! empty( $saved['error_message'] ) ) {
                    do_action( 'wpml_register_single_string', self::STRING_DOMAIN, 'checkbox_error_' . $id, $saved['error_message'] );
                }
            }
        }
    }

    /**
     * Handle syncing grloc product meta across WPML translations.
     *
     * Only syncs non-translatable meta (numeric values, boolean flags).
     * Text-based meta like defect_description should be translated independently.
     *
     * @param string $meta_key   The meta key being copied.
     * @param int    $source_id  Source product/post ID.
     * @param int    $target_id  Target translation product/post ID.
     */
    public function sync_product_meta( string $meta_key, int $source_id, int $target_id ): void {
        // Only handle grloc meta keys.
        if ( ! str_starts_with( $meta_key, '_grloc_' ) ) {
            return;
        }

        // Text fields that should NOT be auto-synced (need separate translation).
        $translatable_meta = [
            '_grloc_defect_description',
            '_grloc_ingredients',
            '_grloc_food_distributor',
            '_grloc_place_of_origin',
            '_grloc_responsible_person_name',
            '_grloc_responsible_person_address',
        ];

        if ( in_array( $meta_key, $translatable_meta, true ) ) {
            // Register for string translation instead of syncing.
            $value = get_post_meta( $source_id, $meta_key, true );
            if ( is_string( $value ) && '' !== $value ) {
                do_action(
                    'wpml_register_single_string',
                    self::STRING_DOMAIN,
                    $meta_key . '_' . $source_id,
                    $value
                );
            }
        }
    }

    /**
     * Translate a string using WPML's translation filter.
     *
     * @param string $name    String identifier.
     * @param string $default Default/original value.
     */
    private function translate_string( string $name, string $default ): string {
        /**
         * Translate a single string through WPML.
         *
         * @param string $default Original string value.
         * @param string $domain  Translation domain.
         * @param string $name    String identifier.
         */
        return (string) apply_filters( 'wpml_translate_single_string', $default, self::STRING_DOMAIN, $name );
    }
}
