<?php
/**
 * Quantity changes from the cart drawer.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

// Like WooCommerce's own add_to_cart call, this has no nonce: pages are cached, and it can only change the visitor's own cart.
add_action(
	'wc_ajax_ani_cart_qty',
	static function (): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$key = sanitize_key( wp_unslash( $_POST['key'] ?? '' ) );
		$qty = max( 0, (int) ( $_POST['qty'] ?? 1 ) );
		// phpcs:enable
		$item = WC()->cart->get_cart_item( $key );
		if ( $item ) {
			$max = $item['data']->get_max_purchase_quantity();
			WC()->cart->set_quantity( $key, $max > 0 ? min( $qty, $max ) : $qty );
		}
		WC_AJAX::get_refreshed_fragments();
	}
);
