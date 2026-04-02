<?php
/**
 * Extra columns for the WooCommerce orders list.
 *
 * Adds EPR status and Checkbox status columns. HPOS-compatible.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Admin;

defined( 'ABSPATH' ) || exit;

final class OrderColumns {

    public function __construct() {
        // HPOS list table columns.
        add_filter( 'manage_woocommerce_page_wc-orders_columns', [ $this, 'add_columns' ] );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', [ $this, 'render_column' ], 10, 2 );

        // Legacy CPT list table columns (fallback when HPOS disabled).
        add_filter( 'manage_edit-shop_order_columns', [ $this, 'add_columns' ] );
        add_action( 'manage_shop_order_posts_custom_column', [ $this, 'render_legacy_column' ], 10, 2 );
    }

    /* ------------------------------------------------------------------
     * Register columns
     * ----------------------------------------------------------------*/

    public function add_columns( array $columns ): array {
        $new = [];
        foreach ( $columns as $key => $label ) {
            $new[ $key ] = $label;

            // Insert our columns after the order_status column.
            if ( $key === 'order_status' ) {
                $new['grloc_epr_status']      = 'EPR';
                $new['grloc_checkbox_status']  = 'Checkboxes';
            }
        }

        // Fallback if order_status was not found.
        if ( ! isset( $new['grloc_epr_status'] ) ) {
            $new['grloc_epr_status']     = 'EPR';
            $new['grloc_checkbox_status'] = 'Checkboxes';
        }

        return $new;
    }

    /* ------------------------------------------------------------------
     * HPOS column rendering
     * ----------------------------------------------------------------*/

    /**
     * Render column content for HPOS orders list.
     *
     * @param string        $column_name Column identifier.
     * @param \WC_Order     $order       WooCommerce order object.
     */
    public function render_column( string $column_name, $order ): void {
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        match ( $column_name ) {
            'grloc_epr_status'     => $this->render_epr_status( $order ),
            'grloc_checkbox_status'=> $this->render_checkbox_status( $order ),
            default                => null,
        };
    }

    /* ------------------------------------------------------------------
     * Legacy CPT column rendering
     * ----------------------------------------------------------------*/

    /**
     * Render column content for legacy shop_order CPT list.
     */
    public function render_legacy_column( string $column_name, int $post_id ): void {
        $order = wc_get_order( $post_id );
        if ( ! $order ) {
            return;
        }

        match ( $column_name ) {
            'grloc_epr_status'     => $this->render_epr_status( $order ),
            'grloc_checkbox_status'=> $this->render_checkbox_status( $order ),
            default                => null,
        };
    }

    /* ------------------------------------------------------------------
     * Column renderers
     * ----------------------------------------------------------------*/

    private function render_epr_status( \WC_Order $order ): void {
        $packaging_weight = (float) $order->get_meta( '_grloc_packaging_weight_total', true );
        $has_deposit      = $order->get_meta( '_grloc_has_deposit', true ) === 'yes';

        if ( $packaging_weight > 0 || $has_deposit ) {
            $parts = [];
            if ( $packaging_weight > 0 ) {
                $parts[] = round( $packaging_weight ) . 'g';
            }
            if ( $has_deposit ) {
                $parts[] = 'Pfand';
            }
            echo '<mark class="order-status status-completed tips" data-tip="' . esc_attr( implode( ', ', $parts ) ) . '">';
            echo '<span>&#10003;</span>';
            echo '</mark>';
        } else {
            echo '<span class="na">&mdash;</span>';
        }
    }

    private function render_checkbox_status( \WC_Order $order ): void {
        $checkboxes = [
            'terms'      => $order->get_meta( '_grloc_checkbox_terms', true ),
            'revocation' => $order->get_meta( '_grloc_checkbox_revocation', true ),
            'privacy'    => $order->get_meta( '_grloc_checkbox_privacy', true ),
        ];

        $accepted = array_filter( $checkboxes, static fn( $v ) => $v === 'yes' );
        $total    = count( $checkboxes );
        $count    = count( $accepted );

        if ( $count === 0 ) {
            echo '<span class="na">&mdash;</span>';
            return;
        }

        $color = $count === $total ? 'status-completed' : 'status-on-hold';
        $tip   = [];
        foreach ( $checkboxes as $name => $val ) {
            $icon  = $val === 'yes' ? '&#10003;' : '&#10007;';
            $tip[] = ucfirst( $name ) . ': ' . ( $val === 'yes' ? 'Yes' : 'No' );
        }

        echo '<mark class="order-status ' . esc_attr( $color ) . ' tips" data-tip="' . esc_attr( implode( ', ', $tip ) ) . '">';
        echo '<span>' . $count . '/' . $total . '</span>';
        echo '</mark>';
    }
}
