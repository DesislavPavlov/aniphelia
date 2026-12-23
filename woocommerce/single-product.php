<?php
/**
 * Product page.
 *
 * @package Aniphelia
 * @version 1.6.4
 */

defined( 'ABSPATH' ) || exit;

get_header( 'shop' );
do_action( 'woocommerce_before_main_content' );

while ( have_posts() ) :
	the_post();
	global $product;
	$product = wc_get_product( get_the_ID() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride

	do_action( 'woocommerce_before_single_product' );
	if ( post_password_required() ) {
		echo get_the_password_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		continue;
	}

	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- drawings and icons are escaped where they are made.
	list( $ani_type, $ani_print, $ani_fabric ) = ani_look( $product );
	$ani_name   = $product->get_name();
	$ani_photos = array_filter( array_unique( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) ) );
	if ( $product->get_image_id() && $product->is_type( 'variable' ) ) {
		$ani_photos = array_unique( array_merge( $ani_photos, array_filter( array_column( ani_variations_data( $product ), 'image' ) ) ) );
	}
	$ani_tags = array_merge( (array) ( get_the_terms( $product->get_id(), 'ani_anime' ) ?: array() ), (array) ( get_the_terms( $product->get_id(), 'ani_collection' ) ?: array() ) );
	$ani_fit  = $product->get_attribute( 'pa_fit' );
	?>
	<div id="product-<?php the_ID(); ?>" <?php wc_product_class( 'product wrap', $product ); ?>>
		<?php woocommerce_breadcrumb(); ?>
		<div class="product__cols">
			<section class="gallery" aria-label="Снимки" style="<?php echo esc_attr( ani_garment_vars( $ani_print, $ani_fabric ) ); ?>">
				<div class="gallery__track" tabindex="0">
					<?php if ( $ani_photos ) : ?>
						<?php foreach ( $ani_photos as $ani_i => $ani_photo ) : ?>
							<div class="gallery__item" data-image="<?php echo esc_attr( $ani_photo ); ?>"><?php echo wp_get_attachment_image( $ani_photo, 'woocommerce_single', false, array( 'class' => 'photo', 'loading' => $ani_i ? 'lazy' : 'eager', 'sizes' => '(min-width: 1024px) 55vw, 100vw' ) ); ?></div>
						<?php endforeach; ?>
					<?php else : ?>
						<div class="gallery__item"><?php echo ani_garment( $ani_type, $ani_print, $ani_fabric, 'front', "$ani_name, отпред", false ); ?></div>
						<div class="gallery__item"><?php echo ani_garment( $ani_type, $ani_print, $ani_fabric, 'back', "$ani_name, отзад", false ); ?></div>
						<div class="gallery__item"><?php echo ani_garment( $ani_type, $ani_print, $ani_fabric, 'print', "$ani_name, печатът отблизо", false ); ?></div>
					<?php endif; ?>
				</div>
				<div class="gallery__nav" role="group" aria-label="Изгледи"></div>
			</section>

			<section class="product__info" aria-label="Поръчка">
				<?php if ( $ani_tags ) : ?>
					<p class="eyebrow"><?php echo implode( ' · ', array_map( static fn ( WP_Term $t ): string => sprintf( '<a href="%s">%s</a>', esc_url( get_term_link( $t ) ), esc_html( $t->name ) ), $ani_tags ) ); ?></p>
				<?php endif; ?>
				<h1 class="product__name"><?php echo esc_html( $ani_name ); ?></h1>
				<p class="price" data-price><?php echo wp_kses_post( $product->get_price_html() ); ?></p>
				<?php if ( $product->get_short_description() ) : ?>
					<div class="muted"><?php echo wp_kses_post( wpautop( $product->get_short_description() ) ); ?></div>
				<?php endif; ?>
				<?php get_template_part( 'template-parts/buybox', null, array( 'product' => $product ) ); ?>
				<?php do_action( 'woocommerce_single_product_summary' ); ?>
				<?php if ( ani_is_customizable( $product ) ) : ?>
					<a class="own" href="<?php echo esc_url( add_query_arg( 'dreha', $product->get_id(), ani_page( 'studio' ) ) ); ?>" data-own><?php echo ani_icon( 'spark', 28 ); ?><span><strong>Сложи свой дизайн</strong>Качваш PNG и виждаш дрехата в 3D.</span></a>
				<?php endif; ?>
				<div class="folds">
					<details open name="info"><summary>Детайли</summary><div><?php echo wp_kses_post( wpautop( $product->get_description() ) ); ?><?php echo $ani_fit ? '<p>Кройка: ' . esc_html( $ani_fit ) . '</p>' : ''; ?></div></details>
					<details name="info"><summary>Размер и мерки</summary><div><?php get_template_part( 'template-parts/size-table' ); ?></div></details>
					<details name="info"><summary>Доставка и връщане</summary><div><p><a href="<?php echo esc_url( ani_page( 'dostavka' ) ); ?>">Доставка</a> · <a href="<?php echo esc_url( ani_page( 'vrashtane' ) ); ?>">Връщане и замяна</a></p></div></details>
				</div>
			</section>
		</div>

		<?php
		$ani_related = array_filter( array_map( 'wc_get_product', wc_get_related_products( $product->get_id(), 4 ) ), static fn ( $p ): bool => $p && $p->is_visible() );
		if ( $ani_related ) :
			?>
			<section class="sec" aria-labelledby="rel-h">
				<h2 class="h2" id="rel-h">Върви добре с</h2>
				<div class="grid"><?php echo ani_cards( $ani_related ); ?></div>
			</section>
		<?php endif; ?>
	</div>
	<div class="buybar" aria-hidden="true" inert>
		<div><span class="buybar__opt"></span><strong data-price><?php echo wp_kses_post( $product->get_price_html() ); ?></strong></div>
		<button type="button" class="btn" <?php disabled( ! $product->is_in_stock() ); ?>><?php echo $product->is_in_stock() ? 'Добави в количката' : 'Изчерпан'; ?></button>
	</div>
	<?php
	do_action( 'woocommerce_after_single_product' );
endwhile;

do_action( 'woocommerce_after_main_content' );
wp_enqueue_script( 'ani-product', get_theme_file_uri( '/assets/js/product.js' ), array( 'ani-main' ), (string) filemtime( get_theme_file_path( '/assets/js/product.js' ) ), array( 'strategy' => 'defer', 'in_footer' => true ) );
get_footer( 'shop' );
