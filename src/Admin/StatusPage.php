<?php
/**
 * WooCommerce Status page integration.
 *
 * Adds a "German Localizations" section to WooCommerce > Status showing
 * diagnostic information and configuration status for each module.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Admin;

defined( 'ABSPATH' ) || exit;

final class StatusPage {

    public function __construct() {
        add_action( 'woocommerce_system_status_report', [ $this, 'render' ] );
    }

    /**
     * Render the status report section.
     */
    public function render(): void {
        $data = $this->collect_diagnostics();
        ?>
        <table class="wc_status_table widefat" cellspacing="0">
            <thead>
                <tr>
                    <th colspan="3" data-export-label="German Localizations">
                        <h2>German Localizations</h2>
                    </th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $data as $section ) : ?>
                    <tr>
                        <td colspan="3"><strong><?php echo esc_html( $section['heading'] ); ?></strong></td>
                    </tr>
                    <?php foreach ( $section['rows'] as $row ) : ?>
                        <tr>
                            <td data-export-label="<?php echo esc_attr( $row['label'] ); ?>">
                                <?php echo esc_html( $row['label'] ); ?>
                            </td>
                            <td class="help">&nbsp;</td>
                            <td>
                                <?php if ( isset( $row['status'] ) ) : ?>
                                    <?php echo $row['status'] === 'ok' ? '<mark class="yes"><span class="dashicons dashicons-yes"></span></mark>' : ''; ?>
                                    <?php echo $row['status'] === 'warning' ? '<mark class="no"><span class="dashicons dashicons-warning"></span></mark>' : ''; ?>
                                    <?php echo $row['status'] === 'error' ? '<mark class="error"><span class="dashicons dashicons-no"></span></mark>' : ''; ?>
                                <?php endif; ?>
                                <?php echo wp_kses_post( $row['value'] ); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Collect all diagnostic data.
     *
     * @return array<int,array{heading:string,rows:array<int,array{label:string,value:string,status?:string}>}>
     */
    private function collect_diagnostics(): array {
        return [
            $this->section_environment(),
            $this->section_configuration(),
            $this->section_issues(),
        ];
    }

    /* ------------------------------------------------------------------
     * Environment
     * ----------------------------------------------------------------*/

    private function section_environment(): array {
        $hpos_enabled = false;
        if ( class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) ) {
            $hpos_enabled = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        }

        $block_checkout = false;
        if ( function_exists( 'has_block' ) && class_exists( \WC_Blocks_Utils::class ) ) {
            $checkout_page_id = (int) get_option( 'woocommerce_checkout_page_id', 0 );
            if ( $checkout_page_id > 0 ) {
                $block_checkout = has_block( 'woocommerce/checkout', $checkout_page_id );
            }
        }

        $rows = [
            [
                'label'  => 'Plugin Version',
                'value'  => GRLOC_VERSION,
                'status' => 'ok',
            ],
            [
                'label'  => 'PHP Version',
                'value'  => PHP_VERSION,
                'status' => version_compare( PHP_VERSION, '8.3', '>=' ) ? 'ok' : 'error',
            ],
            [
                'label'  => 'WooCommerce Version',
                'value'  => defined( 'WC_VERSION' ) ? WC_VERSION : 'N/A',
                'status' => defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '10.5', '>=' ) ? 'ok' : 'warning',
            ],
            [
                'label'  => 'HPOS Enabled',
                'value'  => $hpos_enabled ? 'Yes' : 'No',
                'status' => 'ok',
            ],
            [
                'label'  => 'Block Checkout',
                'value'  => $block_checkout ? 'Yes' : 'No (Classic Shortcode)',
                'status' => 'ok',
            ],
            [
                'label'  => 'OpenSSL Extension',
                'value'  => extension_loaded( 'openssl' ) ? 'Loaded' : 'Not loaded',
                'status' => extension_loaded( 'openssl' ) ? 'ok' : 'error',
            ],
            [
                'label'  => 'DOM Extension',
                'value'  => extension_loaded( 'dom' ) ? 'Loaded' : 'Not loaded',
                'status' => extension_loaded( 'dom' ) ? 'ok' : 'error',
            ],
            [
                'label'  => 'Setup Wizard',
                'value'  => get_option( 'grloc_setup_complete' ) ? 'Completed' : 'Not completed',
                'status' => get_option( 'grloc_setup_complete' ) ? 'ok' : 'warning',
            ],
        ];

        return [
            'heading' => 'Environment',
            'rows'    => $rows,
        ];
    }

    /* ------------------------------------------------------------------
     * Configuration
     * ----------------------------------------------------------------*/

    private function section_configuration(): array {
        $modules = [
            [
                'label'  => 'Price Display',
                'value'  => $this->is_yes( 'grloc_show_tax_info' ) && $this->is_yes( 'grloc_show_shipping_info' ) ? 'Configured' : 'Partial',
                'status' => $this->is_yes( 'grloc_show_tax_info' ) && $this->is_yes( 'grloc_show_shipping_info' ) ? 'ok' : 'warning',
            ],
            [
                'label'  => 'Checkout Button',
                'value'  => get_option( 'grloc_checkout_button_text', '' ) ?: 'Not set',
                'status' => ! empty( get_option( 'grloc_checkout_button_text', '' ) ) ? 'ok' : 'error',
            ],
            [
                'label'  => 'Small Business Mode',
                'value'  => $this->is_yes( 'grloc_small_business' ) ? 'Active' : 'Inactive',
                'status' => 'ok',
            ],
            [
                'label'  => 'OSS Mode',
                'value'  => $this->is_yes( 'grloc_oss_enabled' ) ? 'Active' : 'Inactive',
                'status' => 'ok',
            ],
            [
                'label'  => 'Double Opt-In',
                'value'  => $this->is_yes( 'grloc_doi_enabled' ) ? 'Active' : 'Inactive',
                'status' => 'ok',
            ],
            [
                'label'  => 'EPR Module',
                'value'  => $this->is_yes( 'grloc_epr_enabled' ) ? 'Active' : 'Inactive',
                'status' => $this->is_yes( 'grloc_epr_enabled' ) && empty( get_option( 'grloc_lucid_number', '' ) ) ? 'warning' : 'ok',
            ],
            [
                'label'  => 'LUCID Number',
                'value'  => get_option( 'grloc_lucid_number', '' ) ?: 'Not set',
                'status' => ! empty( get_option( 'grloc_lucid_number', '' ) ) ? 'ok' : ( $this->is_yes( 'grloc_epr_enabled' ) ? 'error' : 'ok' ),
            ],
            [
                'label'  => 'GPSR Module',
                'value'  => $this->is_yes( 'grloc_gpsr_enabled' ) ? 'Active' : 'Inactive',
                'status' => 'ok',
            ],
        ];

        // Legal pages status.
        $pages = [
            'grloc_terms_page_id'           => 'Terms Page',
            'grloc_revocation_page_id'      => 'Revocation Page',
            'grloc_privacy_page_id'         => 'Privacy Page',
            'grloc_imprint_page_id'         => 'Imprint Page',
            'grloc_shipping_costs_page_id'  => 'Shipping Costs Page',
            'grloc_payment_methods_page_id' => 'Payment Methods Page',
        ];

        foreach ( $pages as $opt => $label ) {
            $page_id = (int) get_option( $opt, 0 );
            $status  = 'error';
            $value   = 'Not set';

            if ( $page_id > 0 ) {
                $post_status = get_post_status( $page_id );
                $value       = $post_status ? ucfirst( $post_status ) . " (ID: {$page_id})" : 'Invalid';
                $status      = $post_status === 'publish' ? 'ok' : ( $post_status ? 'warning' : 'error' );
            }

            $modules[] = [
                'label'  => $label,
                'value'  => $value,
                'status' => $status,
            ];
        }

        return [
            'heading' => 'Configuration',
            'rows'    => $modules,
        ];
    }

    /* ------------------------------------------------------------------
     * Issues
     * ----------------------------------------------------------------*/

    private function section_issues(): array {
        $issues = [];

        // Check for legal pages not published.
        $page_options = [
            'grloc_terms_page_id',
            'grloc_revocation_page_id',
            'grloc_privacy_page_id',
            'grloc_imprint_page_id',
        ];
        $unpublished = 0;
        foreach ( $page_options as $opt ) {
            $id = (int) get_option( $opt, 0 );
            if ( $id <= 0 || get_post_status( $id ) !== 'publish' ) {
                ++$unpublished;
            }
        }
        if ( $unpublished > 0 ) {
            $issues[] = [
                'label'  => 'Unpublished Legal Pages',
                'value'  => "{$unpublished} required legal page(s) are not published.",
                'status' => 'warning',
            ];
        }

        // Check checkout button.
        if ( empty( get_option( 'grloc_checkout_button_text', '' ) ) ) {
            $issues[] = [
                'label'  => 'Checkout Button',
                'value'  => 'No custom checkout button text configured. German law requires a binding order indication.',
                'status' => 'error',
            ];
        }

        // Check EPR without LUCID.
        if ( $this->is_yes( 'grloc_epr_enabled' ) && empty( get_option( 'grloc_lucid_number', '' ) ) ) {
            $issues[] = [
                'label'  => 'EPR / LUCID',
                'value'  => 'EPR module is active but no LUCID number is configured.',
                'status' => 'error',
            ];
        }

        // Check PHP extensions.
        foreach ( [ 'openssl', 'dom' ] as $ext ) {
            if ( ! extension_loaded( $ext ) ) {
                $issues[] = [
                    'label'  => 'Missing Extension',
                    'value'  => "PHP extension '{$ext}' is not loaded. Some features may not work.",
                    'status' => 'error',
                ];
            }
        }

        if ( empty( $issues ) ) {
            $issues[] = [
                'label'  => 'Status',
                'value'  => 'No issues detected.',
                'status' => 'ok',
            ];
        }

        return [
            'heading' => 'Detected Issues',
            'rows'    => $issues,
        ];
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ----------------------------------------------------------------*/

    private function is_yes( string $option ): bool {
        return get_option( $option, 'no' ) === 'yes';
    }
}
