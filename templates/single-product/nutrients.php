<?php
/**
 * Nutritional information table template (EU format).
 *
 * Displays per 100g/100ml nutritional values, Nutri-Score badge,
 * allergen list, and ingredients with bold allergen highlighting.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/nutrients.php
 *
 * @package GermanLocalizations\Templates
 * @var array       $nutrients    Associative array of nutrient data with keys:
 *                                 'reference_amount', 'energy_kj', 'energy_kcal', 'fat',
 *                                 'saturated_fat', 'carbohydrates', 'sugars', 'protein',
 *                                 'salt', 'fibre' (optional), 'additional' (optional array).
 * @var string[]    $allergens    List of allergen names.
 * @var string      $ingredients  Ingredients text with allergens marked as **allergen**.
 * @var string|null $nutri_score  Nutri-Score grade: A, B, C, D, or E (or null).
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $nutrients ) && empty( $allergens ) && empty( $ingredients ) ) {
	return;
}

$reference = ! empty( $nutrients['reference_amount'] ) ? $nutrients['reference_amount'] : '100 g';
?>

<div class="grloc-nutrients">

	<?php if ( ! empty( $nutri_score ) && in_array( strtoupper( $nutri_score ), [ 'A', 'B', 'C', 'D', 'E' ], true ) ) : ?>
		<div class="grloc-nutri-score">
			<span class="grloc-nutri-score-label"><?php echo esc_html( 'Nutri-Score' ); ?></span>
			<span class="grloc-nutri-score-badges" role="img" aria-label="<?php echo esc_attr( 'Nutri-Score ' . strtoupper( $nutri_score ) ); ?>">
				<?php
				$grades = [ 'A', 'B', 'C', 'D', 'E' ];
				foreach ( $grades as $grade ) :
					$is_active = strtoupper( $nutri_score ) === $grade;
					?>
					<span class="grloc-nutri-score-badge grloc-nutri-score-<?php echo esc_attr( strtolower( $grade ) ); ?><?php echo $is_active ? ' active' : ''; ?>">
						<?php echo esc_html( $grade ); ?>
					</span>
				<?php endforeach; ?>
			</span>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $nutrients ) ) : ?>
		<h4 class="grloc-nutrients-heading"><?php echo esc_html( 'Nutritional Information' ); ?></h4>

		<table class="grloc-nutrients-table">
			<thead>
				<tr>
					<th><?php echo esc_html( 'Nutrient' ); ?></th>
					<th>
						<?php
						printf(
							'per %s',
							esc_html( $reference )
						);
						?>
					</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( isset( $nutrients['energy_kj'] ) || isset( $nutrients['energy_kcal'] ) ) : ?>
					<tr>
						<td><?php echo esc_html( 'Energy' ); ?></td>
						<td>
							<?php
							$energy_parts = [];
							if ( isset( $nutrients['energy_kj'] ) ) {
								$energy_parts[] = esc_html( $nutrients['energy_kj'] ) . ' kJ';
							}
							if ( isset( $nutrients['energy_kcal'] ) ) {
								$energy_parts[] = esc_html( $nutrients['energy_kcal'] ) . ' kcal';
							}
							echo implode( ' / ', $energy_parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
						</td>
					</tr>
				<?php endif; ?>

				<?php if ( isset( $nutrients['fat'] ) ) : ?>
					<tr>
						<td><?php echo esc_html( 'Fat' ); ?></td>
						<td><?php echo esc_html( $nutrients['fat'] ); ?> g</td>
					</tr>
				<?php endif; ?>

				<?php if ( isset( $nutrients['saturated_fat'] ) ) : ?>
					<tr class="grloc-nutrient-sub">
						<td><?php echo esc_html( 'of which saturates' ); ?></td>
						<td><?php echo esc_html( $nutrients['saturated_fat'] ); ?> g</td>
					</tr>
				<?php endif; ?>

				<?php if ( isset( $nutrients['carbohydrates'] ) ) : ?>
					<tr>
						<td><?php echo esc_html( 'Carbohydrates' ); ?></td>
						<td><?php echo esc_html( $nutrients['carbohydrates'] ); ?> g</td>
					</tr>
				<?php endif; ?>

				<?php if ( isset( $nutrients['sugars'] ) ) : ?>
					<tr class="grloc-nutrient-sub">
						<td><?php echo esc_html( 'of which sugars' ); ?></td>
						<td><?php echo esc_html( $nutrients['sugars'] ); ?> g</td>
					</tr>
				<?php endif; ?>

				<?php if ( isset( $nutrients['fibre'] ) ) : ?>
					<tr>
						<td><?php echo esc_html( 'Fibre' ); ?></td>
						<td><?php echo esc_html( $nutrients['fibre'] ); ?> g</td>
					</tr>
				<?php endif; ?>

				<?php if ( isset( $nutrients['protein'] ) ) : ?>
					<tr>
						<td><?php echo esc_html( 'Protein' ); ?></td>
						<td><?php echo esc_html( $nutrients['protein'] ); ?> g</td>
					</tr>
				<?php endif; ?>

				<?php if ( isset( $nutrients['salt'] ) ) : ?>
					<tr>
						<td><?php echo esc_html( 'Salt' ); ?></td>
						<td><?php echo esc_html( $nutrients['salt'] ); ?> g</td>
					</tr>
				<?php endif; ?>

				<?php
				if ( ! empty( $nutrients['additional'] ) && is_array( $nutrients['additional'] ) ) :
					foreach ( $nutrients['additional'] as $nutrient ) :
						if ( empty( $nutrient['name'] ) || ! isset( $nutrient['value'] ) ) {
							continue;
						}
						?>
						<tr class="grloc-nutrient-additional">
							<td><?php echo esc_html( $nutrient['name'] ); ?></td>
							<td>
								<?php echo esc_html( $nutrient['value'] ); ?>
								<?php if ( ! empty( $nutrient['unit'] ) ) : ?>
									<?php echo esc_html( $nutrient['unit'] ); ?>
								<?php endif; ?>
							</td>
						</tr>
						<?php
					endforeach;
				endif;
				?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( ! empty( $ingredients ) ) : ?>
		<div class="grloc-ingredients">
			<h5 class="grloc-ingredients-heading"><?php echo esc_html( 'Ingredients' ); ?></h5>
			<p class="grloc-ingredients-text">
				<?php
				// Bold allergens marked as **allergen** in the ingredients text.
				$safe_ingredients = esc_html( $ingredients );
				$safe_ingredients = preg_replace(
					'/\*\*(.+?)\*\*/',
					'<strong class="grloc-allergen-highlight">$1</strong>',
					$safe_ingredients
				);
				echo wp_kses( $safe_ingredients, [
					'strong' => [ 'class' => [] ],
				] );
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $allergens ) && is_array( $allergens ) ) : ?>
		<div class="grloc-allergens">
			<h5 class="grloc-allergens-heading"><?php echo esc_html( 'Allergens' ); ?></h5>
			<p class="grloc-allergens-list">
				<?php
				$escaped_allergens = array_map( 'esc_html', $allergens );
				$bold_allergens    = array_map( static function ( $a ) {
					return '<strong>' . $a . '</strong>';
				}, $escaped_allergens );
				echo wp_kses( implode( ', ', $bold_allergens ), [ 'strong' => [] ] );
				?>
			</p>
		</div>
	<?php endif; ?>

</div>
