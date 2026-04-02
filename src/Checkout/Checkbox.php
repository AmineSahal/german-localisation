<?php
/**
 * Checkbox data model.
 *
 * @package GermanLocalizations\Checkout
 */

namespace GermanLocalizations\Checkout;

defined( 'ABSPATH' ) || exit;

final class Checkbox {

    public function __construct(
        public readonly string $id,
        public string $name,
        public string $label,
        public string $error_message = '',
        public bool $is_mandatory = true,
        public bool $is_enabled = true,
        /** @var string[] Allowed: 'checkout', 'pay-for-order', 'registration' */
        public array $locations = [ 'checkout' ],
        /** @var string[] Product type slugs; empty = all types. */
        public array $product_type_conditions = [],
        /** @var string[] Payment method IDs; empty = all methods. */
        public array $payment_method_conditions = [],
        /** @var int[] Product category term IDs; empty = all categories. */
        public array $category_conditions = [],
        public int $priority = 10,
    ) {}

    /**
     * Determine whether this checkbox should be visible for the given context.
     *
     * Expected context keys:
     *   - location        (string)  current location slug
     *   - payment_method  (string)  chosen payment method ID
     *   - product_types   (array)   product type slugs present in cart
     *   - category_ids    (array)   product category term IDs present in cart
     *
     * @param array<string, mixed> $context
     */
    public function is_visible( array $context = [] ): bool {
        if ( ! $this->is_enabled ) {
            return false;
        }

        // Location check.
        $location = $context['location'] ?? 'checkout';
        if ( ! in_array( $location, $this->locations, true ) ) {
            return false;
        }

        // Payment method check.
        if ( $this->payment_method_conditions ) {
            $current_method = $context['payment_method'] ?? '';
            if ( '' !== $current_method && ! in_array( $current_method, $this->payment_method_conditions, true ) ) {
                return false;
            }
        }

        // Product type check.
        if ( $this->product_type_conditions ) {
            $cart_types = $context['product_types'] ?? [];
            if ( $cart_types && ! array_intersect( $this->product_type_conditions, $cart_types ) ) {
                return false;
            }
        }

        // Category check.
        if ( $this->category_conditions ) {
            $cart_categories = $context['category_ids'] ?? [];
            if ( $cart_categories && ! array_intersect( $this->category_conditions, $cart_categories ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate that a mandatory checkbox has been checked.
     *
     * @param bool $checked Whether the checkbox was ticked.
     * @return true|\WP_Error
     */
    public function validate( bool $checked = false ): true|\WP_Error {
        if ( ! $this->is_mandatory ) {
            return true;
        }

        if ( $checked ) {
            return true;
        }

        $message = $this->error_message ?: sprintf( 'Please accept "%s" to proceed.', wp_strip_all_tags( $this->name ) );

        return new \WP_Error( 'grloc_checkbox_' . $this->id, $message );
    }

    /**
     * Replace placeholders in the label with actual URLs.
     */
    public function get_rendered_label(): string {
        $replacements = [
            '{terms_url}'      => $this->get_legal_page_url( 'terms' ),
            '{revocation_url}' => $this->get_legal_page_url( 'revocation' ),
            '{privacy_url}'    => $this->get_legal_page_url( 'privacy' ),
            '{imprint_url}'    => $this->get_legal_page_url( 'imprint' ),
        ];

        $label = str_replace( array_keys( $replacements ), array_values( $replacements ), $this->label );

        // Convert {link url="..."}text{/link} to anchor tags.
        $label = preg_replace(
            '/\{link\s+url="([^"]+)"\}(.*?)\{\/link\}/s',
            '<a href="$1" target="_blank" rel="noopener noreferrer">$2</a>',
            $label
        ) ?? $label;

        return $label;
    }

    /**
     * Serialize to array for storage.
     *
     * @return array<string, mixed>
     */
    public function to_array(): array {
        return [
            'id'                         => $this->id,
            'name'                       => $this->name,
            'label'                      => $this->label,
            'error_message'              => $this->error_message,
            'is_mandatory'               => $this->is_mandatory,
            'is_enabled'                 => $this->is_enabled,
            'locations'                  => $this->locations,
            'product_type_conditions'    => $this->product_type_conditions,
            'payment_method_conditions'  => $this->payment_method_conditions,
            'category_conditions'        => $this->category_conditions,
            'priority'                   => $this->priority,
        ];
    }

    /**
     * Hydrate from array.
     *
     * @param array<string, mixed> $data
     */
    public static function from_array( array $data ): self {
        return new self(
            id:                         (string) ( $data['id'] ?? '' ),
            name:                       (string) ( $data['name'] ?? '' ),
            label:                      (string) ( $data['label'] ?? '' ),
            error_message:              (string) ( $data['error_message'] ?? '' ),
            is_mandatory:               (bool) ( $data['is_mandatory'] ?? true ),
            is_enabled:                 (bool) ( $data['is_enabled'] ?? true ),
            locations:                  (array) ( $data['locations'] ?? [ 'checkout' ] ),
            product_type_conditions:    (array) ( $data['product_type_conditions'] ?? [] ),
            payment_method_conditions:  (array) ( $data['payment_method_conditions'] ?? [] ),
            category_conditions:        array_map( 'intval', (array) ( $data['category_conditions'] ?? [] ) ),
            priority:                   (int) ( $data['priority'] ?? 10 ),
        );
    }

    /**
     * Get a legal page permalink by key.
     */
    private function get_legal_page_url( string $page_key ): string {
        $page_id = (int) get_option( "grloc_{$page_key}_page_id", 0 );

        if ( $page_id > 0 ) {
            $url = get_permalink( $page_id );
            if ( $url ) {
                return $url;
            }
        }

        // Fallback to WooCommerce pages for terms and privacy.
        return match ( $page_key ) {
            'terms'   => wc_get_page_permalink( 'terms' ) ?: '#',
            'privacy' => get_privacy_policy_url() ?: '#',
            default   => '#',
        };
    }
}
