<?php
/**
 * Shop pages: product pictures, cards, filters, the buy box and the cart drawer.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

/**
 * How to draw a product that has no photo: garment, print, first colour.
 */
function ani_look( WC_Product $product ): array {
	$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
	$terms  = get_the_terms( $parent->get_id(), 'product_cat' );
	$print  = (string) $parent->get_meta( '_ani_print' );
	$color  = '#2a2f3d';

	if ( $product->is_type( 'variation' ) ) {
		$term = get_term_by( 'slug', $product->get_attributes()['pa_color'] ?? '', 'pa_color' );
	} else {
		$term = ani_product_colors( $parent )[0] ?? null;
	}
	if ( $term instanceof WP_Term ) {
		$color = ani_color_hex( $term->term_id );
	}
	return array( ani_category_garment( $terms ? $terms[0]->slug : '' ), $print ? $print : 'blank', $color );
}

/**
 * Colours of a product. The default colour, set on the product in wp-admin, comes first.
 *
 * @return WP_Term[]
 */
function ani_product_colors( WC_Product $product ): array {
	$attribute = $product->get_attributes()['pa_color'] ?? null;
	if ( ! $attribute instanceof WC_Product_Attribute ) {
		return array();
	}
	$terms   = array_values( array_filter( array_map( 'get_term', $attribute->get_options() ), static fn ( $t ): bool => $t instanceof WP_Term ) );
	$default = $product->get_default_attributes()['pa_color'] ?? '';
	usort( $terms, static fn ( WP_Term $a, WP_Term $b ): int => ( $b->slug === $default ) <=> ( $a->slug === $default ) );
	return $terms;
}

/**
 * Product picture: the photo, or the drawing when there is none.
 */
function ani_picture( WC_Product $product, string $size = 'woocommerce_thumbnail', bool $eager = false ): string {
	if ( $product->get_image_id() ) {
		return wp_get_attachment_image(
			$product->get_image_id(),
			$size,
			false,
			array(
				'class'         => 'photo',
				'loading'       => $eager ? 'eager' : 'lazy',
				'fetchpriority' => $eager ? 'high' : 'auto',
				'sizes'         => '(min-width: 1024px) 25vw, 50vw',
			)
		);
	}
	return ani_garment( ...ani_look( $product ) );
}

/**
 * Whether the product is recent enough for the "Ново" label.
 */
function ani_is_new( WC_Product $product ): bool {
	$date = $product->get_date_created();
	return $date && $date->getTimestamp() > time() - 30 * DAY_IN_SECONDS;
}

/**
 * Product card, used in every grid.
 */
function ani_card( WC_Product $product, bool $eager = false ): string {
	ob_start();
	$url    = $product->get_permalink();
	$colors = ani_product_colors( $product );
	$photo  = $product->get_image_id();
	list( , $print ) = ani_look( $product );
	?>
	<article class="pcard<?php echo $product->is_in_stock() ? '' : ' is-out'; ?>" data-id="<?php echo esc_attr( $product->get_id() ); ?>">
		<div class="pcard__media">
			<?php echo ani_picture( $product, 'woocommerce_thumbnail', $eager ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php if ( ! $product->is_in_stock() ) : ?>
				<span class="tag tag--out">Изчерпан</span>
			<?php elseif ( $product->is_on_sale() ) : ?>
				<span class="tag tag--sale">Намален</span>
			<?php elseif ( ani_is_new( $product ) ) : ?>
				<span class="tag">Ново</span>
			<?php endif; ?>
			<a class="pcard__link" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( $product->get_name() ); ?>"></a>
			<button type="button" class="fav" data-fav="<?php echo esc_attr( $product->get_id() ); ?>" aria-pressed="false" aria-label="<?php echo esc_attr( 'Любими: ' . $product->get_name() ); ?>"><?php echo ani_icon( 'heart', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
			<?php if ( $product->is_in_stock() ) : ?>
				<button type="button" class="pcard__quick" data-quick="<?php echo esc_attr( $product->get_id() ); ?>" aria-label="<?php echo esc_attr( 'Избери размер: ' . $product->get_name() ); ?>"><?php echo ani_icon( 'plus', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>Избери размер</span></button>
			<?php endif; ?>
		</div>
		<h3 class="pcard__name"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></h3>
		<p class="pcard__price"><?php echo wp_kses_post( $product->get_price_html() ); ?></p>
		<div class="pcard__meta">
			<?php foreach ( $colors as $color ) : ?>
				<?php $hex = ani_color_hex( $color->term_id ); ?>
				<span class="dot" title="<?php echo esc_attr( $color->name ); ?>" style="<?php echo esc_attr( $photo ? '--g:' . $hex : ani_garment_vars( $print, $hex ) ); ?>"></span>
			<?php endforeach; ?>
			<?php if ( ani_is_customizable( $product ) ) : ?>
				<span class="pcard__custom">✦ С твой дизайн</span>
			<?php endif; ?>
		</div>
	</article>
	<?php
	return (string) ob_get_clean();
}

/**
 * Grid of cards for a small product query.
 */
function ani_cards( array $products ): string {
	return implode( '', array_map( 'ani_card', $products ) );
}

add_filter( 'ani_cards_html', static fn ( string $html, array $products ): string => ani_cards( $products ), 10, 2 );
add_filter( 'ani_product_thumb_html', static fn ( string $html, WC_Product $product ): string => ani_picture( $product, 'woocommerce_gallery_thumbnail' ), 10, 2 );
add_filter(
	'ani_quick_html',
	static function ( string $html, WC_Product $product ): string {
		ob_start();
		get_template_part( 'template-parts/quick', null, array( 'product' => $product ) );
		return (string) ob_get_clean();
	},
	10,
	2
);

// Cart lines show the chosen colour.
add_filter(
	'woocommerce_cart_item_thumbnail',
	static fn ( string $html, array $item ): string => $item['data']->get_image_id() ? $html : ani_garment( ...ani_look( $item['data'] ) ),
	10,
	2
);

/**
 * Name of a filter value for the "active filters" chips.
 */
function ani_filter_chips(): array {
	$chips  = array();
	$active = ani_active_filters();
	$base   = ani_current_archive_url();
	$link   = static function ( string $key, ?string $value = null ) use ( $active, $base ): string {
		$next = $active;
		if ( null !== $value ) {
			$next[ $key ] = array_diff( $next[ $key ], array( $value ) );
		}
		if ( null === $value || ! $next[ $key ] ) {
			unset( $next[ $key ] );
		}
		return add_query_arg( ani_filter_query( $next ), $base );
	};

	foreach ( ani_filter_taxonomies() as $key => $taxonomy ) {
		foreach ( $active[ $key ] ?? array() as $slug ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term ) {
				$chips[] = array( 'pa_size' === $taxonomy ? "Размер $term->name" : $term->name, $link( $key, $slug ) );
			}
		}
	}
	foreach ( array(
		'ot' => 'От %s €',
		'do' => 'До %s €',
	) as $key => $text ) {
		if ( isset( $active[ $key ] ) ) {
			$chips[] = array( sprintf( $text, $active[ $key ] ), $link( $key ) );
		}
	}
	foreach ( array(
		'nalichni' => 'Само налични',
		'dizain'   => 'С твой дизайн',
	) as $key => $text ) {
		if ( isset( $active[ $key ] ) ) {
			$chips[] = array( $text, $link( $key ) );
		}
	}
	return $chips;
}

/**
 * Filters as short address parameters, with the search text and sorting kept.
 */
function ani_filter_query( array $filters ): array {
	$query = array_map( static fn ( $v ) => is_array( $v ) ? implode( ',', $v ) : ( true === $v ? 1 : $v ), $filters );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( ! empty( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ) {
		$query['orderby'] = sanitize_key( wp_unslash( $_GET['orderby'] ) );
	}
	// phpcs:enable
	return $query;
}

/**
 * Address of the current shop page, category or search, without filters and page number.
 */
function ani_current_archive_url(): string {
	if ( is_search() ) {
		return add_query_arg(
			array(
				's'         => rawurlencode( get_search_query( false ) ),
				'post_type' => 'product',
			),
			home_url( '/' )
		);
	}
	if ( is_product_taxonomy() ) {
		return get_term_link( get_queried_object() );
	}
	return ani_shop();
}

// Our own markup replaces the default WooCommerce pieces.
remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );
remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
remove_action( 'woocommerce_before_shop_loop', 'woocommerce_result_count', 20 );
remove_action( 'woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30 );
foreach ( array(
	'title'       => 5,
	'rating'      => 10,
	'price'       => 10,
	'excerpt'     => 20,
	'add_to_cart' => 30,
	'meta'        => 40,
	'sharing'     => 50,
) as $ani_part => $ani_priority ) {
	remove_action( 'woocommerce_single_product_summary', "woocommerce_template_single_$ani_part", $ani_priority );
}
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15 );
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10 );
remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );

add_filter(
	'woocommerce_breadcrumb_defaults',
	static fn ( array $d ): array => array_merge(
		$d,
		array(
			'delimiter'   => '<span aria-hidden="true">/</span>',
			'wrap_before' => '<nav class="crumbs" aria-label="Навигация">',
			'wrap_after'  => '</nav>',
			'home'        => 'Начало',
		)
	)
);

add_filter(
	'woocommerce_catalog_orderby',
	static fn (): array => array(
		'menu_order' => 'Препоръчани',
		'date'       => 'Най-нови',
		'price'      => 'Цена: възходящо',
		'price-desc' => 'Цена: низходящо',
	)
);
// "Препоръчани": hand-picked order first, then newest.
add_filter(
	'woocommerce_get_catalog_ordering_args',
	static function ( array $args, string $orderby ): array {
		if ( 'menu_order' === $orderby ) {
			$args['orderby'] = array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
			);
		}
		return $args;
	},
	10,
	2
);

/**
 * Variations as compact data for the buy box script.
 */
function ani_variations_data( WC_Product $product ): array {
	$data = array();
	if ( ! $product->is_type( 'variable' ) ) {
		return $data;
	}
	foreach ( $product->get_children() as $id ) {
		$variation = wc_get_product( $id );
		if ( ! $variation || ! $variation->variation_is_visible() ) {
			continue;
		}
		$stock  = $variation->managing_stock() ? $variation->get_stock_quantity() : null;
		$data[] = array(
			'id'    => $id,
			'attrs' => (object) $variation->get_attributes(),
			'stock' => $variation->is_in_stock() && $variation->is_purchasable(),
			// The real number, only when it is low.
			'left'  => null !== $stock && $stock > 0 && $stock <= 3 && ! $variation->backorders_allowed() ? $stock : 0,
			'price' => $variation->get_price_html(),
			'image' => (int) $variation->get_image_id( 'edit' ),
		);
	}
	return $data;
}

/**
 * Contents of the cart drawer.
 */
function ani_drawer(): string {
	ob_start();
	get_template_part( 'template-parts/drawer' );
	return (string) ob_get_clean();
}

add_filter(
	'woocommerce_add_to_cart_fragments',
	static function ( array $fragments ): array {
		unset( $fragments['div.widget_shopping_cart_content'] );
		$fragments['#cart-body'] = ani_drawer();
		return $fragments;
	}
);

add_filter( 'woocommerce_product_tabs', '__return_empty_array', 99 );
add_filter(
	'body_class',
	static function ( array $classes ): array {
		if ( is_product() ) {
			$classes[] = 'has-buybar';
		}
		return $classes;
	}
);
