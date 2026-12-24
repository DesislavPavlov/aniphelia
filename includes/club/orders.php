<?php
/**
 * Points and orders: earning, the discount at checkout, rewards for friends and authors, and what a rank gives in the shop.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/** Code of the coupon line that holds the discount from points. */
const ANI_POINTS_COUPON = 'точки';

/* Using points */

/**
 * Discount from points in the cart right now: most points allowed and why there are none.
 */
function ani_points_offer( WC_Cart $cart ): array {
	$user_id = get_current_user_id();
	$balance = $user_id ? ani_balance( $user_id ) : 0;
	$step    = (int) ani_opt( 'step' );
	$goods   = 0.0;
	foreach ( $cart->get_cart() as $item ) {
		$goods += (float) $item['data']->get_price() * $item['quantity'];
	}
	$cap  = $goods * ani_opt( 'cap' ) / 100;
	$most = (int) floor( min( $balance, $cap / ani_opt( 'value' ) * 100 + 0.0001 ) / $step ) * $step;
	$why  = '';
	if ( $balance < $step ) {
		$why = sprintf( 'Точките се използват от %d нагоре.', $step );
	} elseif ( ani_opt( 'need_order' ) && ! ani_has_order( $user_id ) ) {
		$why = 'Ще можеш да ги използваш след първата си получена поръчка.';
	} elseif ( $most < $step ) {
		$why = sprintf( 'Точките покриват до %d%% от цената на дрехите. Тази количка е малка за тях.', ani_opt( 'cap' ) );
	}
	return array(
		'balance' => $balance,
		'most'    => $why ? 0 : $most,
		'why'     => $why,
	);
}

function ani_points_wanted(): int {
	return WC()->session ? (int) WC()->session->get( 'ani_points', 0 ) : 0;
}

/**
 * Points the cart uses now. Follows the cart: a smaller cart uses fewer points.
 */
function ani_points_used( WC_Cart $cart ): int {
	$wanted = ani_points_wanted();
	return $wanted > 0 && ani_live( 'points' ) ? min( $wanted, ani_points_offer( $cart )['most'] ) : 0;
}

// The discount is a coupon that exists only in the cart of the member.
add_filter(
	'woocommerce_get_shop_coupon_data',
	static function ( mixed $data, mixed $code ): mixed {
		if ( ! is_string( $code ) || ANI_POINTS_COUPON !== wc_strtolower( $code ) || ! WC()->cart || ! did_action( 'woocommerce_load_cart_from_session' ) ) {
			return $data;
		}
		// The shop uses the classic checkout, which books the points. The cart API does not.
		$used = WC()->is_store_api_request() ? 0 : ani_points_used( WC()->cart );
		return array(
			'discount_type'  => 'fixed_cart',
			'amount'         => ani_points_euro( $used ),
			'individual_use' => ! ani_opt( 'combine' ),
		);
	},
	10,
	2
);
add_filter(
	'woocommerce_coupon_is_valid',
	static function ( bool $valid, WC_Coupon $coupon ): bool {
		if ( ANI_POINTS_COUPON === $coupon->get_code() && $coupon->get_amount() <= 0 ) {
			throw new Exception( 'Избери колко точки да използваш от полето „Твоите точки“.' );
		}
		return $valid;
	},
	10,
	2
);

add_filter( 'woocommerce_cart_totals_coupon_label', static fn ( string $label, mixed $coupon ): string => $coupon instanceof WC_Coupon && ANI_POINTS_COUPON === $coupon->get_code() ? 'Отстъпка от ' . ani_points_text( ani_points_used( WC()->cart ) ) : $label, 10, 2 );
add_filter( 'woocommerce_coupon_message', static fn ( string $text, int $code, ?WC_Coupon $coupon ): string => $coupon && ANI_POINTS_COUPON === $coupon->get_code() ? '' : $text, 10, 3 );
add_action(
	'woocommerce_removed_coupon',
	static function ( string $code ): void {
		if ( ANI_POINTS_COUPON === $code && WC()->session ) {
			WC()->session->set( 'ani_points', 0 );
		}
	}
);

/**
 * Sets how many points the cart uses.
 */
function ani_points_use( int $points ): void {
	$cart = WC()->cart;
	WC()->session->set( 'ani_points', max( 0, $points ) );
	$on = ani_points_used( $cart ) > 0;
	if ( $on && ! $cart->has_discount( ANI_POINTS_COUPON ) ) {
		$cart->apply_coupon( ANI_POINTS_COUPON );
	} elseif ( ! $on && $cart->has_discount( ANI_POINTS_COUPON ) ) {
		$cart->remove_coupon( ANI_POINTS_COUPON );
	}
	$cart->calculate_totals();
}

// From the cart and checkout pages. Changes only the visitor's own cart.
add_action(
	'wc_ajax_ani_points_use',
	static function (): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$points = absint( $_POST['points'] ?? 0 );
		if ( ani_live( 'points' ) && is_user_logged_in() ) {
			ani_points_use( $points );
		}
		wc_clear_notices();
		wp_send_json( array( 'used' => ani_points_used( WC()->cart ) ) );
	}
);

// A cart that got too small, or a member who left: the discount goes too, without an error message.
add_action(
	'woocommerce_before_calculate_totals',
	static function ( WC_Cart $cart ): void {
		if ( $cart->has_discount( ANI_POINTS_COUPON ) && ani_points_used( $cart ) < 1 ) {
			$cart->set_applied_coupons( array_values( array_diff( $cart->get_applied_coupons(), array( ANI_POINTS_COUPON ) ) ) );
		}
	},
	99
);

// The order remembers how many points it uses, and they leave the balance at once.
add_action(
	'woocommerce_checkout_create_order',
	static function ( WC_Order $order ): void {
		$used = WC()->cart->has_discount( ANI_POINTS_COUPON ) ? ani_points_used( WC()->cart ) : 0;
		$order->update_meta_data( '_ani_points', $used );
	}
);
add_action(
	'woocommerce_checkout_order_created',
	static function ( WC_Order $order ): void {
		$used = (int) $order->get_meta( '_ani_points' );
		$done = ani_points_set(
			$order->get_customer_id(),
			'spend:' . $order->get_id(),
			'spend',
			-$used,
			array(
				'floor' => true,
				'note'  => 'Поръчка ' . $order->get_order_number(),
			)
		);
		if ( is_wp_error( $done ) ) {
			$order->update_meta_data( '_ani_points', 0 );
			$order->update_status( 'cancelled', 'Точките не стигнаха.' );
			WC()->session->set( 'order_awaiting_payment', null );
			ani_points_use( 0 );
			throw new Exception( 'Точките ти се промениха, докато попълваше поръчката. Провери сумата и опитай пак.' );
		}
	}
);

/* Earning. ani_order_sync() works out what an order should give now and corrects the ledger, however the order got there. */

add_action( 'woocommerce_order_status_changed', static fn ( int $id, string $from, string $to ) => ani_order_sync( $id, 'completed' === $to ), 20, 3 );
add_action( 'woocommerce_order_refunded', static fn ( int $id ) => ani_order_sync( $id ), 20 );
add_action( 'woocommerce_refund_deleted', static fn ( int $refund, int $id ) => ani_order_sync( $id ), 20, 2 );
add_action( 'woocommerce_trash_order', static fn ( int $id ) => ani_order_sync( $id, false, true ) );
add_action( 'woocommerce_before_delete_order', static fn ( int $id ) => ani_order_sync( $id, false, true ) );

function ani_order_sync( int $order_id, bool $received = false, bool $gone = false ): void {
	$order = wc_get_order( $order_id );
	if ( ! $order || 'shop_order' !== $order->get_type() ) {
		return;
	}
	$user_id = $order->get_customer_id();
	$name    = 'Поръчка ' . $order->get_order_number();
	$dead    = $gone || $order->has_status( array( 'cancelled', 'failed', 'refunded', 'trash' ) );
	$spent   = (int) $order->get_meta( '_ani_points' );
	if ( $spent && $user_id ) {
		ani_points_set( $user_id, "spend:$order_id", 'spend', $dead ? 0 : -$spent, array( 'note' => $dead ? "$name (върнати точки)" : $name ) );
	}

	// The rate is fixed the first time the order is received, so later changes of the settings do not touch old orders.
	$rate = $order->get_meta( '_ani_rate' );
	if ( $received && '' === $rate ) {
		$rate = $user_id && ani_live( 'points', $user_id ) ? ani_opt( 'per_euro' ) * ani_rank( $user_id )['times'] : 0;
		$order->update_meta_data( '_ani_rate', (string) $rate );
		$order->update_meta_data( '_ani_ready', ani_now( ani_opt( 'wait' ) * DAY_IN_SECONDS ) );
		$order->save_meta_data();
	}
	if ( '' === $rate ) {
		return;
	}
	$counts = ! $gone && $order->has_status( 'completed' );
	$with   = array(
		'ready' => $order->get_meta( '_ani_ready' ),
		'note'  => $name,
	);
	$goods  = (float) $order->get_total() - (float) $order->get_shipping_total() - (float) $order->get_shipping_tax();
	$goods -= (float) $order->get_total_refunded() - (float) $order->get_total_shipping_refunded() - array_sum( array_map( static fn ( $r ) => abs( (float) $r->get_shipping_tax() ), $order->get_refunds() ) );
	$goods  = $counts ? max( 0.0, $goods ) : 0.0;

	if ( $user_id && ( (float) $rate > 0 || ! $counts ) ) {
		ani_points_set( $user_id, "order:$order_id", 'order', (int) floor( $goods * (float) $rate + 0.0001 ), $with );
		ani_first_order( $order, $goods, $with );
		ani_friend_order( $order, $goods, $with );
		if ( $counts ) {
			ani_order_badges( $user_id );
			do_action( 'ani_customer_order', $user_id );
		}
	}
	ani_creator_order( $order, $counts, $with );
}

/**
 * One bonus for the first order. If that order comes back, the next one can earn it.
 */
function ani_first_order( WC_Order $order, float $goods, array $with ): void {
	$user_id = $order->get_customer_id();
	$mine    = 'yes' === $order->get_meta( '_ani_first' );
	if ( $goods > 0 && ! $mine && ani_points_of( $user_id, 'first' ) < 1 ) {
		if ( ani_award( $user_id, 'first', 'first', (int) ani_opt( 'first_order' ), $with ) ) {
			$order->update_meta_data( '_ani_first', 'yes' );
			$order->save_meta_data();
		}
	} elseif ( $goods <= 0 && $mine ) {
		ani_points_set( $user_id, 'first', 'first', 0, $with );
		$order->delete_meta_data( '_ani_first' );
		$order->save_meta_data();
	}
}

/**
 * Whether an order seems to come from the same person as a member: same e-mail, phone or address.
 */
function ani_same_person( WC_Order $order, int $user_id ): bool {
	if ( $order->get_customer_id() === $user_id ) {
		return true;
	}
	$user   = get_userdata( $user_id );
	$phone  = static fn ( string $n ): string => substr( (string) preg_replace( '/\D/', '', $n ), -9 );
	$mail   = static function ( string $m ): string {
		list( $box, $host ) = explode( '@', strtolower( $m ) ) + array( '', '' );
		$box                = explode( '+', $box )[0];
		return ( in_array( $host, array( 'gmail.com', 'googlemail.com' ), true ) ? str_replace( '.', '', $box ) : $box ) . "@$host";
	};
	$place  = static fn ( string $a, string $city ): string => (string) preg_replace( '/[^\p{L}\p{N}]/u', '', mb_strtolower( $a . $city ) );
	$orders = wc_get_orders(
		array(
			'customer_id' => $user_id,
			'limit'       => 20,
		)
	);
	$known  = array( array( $user ? $user->user_email : '', '', '' ), array( (string) get_user_meta( $user_id, 'billing_email', true ), (string) get_user_meta( $user_id, 'billing_phone', true ), $place( (string) get_user_meta( $user_id, 'billing_address_1', true ), (string) get_user_meta( $user_id, 'billing_city', true ) ) ) );
	foreach ( $orders as $old ) {
		$known[] = array( $old->get_billing_email(), $old->get_billing_phone(), $place( $old->get_billing_address_1(), $old->get_billing_city() ) );
	}
	$new = array( $mail( $order->get_billing_email() ), $phone( $order->get_billing_phone() ), $place( $order->get_billing_address_1(), $order->get_billing_city() ) );
	foreach ( $known as list( $m, $p, $a ) ) {
		if ( ( $m && $mail( $m ) === $new[0] ) || ( $p && $phone( $p ) === $new[1] ) || ( $a && $a === $new[2] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The member who invited this customer gets points once, for the first order that is big enough.
 */
function ani_friend_order( WC_Order $order, float $goods, array $with ): void {
	$friend = $order->get_customer_id();
	$by     = (int) get_user_meta( $friend, 'ani_invited_by', true );
	if ( ! $by || $by === $friend ) {
		return;
	}
	$with['note'] = 'Първа поръчка на ' . ani_nick( $friend );
	$mine         = 'yes' === $order->get_meta( '_ani_friend' );
	if ( $goods >= ani_opt( 'friend_min' ) && ! $mine && ani_live( 'referral', $by ) && ani_points_of( $by, "friend:$friend" ) < 1 && ! ani_same_person( $order, $by ) ) {
		$with['cap'] = array( ani_opt( 'friend' ) * ani_opt( 'friend_max' ), array( 'friend' ), ani_since( 'month' ) );
		if ( ani_award( $by, "friend:$friend", 'friend', (int) ani_opt( 'friend' ), $with ) ) {
			$order->update_meta_data( '_ani_friend', 'yes' );
			$order->save_meta_data();
		}
	} elseif ( $goods < ani_opt( 'friend_min' ) && $mine ) {
		ani_points_set( $by, "friend:$friend", 'friend', 0, $with );
		$order->delete_meta_data( '_ani_friend' );
		$order->save_meta_data();
	}
}

/**
 * Authors get points when somebody else buys their approved design. The points wait like all points from orders,
 * and pieces that come back take theirs away.
 */
function ani_creator_order( WC_Order $order, bool $counts, array $with ): void {
	$left = (int) ani_opt( 'creator_order' );
	foreach ( $order->get_items() as $item_id => $item ) {
		$design = ani_design( (int) $item->get_meta( '_ani_design_id' ) );
		if ( ! $design ) {
			continue;
		}
		$ref   = "creator:$design->id:$item_id";
		$each  = $item->get_meta( '_ani_creator' );
		$first = '' === $each;
		if ( $first ) {
			if ( ! $counts ) {
				continue;
			}
			$each = ani_live( 'designs', (int) $design->user_id ) && ani_live( 'points', (int) $design->user_id ) && ! ani_same_person( $order, (int) $design->user_id ) ? (int) ani_opt( 'creator' ) : 0;
			$item->update_meta_data( '_ani_creator', (string) $each );
			$item->save_meta_data();
		}
		$pieces = $counts ? min( $left, max( 0, $item->get_quantity() + $order->get_qty_refunded_for_item( $item_id ) ) ) : 0;
		$left  -= $pieces;
		// After the first time never more than was given then, so a later change of the monthly limit adds nothing.
		$target = $pieces * (int) $each;
		if ( ! $first ) {
			$target = min( $target, (int) $item->get_meta( '_ani_creator_got' ) );
		}
		$with   = array_merge( $with, array( 'note' => 'Дизайн „' . $design->name . '“' ) );
		if ( $first ) {
			$with['cap'] = array( ani_opt( 'creator_month' ), array( 'creator' ), ani_since( 'month' ) );
			ani_design_sold( $design, $pieces );
			ani_give_badge( (int) $design->user_id, 'creator' );
		}
		$got = ani_points_set( (int) $design->user_id, $ref, 'creator', $target, $with );
		if ( $first ) {
			$item->update_meta_data( '_ani_creator_got', (string) ( is_wp_error( $got ) ? 0 : $got ) );
			$item->save_meta_data();
		}
	}
}

/**
 * Badges for the first order and for four different anime.
 */
function ani_order_badges( int $user_id ): void {
	ani_give_badge( $user_id, 'order' );
	if ( in_array( 'anime', ani_member_badges( $user_id ), true ) ) {
		return;
	}
	if ( count( ani_member_buys( $user_id )['ani_anime'] ) >= 4 ) {
		ani_give_badge( $user_id, 'anime' );
	}
}

/**
 * What a member has bought: taxonomy => term name => pieces.
 */
function ani_member_buys( int $user_id ): array {
	$out = array(
		'ani_anime'   => array(),
		'product_cat' => array(),
	);
	foreach ( wc_get_orders( array( 'customer_id' => $user_id, 'status' => 'completed', 'limit' => 200 ) ) as $order ) {
		foreach ( $order->get_items() as $item ) {
			foreach ( array_keys( $out ) as $tax ) {
				$terms = get_the_terms( $item->get_product_id(), $tax );
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					$out[ $tax ][ $term->name ] = ( $out[ $tax ][ $term->name ] ?? 0 ) + $item->get_quantity();
				}
			}
		}
	}
	arsort( $out['ani_anime'] );
	arsort( $out['product_cat'] );
	return $out;
}

/* What a rank gives in the shop */

function ani_free_shipping(): bool {
	return is_user_logged_in() && ani_live( 'points' ) && ani_rank( get_current_user_id() )['ship'];
}
// WooCommerce remembers delivery prices for each cart, so the free delivery is part of what it remembers them by.
add_filter(
	'woocommerce_cart_shipping_packages',
	static fn ( array $packages ): array => array_map( static fn ( array $p ): array => $p + array( 'ani_free' => ani_free_shipping() ), $packages )
);
add_filter(
	'woocommerce_package_rates',
	static function ( array $rates, array $package ): array {
		foreach ( empty( $package['ani_free'] ) ? array() : $rates as $rate ) {
			$rate->set_cost( 0 );
			$rate->set_taxes( array() );
			$rate->set_label( $rate->get_label() . ' · безплатно за твоя ранг' );
		}
		return $rates;
	},
	100,
	2
);

/**
 * Early access: until this time only higher ranks can buy the product. Returns a time or 0.
 */
function ani_early_until( WC_Product $product ): int {
	if ( 'on' !== ani_module_state( 'points' ) ) {
		return 0;
	}
	$parent = $product->get_parent_id();
	$date   = (string) get_post_meta( $parent ? $parent : $product->get_id(), '_ani_early', true );
	$time   = $date ? (int) strtotime( get_gmt_from_date( str_replace( 'T', ' ', $date ) ) . ' UTC' ) : 0;
	return $time > time() ? $time : 0;
}
function ani_early_blocked( WC_Product $product ): bool {
	if ( ! ani_early_until( $product ) ) {
		return false;
	}
	$need = ani_rank_by_id( (string) get_option( 'ani_early_rank', 'r3' ) );
	return $need && ( ! is_user_logged_in() || ani_lifetime( get_current_user_id() ) < $need['min'] );
}
foreach ( array( 'woocommerce_is_purchasable', 'woocommerce_variation_is_purchasable' ) as $ani_hook ) {
	add_filter( $ani_hook, static fn ( bool $can, WC_Product $product ): bool => $can && ( is_admin() && ! wp_doing_ajax() || ! ani_early_blocked( $product ) ), 10, 2 );
}
add_action(
	'woocommerce_product_options_general_product_data',
	static function (): void {
		woocommerce_wp_text_input(
			array(
				'id'          => '_ani_early',
				'type'        => 'datetime-local',
				'label'       => 'Ранен достъп до',
				'description' => 'Дотогава само високите рангове могат да купят дрехата. Празно = веднага за всички.',
				'desc_tip'    => true,
			)
		);
	}
);
add_action(
	'woocommerce_admin_process_product_object',
	static function ( WC_Product $product ): void {
		$date = ani_post( '_ani_early' );
		$product->update_meta_data( '_ani_early', preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d/', $date ) ? substr( $date, 0, 16 ) : '' );
	}
);

/* Codes from points, made with the /код command */

/**
 * Turns points into a code that only this member can use, once. The minimum order keeps the same limit as at checkout.
 *
 * @return string|WP_Error
 */
function ani_points_code( int $user_id, int $points ): string|WP_Error {
	$step = (int) ani_opt( 'step' );
	if ( $points < $step || 0 !== $points % $step ) {
		return new WP_Error( 'ani_step', sprintf( 'Точките се използват по %d наведнъж.', $step ) );
	}
	if ( ani_opt( 'need_order' ) && ! ani_has_order( $user_id ) ) {
		return new WP_Error( 'ani_early', 'Точките се отключват след първата ти получена поръчка.' );
	}
	$code = 'ani-' . strtolower( wp_generate_password( 10, false ) );
	$done = ani_points_set( $user_id, "code:$code", 'code', -$points, array( 'floor' => true, 'note' => "Код $code" ) );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	$euro   = ani_points_euro( $points );
	$coupon = new WC_Coupon();
	$coupon->set_code( $code );
	$coupon->set_description( 'Код от точки: ' . ani_nick( $user_id ) );
	$coupon->set_discount_type( 'fixed_cart' );
	$coupon->set_amount( $euro );
	$coupon->set_usage_limit( 1 );
	$coupon->set_individual_use( ! ani_opt( 'combine' ) );
	$coupon->set_minimum_amount( (string) round( $euro * 100 / ani_opt( 'cap' ), 2 ) );
	$coupon->set_date_expires( time() + ani_opt( 'code_days' ) * DAY_IN_SECONDS );
	$coupon->update_meta_data( '_ani_user', $user_id );
	$coupon->update_meta_data( '_ani_points', $points );
	$coupon->save();
	return $code;
}
add_filter(
	'woocommerce_coupon_is_valid',
	static function ( bool $valid, WC_Coupon $coupon ): bool {
		$owner = (int) $coupon->get_meta( '_ani_user' );
		if ( $owner && get_current_user_id() !== $owner && ! ( is_admin() && ! wp_doing_ajax() ) ) {
			throw new Exception( 'Този код е личен. Влез в профила, от който е направен.' );
		}
		return $valid;
	},
	10,
	2
);

/**
 * Codes that ran out unused give their points back.
 */
function ani_return_codes(): void {
	$codes = get_posts(
		array(
			'post_type'   => 'shop_coupon',
			'post_status' => 'publish',
			'numberposts' => 200,
			'fields'      => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_query'  => array(
				array( 'key' => '_ani_user', 'compare' => 'EXISTS' ),
				array( 'key' => 'date_expires', 'value' => time() - DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ),
				array( 'key' => 'usage_count', 'value' => 0, 'type' => 'NUMERIC' ),
			),
		)
	);
	foreach ( $codes as $id ) {
		$coupon = new WC_Coupon( $id );
		$code   = $coupon->get_code();
		ani_points_set( (int) $coupon->get_meta( '_ani_user' ), "code:$code", 'code', 0, array( 'note' => "Неизползван код $code" ) );
		$coupon->delete( true );
	}
}
