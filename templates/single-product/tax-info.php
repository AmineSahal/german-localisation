<?php
/**
 * Tax info display template.
 *
 * Displays tax notice (e.g., "incl. 19% VAT") and a shipping costs link.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/tax-info.php
 *
 * @package GermanLocalizations\Templates
 * @var string $tax_text      The tax notice text (e.g., "incl. 19% VAT" or small business exemption notice).
 * @var string $shipping_link The HTML link to the shipping costs page.
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $tax_text ) && empty( $shipping_link ) ) {
	return;
}
?>

<span class="grloc-tax-info">
	<?php if ( ! empty( $tax_text ) ) : ?>
		<span class="grloc-tax-notice"><?php echo esc_html( $tax_text ); ?></span>
	<?php endif; ?>
	<?php if ( ! empty( $tax_text ) && ! empty( $shipping_link ) ) : ?>
		<span class="grloc-separator">, </span>
	<?php endif; ?>
	<?php if ( ! empty( $shipping_link ) ) : ?>
		<?php echo wp_kses_post( $shipping_link ); ?>
	<?php endif; ?>
</span>
