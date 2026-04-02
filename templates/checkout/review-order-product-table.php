<?php
/**
 * Extended order review product table for checkout.
 *
 * Shows product thumbnails, short descriptions, unit prices, delivery times,
 * and tax info per line item in the checkout order review.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/checkout/review-order-product-table.php
 *
 * @package GermanLocalizations\Templates
 */

defined( 'ABSPATH' ) || exit;

$show_thumbnails   = get_option( 'grloc_checkout_show_thumbnails', 'yes' ) === 'yes';
$show_descriptions = get_option( 'grloc_checkout_show_descriptions', 'yes' ) === 'yes';
$show_unit_prices  = get_option( 'grloc_checkout_show_unit_prices', 'yes' ) === 'yes';
$show_delivery     = get_option( 'grloc_checkout_show_delivery_time', 'yes' ) === 'yes';
$show_tax_info     = get_option( 'grloc_checkout_show_tax_info', 'yes' ) === 'yes';
?>

<table class="shop_table woocommerce-checkout-review-order-table grloc-review-order-table">
	<thead>
		<tr>
			<?php if ( $show_thumbnails ) : ?>
				<th class="product-thumbnail">&nbsp;</th>
			<?php endif; ?>
			<th class="product-name"><?php echo esc_html( 'Product' ); ?></th>
			<?php if ( $show_unit_prices ) : ?>
				<th class="product-unit-price"><?php echo esc_html( 'Unit Price' ); ?></th>
			<?php endif; ?>
			<th class="product-total"><?php echo esc_html( 'Subtotal' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php
		do_action( 'woocommerce_review_order_before_cart_contents' );

		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			/** @var \WC_Product $_product */
			$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );

			if ( ! $_product || ! $_product->exists() || $cart_item['quantity'] <= 0 ) {
				continue;
			}

			if ( ! apply_filters( 'woocommerce_cart_item_visible', true, $cart_item, $cart_item_key ) ) {
				continue;
			}

			$product_id   = apply_filters( 'woocommerce_cart_item_product_id', $cart_item['product_id'], $cart_item, $cart_item_key );
			$product_name = apply_filters( 'woocommerce_cart_item_name', $_product->get_name(), $cart_item, $cart_item_key );
			?>
			<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item', $cart_item, $cart_item_key ) ); ?>">

				<?php if ( $show_thumbnails ) : ?>
					<td class="product-thumbnail">
						<?php
						$thumbnail = apply_filters(
							'woocommerce_cart_item_thumbnail',
							$_product->get_image( 'woocommerce_gallery_thumbnail' ),
							$cart_item,
							$cart_item_key
						);
						echo wp_kses_post( $thumbnail );
						?>
					</td>
				<?php endif; ?>

				<td class="product-name">
					<?php echo wp_kses_post( $product_name ); ?>&nbsp;
					<strong class="product-quantity">&times;&nbsp;<?php echo esc_html( $cart_item['quantity'] ); ?></strong>

					<?php echo wc_get_formatted_cart_item_data( $cart_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

					<?php if ( $show_descriptions ) : ?>
						<?php
						$short_description = $_product->get_short_description();
						if ( $short_description ) :
							?>
							<small class="grloc-product-description">
								<?php echo wp_kses_post( wp_trim_words( $short_description, 15, '&hellip;' ) ); ?>
							</small>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( $show_delivery ) : ?>
						<?php
						$delivery_time = get_post_meta( $product_id, '_grloc_delivery_time', true );
						if ( $delivery_time ) :
							?>
							<small class="grloc-delivery-time">
								<?php
								printf(
									'Delivery time: %s',
									esc_html( $delivery_time )
								);
								?>
							</small>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( $show_tax_info ) : ?>
						<?php
						$tax_display = get_option( 'woocommerce_tax_display_cart' );
						if ( $_product->is_taxable() ) :
							$tax_rates = WC_Tax::get_rates( $_product->get_tax_class() );
							$tax_rate  = ! empty( $tax_rates ) ? reset( $tax_rates ) : null;
							?>
							<small class="grloc-item-tax-info">
								<?php
								if ( $tax_rate ) {
									printf(
										'incl. %s%% VAT',
										esc_html( rtrim( rtrim( number_format( (float) $tax_rate['rate'], 2, '.', '' ), '0' ), '.' ) )
									);
								}
								?>
							</small>
						<?php endif; ?>
					<?php endif; ?>
				</td>

				<?php if ( $show_unit_prices ) : ?>
					<td class="product-unit-price">
						<?php
						echo wp_kses_post(
							apply_filters(
								'woocommerce_cart_item_price',
								WC()->cart->get_product_price( $_product ),
								$cart_item,
								$cart_item_key
							)
						);
						?>
						<?php
						$unit_price = get_post_meta( $product_id, '_grloc_unit_price', true );
						$base_qty   = get_post_meta( $product_id, '_grloc_unit_price_base_quantity', true );
						$unit       = get_post_meta( $product_id, '_grloc_unit_price_unit', true );
						if ( $unit_price ) :
							?>
							<small class="grloc-unit-price">
								<?php
								printf(
									'(%s / %s %s)',
									wp_kses_post( wc_price( $unit_price ) ),
									esc_html( $base_qty ?: '1' ),
									esc_html( $unit )
								);
								?>
							</small>
						<?php endif; ?>
					</td>
				<?php endif; ?>

				<td class="product-total">
					<?php
					echo apply_filters( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						'woocommerce_cart_item_subtotal',
						WC()->cart->get_product_subtotal( $_product, $cart_item['quantity'] ),
						$cart_item,
						$cart_item_key
					);
					?>
				</td>
			</tr>
			<?php
		}

		do_action( 'woocommerce_review_order_after_cart_contents' );
		?>
	</tbody>
	<tfoot>
		<tr class="cart-subtotal">
			<th <?php echo $show_thumbnails ? 'colspan="2"' : ''; ?>><?php echo esc_html( 'Subtotal' ); ?></th>
			<?php if ( $show_unit_prices ) : ?>
				<td>&nbsp;</td>
			<?php endif; ?>
			<td><?php wc_cart_totals_subtotal_html(); ?></td>
		</tr>

		<?php foreach ( WC()->cart->get_coupons() as $code => $coupon ) : ?>
			<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
				<th <?php echo $show_thumbnails ? 'colspan="2"' : ''; ?>>
					<?php wc_cart_totals_coupon_label( $coupon ); ?>
				</th>
				<?php if ( $show_unit_prices ) : ?>
					<td>&nbsp;</td>
				<?php endif; ?>
				<td><?php wc_cart_totals_coupon_html( $coupon ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) : ?>
			<?php do_action( 'woocommerce_review_order_before_shipping' ); ?>
			<?php wc_cart_totals_shipping_html(); ?>
			<?php do_action( 'woocommerce_review_order_after_shipping' ); ?>
		<?php endif; ?>

		<?php foreach ( WC()->cart->get_fees() as $fee ) : ?>
			<tr class="fee">
				<th <?php echo $show_thumbnails ? 'colspan="2"' : ''; ?>>
					<?php echo esc_html( $fee->name ); ?>
				</th>
				<?php if ( $show_unit_prices ) : ?>
					<td>&nbsp;</td>
				<?php endif; ?>
				<td><?php wc_cart_totals_fee_html( $fee ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( wc_tax_enabled() && ! WC()->cart->display_prices_including_tax() ) : ?>
			<?php
			$tax_totals = WC()->cart->get_tax_totals();
			if ( $tax_totals ) :
				foreach ( $tax_totals as $code => $tax ) :
					?>
					<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
						<th <?php echo $show_thumbnails ? 'colspan="2"' : ''; ?>>
							<?php echo esc_html( $tax->label ); ?>
						</th>
						<?php if ( $show_unit_prices ) : ?>
							<td>&nbsp;</td>
						<?php endif; ?>
						<td><?php echo wp_kses_post( $tax->formatted_amount ); ?></td>
					</tr>
					<?php
				endforeach;
			endif;
			?>
		<?php endif; ?>

		<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>

		<tr class="order-total">
			<th <?php echo $show_thumbnails ? 'colspan="2"' : ''; ?>>
				<?php echo esc_html( 'Total' ); ?>
			</th>
			<?php if ( $show_unit_prices ) : ?>
				<td>&nbsp;</td>
			<?php endif; ?>
			<td><?php wc_cart_totals_order_total_html(); ?></td>
		</tr>

		<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>
	</tfoot>
</table>
