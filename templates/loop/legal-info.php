<?php
/**
 * Legal info displayed in product loops/archives.
 *
 * Compact display of unit price, tax info, shipping link, and delivery time.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/loop/legal-info.php
 *
 * @package GermanLocalizations\Templates
 * @var string $unit_price_html Formatted unit price HTML.
 * @var string $tax_html        Tax notice HTML (e.g., "incl. 19% VAT").
 * @var string $shipping_html   Shipping costs link/text HTML.
 * @var string $delivery_html   Delivery time HTML.
 */

defined( 'ABSPATH' ) || exit;

$has_content = ! empty( $unit_price_html )
	|| ! empty( $tax_html )
	|| ! empty( $shipping_html )
	|| ! empty( $delivery_html );

if ( ! $has_content ) {
	return;
}
?>

<div class="grloc-loop-legal-info">
	<?php if ( ! empty( $unit_price_html ) ) : ?>
		<span class="grloc-loop-unit-price"><?php echo wp_kses_post( $unit_price_html ); ?></span>
	<?php endif; ?>

	<?php if ( ! empty( $tax_html ) || ! empty( $shipping_html ) ) : ?>
		<span class="grloc-loop-tax-shipping">
			<?php if ( ! empty( $tax_html ) ) : ?>
				<?php echo wp_kses_post( $tax_html ); ?>
			<?php endif; ?>
			<?php if ( ! empty( $tax_html ) && ! empty( $shipping_html ) ) : ?>
				<span class="grloc-separator">, </span>
			<?php endif; ?>
			<?php if ( ! empty( $shipping_html ) ) : ?>
				<?php echo wp_kses_post( $shipping_html ); ?>
			<?php endif; ?>
		</span>
	<?php endif; ?>

	<?php if ( ! empty( $delivery_html ) ) : ?>
		<span class="grloc-loop-delivery"><?php echo wp_kses_post( $delivery_html ); ?></span>
	<?php endif; ?>
</div>
