<?php
/**
 * Delivery time display template.
 *
 * Displays the delivery time information for a product.
 * Supports country-specific delivery times.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/delivery-time.php
 *
 * @package GermanLocalizations\Templates
 * @var string $delivery_time         The delivery time text (e.g., "3-5 business days").
 * @var string $country_delivery_time Optional country-specific delivery time.
 * @var string $country_name          Optional country name for the specific delivery time.
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $delivery_time ) ) {
	return;
}
?>

<p class="grloc-delivery-time">
	<?php
	printf(
		'Delivery time: %s',
		esc_html( $delivery_time )
	);
	?>
	<?php if ( ! empty( $country_delivery_time ) && ! empty( $country_name ) ) : ?>
		<br />
		<small class="grloc-delivery-time-country">
			<?php
			printf(
				'Delivery to %s: %s',
				esc_html( $country_name ),
				esc_html( $country_delivery_time )
			);
			?>
		</small>
	<?php endif; ?>
</p>
