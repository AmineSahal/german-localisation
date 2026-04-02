<?php
/**
 * Food Data management.
 *
 * Manages food-specific product data: nutrients, allergens, ingredients,
 * Nutri-Score, and more. All data is only active when the product has
 * `_grloc_is_food` = true.
 *
 * @package GermanLocalizations\Product
 */

namespace GermanLocalizations\Product;

defined( 'ABSPATH' ) || exit;

final class FoodData {

    public const ALLERGEN_TAXONOMY = 'grloc_allergen';

    /**
     * Standard nutrient keys with their display labels and units.
     */
    private const NUTRIENT_DEFINITIONS = [
        'energy_kj'         => [ 'Energy',                 'kJ' ],
        'energy_kcal'       => [ 'Energy',                 'kcal' ],
        'fat'               => [ 'Fat',                    'g' ],
        'fat_saturated'     => [ 'of which saturates',     'g' ],
        'carbohydrate'      => [ 'Carbohydrate',           'g' ],
        'carbohydrate_sugar'=> [ 'of which sugars',        'g' ],
        'fibre'             => [ 'Fibre',                  'g' ],
        'protein'           => [ 'Protein',                'g' ],
        'salt'              => [ 'Salt',                   'g' ],
    ];

    /**
     * Register hooks.
     */
    public static function init(): void {
        add_action( 'init', [ self::class, 'register_allergen_taxonomy' ], 5 );
    }

    /**
     * Register the allergen taxonomy.
     */
    public static function register_allergen_taxonomy(): void {
        if ( taxonomy_exists( self::ALLERGEN_TAXONOMY ) ) {
            return;
        }

        register_taxonomy( self::ALLERGEN_TAXONOMY, 'product', [
            'labels' => [
                'name'          => 'Allergens',
                'singular_name' => 'Allergen',
                'search_items'  => 'Search Allergens',
                'all_items'     => 'All Allergens',
                'edit_item'     => 'Edit Allergen',
                'update_item'   => 'Update Allergen',
                'add_new_item'  => 'Add New Allergen',
                'new_item_name' => 'New Allergen Name',
                'menu_name'     => 'Allergens',
            ],
            'hierarchical'      => false,
            'public'            => false,
            'show_ui'           => true,
            'show_admin_column' => false,
            'show_in_rest'      => true,
            'query_var'         => false,
            'rewrite'           => false,
        ] );
    }

    /**
     * Check if a product is flagged as food.
     */
    public static function is_food( int $product_id ): bool {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return false;
        }

        $decorator = Factory::create( $product );
        return $decorator->get_is_food();
    }

    /**
     * Get nutrients array for a product.
     *
     * Returns an array of nutrients, each with 'key', 'label', 'value', 'unit'.
     *
     * @param int $product_id The product ID.
     * @return array<int, array{key: string, label: string, value: string, unit: string}>
     */
    public static function get_nutrients( int $product_id ): array {
        if ( ! self::is_food( $product_id ) ) {
            return [];
        }

        $product   = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return [];
        }

        $decorator = Factory::create( $product );
        $raw       = $decorator->get_nutrients();

        if ( ! is_array( $raw ) || [] === $raw ) {
            return [];
        }

        $nutrients = [];
        foreach ( self::NUTRIENT_DEFINITIONS as $key => [ $label, $unit ] ) {
            $value = $raw[ $key ] ?? '';
            if ( '' === $value && ! isset( $raw[ $key ] ) ) {
                continue;
            }

            $nutrients[] = [
                'key'   => $key,
                'label' => $label,
                'value' => (string) $value,
                'unit'  => $unit,
            ];
        }

        // Include any custom nutrients not in the standard definitions.
        foreach ( $raw as $key => $value ) {
            if ( isset( self::NUTRIENT_DEFINITIONS[ $key ] ) ) {
                continue;
            }

            $nutrients[] = [
                'key'   => $key,
                'label' => ucfirst( str_replace( '_', ' ', $key ) ),
                'value' => (string) $value,
                'unit'  => '',
            ];
        }

        return $nutrients;
    }

    /**
     * Get allergen terms for a product.
     *
     * @param int $product_id The product ID.
     * @return \WP_Term[]
     */
    public static function get_allergens( int $product_id ): array {
        if ( ! self::is_food( $product_id ) ) {
            return [];
        }

        $terms = get_the_terms( $product_id, self::ALLERGEN_TAXONOMY );

        return is_array( $terms ) ? $terms : [];
    }

    /**
     * Get the ingredients text.
     */
    public static function get_ingredients( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        $decorator = Factory::create( $product );
        return $decorator->get_ingredients();
    }

    /**
     * Get the Nutri-Score grade (A-E).
     */
    public static function get_nutri_score( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        $decorator = Factory::create( $product );
        $score     = strtoupper( trim( $decorator->get_nutri_score() ) );

        return in_array( $score, [ 'A', 'B', 'C', 'D', 'E' ], true ) ? $score : '';
    }

    /**
     * Get alcohol content string.
     */
    public static function get_alcohol_content( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        return Factory::create( $product )->get_alcohol_content();
    }

    /**
     * Get the food distributor name/address.
     */
    public static function get_food_distributor( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        return Factory::create( $product )->get_food_distributor();
    }

    /**
     * Get the place of origin.
     */
    public static function get_place_of_origin( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        return Factory::create( $product )->get_place_of_origin();
    }

    /**
     * Get drained weight.
     */
    public static function get_drained_weight( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        return Factory::create( $product )->get_drained_weight();
    }

    /**
     * Get net filling quantity.
     */
    public static function get_net_filling_quantity( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return '';
        }

        return Factory::create( $product )->get_net_filling_quantity();
    }

    /**
     * Render the nutrients table for a product.
     *
     * Loads the template from templates/single-product/nutrients.php with
     * theme override support.
     *
     * @param int $product_id The product ID.
     */
    public static function render_nutrients_table( int $product_id ): void {
        if ( ! self::is_food( $product_id ) ) {
            return;
        }

        $nutrients    = self::get_nutrients( $product_id );
        $allergens    = self::get_allergens( $product_id );
        $ingredients  = self::get_ingredients( $product_id );
        $nutri_score  = self::get_nutri_score( $product_id );
        $alcohol      = self::get_alcohol_content( $product_id );
        $distributor  = self::get_food_distributor( $product_id );
        $origin       = self::get_place_of_origin( $product_id );
        $drained_wt   = self::get_drained_weight( $product_id );
        $net_fill_qty = self::get_net_filling_quantity( $product_id );

        // Nothing to display.
        if ( [] === $nutrients && [] === $allergens && '' === $ingredients ) {
            return;
        }

        $template_args = [
            'nutrients'            => $nutrients,
            'allergens'            => $allergens,
            'ingredients'          => $ingredients,
            'nutri_score'          => $nutri_score,
            'alcohol_content'      => $alcohol,
            'food_distributor'     => $distributor,
            'place_of_origin'      => $origin,
            'drained_weight'       => $drained_wt,
            'net_filling_quantity' => $net_fill_qty,
            'product_id'           => $product_id,
        ];

        // Check theme override first.
        $theme_template = get_stylesheet_directory() . '/german-localizations/single-product/nutrients.php';
        if ( file_exists( $theme_template ) ) {
            extract( $template_args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
            include $theme_template;
            return;
        }

        $plugin_template = GRLOC_PATH . 'templates/single-product/nutrients.php';
        if ( file_exists( $plugin_template ) ) {
            extract( $template_args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
            include $plugin_template;
            return;
        }

        // Inline fallback if no template file exists yet.
        self::render_nutrients_table_inline( $template_args );
    }

    /**
     * Inline fallback renderer for the nutrients table.
     *
     * @param array<string, mixed> $args Template arguments.
     */
    private static function render_nutrients_table_inline( array $args ): void {
        /** @var array $nutrients */
        $nutrients    = $args['nutrients'];
        $allergens    = $args['allergens'];
        $ingredients  = $args['ingredients'];
        $nutri_score  = $args['nutri_score'];
        $alcohol      = $args['alcohol_content'];
        $distributor  = $args['food_distributor'];
        $origin       = $args['place_of_origin'];
        $drained_wt   = $args['drained_weight'];
        $net_fill_qty = $args['net_filling_quantity'];

        echo '<div class="grloc-food-data">';

        // Ingredients.
        if ( '' !== $ingredients ) {
            echo '<div class="grloc-ingredients">';
            echo '<strong>Ingredients: </strong>';
            echo wp_kses_post( $ingredients );
            echo '</div>';
        }

        // Allergens.
        if ( [] !== $allergens ) {
            $names = array_map( static fn( \WP_Term $t ): string => $t->name, $allergens );
            echo '<div class="grloc-allergens">';
            echo '<strong>Allergens: </strong>';
            echo esc_html( implode( ', ', $names ) );
            echo '</div>';
        }

        // Nutrients table.
        if ( [] !== $nutrients ) {
            echo '<table class="grloc-nutrients-table">';
            echo '<caption>Nutritional values per 100 g</caption>';
            echo '<thead><tr><th>Nutrient</th><th>Amount</th></tr></thead>';
            echo '<tbody>';
            foreach ( $nutrients as $nutrient ) {
                $display_value = esc_html( $nutrient['value'] );
                if ( '' !== $nutrient['unit'] ) {
                    $display_value .= ' ' . esc_html( $nutrient['unit'] );
                }
                printf(
                    '<tr><td>%s</td><td>%s</td></tr>',
                    esc_html( $nutrient['label'] ),
                    $display_value
                );
            }
            echo '</tbody></table>';
        }

        // Nutri-Score.
        if ( '' !== $nutri_score ) {
            printf(
                '<div class="grloc-nutri-score"><strong>Nutri-Score: </strong>%s</div>',
                esc_html( $nutri_score )
            );
        }

        // Additional food info.
        if ( '' !== $alcohol ) {
            printf( '<div class="grloc-alcohol"><strong>Alcohol content: </strong>%s</div>', esc_html( $alcohol ) );
        }
        if ( '' !== $drained_wt ) {
            printf( '<div class="grloc-drained-weight"><strong>Drained weight: </strong>%s</div>', esc_html( $drained_wt ) );
        }
        if ( '' !== $net_fill_qty ) {
            printf( '<div class="grloc-net-filling-quantity"><strong>Net filling quantity: </strong>%s</div>', esc_html( $net_fill_qty ) );
        }
        if ( '' !== $origin ) {
            printf( '<div class="grloc-place-of-origin"><strong>Place of origin: </strong>%s</div>', esc_html( $origin ) );
        }
        if ( '' !== $distributor ) {
            printf( '<div class="grloc-food-distributor"><strong>Food distributor: </strong>%s</div>', esc_html( $distributor ) );
        }

        echo '</div>';
    }

    /**
     * Set nutrients for a product.
     *
     * @param int                    $product_id The product ID.
     * @param array<string, string>  $nutrients  Associative array of nutrient_key => value.
     */
    public static function set_nutrients( int $product_id, array $nutrients ): void {
        $product = wc_get_product( $product_id );
        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        $decorator = Factory::create( $product );
        $decorator->set_nutrients( $nutrients );
        $decorator->save();
    }
}
