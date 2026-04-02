<?php
/**
 * GPSR module orchestrator.
 *
 * Initializes all GPSR sub-modules (manufacturer taxonomy, responsible person,
 * product identifiers, safety documents) and registers admin/frontend hooks.
 *
 * @package GermanLocalizations\GPSR
 */

namespace GermanLocalizations\GPSR;

defined( 'ABSPATH' ) || exit;

final class Controller {

    private static ?self $instance = null;

    private ?ManufacturerTaxonomy $manufacturer_taxonomy = null;
    private ?ResponsiblePerson $responsible_person = null;
    private ?ProductIdentifiers $product_identifiers = null;
    private ?SafetyDocuments $safety_documents = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        if ( get_option( 'grloc_gpsr_enabled', 'no' ) !== 'yes' ) {
            return;
        }

        $this->init_modules();
        $this->register_hooks();
    }

    private function init_modules(): void {
        $this->manufacturer_taxonomy = new ManufacturerTaxonomy();
        $this->responsible_person    = new ResponsiblePerson();
        $this->product_identifiers   = new ProductIdentifiers();
        $this->safety_documents      = new SafetyDocuments();
    }

    private function register_hooks(): void {
        // Product save: persist GPSR meta fields.
        add_action( 'woocommerce_process_product_meta', [ $this, 'on_product_save' ], 20, 1 );

        // Frontend: display GPSR info on single product page.
        add_action( 'woocommerce_single_product_summary', [ $this, 'display_gpsr_info' ], 35 );

        // REST API: expose GPSR fields in product data.
        add_filter( 'woocommerce_rest_prepare_product_object', [ $this, 'add_gpsr_to_rest_response' ], 10, 3 );
    }

    /**
     * Save GPSR-related product meta fields.
     */
    public function on_product_save( int $product_id ): void {
        if ( ! current_user_can( 'edit_products' ) ) {
            return;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['grloc_gpsr_nonce'] ?? '' ) );
        if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'grloc_gpsr_product_save' ) ) {
            return;
        }

        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        // Responsible person overrides.
        $rp_name    = sanitize_text_field( $_POST['_grloc_responsible_person_name'] ?? '' );
        $rp_address = sanitize_textarea_field( $_POST['_grloc_responsible_person_address'] ?? '' );
        $rp_email   = sanitize_email( $_POST['_grloc_responsible_person_email'] ?? '' );

        $product->update_meta_data( '_grloc_responsible_person_name', $rp_name );
        $product->update_meta_data( '_grloc_responsible_person_address', $rp_address );
        $product->update_meta_data( '_grloc_responsible_person_email', $rp_email );

        // Product identifiers.
        $this->product_identifiers->save_product_meta( $product, $_POST );

        // Safety documents.
        $doc_ids = array_map( 'absint', (array) ( $_POST['_grloc_safety_documents'] ?? [] ) );
        $doc_ids = array_filter( $doc_ids );
        $product->update_meta_data( '_grloc_safety_documents', $doc_ids );

        $product->save_meta_data();
    }

    /**
     * Display GPSR information on the single product page.
     */
    public function display_gpsr_info(): void {
        global $product;
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        $product_id = $product->get_id();

        echo '<div class="grloc-gpsr-info">';

        // Manufacturer info.
        $this->manufacturer_taxonomy->render_product_manufacturer( $product );

        // Responsible person.
        $rp_data = $this->responsible_person->get_for_product( $product_id );
        if ( '' !== $rp_data['name'] ) {
            echo '<div class="grloc-responsible-person">';
            echo '<strong>EU Responsible Person:</strong><br>';
            echo esc_html( $rp_data['name'] );
            if ( '' !== $rp_data['address'] ) {
                echo '<br>' . esc_html( $rp_data['address'] );
            }
            if ( '' !== $rp_data['email'] ) {
                echo '<br><a href="mailto:' . esc_attr( $rp_data['email'] ) . '">' . esc_html( $rp_data['email'] ) . '</a>';
            }
            echo '</div>';
        }

        // Product identifiers.
        $this->product_identifiers->render_identifiers( $product );

        // Safety documents.
        $docs_html = $this->safety_documents->render_documents( $product_id );
        if ( '' !== $docs_html ) {
            echo $docs_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped in render_documents.
        }

        echo '</div>';
    }

    /**
     * Add GPSR fields to WooCommerce REST API product responses.
     */
    public function add_gpsr_to_rest_response(
        \WP_REST_Response $response,
        \WC_Product $product,
        \WP_REST_Request $request
    ): \WP_REST_Response {
        $data = $response->get_data();

        $product_id = $product->get_id();

        $data['gpsr'] = [
            'responsible_person' => $this->responsible_person->get_for_product( $product_id ),
            'identifiers'        => [
                'gtin'                  => (string) $product->get_meta( '_grloc_gtin' ),
                'mpn'                   => (string) $product->get_meta( '_grloc_mpn' ),
                'batch_number'          => (string) $product->get_meta( '_grloc_batch_number' ),
                'serial_number'         => (string) $product->get_meta( '_grloc_serial_number' ),
                'weee_number'           => (string) $product->get_meta( '_grloc_weee_number' ),
                'battery_registration'  => (string) $product->get_meta( '_grloc_battery_registration' ),
            ],
            'safety_documents'   => $this->safety_documents->get_documents( $product_id ),
        ];

        $response->set_data( $data );
        return $response;
    }

    /* ------------------------------------------------------------------
     * Accessors
     * ----------------------------------------------------------------*/

    public function get_manufacturer_taxonomy(): ?ManufacturerTaxonomy {
        return $this->manufacturer_taxonomy;
    }

    public function get_responsible_person(): ?ResponsiblePerson {
        return $this->responsible_person;
    }

    public function get_product_identifiers(): ?ProductIdentifiers {
        return $this->product_identifiers;
    }

    public function get_safety_documents(): ?SafetyDocuments {
        return $this->safety_documents;
    }
}
