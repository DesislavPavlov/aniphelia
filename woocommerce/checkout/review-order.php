<?php
/**
 * Order totals. The products are listed above and the delivery options are in the form.
 *
 * @package Aniphelia
 * @version 11.4.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce price HTML.
$ani_cart = WC()->cart;
?>
<table class="shop_table woocommerce-checkout-review-order-table">
	<tbody>
		<tr class="cart-subtotal"><th scope="row">Междинна сума</th><td><?php wc_cart_totals_subtotal_html(); ?></td></tr>
		<?php foreach ( $ani_cart->get_coupons() as $ani_code => $ani_coupon ) : ?>
			<tr class="cart-discount"><th scope="row"><?php wc_cart_totals_coupon_label( $ani_coupon ); ?></th><td><?php wc_cart_totals_coupon_html( $ani_coupon ); ?></td></tr>
		<?php endforeach; ?>
		<?php if ( $ani_cart->needs_shipping() && $ani_cart->show_shipping() ) : ?>
			<tr><th scope="row">Доставка</th><td><?php echo $ani_cart->get_shipping_total() > 0 ? $ani_cart->get_cart_shipping_total() : ( ani_free_shipping() ? 'безплатна' : 'предстои' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $ani_cart->get_fees() as $ani_fee ) : ?>
			<tr class="fee"><th scope="row"><?php echo esc_html( $ani_fee->name ); ?></th><td><?php wc_cart_totals_fee_html( $ani_fee ); ?></td></tr>
		<?php endforeach; ?>
		<?php if ( wc_tax_enabled() && ! $ani_cart->display_prices_including_tax() ) : ?>
			<tr class="tax-total"><th scope="row"><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></th><td><?php wc_cart_totals_taxes_total_html(); ?></td></tr>
		<?php endif; ?>
		<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>
		<tr class="order-total"><th scope="row">Общо</th><td><?php wc_cart_totals_order_total_html(); ?></td></tr>
		<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>
	</tbody>
</table>
