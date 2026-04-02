<?php
/**
 * Shipping costs info display template.
 *
 * Displays "plus shipping costs" with a link, or "Free shipping" if applicable.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/shipping-costs-info.php
 *
 * @package GermanLocalizations\Templates
 * @var string $shipping_text The shipping text (e.g., "plus shipping costs" or "Free shipping").
 * @var string $shipping_url  The URL to the shipping costs page (empty if free shipping).
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $shipping_text ) ) {
	return;
}
?>

<span class="grloc-shipping-costs-info">
	<?php if ( ! empty( $shipping_url ) ) : ?>
		<a href="<?php echo esc_url( $shipping_url ); ?>" target="_blank" rel="noopener noreferrer">
			<?php echo esc_html( $shipping_text ); ?>
		</a>
	<?php else : ?>
		<?php echo esc_html( $shipping_text ); ?>
	<?php endif; ?>
</span>
