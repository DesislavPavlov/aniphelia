<?php
/**
 * What the design studio can print on: garments, print areas, prices and limits.
 * The areas must match the "regions" stored in the 3D models (theme, assets/models).
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Garments and their print areas in cm: garment => area => label, short label, width, height, viewing angle in degrees.
 */
function ani_studio_garments(): array {
	return array(
		'tee'    => array(
			'front'  => array( 'Отпред', 30, 38, 0 ),
			'back'   => array( 'Отзад', 30, 40, 180 ),
			'sleeve' => array( 'Ляв ръкав', 9, 9, 72 ),
		),
		'long'   => array(
			'front'  => array( 'Отпред', 28, 36, 0 ),
			'back'   => array( 'Отзад', 28, 38, 180 ),
			'sleeve' => array( 'Ляв ръкав', 8, 28, 72 ),
		),
		'hoodie' => array(
			'front'  => array( 'Отпред', 28, 20, 0 ),
			'back'   => array( 'Отзад', 30, 36, 180 ),
			'sleeve' => array( 'Ляв ръкав', 8, 28, 72 ),
		),
		'pants'  => array(
			'legL' => array( 'Ляв крачол', 12, 32, 14 ),
			'legR' => array( 'Десен крачол', 12, 32, -14 ),
		),
	);
}

/**
 * Garment of a product, from its category.
 */
function ani_studio_garment( WC_Product $product ): string {
	$parent = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	foreach ( wp_get_post_terms( $parent, 'product_cat', array( 'fields' => 'slugs' ) ) as $slug ) {
		$garment = array(
			'teniski'    => 'tee',
			'bluzi'      => 'long',
			'suitsharti' => 'hoodie',
			'antsuzi'    => 'pants',
		)[ $slug ] ?? '';
		if ( $garment ) {
			return $garment;
		}
	}
	return '';
}

/**
 * Products that can be designed: published, marked "С твой дизайн", with a known garment.
 *
 * @return WC_Product[]
 */
function ani_studio_products(): array {
	$products = wc_get_products(
		array(
			'limit'      => 24,
			'status'     => 'publish',
			'orderby'    => 'menu_order date',
			'order'      => 'ASC',
			'meta_key'   => '_ani_custom', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	$order    = array_flip( array_keys( ani_studio_garments() ) );
	$products = array_filter( $products, static fn ( WC_Product $p ): bool => $p->is_type( 'variable' ) && $p->is_visible() && isset( $order[ ani_studio_garment( $p ) ] ) );
	usort( $products, static fn ( WC_Product $a, WC_Product $b ): int => $order[ ani_studio_garment( $a ) ] <=> $order[ ani_studio_garment( $b ) ] );
	return $products;
}

/**
 * Price of a print in one area, or null while the shop has not set it.
 */
function ani_studio_fee( string $area ): ?float {
	$fee = (string) get_option( 'ani_studio_fee_' . strtolower( $area ), '' );
	return '' === $fee ? null : (float) wc_format_decimal( $fee );
}

/**
 * Whether customers may order. Without print prices this is possible only while the shop is marked as a test.
 */
function ani_studio_can_order( array $areas ): bool {
	return 'yes' === get_option( 'ani_demo_notice' ) || ! in_array( null, array_map( 'ani_studio_fee', $areas ), true );
}

/**
 * Upload and quality limits.
 */
function ani_studio_limits(): array {
	return array(
		'mb'   => min( max( 1, (int) get_option( 'ani_studio_mb', 15 ) ), (int) floor( wp_max_upload_size() / MB_IN_BYTES ) ),
		'mp'   => 40,
		'min'  => 200,
		'good' => max( 1, (int) get_option( 'ani_studio_dpi_good', 150 ) ),
		'low'  => max( 0, (int) get_option( 'ani_studio_dpi_min', 50 ) ),
	);
}

/**
 * Checks where the art lies and works out its real size. The browser's numbers are never trusted.
 *
 * @param array $def Area from ani_studio_garments().
 * @param array $in  x, y (cm from the middle of the area, y up), w (cm), rot (degrees, clockwise).
 * @return array|WP_Error x, y, w, h, rot, dpi.
 */
function ani_studio_place( array $def, array $in, int $px_w, int $px_h ): array|WP_Error {
	foreach ( array( 'x', 'y', 'w', 'rot' ) as $key ) {
		if ( ! isset( $in[ $key ] ) || ! is_numeric( $in[ $key ] ) || ! is_finite( (float) $in[ $key ] ) ) {
			return new WP_Error( 'ani_place', 'Нещо се обърка с разположението. Нагласи дизайна пак.' );
		}
	}
	list( $label, $max_w, $max_h ) = $def;
	$w   = round( (float) $in['w'], 2 );
	$h   = round( $w * $px_h / $px_w, 2 );
	$x   = round( (float) $in['x'], 2 );
	$y   = round( (float) $in['y'], 2 );
	$rot = fmod( fmod( round( (float) $in['rot'] ), 360 ) + 360, 360 );
	$c   = abs( cos( deg2rad( $rot ) ) );
	$s   = abs( sin( deg2rad( $rot ) ) );
	// Half of the turned picture, with 1 mm for rounding.
	if ( min( $w, $h ) < 0.5 || abs( $x ) + ( $w * $c + $h * $s ) / 2 > $max_w / 2 + 0.1 || abs( $y ) + ( $w * $s + $h * $c ) / 2 > $max_h / 2 + 0.1 ) {
		return new WP_Error( 'ani_place', sprintf( '%s: дизайнът излиза извън полето за печат.', $label ) );
	}
	$dpi = (int) round( $px_w / ( $w / 2.54 ) );
	if ( $dpi < ani_studio_limits()['low'] ) {
		return new WP_Error( 'ani_place', sprintf( '%s: картинката е твърде малка за този размер. Намали я или качи по-голяма.', $label ) );
	}
	return compact( 'x', 'y', 'w', 'h', 'rot', 'dpi' );
}

/**
 * Size in words: 24 × 28,8 см.
 */
function ani_studio_size_text( array $place ): string {
	$cm = static fn ( float $n ): string => str_replace( '.', ',', (string) round( $n, 1 ) );
	return $cm( $place['w'] ) . ' × ' . $cm( $place['h'] ) . ' см';
}
