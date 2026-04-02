<?php
/**
 * Compliance status dashboard.
 *
 * Renders a card grid showing the configuration status of each compliance module.
 * Each card is dynamically computed from current option values.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Admin;

defined( 'ABSPATH' ) || exit;

final class Dashboard {

    private static ?self $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    /**
     * Status constants.
     */
    private const STATUS_OK      = 'ok';
    private const STATUS_WARNING = 'warning';
    private const STATUS_ERROR   = 'error';

    /**
     * Render the dashboard card grid.
     */
    public function render(): void {
        $cards = $this->build_cards();
        echo '<div class="grloc-dashboard-wrap">';
        echo '<h2>Compliance Dashboard</h2>';
        echo '<p>Overview of your German legal compliance configuration.</p>';
        echo '<div class="grloc-dashboard-grid">';

        foreach ( $cards as $card ) {
            $status_class = match ( $card['status'] ) {
                self::STATUS_OK      => 'grloc-status-ok',
                self::STATUS_WARNING => 'grloc-status-warning',
                self::STATUS_ERROR   => 'grloc-status-error',
                default              => 'grloc-status-error',
            };

            $icon = match ( $card['status'] ) {
                self::STATUS_OK      => '&#10003;',
                self::STATUS_WARNING => '&#9888;',
                self::STATUS_ERROR   => '&#10007;',
                default              => '&#10007;',
            };

            printf(
                '<a href="%s" class="grloc-dashboard-card %s">'
                . '<span class="grloc-card-icon">%s</span>'
                . '<h3>%s</h3>'
                . '<p>%s</p>'
                . '</a>',
                esc_url( $card['url'] ),
                esc_attr( $status_class ),
                $icon,
                esc_html( $card['title'] ),
                esc_html( $card['description'] )
            );
        }

        echo '</div></div>';
    }

    /**
     * Build all dashboard cards with dynamic status computation.
     *
     * @return array<int,array{title:string,status:string,description:string,url:string}>
     */
    private function build_cards(): array {
        $base = admin_url( 'admin.php?page=wc-settings&tab=german_localizations&section=' );

        return [
            $this->card_price_display( $base ),
            $this->card_checkout( $base ),
            $this->card_tax_oss( $base ),
            $this->card_legal_pages( $base ),
            $this->card_epr( $base ),
            $this->card_gpsr( $base ),
        ];
    }

    private function card_price_display( string $base ): array {
        $show_unit    = get_option( 'grloc_show_unit_price', 'yes' );
        $show_tax     = get_option( 'grloc_show_tax_info', 'yes' );
        $show_ship    = get_option( 'grloc_show_shipping_info', 'yes' );
        $show_deliver = get_option( 'grloc_show_delivery_time', 'yes' );

        $all_enabled = ( $show_unit === 'yes' && $show_tax === 'yes' && $show_ship === 'yes' && $show_deliver === 'yes' );
        $any_enabled = ( $show_unit === 'yes' || $show_tax === 'yes' || $show_ship === 'yes' || $show_deliver === 'yes' );

        $status = match ( true ) {
            $all_enabled => self::STATUS_OK,
            $any_enabled => self::STATUS_WARNING,
            default      => self::STATUS_ERROR,
        };

        $desc = match ( $status ) {
            self::STATUS_OK      => 'All price annotations are active.',
            self::STATUS_WARNING => 'Some price annotations are disabled.',
            self::STATUS_ERROR   => 'No price annotations configured.',
        };

        return [
            'title'       => 'Price Display',
            'status'      => $status,
            'description' => $desc,
            'url'         => $base . 'price_display',
        ];
    }

    private function card_checkout( string $base ): array {
        $button   = get_option( 'grloc_checkout_button_text', '' );
        $terms    = get_option( 'grloc_checkbox_terms_text', '' );
        $revoc    = get_option( 'grloc_checkbox_revocation_text', '' );

        $has_button = ! empty( $button );
        $has_terms  = ! empty( $terms );
        $has_revoc  = ! empty( $revoc );

        $all = $has_button && $has_terms && $has_revoc;

        $status = match ( true ) {
            $all                                  => self::STATUS_OK,
            $has_button || $has_terms || $has_revoc => self::STATUS_WARNING,
            default                                => self::STATUS_ERROR,
        };

        $desc = match ( $status ) {
            self::STATUS_OK      => 'Checkout fully configured.',
            self::STATUS_WARNING => 'Some checkout settings need attention.',
            self::STATUS_ERROR   => 'Checkout compliance not configured.',
        };

        return [
            'title'       => 'Checkout Compliance',
            'status'      => $status,
            'description' => $desc,
            'url'         => $base . 'checkout',
        ];
    }

    private function card_tax_oss( string $base ): array {
        $small   = get_option( 'grloc_small_business', 'no' );
        $oss     = get_option( 'grloc_oss_enabled', 'no' );

        // Either small business mode or OSS configured counts as configured.
        $configured = ( $small === 'yes' || $oss === 'yes' );

        return [
            'title'       => 'Tax / OSS',
            'status'      => $configured ? self::STATUS_OK : self::STATUS_WARNING,
            'description' => $configured
                ? ( $small === 'yes' ? 'Small business regulation active.' : 'OSS mode is active.' )
                : 'Tax mode not explicitly configured. Review recommended.',
            'url'         => $base . 'tax_oss',
        ];
    }

    private function card_legal_pages( string $base ): array {
        $page_options = [
            'grloc_terms_page_id',
            'grloc_revocation_page_id',
            'grloc_privacy_page_id',
            'grloc_imprint_page_id',
            'grloc_shipping_costs_page_id',
            'grloc_payment_methods_page_id',
        ];

        $published = 0;
        $total     = count( $page_options );

        foreach ( $page_options as $opt ) {
            $page_id = (int) get_option( $opt, 0 );
            if ( $page_id > 0 && get_post_status( $page_id ) === 'publish' ) {
                ++$published;
            }
        }

        $status = match ( true ) {
            $published === $total => self::STATUS_OK,
            $published > 0        => self::STATUS_WARNING,
            default               => self::STATUS_ERROR,
        };

        return [
            'title'       => 'Legal Pages',
            'status'      => $status,
            'description' => "{$published}/{$total} legal pages are published.",
            'url'         => $base . 'checkout',
        ];
    }

    private function card_epr( string $base ): array {
        $enabled = get_option( 'grloc_epr_enabled', 'no' ) === 'yes';
        $lucid   = get_option( 'grloc_lucid_number', '' );

        $status = match ( true ) {
            $enabled && ! empty( $lucid ) => self::STATUS_OK,
            $enabled                      => self::STATUS_WARNING,
            default                       => self::STATUS_WARNING,
        };

        $desc = match ( true ) {
            $enabled && ! empty( $lucid ) => 'EPR active with LUCID number registered.',
            $enabled                      => 'EPR active but LUCID number is missing.',
            default                       => 'EPR module is not enabled.',
        };

        return [
            'title'       => 'EPR / Packaging',
            'status'      => $status,
            'description' => $desc,
            'url'         => $base . 'epr_packaging',
        ];
    }

    private function card_gpsr( string $base ): array {
        $enabled      = get_option( 'grloc_gpsr_enabled', 'no' ) === 'yes';
        $manufacturer = get_option( 'grloc_gpsr_manufacturer_default', '' );
        $eu_resp      = get_option( 'grloc_gpsr_eu_responsible', '' );

        $status = match ( true ) {
            $enabled && ! empty( $manufacturer ) => self::STATUS_OK,
            $enabled                              => self::STATUS_WARNING,
            default                               => self::STATUS_WARNING,
        };

        $desc = match ( true ) {
            $enabled && ! empty( $manufacturer ) && ! empty( $eu_resp ) => 'GPSR fully configured.',
            $enabled && ! empty( $manufacturer )                        => 'GPSR active. EU responsible person not set.',
            $enabled                                                     => 'GPSR active but manufacturer not configured.',
            default                                                      => 'GPSR module is not enabled.',
        };

        return [
            'title'       => 'GPSR',
            'status'      => $status,
            'description' => $desc,
            'url'         => $base . 'gpsr',
        ];
    }
}
