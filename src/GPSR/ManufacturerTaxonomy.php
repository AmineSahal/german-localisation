<?php
/**
 * Manufacturer taxonomy for GPSR compliance.
 *
 * Registers a non-hierarchical `grloc_manufacturer` taxonomy on the `product`
 * post type with term meta fields for address, email, URL, and country.
 *
 * Note: The taxonomy itself is registered in Plugin::register_taxonomies().
 * This class handles the term meta fields and admin UI.
 *
 * @package GermanLocalizations\GPSR
 */

namespace GermanLocalizations\GPSR;

defined( 'ABSPATH' ) || exit;

final class ManufacturerTaxonomy {

    /** Taxonomy name (registered in Plugin::register_taxonomies). */
    public const TAXONOMY = 'grloc_manufacturer';

    /** Term meta keys. */
    private const META_ADDRESS = 'manufacturer_address';
    private const META_EMAIL   = 'manufacturer_email';
    private const META_URL     = 'manufacturer_url';
    private const META_COUNTRY = 'manufacturer_country';

    public function __construct() {
        $this->register_hooks();
    }

    private function register_hooks(): void {
        // Add custom fields to the add-term form.
        add_action( self::TAXONOMY . '_add_form_fields', [ $this, 'add_form_fields' ], 10 );

        // Add custom fields to the edit-term form.
        add_action( self::TAXONOMY . '_edit_form_fields', [ $this, 'edit_form_fields' ], 10, 1 );

        // Save term meta on create.
        add_action( 'created_' . self::TAXONOMY, [ $this, 'save_term_meta' ], 10, 1 );

        // Save term meta on edit.
        add_action( 'edited_' . self::TAXONOMY, [ $this, 'save_term_meta' ], 10, 1 );

        // Add custom columns to the taxonomy list table.
        add_filter( 'manage_edit-' . self::TAXONOMY . '_columns', [ $this, 'add_columns' ] );
        add_filter( 'manage_' . self::TAXONOMY . '_custom_column', [ $this, 'render_column' ], 10, 3 );
    }

    /* ------------------------------------------------------------------
     * Add Term Form Fields
     * ----------------------------------------------------------------*/

    /**
     * Render meta fields on the "Add New Manufacturer" form.
     */
    public function add_form_fields(): void {
        ?>
        <div class="form-field">
            <label for="manufacturer_address">Address</label>
            <textarea name="manufacturer_address" id="manufacturer_address" rows="3"></textarea>
            <p>Full postal address of the manufacturer.</p>
        </div>
        <div class="form-field">
            <label for="manufacturer_email">Email</label>
            <input type="email" name="manufacturer_email" id="manufacturer_email" value="" />
            <p>Contact email address.</p>
        </div>
        <div class="form-field">
            <label for="manufacturer_url">Website URL</label>
            <input type="url" name="manufacturer_url" id="manufacturer_url" value="" />
            <p>Manufacturer website URL.</p>
        </div>
        <div class="form-field">
            <label for="manufacturer_country">Country</label>
            <input type="text" name="manufacturer_country" id="manufacturer_country" value="" />
            <p>Country code (e.g., DE, FR, CN).</p>
        </div>
        <?php
    }

    /* ------------------------------------------------------------------
     * Edit Term Form Fields
     * ----------------------------------------------------------------*/

    /**
     * Render meta fields on the "Edit Manufacturer" form.
     */
    public function edit_form_fields( \WP_Term $term ): void {
        $address = (string) get_term_meta( $term->term_id, self::META_ADDRESS, true );
        $email   = (string) get_term_meta( $term->term_id, self::META_EMAIL, true );
        $url     = (string) get_term_meta( $term->term_id, self::META_URL, true );
        $country = (string) get_term_meta( $term->term_id, self::META_COUNTRY, true );
        ?>
        <tr class="form-field">
            <th scope="row"><label for="manufacturer_address">Address</label></th>
            <td>
                <textarea name="manufacturer_address" id="manufacturer_address" rows="3"><?php echo esc_textarea( $address ); ?></textarea>
                <p class="description">Full postal address of the manufacturer.</p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="manufacturer_email">Email</label></th>
            <td>
                <input type="email" name="manufacturer_email" id="manufacturer_email" value="<?php echo esc_attr( $email ); ?>" />
                <p class="description">Contact email address.</p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="manufacturer_url">Website URL</label></th>
            <td>
                <input type="url" name="manufacturer_url" id="manufacturer_url" value="<?php echo esc_url( $url ); ?>" />
                <p class="description">Manufacturer website URL.</p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="manufacturer_country">Country</label></th>
            <td>
                <input type="text" name="manufacturer_country" id="manufacturer_country" value="<?php echo esc_attr( $country ); ?>" />
                <p class="description">Country code (e.g., DE, FR, CN).</p>
            </td>
        </tr>
        <?php
    }

    /* ------------------------------------------------------------------
     * Save Term Meta
     * ----------------------------------------------------------------*/

    /**
     * Persist term meta when a manufacturer term is created or edited.
     */
    public function save_term_meta( int $term_id ): void {
        if ( ! current_user_can( 'manage_product_terms' ) ) {
            return;
        }

        $address = sanitize_textarea_field( wp_unslash( $_POST[ self::META_ADDRESS ] ?? '' ) );
        $email   = sanitize_email( wp_unslash( $_POST[ self::META_EMAIL ] ?? '' ) );
        $url     = esc_url_raw( wp_unslash( $_POST[ self::META_URL ] ?? '' ) );
        $country = strtoupper( sanitize_text_field( wp_unslash( $_POST[ self::META_COUNTRY ] ?? '' ) ) );

        // Limit country to 2-char ISO code.
        if ( strlen( $country ) > 2 ) {
            $country = substr( $country, 0, 2 );
        }

        update_term_meta( $term_id, self::META_ADDRESS, $address );
        update_term_meta( $term_id, self::META_EMAIL, $email );
        update_term_meta( $term_id, self::META_URL, $url );
        update_term_meta( $term_id, self::META_COUNTRY, $country );
    }

    /* ------------------------------------------------------------------
     * Taxonomy List Table Columns
     * ----------------------------------------------------------------*/

    /**
     * Add custom columns to the manufacturer taxonomy list table.
     *
     * @param array<string, string> $columns Existing columns.
     * @return array<string, string>
     */
    public function add_columns( array $columns ): array {
        $columns['manufacturer_country'] = 'Country';
        $columns['manufacturer_email']   = 'Email';
        $columns['manufacturer_url']     = 'Website';
        return $columns;
    }

    /**
     * Render custom column content for a manufacturer term.
     *
     * @param string $content    Column content (for filters).
     * @param string $column     Column name.
     * @param int    $term_id    Term ID.
     * @return string
     */
    public function render_column( string $content, string $column, int $term_id ): string {
        return match ( $column ) {
            'manufacturer_country' => esc_html( (string) get_term_meta( $term_id, self::META_COUNTRY, true ) ),
            'manufacturer_email'   => esc_html( (string) get_term_meta( $term_id, self::META_EMAIL, true ) ),
            'manufacturer_url'     => esc_url( (string) get_term_meta( $term_id, self::META_URL, true ) ),
            default                => $content,
        };
    }

    /* ------------------------------------------------------------------
     * Frontend Rendering
     * ----------------------------------------------------------------*/

    /**
     * Render the manufacturer info for a product on the frontend.
     */
    public function render_product_manufacturer( \WC_Product $product ): void {
        $terms = get_the_terms( $product->get_id(), self::TAXONOMY );
        if ( ! is_array( $terms ) || empty( $terms ) ) {
            return;
        }

        $term    = reset( $terms ); // Use the first assigned manufacturer.
        $address = (string) get_term_meta( $term->term_id, self::META_ADDRESS, true );
        $email   = (string) get_term_meta( $term->term_id, self::META_EMAIL, true );
        $url     = (string) get_term_meta( $term->term_id, self::META_URL, true );
        $country = (string) get_term_meta( $term->term_id, self::META_COUNTRY, true );

        echo '<div class="grloc-manufacturer">';
        echo '<strong>Manufacturer:</strong><br>';
        echo esc_html( $term->name );

        if ( '' !== $address ) {
            echo '<br>' . esc_html( $address );
        }

        if ( '' !== $country ) {
            echo ' <span class="grloc-manufacturer-country">(' . esc_html( $country ) . ')</span>';
        }

        if ( '' !== $email ) {
            echo '<br><a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
        }

        if ( '' !== $url ) {
            echo '<br><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a>';
        }

        echo '</div>';
    }

    /**
     * Get manufacturer data for a product.
     *
     * @return array{name: string, address: string, email: string, url: string, country: string}|null
     */
    public function get_product_manufacturer( \WC_Product $product ): ?array {
        $terms = get_the_terms( $product->get_id(), self::TAXONOMY );
        if ( ! is_array( $terms ) || empty( $terms ) ) {
            return null;
        }

        $term = reset( $terms );

        return [
            'name'    => $term->name,
            'address' => (string) get_term_meta( $term->term_id, self::META_ADDRESS, true ),
            'email'   => (string) get_term_meta( $term->term_id, self::META_EMAIL, true ),
            'url'     => (string) get_term_meta( $term->term_id, self::META_URL, true ),
            'country' => (string) get_term_meta( $term->term_id, self::META_COUNTRY, true ),
        ];
    }
}
