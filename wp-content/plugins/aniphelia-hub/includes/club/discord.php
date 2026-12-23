<?php
/**
 * Discord: signing in, linking a profile, and everything the shop does on the server.
 * There is no separate bot program. Discord calls the shop for commands (discord-bot.php), and the shop calls Discord for the rest.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keys of the Discord application. A constant such as ANI_DISCORD_BOT_TOKEN in wp-config.php wins over the saved value.
 */
function ani_dc( string $key ): string {
	$constant = 'ANI_DISCORD_' . strtoupper( $key );
	return defined( $constant ) ? (string) constant( $constant ) : (string) ( ( (array) get_option( 'ani_discord', array() ) )[ $key ] ?? '' );
}

/**
 * What the shop knows about the server: roles, channels, last read messages.
 */
function ani_dc_state( ?array $change = null ): array {
	$state = (array) get_option( 'ani_discord_state', array() );
	if ( null !== $change ) {
		$state = array_merge( $state, $change );
		update_option( 'ani_discord_state', $state, false );
	}
	return $state;
}

/**
 * Whether the login part has its keys, and whether the server part has them too.
 */
function ani_dc_ready( string $part = 'login' ): bool {
	$need = 'login' === $part ? array( 'app_id', 'client_secret' ) : array( 'app_id', 'public_key', 'bot_token', 'guild_id' );
	return ! in_array( '', array_map( 'ani_dc', $need ), true );
}

/**
 * Calls Discord. The body is JSON, or a form for the login calls. Without a header the bot signs the call.
 *
 * @return array|WP_Error Decoded answer. The error data holds the HTTP status and the wait in seconds.
 */
function ani_dc_api( string $method, string $path, ?array $body = null, array $headers = array() ): array|WP_Error {
	$form = isset( $headers['Content-Type'] );
	$args = array(
		'method'      => $method,
		'timeout'     => 10,
		'redirection' => 0,
		'user-agent'  => 'DiscordBot (' . home_url( '/' ) . ', 1.0)',
		'headers'     => $headers + array( 'Authorization' => 'Bot ' . ani_dc( 'bot_token' ) ),
	);
	if ( null !== $body ) {
		$args['body']                    = $form ? $body : wp_json_encode( $body );
		$args['headers']['Content-Type'] = $headers['Content-Type'] ?? 'application/json';
	}
	$base = defined( 'ANI_DISCORD_API' ) ? ANI_DISCORD_API : 'https://discord.com/api/v10';
	$res  = wp_remote_request( $base . $path, $args );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	$data = is_array( $data ) ? $data : array();
	if ( $code < 200 || $code > 299 ) {
		$wait = 429 === $code ? (int) ceil( (float) ( $data['retry_after'] ?? 5 ) ) : 0;
		if ( 429 !== $code && 404 !== $code ) {
			wc_get_logger()->error( "$method $path: $code " . wp_json_encode( array_intersect_key( $data, array( 'message' => 1, 'code' => 1, 'errors' => 1, 'error' => 1 ) ) ), array( 'source' => 'aniphelia-discord' ) );
		}
		return new WP_Error( 'ani_discord', (string) ( $data['message'] ?? $data['error_description'] ?? "HTTP $code" ), array( 'status' => $code, 'wait' => $wait, 'code' => $data['code'] ?? 0 ) );
	}
	return $data;
}

/* Linked profiles */

/**
 * Discord profile of a member: id, name, avatar. Null when not linked.
 */
function ani_discord_of( int $user_id ): ?array {
	$id = (string) get_user_meta( $user_id, 'ani_discord_id', true );
	return $id ? array( 'id' => $id ) + (array) get_user_meta( $user_id, 'ani_discord_info', true ) + array( 'name' => '', 'avatar' => '' ) : null;
}

function ani_user_of_discord( string $discord_id ): int {
	$found = $discord_id ? get_users(
		array(
			'meta_key'   => 'ani_discord_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => $discord_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			'fields'     => 'ID',
			'number'     => 1,
		)
	) : array();
	return (int) ( $found[0] ?? 0 );
}

/**
 * When a Discord id was made. The time is part of the id.
 */
function ani_snowflake_time( string $id ): int {
	return intdiv( (int) $id >> 22, 1000 ) + 1420070400;
}

function ani_snowflake( int $time ): string {
	return (string) ( ( ( $time - 1420070400 ) * 1000 ) << 22 );
}

function ani_discord_link( int $user_id, array $profile ): void {
	update_user_meta( $user_id, 'ani_discord_id', $profile['id'] );
	update_user_meta(
		$user_id,
		'ani_discord_info',
		array(
			'name'   => sanitize_text_field( (string) ( $profile['global_name'] ?? $profile['username'] ?? '' ) ),
			'avatar' => preg_match( '/^(a_)?[a-f0-9]{32}$/', (string) ( $profile['avatar'] ?? '' ) ) ? $profile['avatar'] : '',
		)
	);
	ani_give_badge( $user_id, 'discord' );

	// Once for each Discord profile, even when it moves to another shop profile.
	global $wpdb;
	$ref  = 'link:' . substr( hash_hmac( 'sha256', $profile['id'], wp_salt( 'nonce' ) ), 0, 40 );
	$used = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE ref = %s OR ( user_id = %d AND kind = %s ) LIMIT 1', ani_points_table(), $ref, $user_id, 'link' ) ); // phpcs:ignore WordPress.DB
	if ( ! $used && ani_snowflake_time( $profile['id'] ) <= time() - ani_opt( 'discord_age' ) * DAY_IN_SECONDS ) {
		ani_award( $user_id, $ref, 'link', (int) ani_opt( 'discord_link' ) );
	}
	ani_discord_queue( $user_id );
}

function ani_discord_unlink( int $user_id ): void {
	$link = ani_discord_of( $user_id );
	if ( $link ) {
		as_schedule_single_action( time(), 'ani_discord_clear', array( $link['id'] ), 'aniphelia' );
		foreach ( array( 'ani_discord_id', 'ani_discord_info', 'ani_discord_last' ) as $key ) {
			delete_user_meta( $user_id, $key );
		}
	}
}
add_filter(
	'ani_do_unlink',
	static function ( mixed $to, int $user_id ): mixed {
		ani_discord_unlink( $user_id );
		wc_add_notice( 'Discord профилът ти вече не е свързан.' );
		return $to;
	},
	10,
	2
);

/* Signing in and linking. /discord/vhod/ sends the visitor to Discord, /discord/otgovor/ takes the answer. */

function ani_dc_redirect_uri(): string {
	return home_url( '/discord/otgovor/' );
}

function ani_dc_login_url( string $back = '' ): string {
	return add_query_arg( $back ? array( 'nazad' => rawurlencode( $back ) ) : array(), home_url( '/discord/vhod/' ) );
}

/**
 * Whether the Discord button is shown to this visitor. For a visitor who is not signed in the part must be on for everybody.
 */
function ani_dc_button(): bool {
	return ani_live( 'discord' ) && ani_dc_ready();
}

add_action(
	'wp_loaded',
	static function (): void {
		$path = trim( (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		$path = $home ? trim( substr( $path, strlen( $home ) ), '/' ) : $path;
		if ( ! in_array( $path, array( 'discord/vhod', 'discord/otgovor' ), true ) ) {
			return;
		}
		nocache_headers();
		if ( ! ani_dc_button() ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state value does the work of a nonce.
		if ( 'discord/vhod' === $path ) {
			$state = bin2hex( random_bytes( 20 ) );
			$back  = wp_validate_redirect( rawurldecode( sanitize_text_field( wp_unslash( $_GET['nazad'] ?? '' ) ) ), '' );
			set_transient( "ani_dc_$state", array( 'user' => get_current_user_id(), 'back' => $back ), 10 * MINUTE_IN_SECONDS );
			setcookie( 'ani_dc_state', $state, array( 'expires' => time() + 600, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			$query = array(
				'response_type' => 'code',
				'client_id'     => ani_dc( 'app_id' ),
				'scope'         => ani_dc_ready( 'bot' ) ? 'identify email guilds.join' : 'identify email',
				'redirect_uri'  => ani_dc_redirect_uri(),
				'state'         => $state,
				'prompt'        => 'none',
			);
			wp_redirect( 'https://discord.com/oauth2/authorize?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}

		$state = sanitize_key( wp_unslash( $_GET['state'] ?? '' ) );
		$code  = sanitize_text_field( wp_unslash( $_GET['code'] ?? '' ) );
		// phpcs:enable
		$mine  = $state && hash_equals( sanitize_key( wp_unslash( $_COOKIE['ani_dc_state'] ?? '' ) ), $state );
		$saved = $mine ? get_transient( "ani_dc_$state" ) : false;
		delete_transient( "ani_dc_$state" );
		setcookie( 'ani_dc_state', '', array( 'expires' => 1, 'path' => '/' ) );
		if ( WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		$to = is_array( $saved ) && (int) $saved['user'] === get_current_user_id() && $code ? ani_dc_answer( $code, $saved ) : new WP_Error( 'ani_dc', 'Влизането с Discord беше прекъснато. Опитай пак.' );
		if ( is_wp_error( $to ) ) {
			wc_add_notice( $to->get_error_message(), 'error' );
			$to = is_user_logged_in() ? wc_get_account_endpoint_url( 'klub' ) : wc_get_page_permalink( 'myaccount' );
		}
		wp_safe_redirect( $to );
		exit;
	},
	20
);

/**
 * Finishes the login: reads the Discord profile, then links it, signs the member in or makes a new account.
 *
 * @return string|WP_Error Where to go next.
 */
function ani_dc_answer( string $code, array $saved ): string|WP_Error {
	$failed = new WP_Error( 'ani_dc', 'Discord не отговори. Опитай пак след малко.' );
	$token  = ani_dc_api(
		'POST',
		'/oauth2/token',
		array(
			'grant_type'   => 'authorization_code',
			'code'         => $code,
			'redirect_uri' => ani_dc_redirect_uri(),
		),
		array(
			'Content-Type'  => 'application/x-www-form-urlencoded',
			'Authorization' => 'Basic ' . base64_encode( ani_dc( 'app_id' ) . ':' . ani_dc( 'client_secret' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		)
	);
	if ( is_wp_error( $token ) || empty( $token['access_token'] ) ) {
		return $failed;
	}
	$me = ani_dc_api( 'GET', '/users/@me', null, array( 'Authorization' => 'Bearer ' . $token['access_token'] ) );
	if ( is_wp_error( $me ) || ! preg_match( '/^\d{15,21}$/', (string) ( $me['id'] ?? '' ) ) ) {
		return $failed;
	}
	$owner = ani_user_of_discord( $me['id'] );
	$user  = (int) $saved['user'];
	$back  = $saved['back'] ? $saved['back'] : wc_get_account_endpoint_url( 'klub' );

	if ( $user ) {
		if ( $owner && $owner !== $user ) {
			return new WP_Error( 'ani_dc', 'Този Discord профил вече е свързан с друг профил в магазина.' );
		}
		ani_discord_link( $user, $me );
		wc_add_notice( 'Discord е свързан.' );
	} elseif ( $owner ) {
		if ( user_can( $owner, 'edit_posts' ) || user_can( $owner, 'manage_woocommerce' ) ) {
			return new WP_Error( 'ani_dc', 'Профилите на екипа влизат само с парола.' );
		}
		wc_set_customer_auth_cookie( $owner );
		ani_discord_link( $owner, $me );
	} else {
		$email = sanitize_email( (string) ( $me['email'] ?? '' ) );
		if ( empty( $me['verified'] ) || ! is_email( $email ) ) {
			return new WP_Error( 'ani_dc', 'Discord профилът ти няма потвърден имейл. Потвърди го в Discord или се регистрирай с имейл и парола.' );
		}
		// Somebody else could have made the shop account first with this address, so it is linked only after its password.
		if ( email_exists( $email ) ) {
			return new WP_Error( 'ani_dc', 'Вече имаш профил с този имейл. Влез с паролата си и свържи Discord от „Точки и ранг“.' );
		}
		$user = wc_create_new_customer( $email, wc_create_new_customer_username( $email ), wp_generate_password( 24 ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		wc_set_customer_auth_cookie( $user );
		$name = (string) ( $me['global_name'] ?? $me['username'] ?? '' );
		ani_set_nick( $user, mb_substr( trim( (string) preg_replace( '/[^\p{L}\p{N} _.\-]/u', '', $name ), ' _.-' ), 0, 24 ) );
		ani_discord_link( $user, $me );
		wc_add_notice( 'Добре дошъл! Профилът ти е готов и е свързан с Discord.' );
		$owner = $user;
	}

	// The pass from Discord is used once, to add the member to the server, and is not stored.
	if ( ani_dc_ready( 'bot' ) && str_contains( (string) ( $token['scope'] ?? '' ), 'guilds.join' ) ) {
		ani_dc_api( 'PUT', '/guilds/' . ani_dc( 'guild_id' ) . '/members/' . $me['id'], array( 'access_token' => $token['access_token'] ) );
	}
	return $back;
}

// The button on the login page.
foreach ( array( 'woocommerce_login_form_start', 'woocommerce_register_form_start' ) as $ani_hook ) {
	add_action(
		$ani_hook,
		static function (): void {
			if ( ani_dc_button() && is_account_page() ) {
				printf( '<a class="btn btn--discord" href="%s" rel="nofollow">Влез с Discord</a><p class="or">или с имейл</p>', esc_url( ani_dc_login_url() ) );
			}
		}
	);
}

/* Roles on the server */

/**
 * Asks for the member's roles to be checked soon. Several changes close together are one check.
 */
function ani_discord_queue( int $user_id ): void {
	if ( ani_discord_of( $user_id ) && ani_dc_ready( 'bot' ) && ani_live( 'discord', $user_id ) && ! as_has_scheduled_action( 'ani_discord_sync', array( $user_id ), 'aniphelia' ) ) {
		as_schedule_single_action( time() + 5, 'ani_discord_sync', array( $user_id ), 'aniphelia' );
	}
}
add_action( 'ani_rank_changed', static fn ( int $user_id ) => ani_discord_queue( $user_id ) );
add_action( 'ani_customer_order', static fn ( int $user_id ) => ani_discord_queue( $user_id ) );

/**
 * Gives the member exactly the shop roles they should have. Roles that the shop did not make are never touched.
 */
function ani_discord_sync( string $discord_id, array $want ): void {
	$roles  = ani_dc_state()['roles'] ?? array();
	$path   = '/guilds/' . ani_dc( 'guild_id' ) . "/members/$discord_id";
	$member = $roles ? ani_dc_api( 'GET', $path ) : new WP_Error( 'none', '', array( 'status' => 404 ) );
	$now    = is_wp_error( $member ) ? array() : (array) ( $member['roles'] ?? array() );
	foreach ( is_wp_error( $member ) ? array() : $roles as $key => $role ) {
		$has = in_array( $role, $now, true );
		if ( in_array( (string) $key, $want, true ) !== $has ) {
			$member = ani_dc_api( $has ? 'DELETE' : 'PUT', "$path/roles/$role" );
			if ( is_wp_error( $member ) ) {
				break;
			}
		}
	}
	// Not on the server is fine. Anything else is tried again by the caller.
	if ( is_wp_error( $member ) && 404 !== ( $member->get_error_data()['status'] ?? 0 ) ) {
		throw new Exception( esc_html( $member->get_error_message() ) );
	}
}
