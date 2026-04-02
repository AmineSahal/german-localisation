<?php
/**
 * OSS threshold monitor.
 *
 * Tracks cross-border EU B2C revenue against the EUR 10,000 threshold.
 * Runs a daily WP-Cron job and triggers admin notifications at 80% and 100%.
 *
 * @package GermanLocalizations\OSS
 */

namespace GermanLocalizations\OSS;

defined( 'ABSPATH' ) || exit;

final class ThresholdMonitor {

    /** Cron hook name. */
    public const CRON_HOOK = 'grloc_oss_threshold_check';

    /** Transient key for cached threshold sum. */
    private const CACHE_KEY = 'grloc_oss_threshold_sum';

    /** Cache expiry: 12 hours. */
    private const CACHE_EXPIRY = 12 * HOUR_IN_SECONDS;

    /** EUR 10,000 OSS threshold. */
    private float $threshold;

    /** EU-27 country codes excluding DE (the assumed base country). */
    private const EU_27 = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
        'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL',
        'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
    ];

    /** Admin notice option keys. */
    private const NOTICE_80  = 'grloc_oss_notice_80_sent';
    private const NOTICE_100 = 'grloc_oss_notice_100_sent';

    public function __construct() {
        $this->threshold = (float) get_option( 'grloc_oss_threshold', 10000.0 );

        // Schedule the daily cron job if not already scheduled.
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time(), 'daily', self::CRON_HOOK );
        }

        add_action( self::CRON_HOOK, [ $this, 'run_check' ] );

        // Persistent admin notice when threshold is approached or exceeded.
        add_action( 'admin_notices', [ $this, 'render_admin_notice' ] );
    }

    /**
     * Unschedule the cron job. Called on plugin deactivation.
     */
    public static function unschedule(): void {
        $timestamp = wp_next_scheduled( self::CRON_HOOK );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK );
        }
    }

    /**
     * Run the threshold check: calculate revenue and send notifications if needed.
     */
    public function run_check(): void {
        $sum        = $this->calculate_cross_border_sum();
        $percentage = $this->threshold > 0 ? ( $sum / $this->threshold ) * 100 : 0;

        // Cache the result.
        set_transient( self::CACHE_KEY, $sum, self::CACHE_EXPIRY );

        // Determine the current calendar year for notice tracking.
        $year = (int) gmdate( 'Y' );

        // Check 80% threshold.
        if ( $percentage >= 80 && $percentage < 100 ) {
            $notice_key = self::NOTICE_80 . '_' . $year;
            if ( get_option( $notice_key ) !== 'yes' ) {
                $this->send_threshold_email( $sum, $percentage, 80 );
                update_option( $notice_key, 'yes' );
            }
        }

        // Check 100% threshold.
        if ( $percentage >= 100 ) {
            $notice_key = self::NOTICE_100 . '_' . $year;
            if ( get_option( $notice_key ) !== 'yes' ) {
                $this->send_threshold_email( $sum, $percentage, 100 );
                update_option( $notice_key, 'yes' );
            }
        }
    }

    /**
     * Get the current cross-border revenue sum.
     *
     * Returns cached value if available, otherwise calculates fresh.
     */
    public function get_current_sum(): float {
        $cached = get_transient( self::CACHE_KEY );
        if ( $cached !== false ) {
            return (float) $cached;
        }

        $sum = $this->calculate_cross_border_sum();
        set_transient( self::CACHE_KEY, $sum, self::CACHE_EXPIRY );

        return $sum;
    }

    /**
     * Get the current percentage of the threshold reached.
     */
    public function get_threshold_percentage(): float {
        if ( $this->threshold <= 0 ) {
            return 0.0;
        }

        return ( $this->get_current_sum() / $this->threshold ) * 100;
    }

    /**
     * Get the configured threshold value.
     */
    public function get_threshold(): float {
        return $this->threshold;
    }

    /**
     * Get the EU-27 country list (excluding DE).
     *
     * @return string[]
     */
    public static function get_eu_countries(): array {
        return self::EU_27;
    }

    /**
     * Calculate total cross-border B2C revenue for the current calendar year.
     *
     * Queries completed/processing orders where the billing country is an
     * EU-27 member state (excluding DE) and sums the order totals.
     */
    private function calculate_cross_border_sum(): float {
        $base_country = wc_get_base_location()['country'] ?? 'DE';
        $year_start   = gmdate( 'Y' ) . '-01-01';
        $year_end     = gmdate( 'Y' ) . '-12-31';

        $eu_countries = array_filter(
            self::EU_27,
            static fn( string $code ): bool => $code !== $base_country
        );

        if ( empty( $eu_countries ) ) {
            return 0.0;
        }

        $sum = 0.0;

        // Use HPOS-compatible order queries.
        foreach ( $eu_countries as $country ) {
            $orders = wc_get_orders( [
                'status'       => [ 'wc-completed', 'wc-processing' ],
                'date_created' => $year_start . '...' . $year_end,
                'billing_country' => $country,
                'limit'        => -1,
                'return'       => 'ids',
            ] );

            foreach ( $orders as $order_id ) {
                $order = wc_get_order( $order_id );
                if ( $order instanceof \WC_Order ) {
                    $sum += (float) $order->get_total();
                }
            }
        }

        return round( $sum, 2 );
    }

    /**
     * Send a threshold notification email to the site admin.
     *
     * @param float $sum        Current cross-border revenue.
     * @param float $percentage Percentage of threshold reached.
     * @param int   $level      Notification level (80 or 100).
     */
    private function send_threshold_email( float $sum, float $percentage, int $level ): void {
        $admin_email = get_option( 'admin_email' );
        $site_name   = get_bloginfo( 'name' );

        $subject = match ( $level ) {
            80  => sprintf( '[%s] OSS threshold warning: 80%% reached', $site_name ),
            100 => sprintf( '[%s] OSS threshold exceeded: 100%% reached', $site_name ),
            default => sprintf( '[%s] OSS threshold notification', $site_name ),
        };

        $formatted_sum       = number_format( $sum, 2, ',', '.' );
        $formatted_threshold = number_format( $this->threshold, 2, ',', '.' );

        $message = match ( $level ) {
            80 => sprintf(
                "Your cross-border EU B2C revenue has reached 80%% of the EUR %s OSS threshold.\n\n"
                . "Current total: EUR %s (%.1f%%)\n\n"
                . "Once the threshold is exceeded, you are required to register for the One-Stop-Shop "
                . "(OSS) procedure and charge destination-country VAT rates.\n\n"
                . "Please consult your tax advisor.",
                $formatted_threshold,
                $formatted_sum,
                $percentage
            ),
            100 => sprintf(
                "Your cross-border EU B2C revenue has exceeded the EUR %s OSS threshold.\n\n"
                . "Current total: EUR %s (%.1f%%)\n\n"
                . "You are now required to register for the One-Stop-Shop (OSS) procedure and "
                . "charge destination-country VAT rates for all B2C sales to other EU countries.\n\n"
                . "Please consult your tax advisor and update your OSS status in the plugin settings.",
                $formatted_threshold,
                $formatted_sum,
                $percentage
            ),
            default => '',
        };

        wp_mail( $admin_email, $subject, $message );
    }

    /**
     * Render a persistent admin notice when the threshold is approaching or exceeded.
     */
    public function render_admin_notice(): void {
        $screen = get_current_screen();
        if ( ! $screen || ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $percentage = $this->get_threshold_percentage();
        $year       = (int) gmdate( 'Y' );

        if ( $percentage >= 100 && get_option( self::NOTICE_100 . '_' . $year ) === 'yes' ) {
            $sum = number_format( $this->get_current_sum(), 2, ',', '.' );
            echo '<div class="notice notice-error is-dismissible grloc-oss-notice">';
            echo '<p><strong>German Localizations &mdash; OSS Threshold Exceeded</strong></p>';
            echo '<p>Your cross-border EU B2C revenue (EUR ' . esc_html( $sum ) . ') has exceeded ';
            echo 'the EUR 10,000 OSS threshold. You must register for the OSS procedure and apply ';
            echo 'destination-country VAT rates. Please update your settings and consult your tax advisor.</p>';
            echo '</div>';
        } elseif ( $percentage >= 80 && get_option( self::NOTICE_80 . '_' . $year ) === 'yes' ) {
            $sum = number_format( $this->get_current_sum(), 2, ',', '.' );
            echo '<div class="notice notice-warning is-dismissible grloc-oss-notice">';
            echo '<p><strong>German Localizations &mdash; OSS Threshold Warning</strong></p>';
            echo '<p>Your cross-border EU B2C revenue (EUR ' . esc_html( $sum ) . ') has reached ';
            echo sprintf( '%.0f%%', $percentage ) . ' of the EUR 10,000 OSS threshold. ';
            echo 'Please monitor your sales and prepare for OSS registration.</p>';
            echo '</div>';
        }
    }
}
