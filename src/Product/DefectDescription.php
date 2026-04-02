<?php
/**
 * Defect Description handling.
 *
 * Manages and displays defect descriptions for used goods and defective
 * copies, as required by German consumer protection law.
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class DefectDescription {

    /**
     * Register hooks.
     */
    public static function init(): void {
        add_action( 'woocommerce_single_product_summary', [ self::class, 'maybe_display' ], 26 );
    }

    /**
     * Get the defect description for a product.
     *
     * @param int $product_id The product ID.
     * @return string The defect description text, or empty string.
     */
    public static function get_defect_description( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        $decorator = Factory::create( $product );

        // Only return description for defective copies or used goods.
        if ( ! $decorator->get_is_defective_copy() && ! $decorator->get_is_used_good() ) {
            return '';
        }

        return $decorator->get_defect_description();
    }

    /**
     * Render the defect description for a product.
     *
     * Loads the template from templates/single-product/defect-description.php
     * with theme override support.
     *
     * @param int $product_id The product ID.
     */
    public static function render( int $product_id ): void {
        $description = self::get_defect_description( $product_id );

        if ( '' === $description ) {
            return;
        }

        $product   = wc_get_product( $product_id );
        $decorator = Factory::create( $product );

        $template_args = [
            'description'       => $description,
            'product_id'        => $product_id,
            'is_defective_copy' => $decorator->get_is_defective_copy(),
            'is_used_good'      => $decorator->get_is_used_good(),
        ];

        // Theme override.
        $theme_template = get_stylesheet_directory() . '/german-localizations/single-product/defect-description.php';
        if ( file_exists( $theme_template ) ) {
            extract( $template_args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
            include $theme_template;
            return;
        }

        // Plugin template.
        $plugin_template = GRLOC_PATH . 'templates/single-product/defect-description.php';
        if ( file_exists( $plugin_template ) ) {
            extract( $template_args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
            include $plugin_template;
            return;
        }

        // Inline fallback.
        self::render_inline( $template_args );
    }

    /**
     * Inline fallback renderer.
     *
     * @param array<string, mixed> $args Template arguments.
     */
    private static function render_inline( array $args ): void {
        $label = $args['is_defective_copy'] ? 'Defect description' : 'Condition notes';

        printf(
            '<div class="grloc-defect-description"><strong>%s:</strong> <span class="grloc-defect-description-text">%s</span></div>',
            esc_html( $label ),
            wp_kses_post( $args['description'] )
        );
    }

    /**
     * Action callback: conditionally display defect description on single product page.
     */
    public static function maybe_display(): void {
        global $product;

        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        self::render( $product->get_id() );
    }

    /**
     * Set the defect description for a product.
     *
     * @param int    $product_id  The product ID.
     * @param string $description The defect description text.
     */
    public static function set_defect_description( int $product_id, string $description ): void {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        $decorator = Factory::create( $product );
        $decorator->set_defect_description( $description );
        $decorator->save();
    }
}
