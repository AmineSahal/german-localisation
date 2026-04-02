<?php
/**
 * OSS (One-Stop-Shop) orchestrator.
 *
 * Manages OSS participation mode and initializes sub-modules accordingly.
 * Three modes: 'not_participating', 'observing', 'participating'.
 *
 * @package GermanLocalizations\OSS
 */

namespace GermanLocalizations\OSS;

defined( 'ABSPATH' ) || exit;

final class Controller {

    /** @var string One of: not_participating, observing, participating */
    private string $status;

    private static ?self $instance = null;

    private ?ThresholdMonitor $threshold_monitor = null;
    private ?TaxRateManager $tax_rate_manager = null;
    private ?ReportGenerator $report_generator = null;
    private ?CSVExporter $csv_exporter = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->status = $this->resolve_status();
        $this->init_modules();
    }

    /**
     * Resolve the current OSS status from options.
     *
     * Supports both the dedicated status option and the legacy enabled flag.
     */
    private function resolve_status(): string {
        $status = get_option( 'grloc_oss_status', '' );

        if ( in_array( $status, [ 'not_participating', 'observing', 'participating' ], true ) ) {
            return $status;
        }

        // Fallback: map legacy grloc_oss_enabled to new status.
        $enabled = get_option( 'grloc_oss_enabled', 'no' );
        return $enabled === 'yes' ? 'participating' : 'not_participating';
    }

    /**
     * Initialize sub-modules based on the current participation status.
     */
    private function init_modules(): void {
        if ( $this->status === 'not_participating' ) {
            return;
        }

        // Both observing and participating need threshold monitoring.
        $this->threshold_monitor = new ThresholdMonitor();

        if ( $this->status === 'participating' ) {
            $this->tax_rate_manager = new TaxRateManager();
            $this->report_generator = new ReportGenerator();
            $this->csv_exporter     = new CSVExporter();

            // Ensure EU tax rates are applied when participating.
            $this->ensure_eu_rates();
        }
    }

    /**
     * Ensure EU tax rates are present in WooCommerce.
     *
     * Triggers a refresh if rates have never been imported or are older than 90 days.
     */
    private function ensure_eu_rates(): void {
        if ( ! $this->tax_rate_manager instanceof TaxRateManager ) {
            return;
        }

        $last_updated = (int) get_option( 'grloc_eu_rates_updated', 0 );
        $ninety_days  = 90 * DAY_IN_SECONDS;

        if ( $last_updated === 0 || ( time() - $last_updated ) > $ninety_days ) {
            // Schedule for next page load to avoid slowing down the current request.
            if ( ! wp_next_scheduled( 'grloc_oss_rate_sync' ) ) {
                wp_schedule_single_event( time() + 10, 'grloc_oss_rate_sync' );
            }
        }

        add_action( 'grloc_oss_rate_sync', [ $this->tax_rate_manager, 'refresh_eu_rates' ] );
    }

    /**
     * Get the current OSS participation status.
     */
    public function get_status(): string {
        return $this->status;
    }

    /**
     * Check whether OSS is actively participating (EU rates applied).
     */
    public function is_participating(): bool {
        return $this->status === 'participating';
    }

    /**
     * Check whether OSS is in observation mode (threshold tracking only).
     */
    public function is_observing(): bool {
        return $this->status === 'observing';
    }

    public function get_threshold_monitor(): ?ThresholdMonitor {
        return $this->threshold_monitor;
    }

    public function get_tax_rate_manager(): ?TaxRateManager {
        return $this->tax_rate_manager;
    }

    public function get_report_generator(): ?ReportGenerator {
        return $this->report_generator;
    }

    public function get_csv_exporter(): ?CSVExporter {
        return $this->csv_exporter;
    }
}
