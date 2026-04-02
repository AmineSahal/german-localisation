<?php
/**
 * Withdrawal button template for My Account > Orders.
 *
 * EU 2023/2673 easy withdrawal for digital services/subscriptions.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/global/withdrawal-button.php
 *
 * @package GermanLocalizations\Templates
 * @var \WC_Order $order   The order object.
 * @var string    $url     The withdrawal action URL.
 * @var int       $days_remaining Days remaining in the withdrawal period.
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="grloc-withdrawal-button-wrap">
    <a href="<?php echo esc_url( $url ); ?>"
       class="button grloc-withdrawal-button wp-element-button"
       data-order-id="<?php echo esc_attr( $order->get_id() ); ?>"
       onclick="return confirm('Are you sure you want to withdraw from this contract? This action cannot be undone.');">
        Withdraw from contract
    </a>
    <small class="grloc-withdrawal-period">
        <?php printf( '%d day(s) remaining to withdraw.', (int) $days_remaining ); ?>
    </small>
</div>
