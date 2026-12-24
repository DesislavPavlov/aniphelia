<?php
/**
 * Regular work: Discord activity, points that became ready, birthdays, points and codes that run out.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'cron_schedules', static fn ( array $list ): array => $list + array( 'ani_10min' => array( 'interval' => 600, 'display' => 'На 10 минути' ) ) ); // phpcs:ignore WordPress.WP.CronInterval

add_action(
	'init',
	static function (): void {
		foreach ( array( 'ani_club_often' => 'ani_10min', 'ani_club_daily' => 'daily' ) as $hook => $every ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + 300, $every, $hook );
			}
		}
	}
);

add_action( 'ani_club_often', 'ani_dc_activity' );

// Points that finished waiting can change a rank.
add_action(
	'ani_club_often',
	static function (): void {
		global $wpdb;
		if ( 'off' === ani_module_state( 'points' ) ) {
			return;
		}
		$from = (string) get_option( 'ani_ready_seen', ani_now( -DAY_IN_SECONDS ) );
		$to   = ani_now();
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i WHERE ready > %s AND ready <= %s', ani_points_table(), $from, $to ) ); // phpcs:ignore WordPress.DB
		array_map( 'ani_rank_check', array_map( 'intval', $ids ) );
		update_option( 'ani_ready_seen', $to, false );
	},
	5
);

add_action(
	'ani_club_daily',
	static function (): void {
		// Codes are returned even after the points are switched off: they belong to the member.
		ani_return_codes();
		if ( 'off' === ani_module_state( 'points' ) ) {
			return;
		}
		ani_birthdays();
		ani_expire();
	}
);

function ani_birthdays(): void {
	$days = array( current_time( 'm-d' ) );
	// People born on 29 February get their points on the 28th in other years.
	if ( '02-28' === $days[0] && '0' === current_time( 'L' ) ) {
		$days[] = '02-29';
	}
	foreach ( get_users( array( 'meta_key' => 'ani_birthday', 'meta_value' => $days, 'meta_compare' => 'IN', 'fields' => 'ID' ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( ani_has_order( (int) $id ) ) {
			ani_award( (int) $id, 'birthday:' . current_time( 'Y' ), 'birthday', (int) ani_opt( 'birthday' ) );
		}
	}
}

/**
 * Points run out after a long time without any activity, and only after a mail said so.
 */
function ani_expire(): void {
	global $wpdb;
	$months = (int) ani_opt( 'expire' );
	if ( ! $months ) {
		return;
	}
	$notice = (int) ani_opt( 'expire_note' ) * DAY_IN_SECONDS;
	$limit  = (int) strtotime( "-$months months" );
	// phpcs:ignore WordPress.DB
	$quiet = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, MAX(created) AS last, SUM(points) AS points FROM %i GROUP BY user_id HAVING points > 0 AND last < %s LIMIT 200', ani_points_table(), gmdate( 'Y-m-d H:i:s', $limit + $notice ) ) );
	foreach ( $quiet as $row ) {
		$id     = (int) $row->user_id;
		$told   = (array) get_user_meta( $id, 'ani_expire_told', true );
		$is_now = ( $told['last'] ?? '' ) === $row->last;
		if ( ! ani_live( 'points', $id ) ) {
			continue;
		}
		if ( ! $is_now ) {
			$date = wp_date( 'j F Y', max( time() + $notice, (int) strtotime( "$row->last UTC +$months months" ) ) );
			$sent = ani_mail(
				$id,
				'Точките ти изтичат скоро',
				'<p>Имаш ' . esc_html( ani_points_text( (int) $row->points ) ) . '. Ще изтекат на ' . esc_html( $date ) . ', защото отдавна не си се включвал.</p><p>Една поръчка, публикация или ревю е достатъчна, за да ги запазиш.</p><p><a href="' . esc_url( wc_get_account_endpoint_url( 'klub' ) ) . '">Към профила</a></p>'
			);
			if ( $sent ) {
				update_user_meta( $id, 'ani_expire_told', array( 'last' => $row->last, 'at' => time() ) );
			}
		} elseif ( $told['at'] <= time() - $notice && strtotime( "$row->last UTC" ) < $limit ) {
			ani_points_set( $id, 'expire:' . gmdate( 'Y-m-d' ), 'expire', -(int) $row->points );
		}
	}
}
