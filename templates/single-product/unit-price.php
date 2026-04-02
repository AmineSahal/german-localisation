<?php
/**
 * Unit price display template.
 *
 * Displays the unit price in the format: ({price} / {base_quantity} {unit})
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/unit-price.php
 *
 * @package GermanLocalizations\Templates
 * @var string $unit_price    The formatted unit price (numeric value).
 * @var string $base_quantity The base quantity (e.g., "100", "1").
 * @var string $unit          The unit of measurement (e.g., "kg", "l", "m").
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $unit_price ) ) {
	return;
}
?>

<span class="grloc-unit-price price">
	<?php
	printf(
		'(%s / %s %s)',
		wp_kses_post( wc_price( $unit_price ) ),
		esc_html( $base_quantity ?: '1' ),
		esc_html( $unit )
	);
	?>
</span>
