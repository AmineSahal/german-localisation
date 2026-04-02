<?php
/**
 * Main plugin orchestrator.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations;

defined( 'ABSPATH' ) || exit;

final class Plugin {

    private static ?self $instance = null;

    private bool $wc_active = false;

    /** @var string[] Missing PHP extensions. */
    private array $missing_extensions = [];

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->check_extensions();
        $this->wc_active = class_exists( \WooCommerce::class );

        // Declare HPOS & Block Checkout compat before WC init.
        add_action( 'before_woocommerce_init', [ $this, 'declare_compatibility' ] );

        if ( ! $this->wc_active ) {
            add_action( 'admin_notices', [ $this, 'notice_wc_missing' ] );
            return;
        }

        if ( $this->missing_extensions ) {
            add_action( 'admin_notices', [ $this, 'notice_missing_extensions' ] );
        }

        // Register taxonomies early so rewrite rules work.
        add_action( 'init', [ $this, 'register_taxonomies' ], 5 );

        // Initialize modules.
        add_action( 'init', [ $this, 'init_modules' ], 10 );

        // Frontend assets.
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );

        // Admin assets.
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );

        // Self-deactivate when WC is deactivated.
        add_action( 'deactivated_plugin', [ $this, 'maybe_deactivate_self' ] );
    }

    // Prevent cloning / unserialization.
    private function __clone() {}
    public function __wakeup(): void {
        throw new \RuntimeException( 'Cannot unserialize singleton.' );
    }

    /* ------------------------------------------------------------------
     * Compatibility declarations
     * ----------------------------------------------------------------*/

    public function declare_compatibility(): void {
        if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
                'custom_order_tables',
                GRLOC_FILE,
                true
            );
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
                'cart_checkout_blocks',
                GRLOC_FILE,
                true
            );
        }
    }

    /* ------------------------------------------------------------------
     * Extension checks
     * ----------------------------------------------------------------*/

    private function check_extensions(): void {
        $required = [ 'openssl', 'dom' ];
        foreach ( $required as $ext ) {
            if ( ! extension_loaded( $ext ) ) {
                $this->missing_extensions[] = $ext;
            }
        }
    }

    /* ------------------------------------------------------------------
     * Taxonomy registration
     * ----------------------------------------------------------------*/

    public function register_taxonomies(): void {
        $taxonomies = [
            'grloc_delivery_time' => [
                'label'  => 'Delivery Times',
                'object' => 'product',
                'slug'   => 'delivery-time',
            ],
            'grloc_unit' => [
                'label'  => 'Units',
                'object' => 'product',
                'slug'   => 'unit',
            ],
            'grloc_price_label' => [
                'label'  => 'Price Labels',
                'object' => 'product',
                'slug'   => 'price-label',
            ],
            'grloc_manufacturer' => [
                'label'  => 'Manufacturers',
                'object' => 'product',
                'slug'   => 'manufacturer',
            ],
            'grloc_deposit_type' => [
                'label'  => 'Deposit Types',
                'object' => 'product',
                'slug'   => 'deposit-type',
            ],
            'grloc_nutrient' => [
                'label'  => 'Nutrients',
                'object' => 'product',
                'slug'   => 'nutrient',
            ],
            'grloc_allergen' => [
                'label'  => 'Allergens',
                'object' => 'product',
                'slug'   => 'allergen',
            ],
        ];

        foreach ( $taxonomies as $name => $args ) {
            register_taxonomy( $name, $args['object'], [
                'labels' => [
                    'name'          => $args['label'],
                    'singular_name' => rtrim( $args['label'], 's' ),
                    'add_new_item'  => 'Add New ' . rtrim( $args['label'], 's' ),
                    'edit_item'     => 'Edit ' . rtrim( $args['label'], 's' ),
                    'search_items'  => 'Search ' . $args['label'],
                    'not_found'     => 'No ' . strtolower( $args['label'] ) . ' found.',
                ],
                'public'             => false,
                'show_ui'            => true,
                'show_in_rest'       => true,
                'show_admin_column'  => false,
                'hierarchical'       => false,
                'rewrite'            => [ 'slug' => $args['slug'] ],
                'show_in_quick_edit' => false,
                'meta_box_cb'        => false,
            ] );
        }
    }

    /* ------------------------------------------------------------------
     * Module initialization
     * ----------------------------------------------------------------*/

    public function init_modules(): void {
        // Tax module (front-end and admin).
        Tax\Controller::instance();

        // OSS module (front-end and admin).
        OSS\Controller::instance();

        // Admin controllers.
        if ( is_admin() ) {
            new Admin\SettingsController();
            new Admin\ProductEditor();
            new Admin\OrderColumns();
            new Admin\StatusPage();
            new Admin\SettingsExporter();
            Admin\Dashboard::instance();

            // Setup wizard (only when not yet completed).
            if ( ! get_option( 'grloc_setup_complete' ) ) {
                new Admin\SetupWizard();
            }
        }
    }

    /* ------------------------------------------------------------------
     * Asset loading
     * ----------------------------------------------------------------*/

    public function enqueue_frontend_assets(): void {
        if ( ! is_woocommerce() && ! is_cart() && ! is_checkout() && ! is_product() ) {
            return;
        }

        $css_file = GRLOC_PATH . 'assets/css/frontend.css';
        if ( file_exists( $css_file ) ) {
            wp_enqueue_style(
                'grloc-frontend',
                GRLOC_URL . 'assets/css/frontend.css',
                [],
                GRLOC_VERSION
            );
        }

        $js_file = GRLOC_PATH . 'assets/js/frontend.js';
        if ( file_exists( $js_file ) ) {
            wp_enqueue_script(
                'grloc-frontend',
                GRLOC_URL . 'assets/js/frontend.js',
                [],
                GRLOC_VERSION,
                true
            );
        }
    }

    public function enqueue_admin_assets( string $hook ): void {
        $screen = get_current_screen();
        $is_grloc_page = str_contains( $hook, 'german-localizations' )
            || ( $screen && str_contains( (string) $screen->id, 'german-localizations' ) )
            || ( isset( $_GET['page'] ) && str_starts_with( sanitize_text_field( $_GET['page'] ), 'grloc' ) ) // phpcs:ignore WordPress.Security.NonceVerification
            || ( isset( $_GET['tab'] ) && $_GET['tab'] === 'german_localizations' ); // phpcs:ignore WordPress.Security.NonceVerification

        $is_product_page = $screen && in_array( $screen->id, [ 'product', 'edit-product' ], true );
        $is_order_page   = $screen && in_array( $screen->id, [ 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ], true );

        if ( ! $is_grloc_page && ! $is_product_page && ! $is_order_page ) {
            return;
        }

        wp_enqueue_style(
            'grloc-admin',
            GRLOC_URL . 'src/Admin/assets/admin.css',
            [],
            GRLOC_VERSION
        );

        wp_enqueue_script(
            'grloc-admin',
            GRLOC_URL . 'src/Admin/assets/admin.js',
            [],
            GRLOC_VERSION,
            true
        );

        wp_localize_script( 'grloc-admin', 'grlocAdmin', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'grloc_admin_nonce' ),
        ] );
    }

    /* ------------------------------------------------------------------
     * WooCommerce dependency guard
     * ----------------------------------------------------------------*/

    public function maybe_deactivate_self( string $plugin ): void {
        if ( str_contains( $plugin, 'woocommerce.php' ) ) {
            deactivate_plugins( plugin_basename( GRLOC_FILE ) );
            add_action( 'admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>';
                echo '<strong>German Localizations for WooCommerce</strong> has been deactivated because WooCommerce was deactivated.';
                echo '</p></div>';
            } );
        }
    }

    /* ------------------------------------------------------------------
     * Admin notices
     * ----------------------------------------------------------------*/

    public function notice_wc_missing(): void {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>German Localizations for WooCommerce</strong> requires WooCommerce 10.5 or later to be installed and active.';
        echo '</p></div>';
    }

    public function notice_missing_extensions(): void {
        $list = implode( ', ', $this->missing_extensions );
        echo '<div class="notice notice-warning"><p>';
        echo '<strong>German Localizations for WooCommerce</strong> requires the following PHP extensions for full functionality: <code>' . esc_html( $list ) . '</code>. ';
        echo 'Some features have been disabled.';
        echo '</p></div>';
    }
}
