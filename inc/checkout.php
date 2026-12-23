<?php
/**
 * Checkout: only the fields a Bulgarian order needs, delivery next to the address, total on the button.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

// WooCommerce's address script sorts and labels the fields again in the browser from these defaults,
// so the order and texts are set here and not only on the form.
add_filter(
	'woocommerce_default_address_fields',
	static function ( array $fields ): array {
		foreach ( array(
			'phone'      => 20,
			'first_name' => 30,
			'last_name'  => 40,
			'city'       => 50,
			'postcode'   => 60,
			'address_1'  => 70,
			'country'    => 90,
		) as $key => $priority ) {
			if ( isset( $fields[ $key ] ) ) {
				$fields[ $key ]['priority'] = $priority;
			}
		}
		$fields['address_1']['label']       = 'Улица и номер, или офис на куриер';
		$fields['address_1']['placeholder'] = '';
		if ( isset( $fields['phone'] ) ) {
			$fields['phone']['required'] = true;
		}
		return $fields;
	}
);
add_filter(
	'woocommerce_get_country_locale',
	static function ( array $locale ): array {
		$locale['BG'] = array(
			'state' => array(
				'required' => false,
				'hidden'   => true,
			),
		);
		return $locale;
	}
);

add_filter(
	'woocommerce_checkout_fields',
	static function ( array $fields ): array {
		$billing = &$fields['billing'];
		unset( $billing['billing_state'] );
		$billing['billing_email']['priority'] = 10;
		$billing['billing_email']['label']    = 'Имейл';
		if ( isset( $billing['billing_phone'] ) ) {
			$billing['billing_phone']['priority']    = 20;
			$billing['billing_phone']['required']    = true;
			$billing['billing_phone']['description'] = 'Само за куриера.';
		}
		// Two fields side by side, except the address. The shop sells only in Bulgaria, so the country is not shown.
		$row = array(
			'billing_address_1' => 'form-row-wide',
			'billing_country'   => 'is-hidden',
		);
		foreach ( $billing as $key => $field ) {
			$billing[ $key ]['class'] = array_merge( array_diff( $field['class'] ?? array(), array( 'form-row-first', 'form-row-last', 'form-row-wide' ) ), array( $row[ $key ] ?? 'form-row-half' ) );
		}
		$fields['order']['order_comments']['label']       = 'Бележка към поръчката';
		$fields['order']['order_comments']['placeholder'] = '';
		return $fields;
	},
	20
);

add_filter( 'woocommerce_checkout_required_field_notice', static fn ( string $notice, string $label ): string => 'Попълни полето „' . trim( str_replace( array( 'за фактуриране', 'Billing' ), '', wp_strip_all_tags( $label ) ) ) . '“.', 10, 2 );
add_filter( 'woocommerce_shipping_package_name', static fn (): string => 'Доставка' );

// The shop speaks informally. These are the WooCommerce texts that customers see and that sound off or have no translation.
add_filter(
	'gettext_woocommerce',
	static function ( string $translation, string $text ): string {
		static $map = array(
			'Subtotal'                                     => 'Междинна сума',
			'Subtotal:'                                    => 'Междинна сума:',
			'Apply coupon'                                 => 'Приложи',
			'Coupon code'                                  => 'Код за отстъпка',
			'Proceed to checkout'                          => 'Към плащане',
			'Cart totals'                                  => 'Обобщение',
			'Billing &amp; Shipping'                       => 'Контакти и адрес',
			'Billing details'                              => 'Контакти и адрес',
			'Billing address'                              => 'Адрес',
			'Returning customer?'                          => 'Имаш профил?',
			'Click here to login'                          => 'Влез',
			'Have a coupon?'                               => 'Имаш код?',
			'Click here to enter your code'                => 'Въведи го тук',
			'Create an account?'                           => 'Искам и профил за следващи поръчки',
			'Thank you. Your order has been received.'     => 'Благодарим! Поръчката е приета.',
			'Your cart is currently empty.'                => 'Количката е празна',
			'A link to set a new password will be sent to your email address.' => 'Ще ти изпратим имейл с връзка за нова парола.',
			'Register'                                     => 'Регистрация',
			'Login'                                        => 'Вход',
			'Log in'                                       => 'Вход',
			'Username or email address'                    => 'Имейл или потребителско име',
			'Lost your password?'                          => 'Забравена парола?',
			'Remember me'                                  => 'Запомни ме',
			'Shipping options will be updated during checkout.' => '',
			'Return to shop'                               => 'Към магазина',
		);
		return is_admin() && ! wp_doing_ajax() ? $translation : ( $map[ $text ] ?? $translation );
	},
	10,
	2
);

// Payment has its own block in the form, not inside the order summary.
remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
// The coupon form sits in the summary.
remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );

/**
 * Delivery options for the checkout form.
 */
function ani_checkout_shipping(): string {
	ob_start();
	echo '<div id="ani-shipping">';
	if ( WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) {
		echo '<table class="shipping-options"><tbody>';
		wc_cart_totals_shipping_html();
		echo '</tbody></table>';
	}
	echo '</div>';
	return (string) ob_get_clean();
}

add_filter(
	'woocommerce_update_order_review_fragments',
	static function ( array $fragments ): array {
		$fragments['#ani-shipping']   = ani_checkout_shipping();
		$fragments['.summary__total'] = '<strong class="summary__total">' . WC()->cart->get_total() . '</strong>';
		return $fragments;
	}
);

add_filter(
	'woocommerce_order_button_text',
	static fn ( string $text ): string => is_wc_endpoint_url( 'order-pay' ) || ! WC()->cart ? $text : 'Поръчай · ' . html_entity_decode( wp_strip_all_tags( WC()->cart->get_total() ), ENT_QUOTES, 'UTF-8' )
);
