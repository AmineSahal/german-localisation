<?php
/**
 * Custom sale price labels template.
 *
 * Displays configurable labels for regular and sale prices,
 * e.g., "Old price: {regular}" / "New price: {sale}".
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/price-labels.php
 *
 * @package GermanLocalizations\Templates
 * @var string $regular_label The label for the regular price (e.g., "Old price").
 * @var string $sale_label    The label for the sale price (e.g., "New price").
 * @var string $regular_price The formatted regular price HTML.
 * @var string $sale_price    The formatted sale price HTML.
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $regular_price ) || empty( $sale_price ) ) {
	return;
}

$regular_label = ! empty( $regular_label ) ? $regular_label : 'Old price';
$sale_label    = ! empty( $sale_label ) ? $sale_label : 'New price';
?>

<span class="grloc-price-labels">
	<span class="grloc-price-label-regular">
		<span class="grloc-price-label-text"><?php echo esc_html( $regular_label ); ?>:</span>
		<del><?php echo wp_kses_post( $regular_price ); ?></del>
	</span>
	<span class="grloc-price-label-sale">
		<span class="grloc-price-label-text"><?php echo esc_html( $sale_label ); ?>:</span>
		<ins><?php echo wp_kses_post( $sale_price ); ?></ins>
	</span>
</span>
