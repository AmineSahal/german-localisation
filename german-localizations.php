<?php
/**
 * Plugin Name: German Localizations for WooCommerce
 * Plugin URI:  https://example.com/german-localizations
 * Description: Comprehensive German legal compliance for WooCommerce: price display, checkout, emails, tax/OSS, EPR, GPSR, and more.
 * Version:     1.0.0
 * Author:      Your Company
 * Author URI:  https://example.com
 * License:     Proprietary
 * License URI: https://example.com/license
 * Requires at least: 6.9
 * Tested up to: 6.9
 * Requires PHP: 8.3
 * WC requires at least: 10.5
 * WC tested up to: 10.5
 * Requires Plugins: woocommerce
 *
 * @package GermanLocalizations
 */

defined( 'ABSPATH' ) || exit;

define( 'GRLOC_VERSION', '1.0.0' );
define( 'GRLOC_FILE', __FILE__ );
define( 'GRLOC_PATH', plugin_dir_path( __FILE__ ) );
define( 'GRLOC_URL', plugin_dir_url( __FILE__ ) );

require_once GRLOC_PATH . 'src/Autoloader.php';
\GermanLocalizations\Autoloader::register();

add_action( 'plugins_loaded', static function (): void {
    \GermanLocalizations\Plugin::instance();
}, 10 );

register_activation_hook( __FILE__, [ \GermanLocalizations\Installer::class, 'activate' ] );

register_deactivation_hook( __FILE__, static function (): void {
    wp_clear_scheduled_hook( 'grloc_daily_cleanup' );
    wp_clear_scheduled_hook( 'grloc_oss_rate_sync' );
    \GermanLocalizations\OSS\ThresholdMonitor::unschedule();
    flush_rewrite_rules();
} );
