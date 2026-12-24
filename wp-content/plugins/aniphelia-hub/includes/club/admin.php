<?php
/**
 * "Клуб" in wp-admin: overview, switches and settings, ranks, members, offered designs, voting and the Discord setup.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

function ani_club_tabs(): array {
	return array(
		'overview' => 'Табло',
		'switch'   => 'Включване',
		'settings' => 'Точки',
		'ranks'    => 'Рангове',
		'members'  => 'Членове',
		'designs'  => 'Дизайни',
		'poll'     => 'Гласуване',
		'discord'  => 'Discord',
	);
}

function ani_club_url( string $tab, array $args = array() ): string {
	return add_query_arg( array( 'page' => 'ani-club', 'tab' => $tab ) + $args, admin_url( 'admin.php' ) );
}

add_action(
	'admin_menu',
	static function (): void {
		$waiting = ani_design_count( 'waiting' );
		$bubble  = $waiting ? " <span class=\"awaiting-mod\">$waiting</span>" : '';
		add_menu_page( 'Клуб Aniphelia', "Клуб$bubble", 'manage_woocommerce', 'ani-club', 'ani_club_page', 'dashicons-star-filled', 56 );
	}
);

function ani_club_page(): void {
	$tab = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tab = isset( ani_club_tabs()[ $tab ] ) ? $tab : 'overview';
	echo '<div class="wrap ani-club"><h1>Клуб Aniphelia</h1><nav class="nav-tab-wrapper">';
	foreach ( ani_club_tabs() as $id => $name ) {
		printf( '<a class="nav-tab%s" href="%s">%s</a>', $id === $tab ? ' nav-tab-active' : '', esc_url( ani_club_url( $id ) ), esc_html( $name ) );
	}
	echo '</nav><style>
		.ani-club .cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:18px 0}
		.ani-club .tile{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:14px}
		.ani-club .tile strong{display:block;font-size:24px;line-height:1.3}
		.ani-club table.widefat{margin:12px 0 24px}
		.ani-club .seg{display:inline-flex;flex-wrap:wrap;gap:4px 16px}
		.ani-club .box{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:4px 18px 16px;margin:16px 0;max-width:820px}
		.ani-club .scroll{overflow-x:auto}
		.ani-club .copy{display:block;width:100%;max-width:520px;font-family:monospace;margin:4px 0}
		.ani-club ol li{margin-bottom:12px}
		.ani-club .design{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start}
		@media(max-width:782px){.ani-club .nav-tab{margin:4px 4px 0 0;padding:8px 10px}}
	</style>';
	$said = get_transient( 'ani_said_' . get_current_user_id() );
	if ( is_array( $said ) ) {
		delete_transient( 'ani_said_' . get_current_user_id() );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', $said[0] ? 'success' : 'error', implode( '<br>', array_map( 'esc_html', $said[1] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	call_user_func( "ani_club_tab_$tab" );
	echo '</div>';
}

/**
 * Start of a form that comes back to ani_club_save().
 */
function ani_club_form( string $what, string $extra = '' ): void {
	printf( '<form method="post" action="%s"><input type="hidden" name="action" value="ani_club"><input type="hidden" name="what" value="%s">%s', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $what ), $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is built from escaped parts.
	wp_nonce_field( "ani_club_$what" );
}

add_action(
	'admin_post_ani_club',
	static function (): void {
		$what = ani_post( 'what' );
		check_admin_referer( "ani_club_$what" );
		if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( "ani_club_save_$what" ) ) {
			wp_die( 'Нямаш достъп до тази страница.', '', array( 'response' => 403 ) );
		}
		$said = call_user_func( "ani_club_save_$what" );
		set_transient( 'ani_said_' . get_current_user_id(), is_wp_error( $said ) ? array( false, $said->get_error_messages() ) : array( true, (array) $said ), 60 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : ani_club_url( 'overview' ) );
		exit;
	}
);

/**
 * Array field from the current form.
 */
function ani_post_list( string $key ): array {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- checked in the handler above; cleaned here.
	$list = $_POST[ $key ] ?? array();
	return is_array( $list ) ? map_deep( wp_unslash( $list ), 'sanitize_text_field' ) : array();
}

/* Overview */

function ani_club_tab_overview(): void {
	global $wpdb;
	$table = ani_points_table();
	// phpcs:disable WordPress.DB
	$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(points) FROM %i', $table ) );
	$month = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT DATE_FORMAT(created,'%%Y-%%m') AS month,
				SUM(IF(kind NOT IN ('spend','code','expire'), points, 0)) AS given,
				-SUM(IF(kind IN ('spend','code'), points, 0)) AS used,
				-SUM(IF(kind = 'expire', points, 0)) AS gone,
				COUNT(DISTINCT user_id) AS people
			FROM %i GROUP BY month ORDER BY month DESC LIMIT 12",
			$table
		)
	);
	$top   = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, SUM(points) AS points FROM %i WHERE kind NOT IN ('spend','code','expire') AND created >= %s GROUP BY user_id HAVING points > 0 ORDER BY points DESC LIMIT 10", $table, ani_now( -30 * DAY_IN_SECONDS ) ) );
	$linked = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = 'ani_discord_id'" );
	// phpcs:enable
	$tiles = array(
		'Точки у членовете'        => number_format( $total, 0, ',', ' ' ),
		'Струват, ако се използват' => ani_euro_text( ani_points_euro( max( 0, $total ) ) ),
		'Свързани с Discord'       => $linked,
		'Чакащи дизайни'           => ani_design_count( 'waiting' ),
	);
	echo '<div class="cards">';
	foreach ( $tiles as $name => $value ) {
		printf( '<div class="tile">%s<strong>%s</strong></div>', esc_html( $name ), esc_html( (string) $value ) );
	}
	echo '</div><h2>По месеци</h2><div class="scroll"><table class="widefat striped"><thead><tr><th>Месец</th><th>Дадени точки</th><th>Използвани</th><th>Цена на отстъпките</th><th>Изтекли</th><th>Активни хора</th></tr></thead><tbody>';
	foreach ( $month as $row ) {
		printf( '<tr><td>%s</td><td>%d</td><td>%d</td><td>%s</td><td>%d</td><td>%d</td></tr>', esc_html( $row->month ), (int) $row->given, (int) $row->used, esc_html( ani_euro_text( ani_points_euro( (int) $row->used ) ) ), (int) $row->gone, (int) $row->people );
	}
	echo $month ? '' : '<tr><td colspan="6">Още няма точки.</td></tr>';
	echo '</tbody></table></div><h2>Най-активни за 30 дни</h2><table class="widefat striped"><tbody>';
	foreach ( $top as $row ) {
		printf( '<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td></tr>', esc_url( ani_club_url( 'members', array( 'member' => $row->user_id ) ) ), esc_html( ani_nick( (int) $row->user_id ) ), esc_html( ani_rank( (int) $row->user_id )['name'] ), esc_html( ani_points_text( (int) $row->points ) ) );
	}
	echo $top ? '' : '<tr><td>Още няма никого.</td></tr>';
	echo '</tbody></table>';
}

/* Switches */

function ani_club_tab_switch(): void {
	echo '<p>„Само за екипа“ показва частта на администратори, мениджъри и модератори. Така можеш да я пробваш на живия сайт, без клиентите да я виждат.</p>';
	ani_club_form( 'switch' );
	echo '<table class="form-table"><tbody>';
	foreach ( ani_modules() as $id => list( $name, $text ) ) {
		printf( '<tr><th>%s</th><td><div class="seg">', esc_html( $name ) );
		foreach ( array( 'off' => 'Изключено', 'staff' => 'Само за екипа', 'on' => 'За всички' ) as $state => $label ) {
			printf( '<label><input type="radio" name="modules[%s]" value="%s"%s> %s</label>', esc_attr( $id ), esc_attr( $state ), checked( ani_module_state( $id ), $state, false ), esc_html( $label ) );
		}
		printf( '</div><p class="description">%s</p></td></tr>', esc_html( $text ) );
	}
	echo '</tbody></table>';
	submit_button( 'Запази' );
	echo '</form>';
}

function ani_club_save_switch(): array {
	$in   = ani_post_list( 'modules' );
	$save = array();
	foreach ( array_keys( ani_modules() ) as $id ) {
		$save[ $id ] = in_array( $in[ $id ] ?? '', array( 'staff', 'on' ), true ) ? $in[ $id ] : 'off';
	}
	$was = ani_module_state( 'forum' );
	update_option( 'ani_modules', $save );
	if ( 'off' === $was && 'off' !== $save['forum'] ) {
		ani_forum_boards();
	}
	$said = array( 'Запазено. Публичните страници се обновяват до 10 минути.' );
	if ( 'on' === $save['discord'] && ! ani_dc_ready( 'bot' ) ) {
		$said[] = 'Discord още няма всички ключове. Виж раздел Discord.';
	}
	if ( 'on' === $save['referral'] && 'off' === $save['points'] ) {
		$said[] = 'Поканите не дават нищо, докато точките са изключени.';
	}
	return $said;
}

/* Numbers */

function ani_club_tab_settings(): void {
	ani_club_form( 'settings' );
	foreach ( ani_club_fields() as list( $title, $note, $fields ) ) {
		printf( '<h2>%s</h2><p>%s</p><table class="form-table"><tbody>', esc_html( $title ), esc_html( $note ) );
		foreach ( $fields as $key => $field ) {
			$value = ani_opt( $key );
			$input = is_bool( $field[1] )
				? sprintf( '<input type="checkbox" id="o-%1$s" name="club[%1$s]" value="1"%2$s>', esc_attr( $key ), checked( $value, true, false ) )
				: sprintf( '<input type="number" id="o-%1$s" name="club[%1$s]" value="%2$s" min="%3$s" max="%4$s" step="%5$s" style="width:110px">', esc_attr( $key ), esc_attr( (string) $value ), esc_attr( (string) $field[3] ), esc_attr( (string) $field[4] ), in_array( $key, array( 'value', 'per_euro' ), true ) ? '0.1' : '1' );
			printf( '<tr><th><label for="o-%s">%s</label></th><td>%s<p class="description">%s</p></td></tr>', esc_attr( $key ), esc_html( $field[0] ), $input, esc_html( $field[2] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
	}
	submit_button( 'Запази' );
	echo '</form>';
}

function ani_club_save_settings(): string {
	$in   = ani_post_list( 'club' );
	$save = array();
	foreach ( ani_club_fields() as list( , , $fields ) ) {
		foreach ( $fields as $key => $field ) {
			if ( is_bool( $field[1] ) ) {
				$save[ $key ] = isset( $in[ $key ] );
				continue;
			}
			$number       = is_numeric( $in[ $key ] ?? null ) ? (float) $in[ $key ] : (float) ani_opt( $key );
			$number       = min( $field[4], max( $field[3], $number ) );
			$save[ $key ] = in_array( $key, array( 'value', 'per_euro' ), true ) ? round( $number, 2 ) : (int) $number;
		}
	}
	update_option( 'ani_club', $save );
	return 'Запазено. Новите числа важат за точките оттук нататък.';
}

/* Ranks */

function ani_club_tab_ranks(): void {
	echo '<p>Рангът зависи от всички събрани точки и не пада, когато се използват. За нов ранг попълни празния ред. За изтриване изпразни името.</p>';
	ani_club_form( 'ranks' );
	echo '<div class="scroll"><table class="widefat striped"><thead><tr><th>Име</th><th>От колко точки</th><th>Умножава точките от поръчки по</th><th>Безплатна доставка</th><th>Цвят</th></tr></thead><tbody>';
	foreach ( array_merge( ani_ranks(), array( array( 'id' => '', 'name' => '', 'min' => '', 'times' => 1, 'color' => '#8a93a6', 'ship' => false ) ) ) as $i => $rank ) {
		printf(
			'<tr><td><input type="hidden" name="ranks[%1$d][id]" value="%2$s"><input type="text" name="ranks[%1$d][name]" value="%3$s" maxlength="40" aria-label="Име"></td><td><input type="number" name="ranks[%1$d][min]" value="%4$s" min="0" style="width:110px" aria-label="Точки"></td><td><input type="number" name="ranks[%1$d][times]" value="%5$s" min="1" max="10" step="0.1" style="width:80px" aria-label="Множител"></td><td><input type="checkbox" name="ranks[%1$d][ship]" value="1"%6$s aria-label="Безплатна доставка"></td><td><input type="color" name="ranks[%1$d][color]" value="%7$s" aria-label="Цвят"></td></tr>',
			(int) $i,
			esc_attr( $rank['id'] ),
			esc_attr( $rank['name'] ),
			esc_attr( (string) $rank['min'] ),
			esc_attr( (string) $rank['times'] ),
			checked( $rank['ship'], true, false ),
			esc_attr( $rank['color'] )
		);
	}
	echo '</tbody></table></div><p><label>Ранен достъп до нови дрехи от <select name="early">';
	foreach ( ani_ranks() as $rank ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $rank['id'] ), selected( get_option( 'ani_early_rank', 'r3' ), $rank['id'], false ), esc_html( $rank['name'] ) );
	}
	echo '</select></label> <span class="description">Датата се избира при всяка дреха: „Ранен достъп до“.</span></p>';
	submit_button( 'Запази' );
	echo '</form>';
}

function ani_club_save_ranks(): string|WP_Error {
	$used = array_map( static fn ( array $r ): int => (int) substr( $r['id'], 1 ), ani_ranks() );
	$next = max( (int) get_option( 'ani_rank_next', 5 ), max( $used ) + 1 );
	$save = array();
	foreach ( ani_post_list( 'ranks' ) as $row ) {
		if ( ! is_array( $row ) || '' === trim( $row['name'] ?? '' ) ) {
			continue;
		}
		$color  = sanitize_hex_color( $row['color'] ?? '' );
		$save[] = array(
			'id'    => ani_rank_by_id( $row['id'] ?? '' ) ? $row['id'] : 'r' . $next++,
			'name'  => mb_substr( trim( $row['name'] ), 0, 40 ),
			'min'   => max( 0, (int) ( $row['min'] ?? 0 ) ),
			'times' => min( 10, max( 1, round( (float) ( $row['times'] ?? 1 ), 1 ) ) ),
			'color' => $color ? $color : '#8a93a6',
			'ship'  => isset( $row['ship'] ),
		);
	}
	if ( ! $save ) {
		return new WP_Error( 'ani_ranks', 'Трябва да има поне един ранг.' );
	}
	usort( $save, static fn ( array $a, array $b ): int => $a['min'] <=> $b['min'] );
	if ( count( array_unique( array_column( $save, 'min' ) ) ) < count( $save ) ) {
		return new WP_Error( 'ani_ranks', 'Два ранга не могат да започват от еднакъв брой точки.' );
	}
	$save[0]['min'] = 0;
	update_option( 'ani_ranks', $save );
	update_option( 'ani_rank_next', $next );
	update_option( 'ani_early_rank', ani_post( 'early' ) );
	return 'Запазено.' . ( ani_dc_state() ? ' Ако смени име или добави ранг, натисни „Подреди сървъра“ в раздел Discord и преименувай старата роля там.' : '' );
}

/* Members */

function ani_club_tab_members(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$id    = absint( $_GET['member'] ?? 0 );
	$query = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
	// phpcs:enable
	if ( $id && get_userdata( $id ) ) {
		ani_club_member( $id );
		return;
	}
	printf( '<form method="get"><input type="hidden" name="page" value="ani-club"><input type="hidden" name="tab" value="members"><p><input type="search" name="q" value="%s" placeholder="Име, имейл или прякор"> <button class="button">Търси</button></p></form>', esc_attr( $query ) );
	$args = array( 'number' => 50, 'orderby' => 'registered', 'order' => 'DESC' );
	$list = get_users( $query ? $args + array( 'search' => "*$query*" ) : $args );
	if ( $query ) {
		$list = array_merge( $list, get_users( $args + array( 'meta_key' => 'ani_nick_key', 'meta_value' => mb_strtolower( $query ), 'meta_compare' => 'LIKE' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	echo '<div class="scroll"><table class="widefat striped"><thead><tr><th>Прякор</th><th>Имейл</th><th>Ранг</th><th>Баланс</th><th>Discord</th></tr></thead><tbody>';
	foreach ( array_column( $list, null, 'ID' ) as $user ) {
		$link = ani_discord_of( $user->ID );
		printf( '<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%d</td><td>%s</td></tr>', esc_url( ani_club_url( 'members', array( 'member' => $user->ID ) ) ), esc_html( ani_nick( $user->ID ) ), esc_html( $user->user_email ), esc_html( ani_rank( $user->ID )['name'] ), (int) ani_balance( $user->ID ), esc_html( $link['name'] ?? '' ) );
	}
	echo '</tbody></table></div>';
}

function ani_club_member( int $id ): void {
	$user = get_userdata( $id );
	$link = ani_discord_of( $id );
	printf( '<h2>%s</h2><p>%s · %s%s</p>', esc_html( ani_nick( $id ) ), esc_html( $user->user_email ), esc_html( ani_rank( $id )['name'] ), esc_html( $link ? ' · Discord: ' . $link['name'] : '' ) );
	printf( '<div class="cards"><div class="tile">За ползване<strong>%d</strong></div><div class="tile">На изчакване<strong>%d</strong></div><div class="tile">Общо събрани<strong>%d</strong></div></div>', (int) ani_balance( $id ), (int) ani_waiting( $id ), (int) ani_lifetime( $id ) );
	foreach ( ani_member_buys( $id ) as $tax => $terms ) {
		printf( '<p><strong>%s:</strong> %s</p>', 'ani_anime' === $tax ? 'Купува аниме' : 'Купува дрехи', esc_html( $terms ? implode( ', ', array_map( static fn ( string $n, int $c ): string => "$n ($c)", array_keys( $terms ), $terms ) ) : 'още няма' ) );
	}
	echo '<div class="box"><h3>Добави или отнеми точки</h3>';
	ani_club_form( 'adjust', sprintf( '<input type="hidden" name="member" value="%d">', $id ) );
	echo '<p><input type="number" name="points" placeholder="Например 100 или -50" required min="-100000" max="100000"> <input type="text" name="note" placeholder="Причина (вижда я и клиентът)" required maxlength="150" class="regular-text"></p>';
	echo '<p><label><input type="checkbox" name="winner" value="1"> Дай значка „Победител“</label></p><p><button class="button button-primary">Запиши</button></p></form></div>';
	ani_club_form( 'ban', sprintf( '<input type="hidden" name="member" value="%d">', $id ) );
	printf( '<p><button class="button">%s</button></p></form>', get_user_meta( $id, 'ani_banned', true ) ? 'Позволи да пише във форума' : 'Спри писането във форума' );
	echo '<h3>История</h3><div class="scroll"><table class="widefat striped"><thead><tr><th>Кога</th><th>За какво</th><th>Точки</th><th>Готови от</th></tr></thead><tbody>';
	foreach ( ani_timeline( $id, 200 ) as $row ) {
		printf( '<tr><td>%s</td><td>%s</td><td>%+d</td><td>%s</td></tr>', esc_html( get_date_from_gmt( $row->created, 'd.m.Y H:i' ) ), esc_html( ani_kind_text( $row->kind ) . ( $row->note ? ": $row->note" : '' ) ), (int) $row->points, esc_html( get_date_from_gmt( $row->ready, 'd.m.Y' ) ) );
	}
	echo '</tbody></table></div>';
}

function ani_club_save_adjust(): string|WP_Error {
	$id     = (int) ani_post( 'member' );
	$points = (int) ani_post( 'points' );
	if ( ! get_userdata( $id ) || ! $points || '' === ani_post( 'note' ) ) {
		return new WP_Error( 'ani_adjust', 'Попълни точки и причина.' );
	}
	$done = ani_points_set( $id, 'adjust:' . wp_generate_uuid4(), 'adjust', max( -100000, min( 100000, $points ) ), array( 'note' => ani_post( 'note' ), 'staff' => get_current_user_id(), 'floor' => true ) );
	if ( is_wp_error( $done ) ) {
		return new WP_Error( 'ani_adjust', 'Членът няма толкова точки.' );
	}
	if ( ani_post( 'winner' ) ) {
		ani_give_badge( $id, 'winner' );
	}
	return 'Записано.';
}

function ani_club_save_ban(): string {
	$id = (int) ani_post( 'member' );
	if ( get_user_meta( $id, 'ani_banned', true ) ) {
		delete_user_meta( $id, 'ani_banned' );
		return 'Може да пише отново.';
	}
	update_user_meta( $id, 'ani_banned', 1 );
	return 'Вече не може да пише във форума. Старите публикации остават.';
}

/* Offered designs */

function ani_club_tab_designs(): void {
	echo '<p>Одобрявай само рисунки, които авторът има право да ни даде: без кадри от сериите, логота и чужди рисунки.</p>';
	foreach ( array( 'waiting' => 'Чакат решение', 'public' => 'В галерията' ) as $status => $title ) {
		$list = ani_designs( array( 'status' => $status ), 50 );
		printf( '<h2>%s (%d)</h2>', esc_html( $title ), count( $list ) );
		foreach ( $list as $design ) {
			printf( '<div class="box design"><img src="%s" width="160" alt="" style="background:#dcdcde;border-radius:4px;margin-top:14px"><div><h3>%s</h3><p><a href="%s">%s</a> · продадени: %d</p><p>', esc_url( ani_design_image( $design ) ), esc_html( $design->name ), esc_url( ani_club_url( 'members', array( 'member' => $design->user_id ) ) ), esc_html( ani_nick( (int) $design->user_id ) ), (int) $design->sold );
			foreach ( $design->data['areas'] as $area ) {
				printf( '<a class="button" href="%s" target="_blank">Оригинал: %s</a> ', esc_url( ani_art_url( $area['token'] ) ), esc_html( $area['name'] ) );
			}
			echo '</p>';
			ani_club_form( 'design', sprintf( '<input type="hidden" name="design" value="%d">', $design->id ) );
			echo '<p><input type="text" name="note" placeholder="Причина при отказ (вижда я авторът)" class="regular-text" maxlength="200"></p><p>';
			if ( 'waiting' === $status ) {
				echo '<button class="button button-primary" name="answer" value="yes">Одобри</button> ';
			}
			printf( '<button class="button" name="answer" value="no">%s</button></p></form></div></div>', 'waiting' === $status ? 'Откажи' : 'Свали от галерията' );
		}
	}
}

function ani_club_save_design(): string|WP_Error {
	$design = ani_design( (int) ani_post( 'design' ) );
	if ( ! $design || ! in_array( $design->status, array( 'waiting', 'public' ), true ) ) {
		return new WP_Error( 'ani_design', 'Този дизайн вече не чака решение.' );
	}
	$yes = 'yes' === ani_post( 'answer' );
	ani_design_decide( $design, $yes, ani_post( 'note' ) );
	return $yes ? 'Дизайнът е в галерията.' : 'Готово. Авторът вижда причината в профила си.';
}

/* Voting */

function ani_club_tab_poll(): void {
	$poll = (array) get_option( 'ani_poll', array() ) + array( 'question' => 'Кое аниме да добавим следващо?', 'options' => array(), 'rank' => 'r4', 'open' => false );
	ani_club_form( 'poll' );
	printf( '<table class="form-table"><tbody><tr><th><label for="p-q">Въпрос</label></th><td><input type="text" id="p-q" name="question" class="regular-text" value="%s" maxlength="150"></td></tr>', esc_attr( $poll['question'] ) );
	printf( '<tr><th><label for="p-o">Отговори</label></th><td><textarea id="p-o" name="options" rows="6" class="regular-text">%s</textarea><p class="description">По един на ред.</p></td></tr><tr><th><label for="p-r">Кой гласува</label></th><td><select id="p-r" name="rank">', esc_textarea( implode( "\n", $poll['options'] ) ) );
	foreach ( ani_ranks() as $rank ) {
		printf( '<option value="%s"%s>%s и нагоре</option>', esc_attr( $rank['id'] ), selected( $poll['rank'], $rank['id'], false ), esc_html( $rank['name'] ) );
	}
	printf( '</select></td></tr><tr><th>Състояние</th><td><label><input type="checkbox" name="open" value="1"%s> Отворено</label><br><label><input type="checkbox" name="fresh" value="1"> Ново гласуване (започва от нула)</label></td></tr></tbody></table>', checked( $poll['open'], true, false ) );
	submit_button( 'Запази' );
	echo '</form>';
	if ( $poll['options'] && isset( $poll['id'] ) ) {
		echo '<h2>Резултат</h2><table class="widefat striped"><tbody>';
		foreach ( ani_poll_votes( $poll ) as $i => $n ) {
			printf( '<tr><td>%s</td><td>%d</td></tr>', esc_html( $poll['options'][ $i ] ), (int) $n );
		}
		echo '</tbody></table>';
	}
}

function ani_club_save_poll(): string|WP_Error {
	$old     = (array) get_option( 'ani_poll', array() );
	$options = array_values( array_unique( array_filter( array_map( 'trim', explode( "\n", ani_post( 'options', true ) ) ) ) ) );
	if ( count( $options ) < 2 || '' === ani_post( 'question' ) ) {
		return new WP_Error( 'ani_poll', 'Нужни са въпрос и поне два отговора.' );
	}
	// Votes point to the place of an answer, so another list of answers has to start from zero.
	$fresh = ! isset( $old['id'] ) || ani_post( 'fresh' ) || $options !== ( $old['options'] ?? array() );
	update_option(
		'ani_poll',
		array(
			'id'       => $fresh ? time() : $old['id'],
			'question' => ani_post( 'question' ),
			'options'  => $options,
			'rank'     => ani_rank_by_id( ani_post( 'rank' ) ) ? ani_post( 'rank' ) : ani_ranks()[0]['id'],
			'open'     => (bool) ani_post( 'open' ),
		)
	);
	return $fresh ? 'Запазено. Гласуването започва от нула.' : 'Запазено.';
}

/* Discord */

function ani_club_tab_discord(): void {
	$state  = ani_dc_state();
	$app    = ani_dc( 'app_id' );
	$portal = 'https://discord.com/developers/applications' . ( $app ? "/$app" : '' );
	$copy   = static fn ( string $text ): string => sprintf( '<input type="text" class="copy" readonly value="%s" onfocus="this.select()">', esc_attr( $text ) );
	$link   = static fn ( string $url, string $text ): string => sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $url ), esc_html( $text ) );
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	echo '<div class="box"><h2>Настройка</h2><ol>';
	echo '<li>В приложението Discord направи нов сървър с име Aniphelia. В настройките на профила си включи „Режим за разработчици“ (Advanced, Developer Mode), задръж върху името на сървъра и избери „Copy Server ID“.</li>';
	echo '<li>Отвори ' . $link( 'https://discord.com/developers/applications', 'страницата за приложения на Discord' ) . ' и направи приложение с име Aniphelia. От „General Information“ копирай Application ID и Public Key.</li>';
	echo '<li>От „Bot“ натисни „Reset Token“ и копирай токена. На същата страница включи „Message Content Intent“, за да не се броят съобщения от по една дума. От „OAuth2“ копирай Client Secret и в „Redirects“ добави:' . $copy( ani_dc_redirect_uri() ) . '</li>';
	echo '<li>Попълни петте полета по-долу и запази.</li>';
	echo '<li>В „General Information“ попълни „Interactions Endpoint URL“ и запази там. Discord проверява адреса веднага:' . $copy( rest_url( 'aniphelia/v1/discord' ) ) . '</li>';
	if ( $app ) {
		$invite = add_query_arg( array( 'client_id' => $app, 'scope' => 'bot applications.commands', 'permissions' => ANI_DC_PERMISSIONS, 'guild_id' => ani_dc( 'guild_id' ) ), 'https://discord.com/oauth2/authorize' );
		echo '<li>' . $link( str_replace( ' ', '%20', $invite ), 'Покани бота в сървъра' ) . '.</li>';
	} else {
		echo '<li>Тук ще се появи връзка за покана на бота, след като запазиш ключовете.</li>';
	}
	echo '<li>Натисни „Подреди сървъра“. Това създава ролите, каналите и командите.</li></ol></div>';

	$fields = array(
		'guild_id'      => array( 'Server ID', false ),
		'app_id'        => array( 'Application ID', false ),
		'public_key'    => array( 'Public Key', false ),
		'client_secret' => array( 'Client Secret', true ),
		'bot_token'     => array( 'Bot Token', true ),
	);
	ani_club_form( 'discord' );
	echo '<table class="form-table"><tbody>';
	foreach ( $fields as $key => list( $name, $secret ) ) {
		$has = '' !== ani_dc( $key );
		printf(
			'<tr><th><label for="d-%1$s">%2$s</label></th><td><input type="%3$s" id="d-%1$s" name="discord[%1$s]" class="regular-text" value="%4$s" placeholder="%5$s" autocomplete="off"%6$s></td></tr>',
			esc_attr( $key ),
			esc_html( $name ),
			$secret ? 'password' : 'text',
			$secret ? '' : esc_attr( ani_dc( $key ) ),
			$secret && $has ? 'Записан. Попълни само за смяна.' : '',
			defined( 'ANI_DISCORD_' . strtoupper( $key ) ) ? ' disabled' : ''
		);
	}
	printf( '<tr><th>Съобщения</th><td><label><input type="checkbox" name="news" value="1"%s> Пращай нови дрехи, отново налични дрехи и одобрени дизайни в каналите</label><p class="description">Само когато Discord е включен за всички. Примерните продукти не се пращат.</p></td></tr></tbody></table>', checked( get_option( 'ani_discord_news', 'yes' ), 'yes', false ) );
	submit_button( 'Запази ключовете' );
	echo '</form>';

	if ( ani_dc_ready( 'bot' ) ) {
		ani_club_form( 'build' );
		echo '<p><button class="button button-primary">Подреди сървъра</button> <span class="description">Може да се натиска пак. Нищо не се изтрива.</span></p></form>';
	}
	if ( ! empty( $state['built'] ) ) {
		printf( '<p>Сървърът е подреден на %s. ', esc_html( wp_date( 'd.m.Y H:i', $state['built'] ) ) );
		echo empty( $state['content'] ) ? '„Message Content Intent“ е изключен, затова се брои всяко съобщение. ' : 'Много кратките съобщения не се броят. ';
		echo empty( $state['read'] ) ? 'Активността още не е четена.</p>' : 'Активността е четена последно на ' . esc_html( wp_date( 'd.m.Y H:i', $state['read'] ) ) . '.</p>';
	}
	// phpcs:enable
}

function ani_club_save_discord(): string|WP_Error {
	$in    = array_map( 'trim', array_filter( ani_post_list( 'discord' ), 'is_string' ) );
	$save  = (array) get_option( 'ani_discord', array() );
	$rules = array(
		'guild_id'      => array( '/^\d{15,21}$/', 'Server ID е число с около 18 цифри.' ),
		'app_id'        => array( '/^\d{15,21}$/', 'Application ID е число с около 18 цифри.' ),
		'public_key'    => array( '/^[a-f0-9]{64}$/i', 'Public Key е 64 знака (цифри и букви от a до f).' ),
		'client_secret' => array( '/^[\w\-]{20,80}$/', 'Client Secret не изглежда правилен.' ),
		'bot_token'     => array( '/^[\w\-]+\.[\w\-]+\.[\w\-]+$/', 'Bot Token не изглежда правилен. Той има две точки в средата.' ),
	);
	$error = new WP_Error();
	foreach ( $rules as $key => list( $rule, $text ) ) {
		$value = $in[ $key ] ?? '';
		if ( '' === $value ) {
			continue;
		}
		if ( preg_match( $rule, $value ) ) {
			$save[ $key ] = $value;
		} else {
			$error->add( $key, $text );
		}
	}
	if ( ( $save['guild_id'] ?? '' ) !== ani_dc( 'guild_id' ) ) {
		delete_option( 'ani_discord_state' );
	}
	update_option( 'ani_discord', $save, false );
	update_option( 'ani_discord_news', ani_post( 'news' ) ? 'yes' : 'no' );
	return $error->has_errors() ? $error : 'Ключовете са записани.';
}

function ani_club_save_build(): array|WP_Error {
	$done = ani_dc_build();
	if ( is_wp_error( $done ) ) {
		$code = $done->get_error_data()['status'] ?? 0;
		$help = array( 401 => 'Токенът на бота не е правилен.', 403 => 'Ботът няма нужните права. Покани го пак от стъпка 6.', 404 => 'Ботът не е в сървъра. Покани го от стъпка 6.', 429 => 'Discord иска малко почивка. Натисни пак след минута.' );
		return new WP_Error( 'ani_build', ( $help[ $code ] ?? 'Discord отговори с грешка.' ) . ' (' . $done->get_error_message() . ')' );
	}
	return $done;
}
