<?php
/**
 * Shopmark Renderer.
 *
 * Handles rendering shopmarks both in classic WooCommerce templates and inside
 * WooCommerce product blocks (Gutenberg blocks).
 *
 * @package GermanLocalizations\Shopmarks
 */

namespace GermanLocalizations\Shopmarks;

defined( 'ABSPATH' ) || exit;

final class Renderer {

    /** Block types that display product prices. */
    private const PRICE_BLOCK_TYPES = [
        'woocommerce/product-price',
        'woocommerce/product-collection',
        'woocommerce/all-products',
    ];

    /**
     * Initialise block rendering hooks.
     */
    public static function init(): void {
        foreach ( self::PRICE_BLOCK_TYPES as $block_type ) {
            add_filter(
                'render_block_' . $block_type,
                [ self::class, 'inject_shopmarks_into_block' ],
                10,
                2,
            );
        }
    }

    /**
     * Render a shopmark for a given product, returning the HTML string.
     *
     * Uses wc_get_template() resolution order:
     *   1. Theme: {theme}/german-localizations/{template}
     *   2. Plugin: templates/{template}
     *
     * @param Shopmark     $shopmark The shopmark to render.
     * @param \WC_Product  $product  The product context.
     * @return string Rendered HTML.
     */
    public static function render_shopmark( Shopmark $shopmark, \WC_Product $product ): string {
        ob_start();

        if ( is_callable( $shopmark->get_callback() ) ) {
            call_user_func( $shopmark->get_callback(), $product );
        } elseif ( '' !== $shopmark->get_template() ) {
            wc_get_template(
                $shopmark->get_template(),
                [
                    'product'  => $product,
                    'shopmark' => $shopmark,
                ],
                'german-localizations/',
                GRLOC_PATH . 'templates/',
            );
        }

        return ob_get_clean() ?: '';
    }

    /**
     * Inject shopmark HTML into a rendered product block.
     *
     * Uses DOMDocument to locate the price element by class name and appends
     * shopmark HTML immediately after it.
     *
     * @param string               $block_content The rendered block HTML.
     * @param array<string, mixed> $block         The parsed block data.
     * @return string Modified block HTML.
     */
    public static function inject_shopmarks_into_block( string $block_content, array $block ): string {
        // Determine which product we are rendering for.
        $product = self::resolve_product_from_block( $block );
        if ( ! $product instanceof \WC_Product ) {
            return $block_content;
        }

        // Collect enabled shopmarks for the single_product location (blocks are
        // treated like single product view by default).
        $location   = self::determine_block_location( $block );
        $shopmarks  = Registry::get( $location );
        if ( [] === $shopmarks ) {
            return $block_content;
        }

        // Build combined shopmark HTML.
        $shopmark_html = '';
        foreach ( $shopmarks as $shopmark ) {
            if ( ! $shopmark->is_enabled() ) {
                continue;
            }
            $shopmark_html .= self::render_shopmark( $shopmark, $product );
        }

        if ( '' === $shopmark_html ) {
            return $block_content;
        }

        return self::append_after_price_element( $block_content, $shopmark_html );
    }

    /**
     * Parse the block HTML and append shopmark HTML after the price element.
     *
     * Uses DOMDocument + XPath to find the price container, then inserts the
     * shopmark HTML immediately after it.
     */
    private static function append_after_price_element( string $block_html, string $shopmark_html ): string {
        if ( '' === trim( $block_html ) ) {
            return $block_html;
        }

        // Suppress libxml errors for potentially malformed HTML.
        $use_errors = libxml_use_internal_errors( true );

        $doc = new \DOMDocument();
        // Wrap in a root element and use UTF-8 meta to handle encoding.
        $wrapped = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"></head><body>' . $block_html . '</body></html>';
        $doc->loadHTML( $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );

        $xpath = new \DOMXPath( $doc );

        // Find the price container element.
        $price_nodes = $xpath->query( "//div[contains(@class, 'wc-block-components-product-price')]" );

        if ( false === $price_nodes || 0 === $price_nodes->length ) {
            // Fallback: try a span-based price element.
            $price_nodes = $xpath->query( "//span[contains(@class, 'wc-block-components-product-price')]" );
        }

        if ( false === $price_nodes || 0 === $price_nodes->length ) {
            // No price element found; append after entire content.
            libxml_clear_errors();
            libxml_use_internal_errors( $use_errors );
            return $block_html . $shopmark_html;
        }

        // Insert after the first price node.
        $price_node = $price_nodes->item( 0 );

        // Create a document fragment for the shopmark HTML.
        $fragment = $doc->createDocumentFragment();
        // Wrap in a container div for clean insertion.
        $wrapper_html = '<div class="grloc-shopmarks-block">' . $shopmark_html . '</div>';
        $fragment->appendXML( self::encode_for_xml( $wrapper_html ) );

        if ( $price_node->parentNode ) {
            $price_node->parentNode->insertBefore( $fragment, $price_node->nextSibling );
        }

        // Extract the body content back out.
        $body = $doc->getElementsByTagName( 'body' )->item( 0 );
        $result = '';
        if ( $body ) {
            foreach ( $body->childNodes as $child ) {
                $result .= $doc->saveHTML( $child );
            }
        }

        libxml_clear_errors();
        libxml_use_internal_errors( $use_errors );

        return $result ?: $block_html . $shopmark_html;
    }

    /**
     * Resolve the WC_Product from block context.
     */
    private static function resolve_product_from_block( array $block ): ?\WC_Product {
        // Block context may carry a postId attribute.
        $post_id = $block['attrs']['productId']
            ?? $block['attrs']['postId']
            ?? 0;

        if ( $post_id > 0 ) {
            $product = wc_get_product( (int) $post_id );
            return $product instanceof \WC_Product ? $product : null;
        }

        // Fallback: use the global product (single product page).
        global $product;
        return $product instanceof \WC_Product ? $product : null;
    }

    /**
     * Determine which shopmark location applies to this block context.
     */
    private static function determine_block_location( array $block ): string {
        $block_name = $block['blockName'] ?? '';

        return match ( true ) {
            str_contains( $block_name, 'cart' )       => 'cart',
            str_contains( $block_name, 'checkout' )   => 'checkout',
            str_contains( $block_name, 'collection' ),
            str_contains( $block_name, 'all-products' ) => 'loop',
            default                                     => 'single_product',
        };
    }

    /**
     * Encode HTML string for safe use with DOMDocument::appendXML().
     *
     * Converts HTML entities to their numeric XML equivalents.
     */
    private static function encode_for_xml( string $html ): string {
        return mb_encode_numericentity(
            $html,
            [ 0x80, 0x10FFFF, 0, -1 ],
            'UTF-8',
        );
    }
}
