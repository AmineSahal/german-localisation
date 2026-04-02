<?php
/**
 * Compatibility Manager.
 *
 * Auto-detects active plugins and themes on `plugins_loaded`, then
 * conditionally loads compatibility classes to resolve conflicts.
 *
 * @package GermanLocalizations\Compatibility
 */

namespace GermanLocalizations\Compatibility;

defined( 'ABSPATH' ) || exit;

final class Manager {

    private static ?self $instance = null;

    /** @var string[] Loaded compatibility class names for status reporting. */
    private array $loaded = [];

    /**
     * Known plugin compatibility mappings.
     *
     * Key: plugin basename (main file path relative to plugins dir).
     * Value: compatibility class name (within this namespace).
     */
    private const PLUGIN_COMPAT_MAP = [
        'sitepress-multilingual-cms/sitepress.php' => WPMLCompat::class,
        'polylang/polylang.php'                    => PolylangCompat::class,
        'polylang-pro/polylang.php'                => PolylangCompat::class,
    ];

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    /**
     * Detect environment and load applicable compatibility modules.
     * Should be called on `plugins_loaded` with a late priority.
     */
    public function init(): void {
        $this->load_plugin_compat();
        $this->load_theme_compat();

        /**
         * Allow third-party plugins to register their own compatibility modules.
         *
         * @param Manager $manager The compatibility manager instance.
         */
        do_action( 'grloc_compatibility_init', $this );
    }

    /* ------------------------------------------------------------------
     * Plugin Compatibility
     * ----------------------------------------------------------------*/

    /**
     * Check each known plugin and load its compatibility class if active.
     */
    private function load_plugin_compat(): void {
        foreach ( self::PLUGIN_COMPAT_MAP as $plugin_basename => $compat_class ) {
            if ( ! $this->is_plugin_active( $plugin_basename ) ) {
                continue;
            }

            if ( ! class_exists( $compat_class ) ) {
                continue;
            }

            /** @var WPMLCompat|PolylangCompat $instance */
            $instance = new $compat_class();
            $instance->init();

            $this->loaded[] = $compat_class;
        }
    }

    /* ------------------------------------------------------------------
     * Theme Compatibility
     * ----------------------------------------------------------------*/

    /**
     * Load theme-specific compatibility adjustments.
     */
    private function load_theme_compat(): void {
        $theme_slug = $this->get_active_theme();

        if ( '' === $theme_slug ) {
            return;
        }

        $theme_compat = new ThemeCompat();
        $adjustments  = $theme_compat->get_adjustments( $theme_slug );

        if ( [] === $adjustments ) {
            return;
        }

        $theme_compat->apply( $adjustments );
        $this->loaded[] = ThemeCompat::class . '::' . $theme_slug;
    }

    /* ------------------------------------------------------------------
     * Detection Helpers
     * ----------------------------------------------------------------*/

    /**
     * Check whether a plugin is active.
     *
     * Wraps WordPress's `is_plugin_active()` with a guard for non-admin
     * contexts where the function may not be loaded yet.
     *
     * @param string $plugin Plugin basename (e.g. 'woocommerce/woocommerce.php').
     */
    public function is_plugin_active( string $plugin ): bool {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active( $plugin );
    }

    /**
     * Get the active theme's slug.
     *
     * Returns the parent theme slug if a child theme is active, since
     * compatibility adjustments target parent theme behavior.
     */
    public function get_active_theme(): string {
        $theme = wp_get_theme();

        if ( ! $theme->exists() ) {
            return '';
        }

        // Use the parent theme slug for child themes.
        $parent = $theme->parent();
        if ( $parent instanceof \WP_Theme && $parent->exists() ) {
            return $parent->get_stylesheet();
        }

        return $theme->get_stylesheet();
    }

    /**
     * Check whether a specific compatibility module was loaded.
     *
     * @param string $class_name Fully-qualified class name.
     */
    public function is_loaded( string $class_name ): bool {
        return in_array( $class_name, $this->loaded, true );
    }

    /**
     * Get all loaded compatibility module names.
     *
     * @return string[]
     */
    public function get_loaded(): array {
        return $this->loaded;
    }

    /**
     * Get a status summary for the admin dashboard.
     *
     * @return array<string, array{active: bool, label: string}>
     */
    public function get_status(): array {
        $status = [];

        foreach ( self::PLUGIN_COMPAT_MAP as $plugin_basename => $compat_class ) {
            $slug   = dirname( $plugin_basename );
            $active = $this->is_plugin_active( $plugin_basename );
            $loaded = in_array( $compat_class, $this->loaded, true );

            $label = match ( true ) {
                $active && $loaded  => 'Active and compatible',
                $active && ! $loaded => 'Active but compatibility class missing',
                default              => 'Not installed',
            };

            $status[ $slug ] = [
                'active' => $active && $loaded,
                'label'  => $label,
            ];
        }

        $theme_slug = $this->get_active_theme();
        $theme_key  = ThemeCompat::class . '::' . $theme_slug;
        $status['theme_' . $theme_slug] = [
            'active' => in_array( $theme_key, $this->loaded, true ),
            'label'  => sprintf( 'Theme: %s', $theme_slug ),
        ];

        return $status;
    }
}
