<?php
/**
 * Shop filters. They live in the address, so a filtered page can be shared, reloaded and reached with Back:
 * /magazin/?anime=jojo&razmer=m,l&cvyat=cheren&ot=20&do=60&nalichni=1
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Filters that match a taxonomy: address parameter => taxonomy.
 */
function ani_filter_taxonomies(): array {
	return array(
		'vid'    => 'product_cat',
		'anime'  => 'ani_anime',
		'razmer' => 'pa_size',
		'cvyat'  => 'pa_color',
		'kroika' => 'pa_fit',
	);
}

/**
 * Filters in the current address, cleaned. Lists accept both a[]=x&a[]=y and a=x,y.
 */
function ani_active_filters(): array {
	static $active = null;
	if ( null !== $active ) {
		return $active;
	}

	// Read-only shop filters, nothing is changed by them.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$active = array();
	foreach ( array_keys( ani_filter_taxonomies() ) as $key ) {
		if ( empty( $_GET[ $key ] ) ) {
			continue;
		}
		$raw   = wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw   = is_array( $raw ) ? array_filter( $raw, 'is_string' ) : explode( ',', (string) $raw );
		$slugs = array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_title', $raw ) ) ) ), 0, 30 );
		if ( $slugs ) {
			$active[ $key ] = $slugs;
		}
	}
	foreach ( array( 'ot', 'do' ) as $key ) {
		if ( isset( $_GET[ $key ] ) && is_numeric( $_GET[ $key ] ) && $_GET[ $key ] >= 0 ) {
			$active[ $key ] = (float) $_GET[ $key ];
		}
	}
	foreach ( array( 'nalichni', 'dizain' ) as $key ) {
		if ( ! empty( $_GET[ $key ] ) ) {
			$active[ $key ] = true;
		}
	}
	// phpcs:enable
	return $active;
}

/**
 * Products with a variation in the wanted size and colour. Size only counts when it is in stock,
 * so choosing M never shows clothes whose M is sold out.
 */
function ani_products_with_variation( array $sizes, array $colors, bool $in_stock ): array {
	global $wpdb;

	$join  = '';
	$args  = array();
	foreach ( array(
		'size'  => $sizes,
		'color' => $colors,
	) as $name => $slugs ) {
		if ( ! $slugs ) {
			continue;
		}
		// An empty value means the variation is valid for any size or colour.
		$slugs[] = '';
		$marks   = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
		$join   .= " JOIN {$wpdb->postmeta} m_{$name} ON m_{$name}.post_id = v.ID AND m_{$name}.meta_key = 'attribute_pa_{$name}' AND m_{$name}.meta_value IN ($marks)";
		$args    = array_merge( $args, $slugs );
	}
	if ( $in_stock || $sizes ) {
		$join .= " JOIN {$wpdb->postmeta} m_stock ON m_stock.post_id = v.ID AND m_stock.meta_key = '_stock_status' AND m_stock.meta_value <> 'outofstock'";
	}
	$sql = "SELECT DISTINCT v.post_parent FROM {$wpdb->posts} v {$join} WHERE v.post_type = 'product_variation' AND v.post_status = 'publish'";

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	return array_map( 'intval', $wpdb->get_col( $args ? $wpdb->prepare( $sql, $args ) : $sql ) );
}

add_action(
	'woocommerce_product_query',
	static function ( WP_Query $query ): void {
		$active = ani_active_filters();
		if ( ! $active ) {
			return;
		}

		$tax_query = (array) $query->get( 'tax_query' );
		foreach ( ani_filter_taxonomies() as $key => $taxonomy ) {
			if ( isset( $active[ $key ] ) ) {
				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $active[ $key ],
				);
			}
		}
		$query->set( 'tax_query', $tax_query );

		$meta_query = (array) $query->get( 'meta_query' );
		if ( isset( $active['nalichni'] ) ) {
			$meta_query[] = array(
				'key'     => '_stock_status',
				'value'   => 'outofstock',
				'compare' => '!=',
			);
		}
		if ( isset( $active['dizain'] ) ) {
			$meta_query[] = array(
				'key'   => '_ani_custom',
				'value' => 'yes',
			);
		}
		$query->set( 'meta_query', $meta_query );

		if ( isset( $active['razmer'] ) || isset( $active['cvyat'] ) ) {
			$ids = ani_products_with_variation( $active['razmer'] ?? array(), $active['cvyat'] ?? array(), isset( $active['nalichni'] ) );
			$old = array_filter( (array) $query->get( 'post__in' ) );
			$ids = $old ? array_intersect( $old, $ids ) : $ids;
			$query->set( 'post__in', $ids ? $ids : array( 0 ) );
		}

		if ( isset( $active['ot'] ) || isset( $active['do'] ) ) {
			$query->set( 'ani_price', array( $active['ot'] ?? 0, $active['do'] ?? PHP_INT_MAX ) );
		}
	}
);

add_filter(
	'posts_clauses',
	static function ( array $clauses, WP_Query $query ): array {
		global $wpdb;
		$price = $query->get( 'ani_price' );
		if ( $price ) {
			$clauses['where'] .= $wpdb->prepare(
				" AND EXISTS ( SELECT 1 FROM {$wpdb->wc_product_meta_lookup} ani_l WHERE ani_l.product_id = {$wpdb->posts}.ID AND ani_l.max_price >= %f AND ani_l.min_price <= %f )",
				$price[0],
				$price[1]
			);
		}
		return $clauses;
	},
	10,
	2
);

// Filtered pages are endless combinations of the same products, so search engines get only the main ones.
add_filter(
	'wp_robots',
	static function ( array $robots ): array {
		if ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) && ani_active_filters() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);
