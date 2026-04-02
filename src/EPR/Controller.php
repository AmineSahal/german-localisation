<?php
/**
 * EPR module orchestrator.
 *
 * Initializes all EPR sub-modules (VerpackG, LUCID, deposit, SUP) and
 * registers admin pages, order hooks, and product-save hooks.
 *
 * @package GermanLocalizations\EPR
 */

namespace GermanLocalizations\EPR;

defined( 'ABSPATH' ) || exit;

final class Controller {

    private static ?self $instance = null;

    private ?PackagingTracker $packaging_tracker = null;
    private ?LUCIDNumber $lucid_number = null;
    private ?PackagingReport $packaging_report = null;
    private ?DepositSystem $deposit_system = null;
    private ?SUPTracker $sup_tracker = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        if ( get_option( 'grloc_epr_enabled', 'no' ) !== 'yes' ) {
            return;
        }

        $this->init_modules();
        $this->register_hooks();
    }

    private function init_modules(): void {
        $this->packaging_tracker = new PackagingTracker();
        $this->lucid_number      = new LUCIDNumber();
        $this->packaging_report  = new PackagingReport();
        $this->deposit_system    = new DepositSystem();
        $this->sup_tracker       = new SUPTracker();
    }

    private function register_hooks(): void {
        // Order completion: aggregate packaging + SUP data.
        add_action( 'woocommerce_order_status_completed', [ $this, 'on_order_completed' ], 10, 1 );

        // Product save: validate packaging meta.
        add_action( 'woocommerce_process_product_meta', [ $this, 'on_product_save' ], 20, 1 );

        // Admin AJAX handlers.
        add_action( 'wp_ajax_grloc_export_packaging_report', [ $this, 'ajax_export_packaging_report' ] );
        add_action( 'wp_ajax_grloc_export_sup_report', [ $this, 'ajax_export_sup_report' ] );
    }

    /**
     * Fired when an order transitions to completed status.
     */
    public function on_order_completed( int $order_id ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        $this->packaging_tracker->aggregate_order_packaging( $order );
        $this->sup_tracker->aggregate_order_sup( $order );
    }

    /**
     * Validate and sanitize packaging meta when a product is saved.
     */
    public function on_product_save( int $product_id ): void {
        if ( ! current_user_can( 'edit_products' ) ) {
            return;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['grloc_epr_nonce'] ?? '' ) );
        if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'grloc_epr_product_save' ) ) {
            return;
        }

        $weight   = absint( $_POST['_grloc_packaging_weight_g'] ?? 0 );
        $material = sanitize_key( $_POST['_grloc_packaging_material'] ?? '' );
        $type     = sanitize_key( $_POST['_grloc_packaging_type'] ?? '' );

        $valid_materials = PackagingTracker::MATERIALS;
        $valid_types     = PackagingTracker::PACKAGING_TYPES;

        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        $product->update_meta_data( '_grloc_packaging_weight_g', $weight );
        $product->update_meta_data(
            '_grloc_packaging_material',
            in_array( $material, $valid_materials, true ) ? $material : ''
        );
        $product->update_meta_data(
            '_grloc_packaging_type',
            in_array( $type, $valid_types, true ) ? $type : ''
        );

        // Deposit meta.
        $deposit_amount = (float) ( $_POST['_grloc_deposit_amount'] ?? 0.0 );
        $deposit_type   = sanitize_text_field( $_POST['_grloc_deposit_type'] ?? '' );
        $product->update_meta_data( '_grloc_deposit_amount', max( 0.0, $deposit_amount ) );
        $product->update_meta_data( '_grloc_deposit_type', $deposit_type );

        // SUP meta.
        $is_sup       = ! empty( $_POST['_grloc_is_sup'] ) ? 'yes' : 'no';
        $sup_category = sanitize_key( $_POST['_grloc_sup_category'] ?? '' );
        $product->update_meta_data( '_grloc_is_sup', $is_sup );

        $valid_sup_categories = array_keys( SUPTracker::FUND_RATES );
        $product->update_meta_data(
            '_grloc_sup_category',
            in_array( $sup_category, $valid_sup_categories, true ) ? $sup_category : ''
        );

        $product->save_meta_data();
    }

    /**
     * AJAX handler: download packaging report CSV.
     */
    public function ajax_export_packaging_report(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Unauthorized', 403 );
        }

        $date_from = sanitize_text_field( $_GET['date_from'] ?? '' );
        $date_to   = sanitize_text_field( $_GET['date_to'] ?? '' );

        if ( '' === $date_from || '' === $date_to ) {
            wp_die( 'Missing date parameters', 400 );
        }

        $report = $this->packaging_report->generate( $date_from, $date_to );
        $csv    = $this->packaging_report->export_csv( $report );

        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="packaging-report-' . $date_from . '-to-' . $date_to . '.csv"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    /**
     * AJAX handler: download SUP report CSV.
     */
    public function ajax_export_sup_report(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Unauthorized', 403 );
        }

        $date_from = sanitize_text_field( $_GET['date_from'] ?? '' );
        $date_to   = sanitize_text_field( $_GET['date_to'] ?? '' );

        if ( '' === $date_from || '' === $date_to ) {
            wp_die( 'Missing date parameters', 400 );
        }

        $report = $this->sup_tracker->generate_annual_report( $date_from, $date_to );
        $csv    = $this->sup_tracker->export_csv( $report );

        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="sup-report-' . $date_from . '-to-' . $date_to . '.csv"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    /* ------------------------------------------------------------------
     * Accessors
     * ----------------------------------------------------------------*/

    public function get_packaging_tracker(): ?PackagingTracker {
        return $this->packaging_tracker;
    }

    public function get_lucid_number(): ?LUCIDNumber {
        return $this->lucid_number;
    }

    public function get_packaging_report(): ?PackagingReport {
        return $this->packaging_report;
    }

    public function get_deposit_system(): ?DepositSystem {
        return $this->deposit_system;
    }

    public function get_sup_tracker(): ?SUPTracker {
        return $this->sup_tracker;
    }
}
