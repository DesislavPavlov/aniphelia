<?php
/**
 * Members' designs: saved from the studio, offered for the gallery, approved by the shop, and bought by others.
 * A buyer gets the approved design as it is and never the original file.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

function ani_designs_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'ani_designs';
}

/**
 * One design. "data" holds the same array that the cart uses.
 */
function ani_design( int $id ): ?object {
	global $wpdb;
	$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ani_designs_table(), $id ) ) : null; // phpcs:ignore WordPress.DB
	return $row ? ani_design_row( $row ) : null;
}

function ani_design_row( object $row ): object {
	$row->data = json_decode( $row->design, true );
	return $row;
}

/**
 * Designs of a member (every state) or the public gallery.
 */
function ani_designs( array $by, int $limit = 24, int $offset = 0 ): array {
	global $wpdb;
	list( $field, $value ) = isset( $by['user'] ) ? array( 'user_id', $by['user'] ) : array( 'status', $by['status'] );
	$public = isset( $by['user'] ) && isset( $by['status'] ) ? $wpdb->prepare( ' AND status = %s', $by['status'] ) : '';
	return array_map( 'ani_design_row', $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE %i = %s $public ORDER BY COALESCE(published, created) DESC, id DESC LIMIT %d OFFSET %d", ani_designs_table(), $field, (string) $value, $limit, $offset ) ) ); // phpcs:ignore WordPress.DB
}

function ani_design_count( string $status ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', ani_designs_table(), $status ) ); // phpcs:ignore WordPress.DB
}

/**
 * Picture of the design on the garment.
 */
function ani_design_image( object $design ): string {
	foreach ( $design->data['areas'] ?? array() as $area ) {
		if ( ! empty( $area['preview_token'] ) ) {
			return ani_art_url( $area['preview_token'], 'preview' );
		}
	}
	return '';
}

/**
 * Price of the garment with the print.
 */
function ani_design_price( object $design ): float {
	$prices = array_map( static fn ( WC_Product $v ): float => (float) $v->get_price(), ani_design_sizes( $design ) );
	return ( $prices ? min( $prices ) : 0.0 ) + array_sum( array_map( 'ani_studio_fee', array_keys( $design->data['areas'] ) ) );
}

/**
 * Sizes that can be bought, in the colour of the design: size => variation.
 */
function ani_design_sizes( object $design ): array {
	$product = wc_get_product( (int) $design->product_id );
	$out     = array();
	if ( ! $product || 'publish' !== $product->get_status() || ! ani_is_customizable( $product ) ) {
		return $out;
	}
	foreach ( $product->get_children() as $id ) {
		$v = wc_get_product( $id );
		if ( $v && $v->is_in_stock() && $v->is_purchasable() && in_array( $v->get_attributes()['pa_color'] ?? '', array( '', $design->color ), true ) ) {
			$out[ $v->get_attribute( 'pa_size' ) ] = $v;
		}
	}
	return $out;
}

/* Saving from the studio */

add_action(
	'wc_ajax_ani_design_save',
	static function (): void {
		$fail    = static function ( string $text ): never {
			wp_send_json( array( 'error' => $text ) );
		};
		$user_id = get_current_user_id();
		if ( ! $user_id || ! ani_live( 'designs' ) ) {
			$fail( 'Влез в профила си, за да запазиш дизайна.' );
		}
		if ( ! check_ajax_referer( 'ani_design', 'nonce', false ) ) {
			$fail( 'Страницата е стояла отворена твърде дълго. Презареди я, дизайнът няма да се загуби.' );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- JSON, checked field by field.
		$in      = json_decode( wp_unslash( $_POST['design'] ?? '' ), true );
		$product = is_array( $in ) && is_numeric( $in['product'] ?? null ) ? wc_get_product( (int) $in['product'] ) : null;
		if ( ! $product || ! ani_is_customizable( $product ) ) {
			$fail( 'Тази дреха вече не може да се персонализира.' );
		}
		$design = ani_studio_check( ani_studio_garment( $product ), $in['areas'] ?? null );
		if ( is_wp_error( $design ) ) {
			$fail( $design->get_error_message() );
		}
		if ( count( ani_designs( array( 'user' => $user_id ), 1000 ) ) >= ani_opt( 'design_keep' ) ) {
			$fail( 'Имаш твърде много запазени дизайни. Изтрий някой от профила си.' );
		}
		$ref = array();
		foreach ( $design['areas'] as $id => &$area ) {
			$preview = ani_art_preview( $in['areas'][ $id ]['preview'] ?? null );
			if ( $preview ) {
				$area['preview']       = (int) $preview->id;
				$area['preview_token'] = $preview->token;
			}
			$ref[] = md5_file( ani_art_path( ani_art_by_id( $area['art'] ) ) );
		}
		unset( $area );
		ani_art_touch( ani_studio_files( $design ) );
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			ani_designs_table(),
			array(
				'user_id'    => $user_id,
				'product_id' => $product->get_id(),
				'color'      => sanitize_title( (string) ( is_string( $in['color'] ?? null ) ? $in['color'] : '' ) ),
				'name'       => 'Дизайн от ' . wp_date( 'j F' ),
				'design'     => wp_json_encode( $design ),
				'created'    => ani_now(),
			)
		);
		// The same picture gives points once, whatever is changed around it.
		sort( $ref );
		$cap   = array( ani_opt( 'design_day' ), array( 'design' ), ani_since( 'day' ) );
		$given = ani_award( $user_id, 'design:' . md5( implode( $ref ) ), 'design', (int) ani_opt( 'design' ), array( 'cap' => $cap ) );
		if ( count( ani_designs( array( 'user' => $user_id ), 10 ) ) >= 10 ) {
			ani_give_badge( $user_id, 'designs' );
		}
		wp_send_json(
			array(
				'text' => '✓ Запазен в профила ти' . ( $given ? ' · +' . ani_points_text( $given ) : '' ),
				'url'  => wc_get_account_endpoint_url( 'moi-dizayni' ),
			)
		);
	}
);

// Opening a saved design in the studio, in the same shape as a garment from the cart.
add_action(
	'wc_ajax_ani_design_get',
	static function (): void {
		nocache_headers();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$design = ani_design( absint( $_GET['id'] ?? 0 ) );
		if ( ! $design || ! is_user_logged_in() || (int) $design->user_id !== get_current_user_id() ) {
			wp_send_json( array( 'error' => 'Този дизайн не е в профила ти.' ) );
		}
		wp_send_json(
			array(
				'key'     => '',
				'product' => (int) $design->product_id,
				'attrs'   => array( 'pa_color' => $design->color, 'pa_size' => '' ),
				'areas'   => ani_studio_open( $design->data ),
			)
		);
	}
);

// The files of a saved design stay for as long as the design does.
add_action(
	'ani_art_cleanup',
	static function (): void {
		global $wpdb;
		$files = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT design FROM %i', ani_designs_table() ) ) as $json ) { // phpcs:ignore WordPress.DB
			$files = array_merge( $files, ani_studio_files( json_decode( $json, true ) ) );
		}
		ani_art_touch( array_unique( $files ) );
	},
	5
);

/* What the member can do with a design */

add_filter(
	'ani_do_design',
	static function ( mixed $to, int $user_id ): mixed {
		global $wpdb;
		$design = ani_design( (int) ani_post( 'id' ) );
		if ( ! $design || (int) $design->user_id !== $user_id || ! ani_live( 'designs' ) ) {
			wc_add_notice( 'Този дизайн вече го няма.', 'error' );
			return $to;
		}
		$where = array( 'id' => $design->id );
		// phpcs:disable WordPress.DB
		switch ( ani_post( 'what' ) ) {
			case 'offer':
				$name = mb_substr( ani_post( 'name' ), 0, 60 );
				if ( mb_strlen( $name ) < 3 || 'yes' !== ani_post( 'agree' ) ) {
					wc_add_notice( 'Дай име на дизайна и потвърди, че рисунката е твоя.', 'error' );
				} elseif ( ! in_array( $design->status, array( 'saved', 'refused' ), true ) || ! ani_design_image( $design ) ) {
					wc_add_notice( 'Този дизайн не може да се предложи.', 'error' );
				} else {
					$wpdb->update( ani_designs_table(), array( 'status' => 'waiting', 'name' => $name, 'note' => '' ), $where );
					wc_add_notice( 'Изпратен! Ще го прегледаме и ще го видиш в галерията, ако е одобрен.' );
				}
				break;
			case 'hide':
				$wpdb->update( ani_designs_table(), array( 'status' => 'saved', 'published' => null ), $where );
				wc_add_notice( 'Дизайнът вече не се вижда от други хора.' );
				break;
			case 'delete':
				$wpdb->delete( ani_designs_table(), $where );
				wc_add_notice( 'Дизайнът е изтрит.' );
				break;
		}
		// phpcs:enable
		return $to;
	},
	10,
	2
);

/**
 * The shop's decision about an offered design.
 */
function ani_design_decide( object $design, bool $yes, string $note = '' ): void {
	global $wpdb;
	$wpdb->update( // phpcs:ignore WordPress.DB
		ani_designs_table(),
		array(
			'status'    => $yes ? 'public' : 'refused',
			'note'      => mb_substr( $note, 0, 200 ),
			'published' => $yes ? ani_now() : null,
		),
		array( 'id' => $design->id )
	);
	if ( $yes ) {
		do_action( 'ani_design_public', ani_design( (int) $design->id ) );
	}
}

function ani_design_sold( object $design, int $pieces ): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET sold = sold + %d WHERE id = %d', ani_designs_table(), $pieces, $design->id ) ); // phpcs:ignore WordPress.DB
}

/* Buying a design from the gallery. Like add to cart, this has no nonce and changes only the visitor's own cart. */

add_action(
	'wc_ajax_ani_design_buy',
	static function (): void {
		$fail = static function ( string $text ): never {
			wc_clear_notices();
			wp_send_json( array( 'error' => $text ) );
		};
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$design = ani_live( 'designs' ) ? ani_design( absint( $_POST['design'] ?? 0 ) ) : null;
		$size   = ani_post( 'size' );
		// phpcs:enable
		$v = $design && 'public' === $design->status ? ( ani_design_sizes( $design )[ $size ] ?? null ) : null;
		if ( ! $v ) {
			$fail( 'Този размер вече не е наличен.' );
		}
		if ( ! ani_studio_can_order( array_keys( $design->data['areas'] ) ) ) {
			$fail( 'Още не приемаме поръчки с печат. Цената на печата предстои.' );
		}
		$data  = array(
			'ani_design'    => $design->data,
			'ani_design_id' => (int) $design->id,
		);
		$added = WC()->cart->add_to_cart( $v->get_parent_id(), 1, $v->get_id(), wc_get_product_variation_attributes( $v->get_id() ), $data );
		if ( ! $added ) {
			$notice = wc_get_notices( 'error' )[0]['notice'] ?? '';
			$fail( $notice ? wp_strip_all_tags( $notice ) : 'Няма повече бройки от този размер.' );
		}
		wc_clear_notices();
		WC_AJAX::get_refreshed_fragments();
	}
);

// In the cart such a garment leads to its page in the gallery, not to the studio.
add_filter( 'woocommerce_cart_item_permalink', static fn ( string $url, array $item ): string => isset( $item['ani_design_id'] ) ? home_url( "/dizayni/{$item['ani_design_id']}/" ) : $url, 20, 2 );
add_filter(
	'woocommerce_get_item_data',
	static function ( array $data, array $item ): array {
		$design = isset( $item['ani_design_id'] ) ? ani_design( $item['ani_design_id'] ) : null;
		if ( $design ) {
			$data[] = array( 'name' => 'Дизайн', 'value' => $design->name . ' от ' . ani_nick( (int) $design->user_id ) );
		}
		return $data;
	},
	20,
	2
);
add_action(
	'woocommerce_check_cart_items',
	static function (): void {
		foreach ( WC()->cart->get_cart() as $item ) {
			$design = isset( $item['ani_design_id'] ) ? ani_design( $item['ani_design_id'] ) : null;
			if ( isset( $item['ani_design_id'] ) && ( ! $design || 'public' !== $design->status || ! ani_live( 'designs' ) ) ) {
				wc_add_notice( 'Един от дизайните в количката вече не се предлага. Премахни го, за да продължиш.', 'error' );
			}
		}
	}
);
add_action(
	'woocommerce_checkout_create_order_line_item',
	static function ( WC_Order_Item_Product $line, string $key, array $values ): void {
		$design = isset( $values['ani_design_id'] ) ? ani_design( $values['ani_design_id'] ) : null;
		if ( $design ) {
			$line->add_meta_data( 'Дизайн', $design->name . ' от ' . ani_nick( (int) $design->user_id ) );
			$line->add_meta_data( '_ani_design_id', (int) $design->id, true );
		}
	},
	10,
	3
);
add_filter(
	'woocommerce_order_again_cart_item_data',
	static function ( array $data, WC_Order_Item $line ): array {
		$id = (int) $line->get_meta( '_ani_design_id' );
		return $id ? $data + array( 'ani_design_id' => $id ) : $data;
	},
	20,
	2
);
add_filter( 'woocommerce_hidden_order_itemmeta', static fn ( array $keys ): array => array_merge( $keys, array( '_ani_design_id', '_ani_creator', '_ani_creator_got' ) ) );
