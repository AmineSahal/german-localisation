<?php
/**
 * EU Responsible Person for GPSR compliance.
 *
 * Manages the responsible person data required by the General Product Safety
 * Regulation (EU) 2023/988. Supports global defaults with per-product overrides.
 *
 * @package GermanLocalizations\GPSR
 */

namespace GermanLocalizations\GPSR;

defined( 'ABSPATH' ) || exit;

final class ResponsiblePerson {

    /** Global option keys. */
    private const OPTION_NAME    = 'grloc_responsible_person_name';
    private const OPTION_ADDRESS = 'grloc_responsible_person_address';
    private const OPTION_EMAIL   = 'grloc_responsible_person_email';

    /** Product meta keys. */
    private const META_NAME    = '_grloc_responsible_person_name';
    private const META_ADDRESS = '_grloc_responsible_person_address';
    private const META_EMAIL   = '_grloc_responsible_person_email';

    public function __construct() {
        // Register WC settings fields for global defaults.
        add_filter( 'woocommerce_get_settings_german_localizations', [ $this, 'add_settings_fields' ], 10, 2 );
    }

    /**
     * Get the responsible person data for a product.
     *
     * Returns product-level overrides if set, otherwise falls back to
     * the global defaults stored in options.
     *
     * @return array{name: string, address: string, email: string}
     */
    public function get_for_product( int $product_id ): array {
        $product = wc_get_product( $product_id );

        $name    = '';
        $address = '';
        $email   = '';

        if ( $product instanceof \WC_Product ) {
            $name    = (string) $product->get_meta( self::META_NAME );
            $address = (string) $product->get_meta( self::META_ADDRESS );
            $email   = (string) $product->get_meta( self::META_EMAIL );
        }

        // Fall back to global defaults for any empty field.
        if ( '' === $name ) {
            $name = (string) get_option( self::OPTION_NAME, '' );
        }
        if ( '' === $address ) {
            $address = (string) get_option( self::OPTION_ADDRESS, '' );
        }
        if ( '' === $email ) {
            $email = (string) get_option( self::OPTION_EMAIL, '' );
        }

        return [
            'name'    => $name,
            'address' => $address,
            'email'   => $email,
        ];
    }

    /**
     * Check if a product has a product-level responsible person override.
     */
    public function has_product_override( int $product_id ): bool {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return false;
        }

        $name = (string) $product->get_meta( self::META_NAME );
        return '' !== $name;
    }

    /**
     * Get the global default responsible person data.
     *
     * @return array{name: string, address: string, email: string}
     */
    public function get_global_defaults(): array {
        return [
            'name'    => (string) get_option( self::OPTION_NAME, '' ),
            'address' => (string) get_option( self::OPTION_ADDRESS, '' ),
            'email'   => (string) get_option( self::OPTION_EMAIL, '' ),
        ];
    }

    /**
     * Check if the global responsible person is configured.
     */
    public function is_configured(): bool {
        $name = (string) get_option( self::OPTION_NAME, '' );
        return '' !== $name;
    }

    /**
     * Render responsible person info for the product page.
     *
     * Called from templates or the GPSR Controller's display hook.
     */
    public function render( int $product_id ): void {
        $data = $this->get_for_product( $product_id );

        if ( '' === $data['name'] ) {
            return;
        }

        echo '<div class="grloc-responsible-person">';
        echo '<strong>EU Responsible Person:</strong><br>';
        echo esc_html( $data['name'] );

        if ( '' !== $data['address'] ) {
            echo '<br>' . nl2br( esc_html( $data['address'] ) );
        }

        if ( '' !== $data['email'] ) {
            echo '<br><a href="mailto:' . esc_attr( $data['email'] ) . '">' . esc_html( $data['email'] ) . '</a>';
        }

        echo '</div>';
    }

    /**
     * Inject responsible person settings into the GPSR settings section.
     *
     * @param array<int, array<string, mixed>> $settings Existing settings fields.
     * @param string                           $section  Current settings section.
     * @return array<int, array<string, mixed>>
     */
    public function add_settings_fields( array $settings, string $section ): array {
        if ( 'gpsr' !== $section ) {
            return $settings;
        }

        // Find the sectionend for gpsr options and insert before it.
        $insert_position = count( $settings );
        foreach ( $settings as $index => $field ) {
            if ( ( $field['id'] ?? '' ) === 'grloc_gpsr_options' && ( $field['type'] ?? '' ) === 'sectionend' ) {
                $insert_position = $index;
                break;
            }
        }

        $rp_fields = [
            [
                'title' => 'Responsible Person',
                'type'  => 'title',
                'id'    => 'grloc_responsible_person_options',
                'desc'  => 'Default EU responsible person for products (GPSR Art. 16). Can be overridden per product.',
            ],
            [
                'title'   => 'Name',
                'desc'    => 'Full legal name of the EU responsible person or company.',
                'id'      => self::OPTION_NAME,
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width:350px;',
            ],
            [
                'title'   => 'Address',
                'desc'    => 'Full postal address within the EU.',
                'id'      => self::OPTION_ADDRESS,
                'type'    => 'textarea',
                'default' => '',
                'css'     => 'min-width:350px; height:80px;',
            ],
            [
                'title'   => 'Email',
                'desc'    => 'Contact email address.',
                'id'      => self::OPTION_EMAIL,
                'type'    => 'email',
                'default' => '',
                'css'     => 'min-width:350px;',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'grloc_responsible_person_options',
            ],
        ];

        array_splice( $settings, $insert_position, 0, $rp_fields );

        return $settings;
    }
}
