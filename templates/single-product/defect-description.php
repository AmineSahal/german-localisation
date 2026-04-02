<?php
/**
 * Defect/used goods description template.
 *
 * Displays a description of product defects or used condition as required
 * by German law for second-hand or refurbished goods.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/defect-description.php
 *
 * @package GermanLocalizations\Templates
 * @var string $description The defect or condition description text.
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $description ) ) {
	return;
}
?>

<div class="grloc-defect-description">
	<h4 class="grloc-defect-description-heading"><?php echo esc_html( 'Product Condition' ); ?></h4>
	<div class="grloc-defect-description-content">
		<?php echo wp_kses_post( $description ); ?>
	</div>
</div>
