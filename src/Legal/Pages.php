<?php
/**
 * Legal pages management.
 *
 * Auto-creates and manages mandatory German legal pages
 * (Terms, Revocation, Privacy, Imprint, Shipping Costs, Payment Methods).
 *
 * @package GermanLocalizations\Legal
 */

namespace GermanLocalizations\Legal;

defined( 'ABSPATH' ) || exit;

final class Pages {

    /** @var array<string, array{title: string, option: string, content: string}> */
    private const PAGE_DEFINITIONS = [
        'terms' => [
            'title'   => 'Terms and Conditions',
            'option'  => 'grloc_terms_page_id',
            'content' => '<!-- This page will contain your terms and conditions. Please add your content here. -->',
        ],
        'revocation' => [
            'title'   => 'Revocation Policy',
            'option'  => 'grloc_revocation_page_id',
            'content' => '<!-- This page will contain your revocation/withdrawal policy. Please add your content here. -->',
        ],
        'privacy' => [
            'title'   => 'Privacy Policy',
            'option'  => 'grloc_privacy_page_id',
            'content' => '<!-- This page will contain your privacy policy. Please add your content here. -->',
        ],
        'imprint' => [
            'title'   => 'Imprint',
            'option'  => 'grloc_imprint_page_id',
            'content' => '[grloc_imprint]',
        ],
        'shipping_costs' => [
            'title'   => 'Shipping Costs',
            'option'  => 'grloc_shipping_costs_page_id',
            'content' => '[grloc_shipping_costs]',
        ],
        'payment_methods' => [
            'title'   => 'Payment Methods',
            'option'  => 'grloc_payment_methods_page_id',
            'content' => '[grloc_payment_methods]',
        ],
    ];

    public function __construct() {
        // Make legal page IDs filterable.
        add_filter( 'grloc_legal_page_id', [ $this, 'filter_page_id' ], 10, 2 );
    }

    /**
     * Create all legal pages that do not yet exist. Called on plugin activation.
     *
     * @return array<string, int> Map of page key => page ID created.
     */
    public function create_pages(): array {
        $created = [];

        foreach ( self::PAGE_DEFINITIONS as $key => $definition ) {
            $existing_id = (int) get_option( $definition['option'], 0 );

            // Check if the stored page still exists and is not trashed.
            if ( $existing_id > 0 && 'trash' !== get_post_status( $existing_id ) ) {
                continue;
            }

            $page_id = wp_insert_post( [
                'post_title'   => $definition['title'],
                'post_content' => $definition['content'],
                'post_status'  => 'draft',
                'post_type'    => 'page',
                'post_author'  => get_current_user_id() ?: 1,
                'comment_status' => 'closed',
                'ping_status'    => 'closed',
            ], true );

            if ( ! is_wp_error( $page_id ) ) {
                update_option( $definition['option'], $page_id );
                $created[ $key ] = $page_id;
            }
        }

        return $created;
    }

    /**
     * Get the page ID for a legal page key.
     */
    public function get_page_id( string $page_key ): int {
        $definition = self::PAGE_DEFINITIONS[ $page_key ] ?? null;

        if ( ! $definition ) {
            return 0;
        }

        return (int) apply_filters( 'grloc_legal_page_id', (int) get_option( $definition['option'], 0 ), $page_key );
    }

    /**
     * Get the permalink for a legal page.
     */
    public function get_url( string $page_key ): string {
        $page_id = $this->get_page_id( $page_key );

        if ( $page_id <= 0 ) {
            return '';
        }

        $url = get_permalink( $page_id );

        return $url ?: '';
    }

    /**
     * Get the rendered content for a legal page (filtered through the_content).
     */
    public function get_content( string $page_key ): string {
        $page_id = $this->get_page_id( $page_key );

        if ( $page_id <= 0 ) {
            return '';
        }

        $post = get_post( $page_id );

        if ( ! $post || 'publish' !== $post->post_status ) {
            return '';
        }

        // Apply the_content filters to process shortcodes, blocks, etc.
        return apply_filters( 'the_content', $post->post_content );
    }

    /**
     * Get the publication status of all legal pages.
     *
     * @return array<string, array{id: int, title: string, status: string, url: string, exists: bool}>
     */
    public function get_status(): array {
        $status = [];

        foreach ( self::PAGE_DEFINITIONS as $key => $definition ) {
            $page_id = (int) get_option( $definition['option'], 0 );
            $post    = $page_id > 0 ? get_post( $page_id ) : null;

            $status[ $key ] = [
                'id'     => $page_id,
                'title'  => $definition['title'],
                'status' => $post ? $post->post_status : 'missing',
                'url'    => $post && 'publish' === $post->post_status ? ( get_permalink( $page_id ) ?: '' ) : '',
                'exists' => null !== $post && 'trash' !== $post->post_status,
            ];
        }

        return $status;
    }

    /**
     * Get all known page keys.
     *
     * @return string[]
     */
    public static function get_page_keys(): array {
        return array_keys( self::PAGE_DEFINITIONS );
    }

    /**
     * Get page definition by key.
     *
     * @return array{title: string, option: string, content: string}|null
     */
    public static function get_definition( string $page_key ): ?array {
        return self::PAGE_DEFINITIONS[ $page_key ] ?? null;
    }

    /**
     * Filter callback allowing other code to override legal page IDs.
     */
    public function filter_page_id( int $page_id, string $page_key ): int {
        // If privacy page is not set, fall back to WP core privacy page.
        if ( 'privacy' === $page_key && $page_id <= 0 ) {
            $wp_privacy = (int) get_option( 'wp_page_for_privacy_policy', 0 );
            if ( $wp_privacy > 0 ) {
                return $wp_privacy;
            }
        }

        // If terms page is not set, fall back to WooCommerce terms page.
        if ( 'terms' === $page_key && $page_id <= 0 ) {
            $wc_terms = (int) get_option( 'woocommerce_terms_page_id', 0 );
            if ( $wc_terms > 0 ) {
                return $wc_terms;
            }
        }

        return $page_id;
    }

    /**
     * Delete all legal pages created by the plugin (used on uninstall).
     */
    public function delete_pages(): void {
        foreach ( self::PAGE_DEFINITIONS as $definition ) {
            $page_id = (int) get_option( $definition['option'], 0 );

            if ( $page_id > 0 ) {
                wp_delete_post( $page_id, true );
                delete_option( $definition['option'] );
            }
        }
    }
}
