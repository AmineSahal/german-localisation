<?php
/**
 * Settings export, import, and reset functionality.
 *
 * Provides AJAX handlers with nonce verification for exporting all grloc_* options
 * to JSON, importing from JSON with validation, and resetting to defaults.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Admin;

defined( 'ABSPATH' ) || exit;

final class SettingsExporter {

    /**
     * Options that must NOT be exported/imported (internal state).
     *
     * @var string[]
     */
    private const BLACKLIST = [
        'grloc_version',
        'grloc_setup_complete',
    ];

    public function __construct() {
        add_action( 'wp_ajax_grloc_export_settings', [ $this, 'ajax_export' ] );
        add_action( 'wp_ajax_grloc_import_settings', [ $this, 'ajax_import' ] );
        add_action( 'wp_ajax_grloc_reset_settings', [ $this, 'ajax_reset' ] );
    }

    /* ------------------------------------------------------------------
     * Export
     * ----------------------------------------------------------------*/

    /**
     * Query all grloc_* options and return as JSON download.
     */
    public static function export(): string {
        global $wpdb;

        $rows = $wpdb->get_results(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'grloc\_%' ORDER BY option_name",
            ARRAY_A
        );

        $data = [
            'plugin'     => 'german-localizations',
            'version'    => GRLOC_VERSION,
            'exported'   => gmdate( 'c' ),
            'site_url'   => get_site_url(),
            'settings'   => [],
        ];

        foreach ( $rows as $row ) {
            $key = $row['option_name'];
            if ( in_array( $key, self::BLACKLIST, true ) ) {
                continue;
            }
            $value = maybe_unserialize( $row['option_value'] );
            $data['settings'][ $key ] = $value;
        }

        return (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
    }

    /**
     * Import settings from a JSON string.
     *
     * @param string $json     Raw JSON content.
     * @param bool   $dry_run  If true, return a preview without applying changes.
     *
     * @return array{applied:int,skipped:int,preview:array<string,mixed>}
     *
     * @throws \InvalidArgumentException On invalid JSON or format.
     */
    public static function import( string $json, bool $dry_run = false ): array {
        $data = json_decode( $json, true );

        if ( ! is_array( $data ) ) {
            throw new \InvalidArgumentException( 'Invalid JSON format.' );
        }

        if ( ( $data['plugin'] ?? '' ) !== 'german-localizations' ) {
            throw new \InvalidArgumentException( 'This file was not exported from German Localizations.' );
        }

        if ( ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
            throw new \InvalidArgumentException( 'No settings found in import file.' );
        }

        $applied = 0;
        $skipped = 0;
        $preview = [];

        foreach ( $data['settings'] as $key => $value ) {
            // Validate key format — must start with grloc_.
            if ( ! str_starts_with( $key, 'grloc_' ) ) {
                ++$skipped;
                continue;
            }

            // Skip blacklisted.
            if ( in_array( $key, self::BLACKLIST, true ) ) {
                ++$skipped;
                continue;
            }

            $preview[ $key ] = $value;

            if ( ! $dry_run ) {
                update_option( $key, $value );
                ++$applied;
            }
        }

        return [
            'applied' => $applied,
            'skipped' => $skipped,
            'preview' => $preview,
        ];
    }

    /**
     * Delete all grloc_* options and re-apply installer defaults.
     */
    public static function reset(): void {
        global $wpdb;

        // Delete all grloc_* options except version.
        $wpdb->query(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'grloc\_%' AND option_name != 'grloc_version'"
        );

        // Re-run installer defaults.
        \GermanLocalizations\Installer::activate();
    }

    /* ------------------------------------------------------------------
     * AJAX handlers
     * ----------------------------------------------------------------*/

    public function ajax_export(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
        }

        $json = self::export();
        wp_send_json_success( [
            'json'     => $json,
            'filename' => 'grloc-settings-' . gmdate( 'Y-m-d' ) . '.json',
        ] );
    }

    public function ajax_import(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
        }

        $json    = wp_unslash( $_POST['json'] ?? '' );
        $dry_run = ( $_POST['dry_run'] ?? '0' ) === '1';

        if ( empty( $json ) ) {
            wp_send_json_error( [ 'message' => 'No import data provided.' ] );
        }

        try {
            $result = self::import( $json, $dry_run );
            wp_send_json_success( $result );
        } catch ( \InvalidArgumentException $e ) {
            wp_send_json_error( [ 'message' => $e->getMessage() ] );
        }
    }

    public function ajax_reset(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
        }

        self::reset();

        wp_send_json_success( [ 'message' => 'All settings have been reset to defaults.' ] );
    }
}
