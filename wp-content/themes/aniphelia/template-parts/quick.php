<?php
/**
 * Quick size pick, opened from a product card.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

$ani_product = $args['product'];
?>
<div class="quick">
	<div class="quick__img"><?php echo ani_picture( $ani_product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<div class="quick__info">
		<h2 class="quick__name"><a href="<?php echo esc_url( $ani_product->get_permalink() ); ?>"><?php echo esc_html( $ani_product->get_name() ); ?></a></h2>
		<p class="price" data-price><?php echo wp_kses_post( $ani_product->get_price_html() ); ?></p>
	</div>
	<?php get_template_part( 'template-parts/buybox', null, array( 'product' => $ani_product ) ); ?>
</div>
