<?php
/**
 * The bot's side of Discord: commands, points for activity, news, and building the server.
 *
 * Commands arrive as signed web requests, so nothing has to run all the time. Activity is read every ten minutes with
 * the ordinary "messages after this one" call. Only who wrote and when is used, and no message text is stored.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/** View channels, send messages, embed links, read history, create invite, manage channels, manage roles. */
const ANI_DC_PERMISSIONS = ( 1 << 10 ) | ( 1 << 11 ) | ( 1 << 14 ) | ( 1 << 16 ) | 1 | ( 1 << 4 ) | ( 1 << 28 );

/* Commands */

function ani_dc_commands(): array {
	$user = static fn ( string $text, bool $need ): array => array( 'type' => 6, 'name' => 'член', 'description' => $text, 'required' => $need );
	return array(
		array( 'name' => 'точки', 'description' => 'Твоите точки и ранг. Виждаш ги само ти.' ),
		array( 'name' => 'профил', 'description' => 'Ранг и значки', 'options' => array( $user( 'Чий профил. Празно = твоят.', false ) ) ),
		array( 'name' => 'класация', 'description' => 'Най-активните фенове този месец' ),
		array(
			'name'        => 'код',
			'description' => 'Превърни точки в личен код за отстъпка',
			'options'     => array( array( 'type' => 4, 'name' => 'точки', 'description' => 'Колко точки да използваш', 'required' => true, 'min_value' => (int) ani_opt( 'step' ) ) ),
		),
		array( 'name' => 'свържи', 'description' => 'Свържи Discord с профила си в Aniphelia' ),
		array(
			'name'                       => 'награди',
			'description'                => 'За екипа: дай точки за събитие или конкурс',
			'default_member_permissions' => (string) ( 1 << 5 ),
			'options'                    => array(
				$user( 'Кой получава точките', true ),
				array( 'type' => 4, 'name' => 'точки', 'description' => 'Колко', 'required' => true, 'min_value' => 1, 'max_value' => (int) ani_opt( 'award_max' ) ),
				array( 'type' => 3, 'name' => 'причина', 'description' => 'Например: победител в конкурса за рисунка', 'required' => true, 'max_length' => 120 ),
				array( 'type' => 5, 'name' => 'победител', 'description' => 'Дай и значка „Победител“' ),
			),
		),
	);
}

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'aniphelia/v1',
			'/discord',
			array(
				'methods'             => 'POST',
				// Discord signs every request with a key that only it has.
				'permission_callback' => static function ( WP_REST_Request $request ): bool|WP_Error {
					$sign = (string) $request->get_header( 'x_signature_ed25519' );
					$time = (string) $request->get_header( 'x_signature_timestamp' );
					$key  = ani_dc( 'public_key' );
					$ok   = preg_match( '/^[a-f0-9]{128}$/i', $sign ) && preg_match( '/^[a-f0-9]{64}$/i', $key ) && ctype_digit( $time )
						&& abs( time() - (int) $time ) < 300
						&& sodium_crypto_sign_verify_detached( hex2bin( $sign ), $time . $request->get_body(), hex2bin( $key ) );
					return $ok ? true : new WP_Error( 'ani_sign', 'invalid request signature', array( 'status' => 401 ) );
				},
				'callback'            => static function ( WP_REST_Request $request ): array {
					$in = json_decode( $request->get_body(), true );
					return 1 === ( $in['type'] ?? 0 ) ? array( 'type' => 1 ) : array( 'type' => 4, 'data' => ani_dc_reply( (array) $in ) + array( 'allowed_mentions' => array( 'parse' => array() ) ) );
				},
			)
		);
	}
);

/**
 * Text with an optional button. Private answers are seen only by the person who asked.
 */
function ani_dc_message( string $text, bool $private = true, string $button = '', string $url = '' ): array {
	$out = array( 'content' => $text );
	if ( $private ) {
		$out['flags'] = 64;
	}
	if ( $button ) {
		$out['components'] = array( array( 'type' => 1, 'components' => array( array( 'type' => 2, 'style' => 5, 'label' => $button, 'url' => $url ) ) ) );
	}
	return $out;
}

/**
 * Makes a name safe to put in a Discord message.
 */
function ani_dc_escape( string $text ): string {
	return (string) preg_replace( '/([\\\\*_~`|>\[\]()#@<:])/u', '\\\\$1', $text );
}

/**
 * Answer to a command.
 */
function ani_dc_reply( array $in ): array {
	$who     = (string) ( $in['member']['user']['id'] ?? '' );
	$user_id = ani_user_of_discord( $who );
	$options = array_column( $in['data']['options'] ?? array(), 'value', 'name' );
	$command = (string) ( $in['data']['name'] ?? '' );
	if ( 2 !== ( $in['type'] ?? 0 ) || ! $who || ani_dc( 'guild_id' ) !== (string) ( $in['guild_id'] ?? '' ) ) {
		return ani_dc_message( 'Командите работят само в сървъра на Aniphelia.' );
	}
	$state = ani_module_state( 'discord' );
	if ( 'off' === $state || ( 'staff' === $state && ! ani_live( 'discord', $user_id ) && 'свържи' !== $command ) ) {
		return ani_dc_message( 'Още подготвяме клуба. Скоро!' );
	}
	$link = static fn ( string $text ): array => ani_dc_message( $text, true, 'Свържи профила си', wc_get_account_endpoint_url( 'klub' ) );
	if ( 'свържи' === $command ) {
		return $user_id ? ani_dc_message( 'Вече си свързан като **' . ani_dc_escape( ani_nick( $user_id ) ) . '**.', true, 'Отвори профила', wc_get_account_endpoint_url( 'klub' ) ) : $link( 'Влез в магазина и натисни „Свържи Discord“. Точките и рангът ти ще са общи.' );
	}
	if ( 'награди' === $command ) {
		return ani_dc_award( $in, $who, $options );
	}
	if ( ! ani_live( 'points', $user_id ) && 'on' !== ani_module_state( 'points' ) ) {
		return ani_dc_message( 'Точките още не са пуснати.' );
	}
	if ( 'класация' === $command ) {
		$lines = array();
		foreach ( ani_leaders( 'month', 10 ) as $i => $row ) {
			$lines[] = sprintf( '**%d.** %s · %s', $i + 1, ani_dc_escape( ani_nick( (int) $row->user_id ) ), ani_points_text( (int) $row->points ) );
		}
		return ani_dc_message( "**Класация за месеца**\n" . ( $lines ? implode( "\n", $lines ) : 'Още няма никого. Включи се от профила си.' ), false, 'Цялата класация', home_url( '/klasatsiya/' ) );
	}
	if ( 'профил' === $command && isset( $options['член'] ) && (string) $options['член'] !== $who ) {
		$other = ani_user_of_discord( (string) $options['член'] );
		return $other && ani_is_public( $other ) ? ani_dc_profile( $other ) : ani_dc_message( 'Този профил не е свързан или не е публичен.' );
	}
	if ( ! $user_id ) {
		return $link( 'Discord профилът ти още не е свързан с магазина.' );
	}
	if ( 'профил' === $command ) {
		return ani_dc_profile( $user_id );
	}
	if ( 'код' === $command ) {
		$points = (int) ( $options['точки'] ?? 0 );
		$code   = ani_points_code( $user_id, $points );
		return is_wp_error( $code ) ? ani_dc_message( $code->get_error_message() ) : ani_dc_message( sprintf( "Твоят код за **%s** отстъпка: `%s`\nВажи %d дни, само в твоя профил и за поръчка с дрехи поне за %s.", ani_euro_text( ani_points_euro( $points ) ), $code, ani_opt( 'code_days' ), ani_euro_text( round( ani_points_euro( $points ) * 100 / ani_opt( 'cap' ), 2 ) ) ), true, 'Към магазина', wc_get_page_permalink( 'shop' ) );
	}
	$waiting = ani_waiting( $user_id );
	$next    = ani_next_rank( $user_id );
	return ani_dc_message(
		'**' . ani_points_text( ani_balance( $user_id ) ) . '** за ползване' . ( $waiting > 0 ? ' и ' . ani_points_text( $waiting ) . ' на изчакване' : '' ) . "\n" . ani_dc_escape( ani_rank( $user_id )['name'] )
		. ( $next ? ' · още ' . ani_points_text( $next['min'] - ani_lifetime( $user_id ) ) . ' до ' . ani_dc_escape( $next['name'] ) : '' ),
		true,
		'История на точките',
		wc_get_account_endpoint_url( 'klub' )
	);
}

function ani_dc_profile( int $user_id ): array {
	$badges = array_map( static fn ( string $b ): string => ani_badges()[ $b ][0], ani_member_badges( $user_id ) );
	$text   = '**' . ani_dc_escape( ani_nick( $user_id ) ) . "**\n" . ani_dc_escape( ani_rank( $user_id )['name'] ) . ' · ' . ani_points_text( ani_lifetime( $user_id ) ) . ' общо' . ( $badges ? "\nЗначки: " . implode( ', ', $badges ) : '' );
	return ani_is_public( $user_id ) ? ani_dc_message( $text, false, 'Виж профила', ani_member_url( $user_id ) ) : ani_dc_message( $text );
}

/**
 * /награди: only for people who manage the server. Discord hides it from the rest, and it is checked here again.
 */
function ani_dc_award( array $in, string $who, array $options ): array {
	$can    = (int) ( $in['member']['permissions'] ?? 0 );
	$to     = ani_user_of_discord( (string) ( $options['член'] ?? '' ) );
	$points = (int) ( $options['точки'] ?? 0 );
	if ( ! ( $can & ( 1 << 5 | 1 << 3 ) ) ) {
		return ani_dc_message( 'Тази команда е само за екипа.' );
	}
	if ( (string) ( $options['член'] ?? '' ) === $who ) {
		return ani_dc_message( 'Не можеш да награждаваш себе си.' );
	}
	if ( ! $to ) {
		return ani_dc_message( 'Този човек още не е свързал профила си. Нека първо използва /свържи.' );
	}
	if ( $points < 1 || $points > ani_opt( 'award_max' ) ) {
		return ani_dc_message( sprintf( 'Най-много %d точки наведнъж.', ani_opt( 'award_max' ) ) );
	}
	$name = (string) ( $in['member']['user']['global_name'] ?? $in['member']['user']['username'] ?? $who );
	// The id of the command makes a repeated delivery harmless.
	$done = ani_award( $to, 'award:' . sanitize_key( (string) ( $in['id'] ?? wp_generate_uuid4() ) ), 'award', $points, array( 'note' => sanitize_text_field( (string) ( $options['причина'] ?? '' ) ) . " (от $name в Discord)", 'staff' => ani_user_of_discord( $who ) ) );
	if ( ! $done ) {
		return ani_dc_message( 'Точките не са пуснати за този човек.' );
	}
	if ( ! empty( $options['победител'] ) ) {
		ani_give_badge( $to, 'winner' );
	}
	return ani_dc_message( '**' . ani_dc_escape( ani_nick( $to ) ) . '** получава ' . ani_points_text( $done ) . ': ' . ani_dc_escape( (string) ( $options['причина'] ?? '' ) ), false );
}

/**
 * The rank after the current one.
 */
function ani_next_rank( int $user_id ): ?array {
	$have = ani_lifetime( $user_id );
	foreach ( ani_ranks() as $rank ) {
		if ( $rank['min'] > $have ) {
			return $rank;
		}
	}
	return null;
}

/* Building the server */

/**
 * Channels: key => name, topic, group, only the team writes, activity counts.
 */
function ani_dc_channels(): array {
	$out = array(
		'news'    => array( 'новини', 'Всичко ново около Aniphelia', 'Aniphelia', true, false ),
		'drops'   => array( 'дропове', 'Нови дрехи и отново налични', 'Aniphelia', true, false ),
		'show'    => array( 'покажи-се', 'Снимки с твоите дрехи от Aniphelia', 'Aniphelia', false, true ),
		'designs' => array( 'дизайни-от-студиото', 'Одобрените дизайни от фенове', 'Aniphelia', false, true ),
		'help'    => array( 'помощ-с-поръчка', 'Въпроси за поръчки. Не пиши адрес и телефон тук.', 'Aniphelia', false, false ),
	);
	foreach ( get_terms( array( 'taxonomy' => 'ani_anime', 'hide_empty' => false, 'orderby' => 'term_id' ) ) as $term ) {
		$out[ "anime_$term->term_id" ] = array( $term->slug, "Всичко за $term->name", 'Аниме', false, true );
	}
	$out['chat'] = array( 'оф-топик', 'За всичко останало', 'Аниме', false, true );
	return $out;
}

/**
 * Creates what is missing on the server: roles, channels and commands. What exists, by saved id or by name, is reused.
 * Nothing is ever deleted or renamed.
 *
 * @return array|WP_Error Lines that say what was done.
 */
function ani_dc_build(): array|WP_Error {
	$guild = '/guilds/' . ani_dc( 'guild_id' );
	$state = ani_dc_state();
	$done  = array( 'roles' => 0, 'channels' => 0 );

	$app = ani_dc_api( 'GET', '/applications/@me' );
	$bot = is_wp_error( $app ) ? $app : ani_dc_api( 'GET', '/users/@me' );
	$all = is_wp_error( $bot ) ? $bot : ani_dc_api( 'GET', "$guild/roles" );
	$old = is_wp_error( $all ) ? $all : ani_dc_api( 'GET', "$guild/channels" );
	if ( is_wp_error( $old ) ) {
		return $old;
	}
	if ( (string) $app['id'] !== ani_dc( 'app_id' ) ) {
		return new WP_Error( 'ani_app', 'Токенът на бота е от друго приложение, а не от това с този Application ID.' );
	}

	$want = array( 'customer' => array( 'Клиент', '#b8ff2e' ) );
	foreach ( ani_ranks() as $rank ) {
		$want[ $rank['id'] ] = array( $rank['name'], $rank['color'] );
	}
	$ids   = array_column( $all, 'id' );
	$names = array_column( $all, 'id', 'name' );
	$roles = array();
	foreach ( $want as $key => list( $name, $color ) ) {
		$saved = $state['roles'][ $key ] ?? '';
		$id    = in_array( $saved, $ids, true ) ? $saved : ( $names[ $name ] ?? '' );
		if ( ! $id ) {
			$new = ani_dc_api( 'POST', "$guild/roles", array( 'name' => $name, 'permissions' => '0', 'colors' => array( 'primary_color' => hexdec( ltrim( $color, '#' ) ) ), 'hoist' => 'customer' !== $key ) );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$id = $new['id'];
			++$done['roles'];
		}
		$roles[ $key ] = (string) $id;
		// Saved after each step, so that a second try goes on from here.
		ani_dc_state( array( 'roles' => $roles + ( $state['roles'] ?? array() ) ) );
	}
	ani_dc_state( array( 'roles' => $roles ) );

	$ids      = array_column( $old, 'id' );
	$groups   = array_column( array_filter( $old, static fn ( array $c ): bool => 4 === $c['type'] ), 'id', 'name' );
	$texts    = array_column( array_filter( $old, static fn ( array $c ): bool => in_array( $c['type'], array( 0, 5 ), true ) ), 'id', 'name' );
	$channels = array();
	foreach ( ani_dc_channels() as $key => list( $name, $topic, $group, $quiet ) ) {
		$saved = $state['channels'][ $key ] ?? '';
		$id    = in_array( $saved, $ids, true ) ? $saved : ( $texts[ $name ] ?? '' );
		if ( ! $id ) {
			if ( ! isset( $groups[ $group ] ) ) {
				$new = ani_dc_api( 'POST', "$guild/channels", array( 'name' => $group, 'type' => 4 ) );
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				$groups[ $group ] = $new['id'];
			}
			$body = array( 'name' => $name, 'type' => 0, 'topic' => $topic, 'parent_id' => $groups[ $group ] );
			if ( $quiet ) {
				$send                          = (string) ( 1 << 11 );
				$body['permission_overwrites'] = array(
					array( 'id' => $bot['id'], 'type' => 1, 'allow' => $send, 'deny' => '0' ),
					array( 'id' => ani_dc( 'guild_id' ), 'type' => 0, 'allow' => '0', 'deny' => $send ),
				);
			}
			$new = ani_dc_api( 'POST', "$guild/channels", $body );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$id = $new['id'];
			++$done['channels'];
		}
		$channels[ $key ] = (string) $id;
		ani_dc_state( array( 'channels' => $channels + ( $state['channels'] ?? array() ) ) );
	}
	ani_dc_state( array( 'channels' => $channels ) );

	$set = ani_dc_api( 'PUT', '/applications/' . ani_dc( 'app_id' ) . $guild . '/commands', ani_dc_commands() );
	if ( is_wp_error( $set ) ) {
		return $set;
	}
	$intent = (bool) ( (int) ( $app['flags'] ?? 0 ) & ( 1 << 18 | 1 << 19 ) );
	ani_dc_state( array( 'built' => time(), 'content' => $intent, 'bot' => (string) $bot['id'] ) );
	foreach ( get_users( array( 'meta_key' => 'ani_discord_id', 'fields' => 'ID' ) ) as $user_id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		ani_discord_queue( (int) $user_id );
	}
	return array(
		sprintf( 'Създадени роли: %d, канали: %d. Командите са обновени.', $done['roles'], $done['channels'] ),
		'Интеракции: ' . ( ! empty( $app['interactions_endpoint_url'] ) ? 'адресът е записан.' : 'адресът още не е записан в Discord (стъпка 5).' ),
	);
}

/* Background work */

function ani_dc_retry( string $hook, array $args, Throwable $error ): void {
	$tries = (int) ( $args[1] ?? 0 );
	if ( $tries < 4 ) {
		as_schedule_single_action( time() + 60 * ( 3 ** $tries ), $hook, array( $args[0], $tries + 1 ), 'aniphelia' );
	} else {
		wc_get_logger()->error( "$hook: " . $error->getMessage(), array( 'source' => 'aniphelia-discord' ) );
	}
}
add_action(
	'ani_discord_sync',
	static function ( int $user_id, int $tries = 0 ): void {
		$link = ani_discord_of( $user_id );
		if ( ! $link || ! ani_dc_ready( 'bot' ) || ! ani_live( 'discord', $user_id ) ) {
			return;
		}
		$want = ani_live( 'points', $user_id ) ? array( ani_rank( $user_id )['id'] ) : array();
		if ( ani_has_order( $user_id ) ) {
			$want[] = 'customer';
		}
		try {
			ani_discord_sync( $link['id'], $want );
		} catch ( Exception $e ) {
			ani_dc_retry( 'ani_discord_sync', array( $user_id, $tries ), $e );
		}
	},
	10,
	2
);
add_action(
	'ani_discord_clear',
	static function ( string $discord_id, int $tries = 0 ): void {
		if ( ! ani_dc_ready( 'bot' ) || ani_user_of_discord( $discord_id ) ) {
			return;
		}
		try {
			ani_discord_sync( $discord_id, array() );
		} catch ( Exception $e ) {
			ani_dc_retry( 'ani_discord_clear', array( $discord_id, $tries ), $e );
		}
	},
	10,
	2
);

/**
 * Reads new messages and gives points: one message counts, then a pause, up to the daily limit.
 */
function ani_dc_activity(): void {
	if ( 'off' === ani_module_state( 'discord' ) || 'off' === ani_module_state( 'points' ) || ! ani_dc_ready( 'bot' ) || ani_opt( 'message' ) < 1 ) {
		return;
	}
	$state = ani_dc_state();
	$last  = $state['last'] ?? array();
	$who   = array();
	foreach ( ani_dc_channels() as $key => $channel ) {
		$id = $state['channels'][ $key ] ?? '';
		if ( ! $channel[4] || ! $id ) {
			continue;
		}
		// The first time, only what is written from now on.
		$after = $last[ $id ] ?? ani_snowflake( time() );
		for ( $page = 0; $page < 5; $page++ ) {
			$list = ani_dc_api( 'GET', "/channels/$id/messages?limit=100&after=$after" );
			if ( is_wp_error( $list ) || ! $list ) {
				break;
			}
			foreach ( $list as $m ) {
				$after = (int) $m['id'] > (int) $after ? $m['id'] : $after;
				$plain = in_array( $m['type'] ?? 0, array( 0, 19 ), true ) && empty( $m['author']['bot'] ) && empty( $m['webhook_id'] );
				// With the message content setting on, a lone "ок" does not count.
				$short = ! empty( $state['content'] ) && mb_strlen( trim( (string) ( $m['content'] ?? '' ) ) ) < 5 && empty( $m['attachments'] );
				if ( $plain && ! $short ) {
					$who[ (string) $m['author']['id'] ][] = ani_snowflake_time( $m['id'] );
				}
			}
			if ( count( $list ) < 100 ) {
				break;
			}
		}
		$last[ $id ] = $after;
	}
	ani_dc_state( array( 'last' => $last, 'read' => time() ) );

	foreach ( $who as $discord_id => $times ) {
		$user_id = ani_user_of_discord( (string) $discord_id );
		if ( ! $user_id || ! ani_live( 'discord', $user_id ) || ! ani_live( 'points', $user_id ) || ! ani_old_enough( $user_id ) ) {
			continue;
		}
		sort( $times );
		$prev  = (int) get_user_meta( $user_id, 'ani_discord_last', true );
		$count = 0;
		foreach ( $times as $time ) {
			if ( $time - $prev >= ani_opt( 'message_gap' ) * MINUTE_IN_SECONDS ) {
				$prev = $time;
				++$count;
			}
		}
		if ( $count ) {
			update_user_meta( $user_id, 'ani_discord_last', $prev );
			$ref  = 'message:' . current_time( 'Y-m-d' );
			$goal = min( (int) ani_opt( 'discord_day' ), ani_points_of( $user_id, $ref ) + $count * (int) ani_opt( 'message' ) );
			ani_award( $user_id, $ref, 'message', $goal );
		}
	}
}

/* News: new garments, garments back in stock, approved designs */

/**
 * Sends a card to a channel, soon and in the background. Only when Discord is on for everybody.
 */
function ani_dc_post( string $channel, string $title, string $text, string $url, string $image = '' ): void {
	if ( 'on' === ani_module_state( 'discord' ) && ani_dc_ready( 'bot' ) && get_option( 'ani_discord_news', 'yes' ) === 'yes' ) {
		as_enqueue_async_action( 'ani_discord_post', array( compact( 'channel', 'title', 'text', 'url', 'image' ) ), 'aniphelia' );
	}
}
add_action(
	'ani_discord_post',
	static function ( array $card, int $tries = 0 ): void {
		$id = ani_dc_state()['channels'][ $card['channel'] ] ?? '';
		if ( ! $id ) {
			return;
		}
		$embed = array( 'title' => mb_substr( $card['title'], 0, 250 ), 'description' => $card['text'], 'url' => $card['url'], 'color' => 0xB8FF2E );
		if ( $card['image'] ) {
			$embed['image'] = array( 'url' => $card['image'] );
		}
		$sent = ani_dc_api( 'POST', "/channels/$id/messages", array( 'embeds' => array( $embed ), 'allowed_mentions' => array( 'parse' => array() ) ) );
		if ( is_wp_error( $sent ) ) {
			ani_dc_retry( 'ani_discord_post', array( $card, $tries ), new Exception( $sent->get_error_message() ) );
		}
	},
	10,
	2
);

add_action(
	'transition_post_status',
	static function ( string $new, string $old, WP_Post $post ): void {
		if ( 'product' === $post->post_type && 'publish' === $new && 'publish' !== $old && 'on' === ani_module_state( 'discord' ) && ! get_post_meta( $post->ID, '_ani_announced', true ) ) {
			// Ten minutes, to finish the photos and sizes.
			as_schedule_single_action( time() + 600, 'ani_discord_product', array( $post->ID, 'new' ), 'aniphelia', true );
		}
	},
	10,
	3
);
add_action(
	'woocommerce_product_set_stock_status',
	static function ( int $id, string $status, mixed $product ): void {
		if ( ! $product instanceof WC_Product || 'on' !== ani_module_state( 'discord' ) || 'publish' !== $product->get_status() ) {
			return;
		}
		if ( 'outofstock' === $status ) {
			update_post_meta( $id, '_ani_was_out', time() );
		} elseif ( 'instock' === $status && time() - (int) get_post_meta( $id, '_ani_was_out', true ) > DAY_IN_SECONDS && get_post_meta( $id, '_ani_was_out', true ) ) {
			delete_post_meta( $id, '_ani_was_out' );
			as_schedule_single_action( time() + 600, 'ani_discord_product', array( $id, 'back' ), 'aniphelia', true );
		}
	},
	10,
	3
);
add_action(
	'ani_discord_product',
	static function ( int $id, string $why ): void {
		$product = wc_get_product( $id );
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_visible() || ! $product->is_in_stock() || str_starts_with( $product->get_sku(), 'DEMO-' ) ) {
			return;
		}
		update_post_meta( $id, '_ani_announced', time() );
		$early = ani_early_until( $product );
		$text  = 'от ' . ani_euro_text( (float) $product->get_price() );
		if ( $early ) {
			$text .= "\nРанен достъп за високите рангове до " . wp_date( 'j F, H:i', $early );
		}
		ani_dc_post( 'drops', ( 'back' === $why ? 'Отново налично: ' : 'Ново: ' ) . $product->get_name(), $text, $product->get_permalink(), (string) wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_single' ) );
	},
	10,
	2
);
add_action(
	'ani_design_public',
	static function ( object $design ): void {
		if ( 'on' === ani_module_state( 'designs' ) ) {
			ani_dc_post( 'designs', $design->name, 'Дизайн от ' . ani_dc_escape( ani_nick( (int) $design->user_id ) ), home_url( "/dizayni/$design->id/" ), ani_design_image( $design ) );
		}
	}
);
