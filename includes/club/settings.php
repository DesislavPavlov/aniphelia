<?php
/**
 * The club (points, ranks, forum, Discord): switches and every number the owner can change.
 * Each part is off, visible to staff only, or on for everybody.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

const ANI_CLUB_DB = '1';

/**
 * Parts that can be switched separately: key => name, what it does.
 */
function ani_modules(): array {
	return array(
		'points'   => array( 'Точки и рангове', 'Точки за поръчки и активност, рангове, значки, класация и отстъпка при плащане. Без тази част никой не получава точки.' ),
		'discord'  => array( 'Discord', 'Вход и свързване с Discord, роли по ранг, команди, точки за активност и съобщения за нови дрехи.' ),
		'forum'    => array( 'Форум', 'Форумът на адрес /forum/ с раздел за всяко аниме.' ),
		'designs'  => array( 'Дизайни от клиенти', 'Запазване на дизайни от студиото, галерия на адрес /dizayni/ и награда за автора при продажба.' ),
		'reviews'  => array( 'Ревюта със снимка', 'Ревю под дрехата само от хора, които са я купили.' ),
		'referral' => array( 'Покани приятел', 'Лична връзка за покана и точки след първата поръчка на приятеля.' ),
		'poll'     => array( 'Гласуване', 'Гласуване за високите рангове, например за следващото аниме.' ),
	);
}

/**
 * All settings: section => title, note, fields. Field: label, default, note, min, max. A default of true or false makes a checkbox.
 */
function ani_club_fields(): array {
	return array(
		'spend'    => array(
			'Използване на точки',
			'Клиентът избира колко точки да използва при плащане.',
			array(
				'value'       => array( 'Стойност на 100 точки (€)', 5, 'При 1 точка за 1 € това е 5% обратно.', 0.1, 100 ),
				'step'        => array( 'Стъпка (точки)', 100, 'Точките се използват на толкова наведнъж.', 1, 10000 ),
				'cap'         => array( 'Най-голяма отстъпка (% от дрехите)', 30, 'Без доставката.', 1, 100 ),
				'need_order'  => array( 'Само след първа получена поръчка', true, 'Спира фалшиви профили, направени само заради подарените точки.' ),
				'combine'     => array( 'Може заедно с други кодове', false, '' ),
				'code_days'   => array( 'Валидност на код от Discord (дни)', 30, 'Неизползваните точки се връщат.', 1, 365 ),
				'expire'      => array( 'Точките изтичат след (месеци без активност)', 12, '0 = никога.', 0, 120 ),
				'expire_note' => array( 'Имейл преди изтичане (дни)', 30, 'Точките не изтичат, ако имейлът не е изпратен.', 7, 90 ),
			),
		),
		'earn'     => array(
			'Точки от магазина',
			'0 изключва наградата.',
			array(
				'per_euro'    => array( 'За всеки 1 € от поръчка', 1, 'Без доставката и след отстъпките.', 0, 100 ),
				'wait'        => array( 'Изчакване след получаване (дни)', 14, 'Срокът за връщане. Дотогава точките се виждат, но не се използват.', 0, 90 ),
				'signup'      => array( 'Нов профил', 50, 'Веднъж.', 0, 10000 ),
				'first_order' => array( 'Първа поръчка', 100, 'Веднъж.', 0, 10000 ),
				'review'      => array( 'Ревю със снимка', 30, 'Веднъж за дреха, след одобрение.', 0, 10000 ),
				'birthday'    => array( 'Рожден ден', 50, 'Веднъж в годината, само за хора с получена поръчка.', 0, 10000 ),
				'friend'      => array( 'Първа поръчка на поканен приятел', 150, '', 0, 10000 ),
				'friend_min'  => array( 'Най-малка поръчка на приятеля (€)', 30, '', 0, 1000 ),
				'friend_max'  => array( 'Най-много приятели на месец', 10, '', 0, 1000 ),
			),
		),
		'activity' => array(
			'Точки за активност',
			'',
			array(
				'age'            => array( 'Най-малка възраст на профила (дни)', 3, 'За точки от форума и Discord.', 0, 365 ),
				'topic'          => array( 'Нова тема във форума', 5, '', 0, 1000 ),
				'helpful'        => array( 'Полезен отговор', 2, 'Отбелязва го авторът на темата или модератор.', 0, 1000 ),
				'forum_day'      => array( 'Най-много от форума на ден', 30, '', 0, 10000 ),
				'message'        => array( 'Съобщение в Discord', 1, '', 0, 100 ),
				'message_gap'    => array( 'Време между две броени съобщения (минути)', 5, '', 1, 1440 ),
				'discord_day'    => array( 'Най-много от Discord на ден', 30, 'Без наградите от екипа.', 0, 10000 ),
				'discord_link'   => array( 'Свързване с Discord', 50, 'Веднъж за всеки Discord профил.', 0, 10000 ),
				'discord_age'    => array( 'Най-малка възраст на Discord профила (дни)', 30, 'За наградата при свързване.', 0, 3650 ),
				'award_max'      => array( 'Най-много точки с команда /награди', 500, '', 1, 100000 ),
				'hold_first'     => array( 'Първата публикация във форума чака одобрение', true, '' ),
			),
		),
		'creators' => array(
			'Дизайни и автори',
			'Авторът получава точки, когато друг купи негов одобрен дизайн.',
			array(
				'design'        => array( 'Запазен дизайн в студиото', 5, 'Веднъж за всяка картинка.', 0, 1000 ),
				'design_day'    => array( 'Най-много от запазени дизайни на ден', 20, '', 0, 10000 ),
				'creator'       => array( 'За продадена дреха с дизайна', 20, 'Идват след срока за връщане и се отнемат при върната дреха.', 0, 10000 ),
				'creator_order' => array( 'Най-много броени дрехи в една поръчка', 5, '', 1, 100 ),
				'creator_month' => array( 'Най-много точки за автор на месец', 1000, '', 0, 100000 ),
				'design_keep'   => array( 'Най-много запазени дизайни на човек', 50, '', 1, 1000 ),
			),
		),
	);
}

function ani_opt( string $key ): int|float|bool {
	static $defaults = null;
	if ( null === $defaults ) {
		$defaults = array_map( static fn ( array $f ) => $f[1], array_merge( ...array_values( array_column( ani_club_fields(), 2 ) ) ) );
	}
	$saved = (array) get_option( 'ani_club', array() );
	return $saved[ $key ] ?? $defaults[ $key ];
}

/**
 * State of a part: off, staff or on.
 */
function ani_module_state( string $module ): string {
	$state = ( (array) get_option( 'ani_modules', array() ) )[ $module ] ?? 'off';
	return in_array( $state, array( 'staff', 'on' ), true ) ? $state : 'off';
}

/**
 * Whether a part works for this person. Without an id: for the current visitor.
 */
function ani_live( string $module, ?int $user_id = null ): bool {
	$state = ani_module_state( $module );
	return 'on' === $state || ( 'staff' === $state && user_can( $user_id ?? get_current_user_id(), 'ani_moderate' ) );
}

/**
 * Ranks from lowest to highest. The id never changes, so names and limits can.
 */
function ani_ranks(): array {
	$ranks = get_option( 'ani_ranks' );
	if ( ! is_array( $ranks ) || ! $ranks ) {
		$ranks = array(
			array( 'id' => 'r1', 'name' => 'Ранг E', 'min' => 0, 'times' => 1, 'color' => '#8a93a6', 'ship' => false ),
			array( 'id' => 'r2', 'name' => 'Ранг C', 'min' => 500, 'times' => 1.2, 'color' => '#62dde7', 'ship' => false ),
			array( 'id' => 'r3', 'name' => 'Ранг A', 'min' => 1500, 'times' => 1.5, 'color' => '#ff6fb0', 'ship' => false ),
			array( 'id' => 'r4', 'name' => 'Ранг S', 'min' => 4000, 'times' => 2, 'color' => '#f3c46b', 'ship' => true ),
		);
	}
	return $ranks;
}

/**
 * Rank for a number of points collected in total.
 */
function ani_rank_for( int $lifetime ): array {
	$ranks = ani_ranks();
	$found = $ranks[0];
	foreach ( $ranks as $rank ) {
		if ( $lifetime >= $rank['min'] ) {
			$found = $rank;
		}
	}
	return $found;
}

function ani_rank_by_id( string $id ): ?array {
	return array_column( ani_ranks(), null, 'id' )[ $id ] ?? null;
}

/**
 * 1 точка, 5 точки.
 */
function ani_points_text( int $n ): string {
	return number_format( $n, 0, ',', ' ' ) . ( 1 === abs( $n ) ? ' точка' : ' точки' );
}

function ani_points_euro( int $points ): float {
	return round( $points * ani_opt( 'value' ) / 100, 2 );
}

/**
 * "5 €" as plain text.
 */
function ani_euro_text( float $sum ): string {
	return html_entity_decode( wp_strip_all_tags( wc_price( $sum, array( 'decimals' => floor( $sum ) === $sum ? 0 : 2 ) ) ), ENT_QUOTES, 'UTF-8' );
}

// Tables, the moderator role and addresses. Runs once for each version of the plugin's data.
add_action(
	'init',
	static function (): void {
		if ( get_option( 'ani_club_db' ) === ANI_CLUB_DB ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}ani_points (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				ref varchar(80) NOT NULL,
				kind varchar(20) NOT NULL,
				points int NOT NULL,
				note varchar(200) NOT NULL DEFAULT '',
				staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				ready datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY user_ready (user_id,ready),
				KEY ref (ref),
				KEY kind_created (kind,created)
			) $charset;
			CREATE TABLE {$wpdb->prefix}ani_designs (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				product_id bigint(20) unsigned NOT NULL,
				color varchar(60) NOT NULL DEFAULT '',
				name varchar(80) NOT NULL DEFAULT '',
				design longtext NOT NULL,
				status varchar(10) NOT NULL DEFAULT 'saved',
				note varchar(200) NOT NULL DEFAULT '',
				sold int unsigned NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				published datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY user_id (user_id),
				KEY status (status,published)
			) $charset;"
		);
		remove_role( 'ani_moderator' );
		add_role( 'ani_moderator', 'Модератор', array( 'read' => true, 'ani_moderate' => true, 'moderate_comments' => true, 'edit_posts' => true ) );
		foreach ( array( 'administrator', 'shop_manager' ) as $name ) {
			get_role( $name )?->add_cap( 'ani_moderate' );
		}
		ani_forum_boards();
		flush_rewrite_rules( false );
		update_option( 'ani_club_db', ANI_CLUB_DB );
	},
	99
);

/**
 * Forms on the site send ani_do=name. Every form checks its own nonce here, then goes back to where it came from.
 */
add_action(
	'template_redirect',
	static function (): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
		$do = sanitize_key( wp_unslash( $_POST['ani_do'] ?? '' ) );
		if ( ! $do || ! has_action( "ani_do_$do" ) ) {
			return;
		}
		// wp_get_referer() is empty when a page sends a form to itself, as these do.
		$back = wp_validate_redirect( (string) wp_get_raw_referer(), home_url( '/' ) );
		if ( ! is_user_logged_in() ) {
			wc_add_notice( 'Първо влез в профила си.', 'error' );
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
		if ( ! wp_verify_nonce( sanitize_key( $_POST['_anonce'] ?? '' ), "ani_$do" ) ) {
			wc_add_notice( 'Страницата е стояла отворена твърде дълго. Опитай пак.', 'error' );
		} else {
			/**
			 * Handles the form. A returned address is where the visitor goes next.
			 */
			$to   = apply_filters( "ani_do_$do", null, get_current_user_id() );
			$back = is_string( $to ) ? $to : $back;
		}
		wp_safe_redirect( $back, 303 );
		exit;
	},
	5
);

/**
 * Hidden fields for a form with ani_do.
 */
function ani_form_fields( string $do ): string {
	return sprintf( '<input type="hidden" name="ani_do" value="%s">', esc_attr( $do ) ) . wp_nonce_field( "ani_$do", '_anonce', true, false );
}

/**
 * Bulgarian text in Latin letters, for addresses like the rest of the shop.
 */
function ani_latin( string $text ): string {
	$from = array( 'щ', 'ш', 'ч', 'ц', 'ю', 'я', 'ж', 'а', 'б', 'в', 'г', 'д', 'е', 'з', 'и', 'й', 'к', 'л', 'м', 'н', 'о', 'п', 'р', 'с', 'т', 'у', 'ф', 'х', 'ъ', 'ь' );
	$to   = array( 'sht', 'sh', 'ch', 'ts', 'yu', 'ya', 'zh', 'a', 'b', 'v', 'g', 'd', 'e', 'z', 'i', 'y', 'k', 'l', 'm', 'n', 'o', 'p', 'r', 's', 't', 'u', 'f', 'h', 'a', 'y' );
	return str_replace( $from, $to, mb_strtolower( $text ) );
}

/**
 * Text field from the current form.
 */
function ani_post( string $key, bool $lines = false ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- the nonce is checked before any handler runs.
	$value = $_POST[ $key ] ?? '';
	$value = is_string( $value ) ? wp_unslash( $value ) : '';
	return trim( $lines ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ) );
}

/**
 * Mail in the shop's look. Returns whether the server took it.
 */
function ani_mail( int $user_id, string $subject, string $html ): bool {
	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return false;
	}
	$mailer = WC()->mailer();
	return (bool) $mailer->send( $user->user_email, $subject, $mailer->wrap_message( $subject, $html ) );
}
