<?php
/**
 * A design from the studio in the cart and in the order. The garment is an ordinary product variation;
 * the design travels with it as cart item data.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Print areas of a design in words: "Печат отпред" => "24 × 28,8 см".
 */
function ani_studio_lines( array $design ): array {
	$defs  = ani_studio_garments()[ $design['garment'] ] ?? array();
	$lines = array();
	foreach ( $design['areas'] as $id => $area ) {
		$lines[ 'Печат ' . mb_strtolower( $defs[ $id ][0] ?? $id ) ] = ani_studio_size_text( $area );
	}
	if ( in_array( null, array_map( 'ani_studio_fee', array_keys( $design['areas'] ) ), true ) ) {
		$lines['Цена на печата'] = 'предстои';
	}
	return $lines;
}

/**
 * Checks a whole design from the browser.
 *
 * @return array|WP_Error Design ready to be stored with the cart item.
 */
function ani_studio_check( string $garment, mixed $areas ): array|WP_Error {
	$defs   = ani_studio_garments()[ $garment ] ?? array();
	$design = array(
		'garment' => $garment,
		'areas'   => array(),
	);
	if ( ! is_array( $areas ) || ! $areas || array_diff_key( $areas, $defs ) ) {
		return new WP_Error( 'ani_empty', 'Първо качи дизайн.' );
	}
	foreach ( $areas as $id => $in ) {
		$art = is_array( $in ) ? ani_art_by_token( $in['token'] ?? '' ) : null;
		if ( ! $art ) {
			return new WP_Error( 'ani_gone', sprintf( '%s: файлът вече го няма. Качи го пак.', $defs[ $id ][0] ) );
		}
		$place = ani_studio_place( $defs[ $id ], $in, (int) $art->width, (int) $art->height );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$design['areas'][ $id ] = $place + array(
			'art'   => (int) $art->id,
			'token' => $art->token,
			'name'  => $art->name,
			'px'    => array( (int) $art->width, (int) $art->height ),
		);
	}
	return $design;
}

/**
 * Database ids of everything a design uses.
 */
function ani_studio_files( array $design ): array {
	$ids = array();
	foreach ( $design['areas'] as $area ) {
		array_push( $ids, $area['art'], $area['preview'] ?? 0 );
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

// Add a designed garment to the cart, or put it in the place of the one being edited.
// Like WooCommerce's own add_to_cart call this has no nonce: pages are cached, and it can only change the visitor's own cart.
add_action(
	'wc_ajax_ani_studio_add',
	static function (): void {
		$fail = static function ( string $text ): never {
			wc_clear_notices();
			wp_send_json( array( 'error' => $text ) );
		};
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- JSON, checked field by field.
		$in        = json_decode( wp_unslash( $_POST['design'] ?? '' ), true );
		$variation = is_array( $in ) && is_numeric( $in['variation'] ?? null ) ? wc_get_product( (int) $in['variation'] ) : null;
		$product   = $variation && $variation->is_type( 'variation' ) ? wc_get_product( $variation->get_parent_id() ) : null;
		if ( ! $product || 'publish' !== $product->get_status() || ! ani_is_customizable( $product ) ) {
			$fail( 'Тази дреха вече не може да се персонализира.' );
		}
		$design = ani_studio_check( ani_studio_garment( $product ), $in['areas'] ?? null );
		if ( is_wp_error( $design ) ) {
			$fail( $design->get_error_message() );
		}
		if ( ! ani_studio_can_order( array_keys( $design['areas'] ) ) ) {
			$fail( 'Още не приемаме поръчки с печат. Цената на печата предстои.' );
		}
		foreach ( $design['areas'] as $id => &$area ) {
			$preview = ani_art_preview( $in['areas'][ $id ]['preview'] ?? null );
			if ( $preview ) {
				$area['preview']       = (int) $preview->id;
				$area['preview_token'] = $preview->token;
			}
		}
		unset( $area );
		ani_art_touch( ani_studio_files( $design ) );

		$cart = WC()->cart;
		$old  = is_string( $in['replace'] ?? null ) ? $cart->get_cart_item( sanitize_key( $in['replace'] ) ) : array();
		$old  = isset( $old['ani_design'] ) && ! isset( $old['ani_design_id'] ) ? $old : array();
		if ( $old ) {
			$cart->remove_cart_item( $old['key'] );
		}
		$added = $cart->add_to_cart( $product->get_id(), $old['quantity'] ?? 1, $variation->get_id(), wc_get_product_variation_attributes( $variation->get_id() ), array( 'ani_design' => $design ) );
		if ( ! $added ) {
			if ( $old ) {
				$cart->restore_cart_item( $old['key'] );
			}
			$notice = wc_get_notices( 'error' )[0]['notice'] ?? '';
			$fail( $notice ? wp_strip_all_tags( $notice ) : 'Няма повече бройки от този размер.' );
		}
		wc_clear_notices();
		WC_AJAX::get_refreshed_fragments();
	}
);

// A designed garment from the visitor's own cart, for editing.
add_action(
	'wc_ajax_ani_studio_item',
	static function (): void {
		// phpcs:ignore WordPress.Security.NonceVerification
		$item = WC()->cart->get_cart_item( sanitize_key( wp_unslash( $_GET['key'] ?? '' ) ) );
		nocache_headers();
		if ( ! isset( $item['ani_design'] ) ) {
			wp_send_json( array( 'error' => 'Тази дреха вече не е в количката.' ) );
		}
		// A design bought from the gallery is not opened for editing: that would give away the author's original file.
		if ( isset( $item['ani_design_id'] ) ) {
			wp_send_json( array( 'error' => 'Дизайнът е на друг автор и не може да се променя.' ) );
		}
		wp_send_json(
			array(
				'key'     => $item['key'],
				'product' => $item['product_id'],
				'attrs'   => $item['data']->get_attributes(),
				'areas'   => ani_studio_open( $item['ani_design'] ),
			)
		);
	}
);

/**
 * Print areas of a design for the studio page.
 */
function ani_studio_open( array $design ): array {
	return array_map(
		static fn ( array $a ): array => array(
			'token'  => $a['token'],
			'name'   => $a['name'],
			'width'  => $a['px'][0],
			'height' => $a['px'][1],
			'x'      => $a['x'],
			'y'      => $a['y'],
			'w'      => $a['w'],
			'rot'    => $a['rot'],
		),
		$design['areas']
	);
}

function ani_studio_edit_url( string $key ): string {
	return add_query_arg( 'red', $key, home_url( '/studio/' ) );
}

// Garment price plus the print price.
add_action(
	'woocommerce_before_calculate_totals',
	static function ( WC_Cart $cart ): void {
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item['ani_design'] ) ) {
				$garment = wc_get_product( $item['data']->get_id() );
				$print   = array_sum( array_map( 'ani_studio_fee', array_keys( $item['ani_design']['areas'] ) ) );
				$item['data']->set_price( (float) $garment->get_price() + $print );
			}
		}
	},
	20
);

add_filter(
	'woocommerce_get_item_data',
	static function ( array $data, array $item ): array {
		foreach ( isset( $item['ani_design'] ) ? ani_studio_lines( $item['ani_design'] ) : array() as $name => $value ) {
			$data[] = compact( 'name', 'value' );
		}
		return $data;
	},
	10,
	2
);

add_filter(
	'woocommerce_cart_item_thumbnail',
	static function ( string $html, array $item ): string {
		foreach ( $item['ani_design']['areas'] ?? array() as $area ) {
			if ( ! empty( $area['preview_token'] ) ) {
				return sprintf( '<img class="photo photo--design" src="%s" width="480" height="580" alt="Твоят дизайн">', esc_url( ani_art_url( $area['preview_token'], 'preview' ) ) );
			}
		}
		return $html;
	},
	20,
	2
);

// The garment in the cart leads back to the studio with the design loaded.
add_filter(
	'woocommerce_cart_item_permalink',
	static fn ( string $url, array $item, string $key ): string => isset( $item['ani_design'] ) ? ani_studio_edit_url( $key ) : $url,
	10,
	3
);

// Before paying: the files must still be there and the design must still fit the current rules.
add_action(
	'woocommerce_check_cart_items',
	static function (): void {
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! isset( $item['ani_design'] ) ) {
				continue;
			}
			$design = $item['ani_design'];
			$check  = ani_studio_check( $design['garment'], $design['areas'] );
			if ( is_wp_error( $check ) ) {
				wc_add_notice( $check->get_error_message() . sprintf( ' <a href="%s">Отвори в студиото</a>', esc_url( ani_studio_edit_url( $key ) ) ), 'error' );
			} elseif ( ! ani_is_customizable( wc_get_product( $item['product_id'] ) ) || ! ani_studio_can_order( array_keys( $design['areas'] ) ) ) {
				wc_add_notice( 'В момента не приемаме поръчки с печат за една от дрехите в количката. Премахни я, за да продължиш.', 'error' );
			}
		}
	}
);

// Keep the files while they are in somebody's cart.
add_action(
	'woocommerce_cart_loaded_from_session',
	static function ( WC_Cart $cart ): void {
		$today = gmdate( 'Y-m-d' );
		$files = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item['ani_design'] ) ) {
				$files = array_merge( $files, ani_studio_files( $item['ani_design'] ) );
			}
		}
		if ( $files && WC()->session && WC()->session->get( 'ani_art_seen' ) !== $today ) {
			ani_art_touch( $files );
			WC()->session->set( 'ani_art_seen', $today );
		}
	}
);

// The order keeps the exact design. _ani_art ties the files to the order, so the clean-up never deletes them.
add_action(
	'woocommerce_checkout_create_order_line_item',
	static function ( WC_Order_Item_Product $line, string $key, array $values ): void {
		if ( ! isset( $values['ani_design'] ) ) {
			return;
		}
		foreach ( ani_studio_lines( $values['ani_design'] ) as $name => $size ) {
			$line->add_meta_data( $name, $size );
		}
		$line->add_meta_data( '_ani_design', $values['ani_design'], true );
		foreach ( ani_studio_files( $values['ani_design'] ) as $id ) {
			$line->add_meta_data( '_ani_art', (string) $id );
		}
	},
	10,
	3
);

// "Поръчай пак" brings the design too, never a blank garment in its place.
add_filter(
	'woocommerce_order_again_cart_item_data',
	static function ( array $data, WC_Order_Item $line ): array {
		$design = $line->get_meta( '_ani_design' );
		if ( is_array( $design ) ) {
			$check              = ani_studio_check( $design['garment'], $design['areas'] );
			$data['ani_design'] = is_wp_error( $check ) ? array() : $design;
		}
		return $data;
	},
	10,
	2
);
add_filter(
	'woocommerce_add_to_cart_validation',
	static function ( bool $ok, int $product, int|float $qty, int $variation = 0, array $attributes = array(), array $data = array() ): bool {
		if ( isset( $data['ani_design'] ) && ! $data['ani_design'] ) {
			wc_add_notice( 'Дизайнът от старата поръчка вече не е наличен. Направи го пак в студиото.', 'error' );
			return false;
		}
		return $ok;
	},
	10,
	6
);
