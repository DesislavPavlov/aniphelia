<?php
/**
 * Navigation. Categories, anime and collections come from the shop, so new ones appear by themselves.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Terms that have products, in shop order.
 *
 * @return WP_Term[]
 */
function ani_terms( string $taxonomy ): array {
	static $cache = array();
	if ( ! isset( $cache[ $taxonomy ] ) ) {
		$terms = taxonomy_exists( $taxonomy ) ? get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'parent'     => 0,
				'orderby'    => 'product_cat' === $taxonomy ? 'menu_order' : 'term_id',
			)
		) : array();
		$cache[ $taxonomy ] = is_array( $terms ) ? $terms : array();
	}
	return $cache[ $taxonomy ];
}

/**
 * Drawing for a clothing category.
 */
function ani_category_garment( string $slug ): string {
	return array(
		'teniski'    => 'tee',
		'bluzi'      => 'long',
		'suitsharti' => 'hoodie',
		'antsuzi'    => 'pants',
	)[ $slug ] ?? 'tee';
}

/**
 * Print that stands for an anime. The patterns behind it are in main.css, .anime--{slug}.
 */
function ani_anime_print( string $slug ): string {
	return array(
		'one-piece'       => 'compass',
		'jojo'            => 'star',
		'demon-slayer'    => 'flame',
		'attack-on-titan' => 'wall',
	)[ $slug ] ?? 'moon';
}

/**
 * Address of a page by slug.
 */
function ani_page( string $slug ): string {
	return home_url( "/$slug/" );
}

/**
 * Shop address, with optional filters.
 */
function ani_shop( array $args = array() ): string {
	$url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

/**
 * Number of products in words: 1 продукт, 5 продукта.
 */
function ani_count( int $n ): string {
	return $n . ( 1 === $n ? ' продукт' : ' продукта' );
}

/**
 * Card that leads to an anime.
 */
function ani_anime_card( WP_Term $term ): string {
	return sprintf(
		'<a class="acard anime--%1$s" href="%2$s"><svg class="acard__art" viewBox="0 0 100 100" aria-hidden="true"><use href="#p-%3$s"/></svg><span class="acard__name">%4$s</span><span class="acard__count">%5$s</span></a>',
		esc_attr( $term->slug ),
		esc_url( get_term_link( $term ) ),
		esc_attr( ani_anime_print( $term->slug ) ),
		esc_html( $term->name ),
		esc_html( ani_count( $term->count ) )
	);
}

/**
 * Card that leads to a type of clothing.
 */
function ani_category_card( WP_Term $term ): string {
	$colors = array(
		'teniski'    => array( '#3b3f8f', 'compass' ),
		'bluzi'      => array( '#6e1f34', 'star' ),
		'suitsharti' => array( '#151924', 'moon' ),
		'antsuzi'    => array( '#5b6b4e', 'blades' ),
	);
	$look   = $colors[ $term->slug ] ?? array( '#2a2f3d', 'blank' );
	return sprintf(
		'<a class="ccard" href="%1$s">%2$s<span class="ccard__name">%3$s</span><span class="ccard__count">%4$s</span></a>',
		esc_url( get_term_link( $term ) ),
		ani_garment( ani_category_garment( $term->slug ), $look[1], $look[0] ),
		esc_html( $term->name ),
		esc_html( ani_count( $term->count ) )
	);
}

/**
 * Buttons that change the colour theme.
 */
function ani_theme_switch( bool $labels = false ): string {
	$html = '';
	foreach ( ani_themes() as $slug => $theme ) {
		$html .= sprintf(
			'<button type="button" data-set-theme="%1$s" data-bg="%3$s" aria-pressed="%5$s" aria-label="Тема %2$s" title="%2$s"><span class="swatch" style="background:linear-gradient(135deg,%3$s 50%%,%4$s 50%%)"></span>%6$s</button>',
			esc_attr( $slug ),
			esc_attr( $theme[0] ),
			esc_attr( $theme[1] ),
			esc_attr( $theme[2] ),
			'lime' === $slug ? 'true' : 'false',
			$labels ? '<span>' . esc_html( $theme[0] ) . '</span>' : ''
		);
	}
	return '<div class="themes" role="group" aria-label="Тема на сайта">' . $html . '</div>';
}
