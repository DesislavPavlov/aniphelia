<?php
/**
 * Product search by name, SKU, clothing type, anime (with other spellings) and collection.
 * The live search and the results page use the same function, so they always agree.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/**
 * IDs of matching products, best match first. Every word must match something.
 */
function ani_search_ids( string $text ): array {
	global $wpdb;

	$text  = mb_strtolower( trim( mb_substr( $text, 0, 80 ) ) );
	$words = array_slice( array_filter( preg_split( '/[\s,]+/u', $text ) ), 0, 6 );
	if ( ! $words ) {
		return array();
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$found = null;
	foreach ( $words as $word ) {
		// Dropping the last two letters of long words matches Bulgarian endings: "тениска", "тениски" and "тениските".
		$stem = mb_strlen( $word ) > 5 ? mb_substr( $word, 0, -2 ) : $word;
		$like = '%' . $wpdb->esc_like( $stem ) . '%';
		$ids  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'product' AND p.post_status = 'publish' AND (
					p.post_title LIKE %s
					OR EXISTS ( SELECT 1 FROM {$wpdb->wc_product_meta_lookup} l WHERE l.product_id = p.ID AND l.sku LIKE %s )
					OR EXISTS (
						SELECT 1 FROM {$wpdb->term_relationships} r
						JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id AND tt.taxonomy IN ( 'product_cat', 'product_tag', 'ani_anime', 'ani_collection' )
						JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
						LEFT JOIN {$wpdb->termmeta} m ON m.term_id = t.term_id AND m.meta_key = 'ani_aliases'
						WHERE r.object_id = p.ID AND ( t.name LIKE %s OR t.slug LIKE %s OR m.meta_value LIKE %s )
					)
				) ORDER BY p.post_title LIKE %s DESC, p.post_date DESC LIMIT 500",
				$like,
				$like,
				$like,
				$like,
				$like,
				$like
			)
		);
		$found = null === $found ? $ids : array_intersect( $found, $ids );
	}
	// phpcs:enable
	return array_map( 'intval', array_values( $found ) );
}

add_action(
	'woocommerce_product_query',
	static function ( WP_Query $query ): void {
		if ( ! $query->is_search() ) {
			return;
		}
		$ids = ani_search_ids( (string) $query->get( 's' ) );
		$query->set( 'post__in', $ids ? $ids : array( 0 ) );
		$query->set( 'ani_search', true );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['orderby'] ) ) {
			$query->set( 'orderby', 'post__in' );
		}
	},
	5
);

// The IDs above already hold the answer, so WordPress must not also search the text itself.
add_filter( 'posts_search', static fn ( string $sql, WP_Query $query ): string => $query->get( 'ani_search' ) ? '' : $sql, 10, 2 );

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'aniphelia/v1',
			'/search',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ): array {
					$ids = ani_search_ids( $request['q'] );
					return array(
						'total' => count( $ids ),
						'items' => array_map( 'ani_product_summary', ani_visible_products( array_slice( $ids, 0, 6 ) ) ),
					);
				},
			)
		);

		// Favourites live in the visitor's browser. This turns their IDs into product cards.
		register_rest_route(
			'aniphelia/v1',
			'/cards',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'ids' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ): array {
					$ids = array_slice( wp_parse_id_list( $request['ids'] ), 0, 60 );
					return array( 'html' => (string) apply_filters( 'ani_cards_html', '', ani_visible_products( $ids ) ) );
				},
			)
		);

		register_rest_route(
			'aniphelia/v1',
			'/quick/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ): array|WP_Error {
					$products = ani_visible_products( array( (int) $request['id'] ) );
					return $products
						? array( 'html' => (string) apply_filters( 'ani_quick_html', '', $products[0] ) )
						: new WP_Error( 'ani_not_found', 'Продуктът не е намерен.', array( 'status' => 404 ) );
				},
			)
		);
	}
);

/**
 * Published, visible products for the given IDs, in the same order.
 *
 * @return WC_Product[]
 */
function ani_visible_products( array $ids ): array {
	return array_values(
		array_filter(
			array_map( 'wc_get_product', $ids ),
			static fn ( $product ): bool => $product instanceof WC_Product && ! $product->is_type( 'variation' ) && 'publish' === $product->get_status() && $product->is_visible()
		)
	);
}

/**
 * Short product data for the live search.
 */
function ani_product_summary( WC_Product $product ): array {
	return array(
		'name'  => $product->get_name(),
		'url'   => $product->get_permalink(),
		'price' => $product->get_price_html(),
		'image' => (string) apply_filters( 'ani_product_thumb_html', $product->get_image( 'woocommerce_gallery_thumbnail' ), $product ),
	);
}
