<?php
/**
 * Shopmark model class.
 *
 * Represents a single shopmark (legal annotation) that can be attached
 * to various WooCommerce product display locations.
 *
 * @package GermanLocalizations\Shopmarks
 */

namespace GermanLocalizations\Shopmarks;

defined( 'ABSPATH' ) || exit;

final class Shopmark {

    /**
     * @param string   $type       Unique identifier, e.g. 'unit_price', 'delivery_time'.
     * @param string   $location   Display location: 'single_product', 'loop', 'cart', 'checkout', 'mini_cart'.
     * @param string   $hook       WordPress/WooCommerce action hook name.
     * @param int      $priority   Hook priority.
     * @param callable $callback   Render callback. Receives WC_Product as first argument.
     * @param string   $template   Relative template path (e.g. 'single-product/unit-price.php').
     * @param bool     $is_enabled Whether this shopmark is currently active.
     */
    public function __construct(
        private readonly string $type,
        private readonly string $location,
        private string $hook,
        private int $priority,
        private $callback,
        private readonly string $template = '',
        private bool $is_enabled = true,
    ) {}

    public function get_type(): string {
        return $this->type;
    }

    public function get_location(): string {
        return $this->location;
    }

    public function get_hook(): string {
        return $this->hook;
    }

    public function set_hook( string $hook ): void {
        $this->hook = $hook;
    }

    public function get_priority(): int {
        return $this->priority;
    }

    public function set_priority( int $priority ): void {
        $this->priority = $priority;
    }

    public function get_callback(): callable {
        return $this->callback;
    }

    public function set_callback( callable $callback ): void {
        $this->callback = $callback;
    }

    public function get_template(): string {
        return $this->template;
    }

    public function is_enabled(): bool {
        return $this->is_enabled;
    }

    public function set_enabled( bool $enabled ): void {
        $this->is_enabled = $enabled;
    }

    /**
     * Render this shopmark.
     *
     * If a callback is set it is invoked directly. Otherwise the template is
     * loaded via wc_get_template() so themes can override it.
     *
     * @param \WC_Product|null $product Optional product context.
     */
    public function render( ?\WC_Product $product = null ): void {
        if ( is_callable( $this->callback ) ) {
            call_user_func( $this->callback, $product );
            return;
        }

        if ( '' !== $this->template ) {
            $template_path = $this->resolve_template_path();
            if ( '' !== $template_path && file_exists( $template_path ) ) {
                $shopmark = $this;
                include $template_path;
            }
        }
    }

    /**
     * Resolve the template file path.
     *
     * Checks the active theme first (under german-localizations/), then falls
     * back to the plugin templates/ directory.
     */
    private function resolve_template_path(): string {
        if ( '' === $this->template ) {
            return '';
        }

        // Theme override: wp-content/themes/{theme}/german-localizations/{template}.
        $theme_path = get_stylesheet_directory() . '/german-localizations/' . $this->template;
        if ( file_exists( $theme_path ) ) {
            return $theme_path;
        }

        // Plugin default.
        $plugin_path = GRLOC_PATH . 'templates/' . $this->template;
        if ( file_exists( $plugin_path ) ) {
            return $plugin_path;
        }

        return '';
    }
}
