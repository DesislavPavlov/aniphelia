<?php
/**
 * Cart drawer contents. WooCommerce sends this again after every change.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

$ani_cart = WC()->cart;
$ani_n    = $ani_cart ? $ani_cart->get_cart_contents_count() : 0;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
?>
<div id="cart-body" class="drawer__body" data-count="<?php echo esc_attr( $ani_n ); ?>">
<?php if ( ! $ani_n ) : ?>
	<div class="empty">
		<svg class="empty__art" viewBox="0 0 100 100" aria-hidden="true"><use href="#p-lantern"/></svg>
		<p class="empty__title">Количката е празна</p>
		<p>Избери дреха и тя ще те чака тук.</p>
		<a class="btn" href="<?php echo esc_url( ani_shop() ); ?>">Разгледай дрехите</a>
	</div>
<?php else : ?>
	<ul class="lines">
	<?php
	foreach ( $ani_cart->get_cart() as $ani_key => $ani_item ) :
		$ani_product = $ani_item['data'];
		$ani_qty     = $ani_item['quantity'];
		$ani_max     = $ani_product->get_max_purchase_quantity();
		$ani_parent  = $ani_product->is_type( 'variation' ) ? wc_get_product( $ani_product->get_parent_id() ) : $ani_product;
		$ani_name    = $ani_parent->get_name();
		$ani_link    = apply_filters( 'woocommerce_cart_item_permalink', $ani_product->get_permalink( $ani_item ), $ani_item, $ani_key );
		?>
		<li class="line" data-key="<?php echo esc_attr( $ani_key ); ?>" data-qty="<?php echo esc_attr( $ani_qty ); ?>">
			<a class="line__img" href="<?php echo esc_url( $ani_link ); ?>" tabindex="-1" aria-hidden="true"><?php echo apply_filters( 'woocommerce_cart_item_thumbnail', $ani_product->get_image(), $ani_item, $ani_key ); ?></a>
			<div class="line__info">
				<a class="line__name" href="<?php echo esc_url( $ani_link ); ?>"><?php echo esc_html( $ani_name ); ?></a>
				<span class="line__opt"><?php echo esc_html( $ani_product->is_type( 'variation' ) ? implode( ' · ', array_filter( array_map( static fn ( $tax ) => $ani_product->get_attribute( $tax ), array_keys( $ani_product->get_attributes() ) ) ) ) : '' ); ?></span>
				<?php foreach ( isset( $ani_item['ani_design'] ) ? ani_studio_lines( $ani_item['ani_design'] ) : array() as $ani_what => $ani_size ) : ?>
					<span class="line__opt"><?php echo esc_html( "$ani_what: $ani_size" ); ?></span>
				<?php endforeach; ?>
				<div class="line__row">
					<div class="stepper" role="group" aria-label="<?php echo esc_attr( "Количество: $ani_name" ); ?>">
						<button type="button" data-step="-1" aria-label="<?php echo 1 === $ani_qty ? 'Премахни' : 'Намали'; ?>">−</button>
						<span><?php echo esc_html( $ani_qty ); ?></span>
						<button type="button" data-step="1" aria-label="Увеличи"<?php disabled( $ani_max > 0 && $ani_qty >= $ani_max ); ?>>+</button>
					</div>
					<button type="button" class="line__del" data-step="0" aria-label="<?php echo esc_attr( "Премахни $ani_name" ); ?>">Премахни</button>
					<strong class="line__sum"><?php echo $ani_cart->get_product_subtotal( $ani_product, $ani_qty ); ?></strong>
				</div>
			</div>
		</li>
	<?php endforeach; ?>
	</ul>
	<div class="drawer__foot">
		<p class="drawer__sum"><span>Междинна сума</span><strong><?php echo $ani_cart->get_cart_subtotal(); ?></strong></p>
		<p class="muted">Доставката се добавя при плащане.</p>
		<a class="btn btn--wide" href="<?php echo esc_url( wc_get_checkout_url() ); ?>">Към плащане</a>
		<a class="drawer__more" href="<?php echo esc_url( wc_get_cart_url() ); ?>">Виж цялата количка</a>
	</div>
<?php endif; ?>
</div>
