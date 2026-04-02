<?php
/**
 * Deposit (Pfand) info display template.
 *
 * Displays the deposit amount for products that carry a bottle/can deposit.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/deposit-info.php
 *
 * @package GermanLocalizations\Templates
 * @var float  $deposit_amount The deposit amount.
 * @var string $deposit_type   The type of deposit (e.g., "Disposable", "Reusable").
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $deposit_amount ) || (float) $deposit_amount <= 0 ) {
	return;
}
?>

<span class="grloc-deposit-info">
	<?php
	printf(
		'plus %s deposit',
		wp_kses_post( wc_price( $deposit_amount ) )
	);
	?>
	<?php if ( ! empty( $deposit_type ) ) : ?>
		<small class="grloc-deposit-type">(<?php echo esc_html( $deposit_type ); ?>)</small>
	<?php endif; ?>
</span>
