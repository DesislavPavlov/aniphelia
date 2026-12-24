<?php
/**
 * Club pages: shared pieces for the forum, designs, points and profiles. The rules and data are in the plugin.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.

/**
 * Links to the club that this visitor can open: address => name.
 */
function ani_club_links(): array {
	return array_filter(
		array(
			get_post_type_archive_link( 'ani_topic' ) => ani_live( 'forum' ) ? 'Форум' : '',
			home_url( '/dizayni/' )                   => ani_live( 'designs' ) ? 'Дизайни от фенове' : '',
			home_url( '/klasatsiya/' )                => ani_live( 'points' ) ? 'Класация' : '',
		)
	);
}

function ani_is_club(): bool {
	return ani_is_forum() || get_query_var( 'ani_view' );
}

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$needs = ani_is_club() || is_account_page() || is_cart() || is_checkout() || ( is_product() && ( ani_live( 'reviews' ) || ani_live( 'forum' ) || ani_live( 'points' ) ) );
		if ( $needs ) {
			wp_enqueue_style( 'ani-club', get_theme_file_uri( '/assets/css/club.css' ), array( 'ani-main' ), (string) filemtime( get_theme_file_path( '/assets/css/club.css' ) ) );
			wp_enqueue_script( 'ani-club', get_theme_file_uri( '/assets/js/club.js' ), array( 'ani-main' ), (string) filemtime( get_theme_file_path( '/assets/js/club.js' ) ), array( 'strategy' => 'defer', 'in_footer' => true ) );
		}
	},
	20
);

/**
 * Rank label in its own colour.
 */
function ani_rank_tag( int $user_id ): string {
	if ( ! $user_id || ! ani_live( 'points' ) ) {
		return '';
	}
	static $cache = array();
	$rank         = $cache[ $user_id ] ??= ani_rank( $user_id );
	return sprintf( '<span class="rank" style="--rank:%s">%s</span>', esc_attr( $rank['color'] ), esc_html( $rank['name'] ) );
}

/**
 * Avatar, nickname and rank. Leads to the profile when it is public.
 */
function ani_member( int $user_id, int $size = 36 ): string {
	$inner = ani_avatar( $user_id, $size ) . '<span class="member__name">' . esc_html( ani_nick( $user_id ) ) . '</span>' . ani_rank_tag( $user_id );
	return $user_id && ani_live( 'points' ) && ani_is_public( $user_id ) ? '<a class="member" href="' . esc_url( ani_member_url( $user_id ) ) . '">' . $inner . '</a>' : '<span class="member">' . $inner . '</span>';
}

/**
 * Badges of a member. With $all also the ones still to earn.
 */
function ani_badge_list( int $user_id, bool $all = false ): string {
	$has  = ani_member_badges( $user_id );
	$html = '';
	foreach ( ani_badges() as $id => list( $name, $text, $print ) ) {
		$on = in_array( $id, $has, true );
		if ( $on || $all ) {
			$html .= sprintf( '<li class="%s"><svg viewBox="0 0 100 100" aria-hidden="true"><use href="#p-%s"/></svg><strong>%s</strong><span>%s</span></li>', $on ? 'is-on' : '', esc_attr( $print ), esc_html( $name ), esc_html( $on && ! $all ? '' : $text ) );
		}
	}
	return $html ? '<ul class="badges">' . $html . '</ul>' : '';
}

/**
 * Time for people: "преди 5 минути" or a date.
 */
function ani_ago( string $gmt ): string {
	$time = (int) strtotime( "$gmt UTC" );
	$ago  = time() - $time;
	if ( $ago < 60 ) {
		$text = 'току-що';
	} elseif ( $ago < HOUR_IN_SECONDS ) {
		$n    = intdiv( $ago, 60 );
		$text = 1 === $n ? 'преди минута' : "преди $n минути";
	} elseif ( $ago < DAY_IN_SECONDS ) {
		$n    = intdiv( $ago, HOUR_IN_SECONDS );
		$text = 1 === $n ? 'преди час' : "преди $n часа";
	} else {
		$text = wp_date( wp_date( 'Y' ) === wp_date( 'Y', $time ) ? 'j F' : 'j F Y', $time );
	}
	return sprintf( '<time datetime="%s">%s</time>', esc_attr( gmdate( 'c', $time ) ), esc_html( $text ) );
}

/**
 * Small form with one button. Extra fields: name => value.
 */
function ani_button_form( string $do, array $fields, string $label, string $css = 'linkbtn', string $ask = '' ): string {
	$html = '<form method="post"' . ( $ask ? ' data-ask="' . esc_attr( $ask ) . '"' : '' ) . '>' . ani_form_fields( $do );
	foreach ( $fields as $name => $value ) {
		$html .= sprintf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( (string) $value ) );
	}
	return $html . sprintf( '<button class="%s">%s</button></form>', esc_attr( $css ), esc_html( $label ) );
}

/**
 * List of topics.
 */
function ani_topic_list( array $topics, bool $board = true ): string {
	$html = '';
	foreach ( $topics as $topic ) {
		$terms = $board ? get_the_terms( $topic, 'ani_board' ) : array();
		$html .= sprintf(
			'<li class="topic">%s<div><a class="topic__name" href="%s">%s%s%s</a><p class="muted">%s · %s · %s</p></div><span class="topic__n"><b>%d</b><span class="sr"> отговора</span></span></li>',
			ani_avatar( (int) $topic->post_author, 40 ),
			esc_url( get_permalink( $topic ) ),
			$topic->menu_order ? '<span class="mark">Важно</span>' : '',
			'open' === $topic->comment_status ? '' : '<span class="mark">Затворена</span>',
			esc_html( get_the_title( $topic ) ),
			is_array( $terms ) && $terms ? esc_html( $terms[0]->name ) : 'от',
			esc_html( ani_nick( (int) $topic->post_author ) ),
			ani_ago( $topic->post_modified_gmt ),
			(int) $topic->comment_count
		);
	}
	return $html ? '<ul class="topics">' . $html . '</ul>' : '';
}

/**
 * Card of a design from the gallery.
 */
function ani_design_card( object $design ): string {
	$price = ani_design_price( $design );
	return sprintf(
		'<li class="dcard"><a href="%s"><span class="dcard__img"><img src="%s" width="480" height="580" alt="" loading="lazy"></span><strong>%s</strong></a><span class="muted">от %s</span>%s</li>',
		esc_url( home_url( "/dizayni/$design->id/" ) ),
		esc_url( ani_design_image( $design ) ),
		esc_html( $design->name ),
		esc_html( ani_nick( (int) $design->user_id ) ),
		$price > 0 ? '<span class="price">' . wc_price( $price ) . '</span>' : ''
	);
}

/**
 * Where a visitor without a profile can sign in. Comes back to this page after Discord.
 */
function ani_login_note( string $text ): string {
	return '<div class="signin"><p>' . esc_html( $text ) . '</p><div><a class="btn" href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">Вход или регистрация</a>'
		. ( ani_dc_button() ? '<a class="btn btn--discord" rel="nofollow" href="' . esc_url( ani_dc_login_url( home_url( add_query_arg( array() ) ) ) ) . '">Влез с Discord</a>' : '' ) . '</div></div>';
}

/* Points at the cart and checkout */

function ani_points_box(): string {
	if ( ! ani_live( 'points' ) || ! WC()->cart || WC()->cart->is_empty() ) {
		return '<div id="ani-points"></div>';
	}
	if ( ! is_user_logged_in() ) {
		return '<div id="ani-points" class="pbox"><p><a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">Влез в профила си</a>, за да събираш точки от тази поръчка.</p></div>';
	}
	$cart  = WC()->cart;
	$offer = ani_points_offer( $cart );
	$used  = ani_points_used( $cart );
	$step  = (int) ani_opt( 'step' );
	$times = ani_rank( get_current_user_id() )['times'];
	$earn  = (int) floor( max( 0, $cart->get_cart_contents_total() + $cart->get_cart_contents_tax() ) * ani_opt( 'per_euro' ) * $times + 0.0001 );
	$html  = '<div id="ani-points" class="pbox"><p class="pbox__head"><strong>Твоите точки</strong><span>' . esc_html( ani_points_text( $offer['balance'] ) ) . '</span></p>';
	if ( $offer['most'] ) {
		$html .= '<label class="sr" for="ani-use">Колко точки да използваш</label><select id="ani-use" data-points><option value="0">Не използвай точки</option>';
		// A long list is thinned out, but always ends with the most points allowed.
		$every = $step * max( 1, (int) ceil( $offer['most'] / $step / 30 ) );
		$list  = array_unique( array_merge( range( $every, $offer['most'], $every ), array( $offer['most'] ), $used ? array( $used ) : array() ) );
		sort( $list );
		foreach ( $list as $n ) {
			$html .= sprintf( '<option value="%d"%s>%s = −%s</option>', $n, selected( $used, $n, false ), esc_html( ani_points_text( $n ) ), esc_html( ani_euro_text( ani_points_euro( $n ) ) ) );
		}
		$html .= '</select>';
	} else {
		$html .= '<p class="muted">' . esc_html( $offer['why'] ) . '</p>';
	}
	return $html . ( $earn ? '<p class="muted">Тази поръчка ще ти донесе ' . esc_html( ani_points_text( $earn ) ) . '.</p>' : '' ) . '</div>';
}
add_action( 'woocommerce_checkout_before_order_review', static fn () => print( ani_points_box() ) );
add_action( 'woocommerce_before_cart_totals', static fn () => print( ani_points_box() ) );
add_filter( 'woocommerce_update_order_review_fragments', static fn ( array $parts ): array => $parts + array( '#ani-points' => ani_points_box() ) );

/* Product page: early access, reviews, topics from the anime's board */

add_action(
	'woocommerce_single_product_summary',
	static function (): void {
		global $product;
		$until = ani_early_until( $product );
		if ( $until ) {
			$rank = ani_rank_by_id( (string) get_option( 'ani_early_rank', 'r3' ) );
			printf( '<p class="early"><strong>Ранен достъп.</strong> До %s дрехата е само за %s и нагоре.%s</p>', esc_html( wp_date( 'j F, H:i', $until ) ), esc_html( $rank['name'] ?? '' ), ani_early_blocked( $product ) ? ' <a href="' . esc_url( wc_get_account_endpoint_url( 'klub' ) ) . '">Виж своя ранг</a>' : ' Ти можеш да я поръчаш сега.' );
		}
	}
);
add_action( 'woocommerce_after_single_product', static fn () => get_template_part( 'community/product' ) );
