<?php
/**
 * The points ledger. Every change is one row, and the balance is the sum of the rows, so it can always be checked.
 * A row counts from its "ready" time: points from an order wait there until the return period is over.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/** Kinds that use points up. They change the balance, but never the rank. */
const ANI_SPENDING = array( 'spend', 'code', 'expire' );

function ani_points_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'ani_points';
}

function ani_now( int $plus = 0 ): string {
	return gmdate( 'Y-m-d H:i:s', time() + $plus );
}

/**
 * Brings the points for one reason (ref) to a target. Calling it again with the same target changes nothing,
 * and a target of 0 takes the points back. A lock for each member keeps two requests from spending the same points.
 *
 * Options: note, ready (time from which the points count), staff, floor (true: fail when the balance is too low),
 * cap (array: most points of these kinds, kinds, since).
 *
 * @return int|WP_Error Points added or taken.
 */
function ani_points_set( int $user_id, string $ref, string $kind, int $target, array $with = array() ): int|WP_Error {
	global $wpdb;
	if ( $user_id < 1 ) {
		return 0;
	}
	$table = ani_points_table();
	$lock  = "ani_points_{$wpdb->prefix}$user_id";
	// phpcs:disable WordPress.DB
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 8)', $lock ) ) ) {
		return new WP_Error( 'ani_busy', 'Точките ти се обновяват в момента. Опитай пак след малко.' );
	}
	try {
		$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(points),0) AS sum, MAX(ready) AS ready FROM %i WHERE user_id = %d AND ref = %s', $table, $user_id, $ref ) );
		$change = $target - (int) $row->sum;
		if ( $change > 0 && isset( $with['cap'] ) ) {
			list( $most, $kinds, $since ) = $with['cap'];
			$marks  = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
			$used   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(points) FROM %i WHERE user_id = %d AND created >= %s AND kind IN ($marks)", $table, $user_id, $since, ...$kinds ) );
			$change = min( $change, max( 0, (int) $most - $used ) );
		}
		if ( 0 === $change ) {
			return 0;
		}
		if ( $change < 0 && ! empty( $with['floor'] ) && ani_balance( $user_id ) + $change < 0 ) {
			return new WP_Error( 'ani_low', 'Нямаш достатъчно точки.' );
		}
		$ready = $with['ready'] ?? ani_now();
		// Points taken back before they were ready leave together with the ones that were waiting.
		if ( (int) $row->sum > 0 && $change < 0 ) {
			$ready = $row->ready;
		}
		$wpdb->insert(
			$table,
			array(
				'user_id'  => $user_id,
				'ref'      => $ref,
				'kind'     => $kind,
				'points'   => $change,
				'note'     => mb_substr( $with['note'] ?? '', 0, 200 ),
				'staff_id' => $with['staff'] ?? 0,
				'created'  => ani_now(),
				'ready'    => $ready,
			)
		);
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
	// phpcs:enable
	do_action( 'ani_points_changed', $user_id );
	return $change;
}

/**
 * Gives points for something a member did, when points are on for them.
 */
function ani_award( int $user_id, string $ref, string $kind, int $points, array $with = array() ): int {
	if ( $points < 1 || ! ani_live( 'points', $user_id ) ) {
		return 0;
	}
	$done = ani_points_set( $user_id, $ref, $kind, $points, $with );
	return is_wp_error( $done ) ? 0 : $done;
}

/**
 * Points given for a reason so far.
 */
function ani_points_of( int $user_id, string $ref ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(points) FROM %i WHERE user_id = %d AND ref = %s', ani_points_table(), $user_id, $ref ) ); // phpcs:ignore WordPress.DB
}

/**
 * Points that can be used now.
 */
function ani_balance( int $user_id ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(points) FROM %i WHERE user_id = %d AND ready <= %s', ani_points_table(), $user_id, ani_now() ) ); // phpcs:ignore WordPress.DB
}

/**
 * Points that wait for the end of a return period.
 */
function ani_waiting( int $user_id ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(points) FROM %i WHERE user_id = %d AND ready > %s', ani_points_table(), $user_id, ani_now() ) ); // phpcs:ignore WordPress.DB
}

/**
 * All points ever collected. This decides the rank.
 */
function ani_lifetime( int $user_id ): int {
	global $wpdb;
	return max( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(points) FROM %i WHERE user_id = %d AND ready <= %s AND kind NOT IN ('spend','code','expire')", ani_points_table(), $user_id, ani_now() ) ) ); // phpcs:ignore WordPress.DB
}

function ani_rank( int $user_id ): array {
	return ani_rank_for( ani_lifetime( $user_id ) );
}

/**
 * Latest rows for the member's timeline. Discord activity of one day is one line.
 */
function ani_timeline( int $user_id, int $limit = 30 ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT MAX(id) AS id, kind, MAX(note) AS note, SUM(points) AS points, MAX(created) AS created, MAX(ready) AS ready FROM %i WHERE user_id = %d GROUP BY IF(kind = 'message', ref, id), kind ORDER BY id DESC LIMIT %d", ani_points_table(), $user_id, $limit ) ); // phpcs:ignore WordPress.DB
}

function ani_kind_text( string $kind ): string {
	return array(
		'order'    => 'Поръчка',
		'first'    => 'Първа поръчка',
		'signup'   => 'Добре дошъл в клуба',
		'review'   => 'Ревю със снимка',
		'birthday' => 'Честит рожден ден',
		'friend'   => 'Поканен приятел',
		'design'   => 'Запазен дизайн',
		'creator'  => 'Продаден твой дизайн',
		'topic'    => 'Тема във форума',
		'helpful'  => 'Полезен отговор',
		'message'  => 'Активност в Discord',
		'link'     => 'Свързан Discord',
		'award'    => 'Награда от екипа',
		'adjust'   => 'Корекция от екипа',
		'spend'    => 'Отстъпка при поръчка',
		'code'     => 'Код за отстъпка',
		'expire'   => 'Изтекли точки',
	)[ $kind ] ?? $kind;
}

/**
 * Start of today or of this month in the shop's time, as stored in the ledger.
 */
function ani_since( string $what ): string {
	return get_gmt_from_date( current_time( 'day' === $what ? 'Y-m-d 00:00:00' : 'Y-m-01 00:00:00' ) );
}

/**
 * Whether the account is old enough for points from the forum and Discord.
 */
function ani_old_enough( int $user_id ): bool {
	$user = get_userdata( $user_id );
	return $user && strtotime( $user->user_registered . ' UTC' ) <= time() - ani_opt( 'age' ) * DAY_IN_SECONDS;
}

/**
 * Whether the member has received at least one order.
 */
function ani_has_order( int $user_id ): bool {
	return (bool) wc_get_orders(
		array(
			'customer_id' => $user_id,
			'status'      => 'completed',
			'limit'       => 1,
			'return'      => 'ids',
		)
	);
}

/* Badges */

function ani_badges(): array {
	return array(
		'order'   => array( 'Първа поръчка', 'Получи първата си поръчка', 'moon' ),
		'anime'   => array( 'Колекционер', 'Купи дреха от четири различни анимета', 'compass' ),
		'designs' => array( 'Дизайнер', 'Запази 10 дизайна в студиото', 'star' ),
		'creator' => array( 'Автор', 'Някой купи твой дизайн', 'flame' ),
		'discord' => array( 'Свързан', 'Свържи Discord профила си', 'wave' ),
		'winner'  => array( 'Победител', 'Спечели събитие или конкурс', 'menace' ),
	);
}

function ani_member_badges( int $user_id ): array {
	return array_values( array_intersect( array_keys( ani_badges() ), (array) get_user_meta( $user_id, 'ani_badges', true ) ) );
}

function ani_give_badge( int $user_id, string $badge ): void {
	$has = ani_member_badges( $user_id );
	if ( ! in_array( $badge, $has, true ) && ani_live( 'points', $user_id ) ) {
		$has[] = $badge;
		update_user_meta( $user_id, 'ani_badges', $has );
	}
}

/* Rank changes: an e-mail to the member and a new role in Discord. */

function ani_rank_check( int $user_id ): void {
	if ( ! ani_live( 'points', $user_id ) ) {
		return;
	}
	$rank = ani_rank( $user_id );
	$old  = (string) get_user_meta( $user_id, 'ani_rank', true );
	if ( $old === $rank['id'] ) {
		return;
	}
	update_user_meta( $user_id, 'ani_rank', $rank['id'] );
	$ids = array_column( ani_ranks(), 'id' );
	if ( array_search( $rank['id'], $ids, true ) > (int) array_search( $old, $ids, true ) ) {
		ani_mail(
			$user_id,
			'Нов ранг: ' . $rank['name'],
			'<p>Честито! Вече си ' . esc_html( $rank['name'] ) . '.</p><p>' . esc_html( implode( '. ', ani_rank_perks( $rank ) ) ) . '.</p><p><a href="' . esc_url( wc_get_account_endpoint_url( 'klub' ) ) . '">Виж профила си</a></p>'
		);
	}
	do_action( 'ani_rank_changed', $user_id, $rank );
}
add_action( 'ani_points_changed', 'ani_rank_check' );

/**
 * What a rank gives, in words.
 */
function ani_rank_perks( array $rank ): array {
	$perks = array( $rank['times'] > 1 ? str_replace( '.', ',', (string) $rank['times'] ) . '× точки от поръчки' : 'Точки от всяка поръчка' );
	if ( $rank['ship'] ) {
		$perks[] = 'Безплатна доставка';
	}
	$early = ani_rank_by_id( (string) get_option( 'ani_early_rank', 'r3' ) );
	if ( $early && $rank['min'] >= $early['min'] ) {
		$perks[] = 'Ранен достъп до нови дрехи';
	}
	$poll = ani_rank_by_id( (string) ( get_option( 'ani_poll' )['rank'] ?? 'r4' ) );
	if ( 'off' !== ani_module_state( 'poll' ) && $poll && $rank['min'] >= $poll['min'] ) {
		$perks[] = 'Глас за следващото аниме';
	}
	return $perks;
}
