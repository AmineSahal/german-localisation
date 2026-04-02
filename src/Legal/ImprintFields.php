<?php
/**
 * Imprint (Impressum) data management.
 *
 * Stores company imprint information in WordPress options and provides
 * the data to the [grloc_imprint] shortcode and admin settings.
 *
 * @package GermanLocalizations\Legal
 */

namespace GermanLocalizations\Legal;

defined( 'ABSPATH' ) || exit;

final class ImprintFields {

    /** @var array<string, array{label: string, type: string, description: string}> */
    private const FIELDS = [
        'grloc_company_name' => [
            'label'       => 'Company Name',
            'type'        => 'text',
            'description' => 'Legal company name as registered.',
        ],
        'grloc_company_address' => [
            'label'       => 'Company Address',
            'type'        => 'textarea',
            'description' => 'Full postal address including street, postal code, and city.',
        ],
        'grloc_company_email' => [
            'label'       => 'Email Address',
            'type'        => 'email',
            'description' => 'Official contact email address.',
        ],
        'grloc_company_phone' => [
            'label'       => 'Phone Number',
            'type'        => 'text',
            'description' => 'Contact phone number.',
        ],
        'grloc_company_fax' => [
            'label'       => 'Fax Number',
            'type'        => 'text',
            'description' => 'Fax number (optional).',
        ],
        'grloc_managing_director' => [
            'label'       => 'Managing Director(s)',
            'type'        => 'text',
            'description' => 'Name(s) of the managing director(s) or CEO(s).',
        ],
        'grloc_register_court' => [
            'label'       => 'Register Court',
            'type'        => 'text',
            'description' => 'Court where the company is registered (e.g., Amtsgericht Muenchen).',
        ],
        'grloc_register_number' => [
            'label'       => 'Register Number',
            'type'        => 'text',
            'description' => 'Commercial register number (e.g., HRB 123456).',
        ],
        'grloc_vat_id' => [
            'label'       => 'VAT Identification Number',
            'type'        => 'text',
            'description' => 'EU VAT ID (e.g., DE123456789).',
        ],
        'grloc_tax_number' => [
            'label'       => 'Tax Number',
            'type'        => 'text',
            'description' => 'Local tax number (Steuernummer).',
        ],
        'grloc_responsible_content' => [
            'label'       => 'Responsible for Content',
            'type'        => 'text',
            'description' => 'Person responsible for content per Section 18(2) MStV.',
        ],
    ];

    public function __construct() {
        // Register settings in the admin.
        add_action( 'admin_init', [ $this, 'register_settings' ] );
    }

    /**
     * Register all imprint fields as WordPress settings.
     */
    public function register_settings(): void {
        // Add settings section.
        add_settings_section(
            'grloc_imprint_section',
            'Imprint / Impressum',
            [ $this, 'render_section_description' ],
            'grloc-imprint',
        );

        foreach ( self::FIELDS as $option_name => $field ) {
            register_setting( 'grloc-imprint', $option_name, [
                'type'              => 'string',
                'sanitize_callback' => match ( $field['type'] ) {
                    'email'    => 'sanitize_email',
                    'textarea' => 'sanitize_textarea_field',
                    default    => 'sanitize_text_field',
                },
                'default'           => '',
            ] );

            add_settings_field(
                $option_name,
                $field['label'],
                [ $this, 'render_field' ],
                'grloc-imprint',
                'grloc_imprint_section',
                [
                    'option_name' => $option_name,
                    'type'        => $field['type'],
                    'description' => $field['description'],
                    'label_for'   => $option_name,
                ],
            );
        }
    }

    /**
     * Render the section description.
     */
    public function render_section_description(): void {
        echo '<p>Enter your company information as required by German law (Telemediengesetz / Digitale-Dienste-Gesetz). '
           . 'This data is used by the <code>[grloc_imprint]</code> shortcode and in the Imprint legal page.</p>';
    }

    /**
     * Render a single settings field.
     *
     * @param array<string, string> $args
     */
    public function render_field( array $args ): void {
        $option_name = $args['option_name'];
        $type        = $args['type'];
        $value       = get_option( $option_name, '' );
        $description = $args['description'] ?? '';

        match ( $type ) {
            'textarea' => printf(
                '<textarea name="%s" id="%s" class="large-text" rows="3">%s</textarea>',
                esc_attr( $option_name ),
                esc_attr( $option_name ),
                esc_textarea( $value ),
            ),
            'email' => printf(
                '<input type="email" name="%s" id="%s" class="regular-text" value="%s" />',
                esc_attr( $option_name ),
                esc_attr( $option_name ),
                esc_attr( $value ),
            ),
            default => printf(
                '<input type="text" name="%s" id="%s" class="regular-text" value="%s" />',
                esc_attr( $option_name ),
                esc_attr( $option_name ),
                esc_attr( $value ),
            ),
        };

        if ( $description ) {
            printf( '<p class="description">%s</p>', esc_html( $description ) );
        }
    }

    /**
     * Get all imprint data as an associative array.
     *
     * @return array<string, string>
     */
    public static function get_all_data(): array {
        $data = [];

        foreach ( self::FIELDS as $option_name => $field ) {
            $key = str_replace( 'grloc_', '', $option_name );
            $data[ $key ] = get_option( $option_name, '' );
        }

        return $data;
    }

    /**
     * Get a single imprint field value.
     */
    public static function get_field( string $field_key ): string {
        $option_name = str_starts_with( $field_key, 'grloc_' ) ? $field_key : 'grloc_' . $field_key;

        if ( ! isset( self::FIELDS[ $option_name ] ) ) {
            return '';
        }

        return (string) get_option( $option_name, '' );
    }

    /**
     * Get all field definitions.
     *
     * @return array<string, array{label: string, type: string, description: string}>
     */
    public static function get_field_definitions(): array {
        return self::FIELDS;
    }

    /**
     * Render the full imprint HTML output.
     */
    public static function render_imprint(): string {
        $data = self::get_all_data();

        // If no company name is set, return empty.
        if ( '' === $data['company_name'] ) {
            return '';
        }

        $html = '<div class="grloc-imprint">';

        // Company name and address.
        $html .= '<h3>' . esc_html( $data['company_name'] ) . '</h3>';

        if ( $data['company_address'] ) {
            $html .= '<p>' . nl2br( esc_html( $data['company_address'] ) ) . '</p>';
        }

        // Contact information.
        $contact_lines = [];
        if ( $data['company_email'] ) {
            $contact_lines[] = 'Email: <a href="mailto:' . esc_attr( $data['company_email'] ) . '">' . esc_html( $data['company_email'] ) . '</a>';
        }
        if ( $data['company_phone'] ) {
            $contact_lines[] = 'Phone: <a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $data['company_phone'] ) ) . '">' . esc_html( $data['company_phone'] ) . '</a>';
        }
        if ( $data['company_fax'] ) {
            $contact_lines[] = 'Fax: ' . esc_html( $data['company_fax'] );
        }
        if ( $contact_lines ) {
            $html .= '<p>' . implode( '<br>', $contact_lines ) . '</p>';
        }

        // Legal representatives.
        if ( $data['managing_director'] ) {
            $html .= '<p><strong>Managing Director:</strong> ' . esc_html( $data['managing_director'] ) . '</p>';
        }

        // Registration.
        if ( $data['register_court'] || $data['register_number'] ) {
            $reg_parts = [];
            if ( $data['register_court'] ) {
                $reg_parts[] = 'Register Court: ' . esc_html( $data['register_court'] );
            }
            if ( $data['register_number'] ) {
                $reg_parts[] = 'Register Number: ' . esc_html( $data['register_number'] );
            }
            $html .= '<p>' . implode( '<br>', $reg_parts ) . '</p>';
        }

        // Tax information.
        $tax_parts = [];
        if ( $data['vat_id'] ) {
            $tax_parts[] = 'VAT ID: ' . esc_html( $data['vat_id'] );
        }
        if ( $data['tax_number'] ) {
            $tax_parts[] = 'Tax Number: ' . esc_html( $data['tax_number'] );
        }
        if ( $tax_parts ) {
            $html .= '<p>' . implode( '<br>', $tax_parts ) . '</p>';
        }

        // Responsible for content.
        if ( $data['responsible_content'] ) {
            $html .= '<p><strong>Responsible for content per Section 18(2) MStV:</strong><br>'
                    . esc_html( $data['responsible_content'] ) . '</p>';
        }

        $html .= '</div>';

        return $html;
    }
}
