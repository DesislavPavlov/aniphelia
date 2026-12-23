<?php
/**
 * Members: nickname, avatar, public profile, leaderboard, invitations, birthday, voting, and the member's right to their data.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Name shown to other people. Until the member picks one it says nothing about who they are.
 */
function ani_nick( int $user_id ): string {
	$nick = (string) get_user_meta( $user_id, 'ani_nick', true );
	return '' !== $nick ? $nick : ( $user_id ? "Фен $user_id" : 'Изтрит профил' );
}

/**
 * Checks and saves a nickname.
 */
function ani_set_nick( int $user_id, string $nick ): true|WP_Error {
	$nick = trim( (string) preg_replace( '/\s+/u', ' ', $nick ) );
	if ( ani_nick( $user_id ) === $nick ) {
		return true;
	}
	if ( ! preg_match( '/^[\p{L}\p{N}][\p{L}\p{N} _.\-]{1,22}[\p{L}\p{N}]$/u', $nick ) ) {
		return new WP_Error( 'ani_nick', 'Прякорът е от 3 до 24 знака: букви, цифри, интервал, точка, тире или долна черта.' );
	}
	if ( preg_match( '/аниф[еэ]лия|aniphelia|админ|admin|модератор|moderator|^фен \d+$/iu', $nick ) && ! user_can( $user_id, 'ani_moderate' ) ) {
		return new WP_Error( 'ani_nick', 'Този прякор е запазен. Избери друг.' );
	}
	$key   = mb_strtolower( $nick );
	$taken = get_users(
		array(
			'meta_key'   => 'ani_nick_key', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
			'exclude'    => array( $user_id ),
			'fields'     => 'ID',
			'number'     => 1,
		)
	);
	if ( $taken ) {
		return new WP_Error( 'ani_nick', 'Този прякор вече е зает.' );
	}
	update_user_meta( $user_id, 'ani_nick', $nick );
	update_user_meta( $user_id, 'ani_nick_key', $key );
	return true;
}

/**
 * Picture of the member: from Discord when linked, otherwise the first letter.
 */
function ani_avatar( int $user_id, int $size = 44 ): string {
	$discord = ani_discord_of( $user_id );
	if ( $discord && $discord['avatar'] && ani_live( 'discord', $user_id ) ) {
		return sprintf( '<img class="ava" src="https://cdn.discordapp.com/avatars/%s/%s.webp?size=128" width="%3$d" height="%3$d" alt="" loading="lazy" referrerpolicy="no-referrer">', esc_attr( $discord['id'] ), esc_attr( $discord['avatar'] ), $size );
	}
	return sprintf( '<span class="ava" style="--h:%d;width:%2$dpx;height:%2$dpx" aria-hidden="true">%3$s</span>', $user_id * 67 % 360, $size, esc_html( mb_strtoupper( mb_substr( ani_nick( $user_id ), 0, 1 ) ) ) );
}

/**
 * Whether other people may open the member's profile and see them in the leaderboard. Off until the member says yes.
 */
function ani_is_public( int $user_id ): bool {
	return 'yes' === get_user_meta( $user_id, 'ani_public', true );
}

function ani_member_url( int $user_id ): string {
	return home_url( "/fen/$user_id/" );
}

/**
 * Members with the most points: all time or this month. Only people who agreed.
 */
function ani_leaders( string $when = 'all', int $limit = 50 ): array {
	global $wpdb;
	$since = 'month' === $when ? ani_since( 'month' ) : '2000-01-01 00:00:00';
	return $wpdb->get_results( // phpcs:ignore WordPress.DB
		$wpdb->prepare(
			"SELECT p.user_id, SUM(p.points) AS points FROM %i p
			JOIN {$wpdb->usermeta} m ON m.user_id = p.user_id AND m.meta_key = 'ani_public' AND m.meta_value = 'yes'
			WHERE p.kind NOT IN ('spend','code','expire') AND p.ready <= %s AND p.ready >= %s
			GROUP BY p.user_id HAVING points > 0 ORDER BY points DESC, p.user_id ASC LIMIT %d",
			ani_points_table(),
			ani_now(),
			$since,
			$limit
		)
	);
}

/* Pages without a WordPress page behind them: /klasatsiya/, /dizayni/, /dizayni/12/, /fen/34/ */

add_action(
	'init',
	static function (): void {
		add_rewrite_rule( '^klasatsiya/?$', 'index.php?ani_view=leaders', 'top' );
		add_rewrite_rule( '^dizayni/?$', 'index.php?ani_view=designs', 'top' );
		add_rewrite_rule( '^dizayni/(\d+)/?$', 'index.php?ani_view=design&ani_id=$matches[1]', 'top' );
		add_rewrite_rule( '^fen/(\d+)/?$', 'index.php?ani_view=member&ani_id=$matches[1]', 'top' );
	}
);
add_filter( 'query_vars', static fn ( array $vars ): array => array_merge( $vars, array( 'ani_view', 'ani_id' ) ) );

/**
 * What the current address shows: view, title and the object, or null.
 */
function ani_view(): ?array {
	static $view = false;
	if ( false !== $view ) {
		return $view;
	}
	$id   = (int) get_query_var( 'ani_id' );
	$view = null;
	switch ( (string) get_query_var( 'ani_view' ) ) {
		case 'leaders':
			$view = ani_live( 'points' ) ? array( 'leaders', 'Класация', null ) : null;
			break;
		case 'designs':
			$view = ani_live( 'designs' ) ? array( 'designs', 'Дизайни от фенове', null ) : null;
			break;
		case 'design':
			$design = ani_live( 'designs' ) ? ani_design( $id ) : null;
			$view   = $design && 'public' === $design->status ? array( 'design', $design->name, $design ) : null;
			break;
		case 'member':
			$ok   = ani_live( 'points' ) && get_userdata( $id ) && ( ani_is_public( $id ) || get_current_user_id() === $id || current_user_can( 'ani_moderate' ) );
			$view = $ok ? array( 'member', ani_nick( $id ), $id ) : null;
			break;
	}
	return $view;
}
add_action(
	'parse_query',
	static function ( WP_Query $query ): void {
		if ( $query->is_main_query() && $query->get( 'ani_view' ) ) {
			$query->is_home = false;
			$query->set( 'posts_per_page', 1 );
			$query->set( 'no_found_rows', true );
		}
	}
);
add_action(
	'template_redirect',
	static function (): void {
		if ( get_query_var( 'ani_view' ) && ! ani_view() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	},
	1
);
add_filter(
	'template_include',
	static function ( string $template ): string {
		$view = get_query_var( 'ani_view' ) ? ani_view() : null;
		$file = $view ? locate_template( "community/$view[0].php" ) : '';
		return $file ? $file : $template;
	},
	99
);
add_filter(
	'document_title_parts',
	static function ( array $parts ): array {
		$view = get_query_var( 'ani_view' ) ? ani_view() : null;
		if ( $view ) {
			$parts['title'] = $view[1];
			unset( $parts['tagline'] );
			$parts['site'] = get_bloginfo( 'name' );
		}
		return $parts;
	}
);
add_filter(
	'wp_robots',
	static function ( array $robots ): array {
		if ( 'member' === get_query_var( 'ani_view' ) ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}
);

/* Two more tabs in the account */

add_filter(
	'woocommerce_get_query_vars',
	static fn ( array $vars ): array => $vars + array(
		'klub'         => 'klub',
		'moi-dizayni' => 'moi-dizayni',
	)
);
add_filter(
	'woocommerce_account_menu_items',
	static function ( array $items ): array {
		$new = array();
		if ( ani_live( 'points' ) || ani_live( 'discord' ) ) {
			$new['klub'] = 'Точки и ранг';
		}
		if ( ani_live( 'designs' ) ) {
			$new['moi-dizayni'] = 'Моите дизайни';
		}
		return array_slice( $items, 0, 1, true ) + $new + $items;
	}
);
add_filter( 'woocommerce_endpoint_klub_title', static fn (): string => 'Точки и ранг' );
add_filter( 'woocommerce_endpoint_moi-dizayni_title', static fn (): string => 'Моите дизайни' );
add_action(
	'woocommerce_account_klub_endpoint',
	static function (): void {
		if ( ani_live( 'points' ) || ani_live( 'discord' ) ) {
			get_template_part( 'community/account-club' );
		}
	}
);
add_action(
	'woocommerce_account_moi-dizayni_endpoint',
	static function (): void {
		if ( ani_live( 'designs' ) ) {
			get_template_part( 'community/account-designs' );
		}
	}
);

/* Profile fields in the account form */

add_action(
	'woocommerce_edit_account_form',
	static function (): void {
		$user_id = get_current_user_id();
		if ( ! ani_live( 'points' ) && ! ani_live( 'forum' ) && ! ani_live( 'designs' ) ) {
			return;
		}
		$born = (string) get_user_meta( $user_id, 'ani_birthday', true );
		$fav  = (int) get_user_meta( $user_id, 'ani_favourite', true );
		echo '<fieldset class="club-fields"><legend>Профил в клуба</legend>';
		printf( '<p class="form-row"><label for="ani_nick">Прякор</label><input type="text" class="input-text" name="ani_nick" id="ani_nick" maxlength="24" value="%s"><span class="description">Виждат го другите във форума и при дизайните.</span></p>', esc_attr( ani_nick( $user_id ) ) );
		echo '<p class="form-row"><label for="ani_favourite">Любимо аниме</label><select name="ani_favourite" id="ani_favourite"><option value="0">Не е избрано</option>';
		foreach ( get_terms( array( 'taxonomy' => 'ani_anime', 'hide_empty' => false ) ) as $term ) {
			printf( '<option value="%d"%s>%s</option>', (int) $term->term_id, selected( $fav, $term->term_id, false ), esc_html( $term->name ) );
		}
		echo '</select></p>';
		if ( ani_live( 'points' ) ) {
			if ( $born ) {
				printf( '<p class="form-row"><span>Рожден ден: %s</span><span class="description">За промяна ни пиши.</span></p>', esc_html( wp_date( 'j F', (int) strtotime( "2000-$born 12:00" ) ) ) );
			} else {
				echo '<p class="form-row"><label for="ani_birthday">Рожден ден</label><input type="date" class="input-text" name="ani_birthday" id="ani_birthday"><span class="description">По желание, за подарък точки. Пазим само деня и месеца. Записва се веднъж.</span></p>';
			}
			printf( '<p class="form-row"><label class="checkbox"><input type="checkbox" name="ani_public" value="yes"%s> Показвай профила ми и мястото ми в класацията</label><span class="description">Виждат се прякорът, рангът, значките и любимото аниме.</span></p>', checked( ani_is_public( $user_id ), true, false ) );
		}
		echo '<input type="hidden" name="ani_club_fields" value="1"></fieldset>';
	}
);
add_action(
	'woocommerce_save_account_details_errors',
	static function ( WP_Error $errors ): void {
		if ( ! ani_post( 'ani_club_fields' ) ) {
			return;
		}
		$user_id = get_current_user_id();
		$nick    = ani_set_nick( $user_id, ani_post( 'ani_nick' ) );
		if ( is_wp_error( $nick ) ) {
			$errors->add( 'ani_nick', $nick->get_error_message() );
		}
	}
);
add_action(
	'woocommerce_save_account_details',
	static function ( int $user_id ): void {
		if ( ! ani_post( 'ani_club_fields' ) ) {
			return;
		}
		$term = (int) ani_post( 'ani_favourite' );
		update_user_meta( $user_id, 'ani_favourite', $term && term_exists( $term, 'ani_anime' ) ? $term : 0 );
		if ( ani_live( 'points' ) ) {
			update_user_meta( $user_id, 'ani_public', 'yes' === ani_post( 'ani_public' ) ? 'yes' : 'no' );
			$born = ani_post( 'ani_birthday' );
			if ( preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/', $born, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && ! get_user_meta( $user_id, 'ani_birthday', true ) ) {
				update_user_meta( $user_id, 'ani_birthday', "$m[2]-$m[3]" );
			}
		}
	}
);

/* New members and invitations. The link sets a cookie in the browser (main script of the theme), because pages are cached. */

function ani_invite_code( int $user_id ): string {
	$code = (string) get_user_meta( $user_id, 'ani_invite', true );
	if ( ! $code ) {
		$code = strtolower( wp_generate_password( 8, false ) );
		update_user_meta( $user_id, 'ani_invite', $code );
	}
	return $code;
}

add_action(
	'user_register',
	static function ( int $user_id ): void {
		$code = sanitize_key( wp_unslash( $_COOKIE['ani_pokana'] ?? '' ) );
		if ( preg_match( '/^[a-z0-9]{8}$/', $code ) ) {
			$by = get_users(
				array(
					'meta_key'   => 'ani_invite', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value' => $code, // phpcs:ignore WordPress.DB.SlowDBQuery
					'fields'     => 'ID',
					'number'     => 1,
				)
			);
			if ( $by && ani_live( 'referral', (int) $by[0] ) ) {
				update_user_meta( $user_id, 'ani_invited_by', (int) $by[0] );
			}
		}
		if ( ! user_can( $user_id, 'ani_moderate' ) ) {
			ani_award( $user_id, 'signup', 'signup', (int) ani_opt( 'signup' ) );
		}
	},
	20
);

/* Voting */

/**
 * The open vote: id, question, options, rank. Null when there is none.
 */
function ani_poll(): ?array {
	$poll = get_option( 'ani_poll' );
	return is_array( $poll ) && ! empty( $poll['open'] ) && count( $poll['options'] ) > 1 && ani_live( 'poll' ) ? $poll : null;
}

function ani_poll_votes( array $poll ): array {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_value AS choice, COUNT(*) AS n FROM {$wpdb->usermeta} WHERE meta_key = %s GROUP BY meta_value", 'ani_vote_' . $poll['id'] ), OBJECT_K ); // phpcs:ignore WordPress.DB
	return array_map( static fn ( int $i ): int => (int) ( $rows[ $i ]->n ?? 0 ), array_keys( $poll['options'] ) );
}

function ani_can_vote( array $poll, int $user_id ): bool {
	$need = ani_rank_by_id( $poll['rank'] );
	return ! $need || ani_lifetime( $user_id ) >= $need['min'];
}

add_filter(
	'ani_do_vote',
	static function ( mixed $to, int $user_id ): mixed {
		$poll   = ani_poll();
		$choice = (int) ani_post( 'choice' );
		if ( $poll && isset( $poll['options'][ $choice ] ) && ani_can_vote( $poll, $user_id ) ) {
			update_user_meta( $user_id, 'ani_vote_' . $poll['id'], $choice );
			wc_add_notice( 'Гласът ти е записан. Можеш да го промениш, докато гласуването е отворено.' );
		} else {
			wc_add_notice( 'Не можеш да гласуваш в момента.', 'error' );
		}
		return $to;
	},
	10,
	2
);

/* A member's data: export, erase, delete */

/**
 * Removes everything the club keeps about a person. Forum posts stay without a name.
 */
function ani_forget( int $user_id ): void {
	global $wpdb;
	ani_discord_unlink( $user_id );
	// phpcs:disable WordPress.DB
	$wpdb->delete( ani_points_table(), array( 'user_id' => $user_id ) );
	$wpdb->delete( $wpdb->prefix . 'ani_designs', array( 'user_id' => $user_id ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s", $user_id, $wpdb->esc_like( 'ani_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = 'ani_invited_by' AND meta_value = %s", (string) $user_id ) );
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE user_id = %d AND comment_type IN ('ani_reply','review')", $user_id ) );
	foreach ( $ids as $id ) {
		$wpdb->update( $wpdb->comments, array( 'user_id' => 0, 'comment_author' => 'Изтрит профил', 'comment_author_email' => '' ), array( 'comment_ID' => $id ) );
	}
	$wpdb->update( $wpdb->posts, array( 'post_author' => 0 ), array( 'post_author' => $user_id, 'post_type' => 'ani_topic' ) );
	// phpcs:enable
	wp_cache_delete( $user_id, 'user_meta' );
}
add_action( 'delete_user', 'ani_forget' );

add_filter(
	'wp_privacy_personal_data_exporters',
	static fn ( array $list ): array => $list + array(
		'aniphelia-club' => array(
			'exporter_friendly_name' => 'Клуб Aniphelia',
			'callback'               => static function ( string $email ): array {
				$user = get_user_by( 'email', $email );
				$data = array();
				if ( $user ) {
					$link   = ani_discord_of( $user->ID );
					$data[] = array(
						'group_id'    => 'ani-club',
						'group_label' => 'Профил в клуба',
						'item_id'     => 'ani-member',
						'data'        => array(
							array( 'name' => 'Прякор', 'value' => ani_nick( $user->ID ) ),
							array( 'name' => 'Рожден ден', 'value' => (string) get_user_meta( $user->ID, 'ani_birthday', true ) ),
							array( 'name' => 'Discord', 'value' => $link ? $link['name'] . ' (' . $link['id'] . ')' : '' ),
						),
					);
					foreach ( ani_timeline( $user->ID, 5000 ) as $row ) {
						$data[] = array(
							'group_id'    => 'ani-points',
							'group_label' => 'Точки',
							'item_id'     => "ani-points-$row->id",
							'data'        => array(
								array( 'name' => 'Дата', 'value' => get_date_from_gmt( $row->created ) ),
								array( 'name' => 'Точки', 'value' => $row->points ),
								array( 'name' => 'За', 'value' => ani_kind_text( $row->kind ) . ( $row->note ? ": $row->note" : '' ) ),
							),
						);
					}
				}
				return array( 'data' => $data, 'done' => true );
			},
		),
	)
);
add_filter(
	'wp_privacy_personal_data_erasers',
	static fn ( array $list ): array => $list + array(
		'aniphelia-club' => array(
			'eraser_friendly_name' => 'Клуб Aniphelia',
			'callback'             => static function ( string $email ): array {
				$user = get_user_by( 'email', $email );
				if ( $user ) {
					ani_forget( $user->ID );
				}
				return array( 'items_removed' => (bool) $user, 'items_retained' => false, 'messages' => array(), 'done' => true );
			},
		),
	)
);
