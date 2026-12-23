<?php
/**
 * Checkout: contact and address, delivery, payment, with the order summary beside them.
 *
 * @package Aniphelia
 * @version 9.4.0
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_checkout_form', $checkout );

if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) );
	return;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce prices and drawings.
$ani_cart = WC()->cart;
?>
<form name="checkout" method="post" class="checkout woocommerce-checkout co" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="Плащане">
	<details class="co__summary summary" open>
		<summary><span>Твоята поръчка (<?php echo esc_html( $ani_cart->get_cart_contents_count() ); ?>)</span><strong class="summary__total"><?php echo $ani_cart->get_total(); ?></strong></summary>
		<ul class="lines lines--small">
			<?php foreach ( $ani_cart->get_cart() as $ani_key => $ani_item ) : ?>
				<li class="line">
					<span class="line__img"><?php echo apply_filters( 'woocommerce_cart_item_thumbnail', $ani_item['data']->get_image(), $ani_item, $ani_key ); ?></span>
					<div class="line__info"><span class="line__name"><?php echo esc_html( get_the_title( $ani_item['product_id'] ) ); ?></span><span class="line__opt"><?php echo esc_html( implode( ' · ', array_filter( array_map( static fn ( $tax ) => $ani_item['data']->get_attribute( $tax ), array_map( static fn ( $k ) => str_replace( 'attribute_', '', $k ), array_keys( $ani_item['variation'] ) ) ) ) ) ); ?> · <?php echo esc_html( $ani_item['quantity'] ); ?> бр.</span><?php foreach ( isset( $ani_item['ani_design'] ) ? ani_studio_lines( $ani_item['ani_design'] ) : array() as $ani_what => $ani_size ) : ?><span class="line__opt"><?php echo esc_html( "$ani_what: $ani_size" ); ?></span><?php endforeach; ?></div>
					<strong class="line__sum"><?php echo $ani_cart->get_product_subtotal( $ani_item['data'], $ani_item['quantity'] ); ?></strong>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>
		<div id="order_review" class="woocommerce-checkout-review-order"><?php do_action( 'woocommerce_checkout_order_review' ); ?></div>
		<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>
	</details>

	<div class="co__main">
		<?php if ( $checkout->get_checkout_fields() ) : ?>
			<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>
			<div id="customer_details" class="co__box">
				<?php do_action( 'woocommerce_checkout_billing' ); ?>
				<?php do_action( 'woocommerce_checkout_shipping' ); ?>
			</div>
			<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>
		<?php endif; ?>
		<section class="co__box" aria-label="Доставка"><h3>Доставка</h3><?php echo ani_checkout_shipping(); ?></section>
		<section class="co__box" aria-label="Начин на плащане"><h3>Начин на плащане</h3><?php woocommerce_checkout_payment(); ?></section>
	</div>
</form>
<?php
do_action( 'woocommerce_after_checkout_form', $checkout );
