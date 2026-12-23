<?php
/**
 * Customers' uploaded art. Files are private: they live outside the public folder where the host allows it,
 * under random names, and are read only with the art's secret token or by shop staff.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

const ANI_ART_DB   = '1';
const ANI_ART_KEEP = 14 * DAY_IN_SECONDS;

function ani_art_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'ani_art';
}

add_action(
	'init',
	static function (): void {
		if ( get_option( 'ani_art_db' ) === ANI_ART_DB ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . ani_art_table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token char(48) NOT NULL,
				kind varchar(10) NOT NULL,
				file char(40) NOT NULL,
				name varchar(120) NOT NULL DEFAULT '',
				width int unsigned NOT NULL,
				height int unsigned NOT NULL,
				bytes int unsigned NOT NULL,
				used_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token (token),
				KEY used_at (used_at)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'ani_art_db', ANI_ART_DB );
	}
);

/**
 * Private folder for the files. ANI_ART_DIR in wp-config.php can set another one.
 */
function ani_art_dir(): string {
	static $dir = null;
	if ( null !== $dir ) {
		return $dir;
	}
	$private = dirname( untrailingslashit( ABSPATH ) ) . '/private';
	if ( defined( 'ANI_ART_DIR' ) ) {
		$dir = untrailingslashit( ANI_ART_DIR );
	} elseif ( @is_dir( $private ) && wp_is_writable( $private ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- open_basedir may forbid the folder.
		$dir = $private . '/aniphelia-art';
	} else {
		$dir = wp_upload_dir( null, false )['basedir'] . '/aniphelia-art';
	}
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
		// Only matters when the folder is inside the site.
		file_put_contents( $dir . '/.htaccess', "Require all denied\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $dir . '/index.php', "<?php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return $dir;
}

function ani_art_path( object $art ): string {
	return ani_art_dir() . '/' . $art->file . '.bin';
}

/**
 * One upload by its token, with the file in place. Kind: art or preview.
 */
function ani_art_by_token( mixed $token, string $kind = 'art' ): ?object {
	global $wpdb;
	if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{48}$/', $token ) ) {
		return null;
	}
	$art = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s AND kind = %s', ani_art_table(), $token, $kind ) ); // phpcs:ignore WordPress.DB
	return $art && is_file( ani_art_path( $art ) ) ? $art : null;
}

function ani_art_by_id( int $id ): ?object {
	global $wpdb;
	$art = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ani_art_table(), $id ) ); // phpcs:ignore WordPress.DB
	return $art && is_file( ani_art_path( $art ) ) ? $art : null;
}

/**
 * Marks uploads as still needed, so the clean-up leaves them alone.
 */
function ani_art_touch( array $ids ): void {
	global $wpdb;
	foreach ( array_filter( array_map( 'intval', $ids ) ) as $id ) {
		$wpdb->update( ani_art_table(), array( 'used_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
	}
}

/**
 * Stores a checked file and returns its row.
 */
function ani_art_store( string $kind, string $from, string $name, int $width, int $height ): stdClass|WP_Error {
	global $wpdb;
	$row = array(
		'token'   => bin2hex( random_bytes( 24 ) ),
		'kind'    => $kind,
		'file'    => bin2hex( random_bytes( 20 ) ),
		'name'    => mb_substr( sanitize_text_field( $name ), 0, 120 ),
		'width'   => $width,
		'height'  => $height,
		'bytes'   => (int) filesize( $from ),
		'used_at' => gmdate( 'Y-m-d H:i:s' ),
	);
	$to  = ani_art_path( (object) $row );
	if ( ! rename( $from, $to ) || ! $wpdb->insert( ani_art_table(), $row ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.DB
		wp_delete_file( $from );
		wp_delete_file( $to );
		return new WP_Error( 'ani_store', 'Не успяхме да запазим файла. Опитай пак.', array( 'status' => 500 ) );
	}
	chmod( $to, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$row['id'] = $wpdb->insert_id;
	return (object) $row;
}

/**
 * Checks a PNG byte by byte and writes a clean copy: every checksum, the full picture data and its exact size.
 * Pixels, transparency and colour profile stay as they were. Comments, location data, animation and anything
 * after the end are left out. Works in small pieces, so a hostile file cannot use up the memory.
 *
 * @return array|WP_Error Width and height.
 */
function ani_png_clean( string $from, string $to, int $max_mp, int $min_side ): array|WP_Error {
	$bad  = new WP_Error( 'ani_png', 'Това не е изправен PNG файл. Запази картинката пак като PNG и опитай отново.', array( 'status' => 422 ) );
	$in   = fopen( $from, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$out  = fopen( $to, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$left = (int) filesize( $from ) - 8;
	if ( ! $in || ! $out || "\x89PNG\r\n\x1a\n" !== fread( $in, 8 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $bad;
	}
	fwrite( $out, "\x89PNG\r\n\x1a\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	$keep     = array( 'IHDR', 'PLTE', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'cICP', 'sBIT', 'pHYs', 'IDAT', 'IEND' );
	$size     = null;
	$expected = 0;
	$got      = 0;
	$stage    = 0; // 0: before the picture data, 1: in it, 2: after it.
	$plte     = false;
	$type     = -1;
	$inflate  = inflate_init( ZLIB_ENCODING_DEFLATE );
	while ( $left >= 12 ) {
		$head = unpack( 'Nlength/a4name', (string) fread( $in, 8 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$len  = $head['length'];
		$name = $head['name'];
		$left -= 12 + $len;
		if ( $left < 0 || ! preg_match( '/^[A-Za-z]{4}$/', $name ) || ( null === $size ) !== ( 'IHDR' === $name ) ) {
			return $bad;
		}
		$copy = in_array( $name, $keep, true );
		if ( ! $copy && ctype_upper( $name[0] ) ) {
			return $bad;
		}
		if ( 'IDAT' === $name ) {
			if ( 2 === $stage || ( 3 === $type && ! $plte ) ) {
				return $bad;
			}
			$stage = 1;
		} elseif ( 1 === $stage ) {
			$stage = 2;
		}
		if ( $copy ) {
			fwrite( $out, pack( 'Na4', $len, $name ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$hash = hash_init( 'crc32b' );
		hash_update( $hash, $name );
		$body = '';
		$rest = $len;
		while ( $rest > 0 ) {
			$piece = (string) fread( $in, min( 8192, $rest ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( '' === $piece ) {
				return $bad;
			}
			$rest -= strlen( $piece );
			hash_update( $hash, $piece );
			if ( $copy ) {
				fwrite( $out, $piece ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			if ( 'IDAT' === $name ) {
				$data = @inflate_add( $inflate, $piece ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a broken file only makes it return false.
				if ( false === $data ) {
					return $bad;
				}
				$got += strlen( $data );
				if ( $got > $expected ) {
					return $bad;
				}
			} elseif ( 'IHDR' === $name ) {
				$body .= $piece;
			}
		}
		$crc = (string) fread( $in, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( hash_final( $hash, true ) !== $crc ) {
			return $bad;
		}
		if ( $copy ) {
			fwrite( $out, $crc ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( 'IHDR' === $name ) {
			if ( 13 !== $len ) {
				return $bad;
			}
			$h      = unpack( 'Nw/Nh/Cdepth/Ctype/Ccomp/Cfilter/Cinter', $body );
			$type   = $h['type'];
			$depths = array( 0 => array( 1, 2, 4, 8, 16 ), 2 => array( 8, 16 ), 3 => array( 1, 2, 4, 8 ), 4 => array( 8, 16 ), 6 => array( 8, 16 ) );
			if ( ! in_array( $h['depth'], $depths[ $type ] ?? array(), true ) || $h['comp'] || $h['filter'] || $h['inter'] > 1 || $h['w'] < 1 || $h['h'] < 1 ) {
				return $bad;
			}
			if ( max( $h['w'], $h['h'] ) > 20000 || $h['w'] * $h['h'] > $max_mp * 1000000 ) {
				return new WP_Error( 'ani_png', sprintf( 'Картинката е %d × %d пиксела. Намали я до най-много %d мегапиксела.', $h['w'], $h['h'], $max_mp ), array( 'status' => 422 ) );
			}
			if ( max( $h['w'], $h['h'] ) < $min_side || max( $h['w'], $h['h'] ) > 12 * min( $h['w'], $h['h'] ) ) {
				return new WP_Error( 'ani_png', sprintf( 'Картинката е твърде малка или тясна за печат. Нужни са поне %d пиксела.', $min_side ), array( 'status' => 422 ) );
			}
			$size  = array( $h['w'], $h['h'] );
			$bits  = $h['depth'] * array( 0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4 )[ $type ];
			$parts = $h['inter'] ? array( array( 0, 0, 8, 8 ), array( 4, 0, 8, 8 ), array( 0, 4, 4, 8 ), array( 2, 0, 4, 4 ), array( 0, 2, 2, 4 ), array( 1, 0, 2, 2 ), array( 0, 1, 1, 2 ) ) : array( array( 0, 0, 1, 1 ) );
			foreach ( $parts as $p ) {
				$w = (int) ceil( ( $h['w'] - $p[0] ) / $p[2] );
				$r = (int) ceil( ( $h['h'] - $p[1] ) / $p[3] );
				if ( $w > 0 && $r > 0 ) {
					$expected += $r * ( 1 + (int) ceil( $w * $bits / 8 ) );
				}
			}
		}
		$plte = $plte || 'PLTE' === $name;
		if ( 'IEND' === $name ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$ok = fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return $ok && 0 === $len && $got === $expected && ZLIB_STREAM_END === inflate_get_status( $inflate ) ? $size : $bad;
		}
	}
	return $bad;
}

/**
 * Space and frequency limits for visitors.
 */
function ani_art_allowed(): true|WP_Error {
	global $wpdb;
	$key = 'ani_up_' . md5( wp_salt() . WC_Geolocation::get_ip_address() );
	$n   = (int) get_transient( $key );
	if ( $n >= 40 ) {
		return new WP_Error( 'ani_busy', 'Качи много файлове за кратко време. Опитай пак след час.', array( 'status' => 429 ) );
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(bytes) FROM %i', ani_art_table() ) ); // phpcs:ignore WordPress.DB
	if ( $used > (int) get_option( 'ani_studio_space', 3 ) * GB_IN_BYTES ) {
		wc_get_logger()->error( 'Мястото за качени дизайни е запълнено.', array( 'source' => 'aniphelia-studio' ) );
		return new WP_Error( 'ani_full', 'В момента не можем да приемаме файлове. Пиши ни и ще помогнем.', array( 'status' => 503 ) );
	}
	return true;
}

/**
 * Sends a stored file. Never runs or shows it as anything but a picture.
 */
function ani_art_send( object $art, string $download = '' ): never {
	$info = getimagesize( ani_art_path( $art ) );
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	header( 'Content-Type: ' . ( $info && in_array( $info['mime'], array( 'image/png', 'image/webp' ), true ) ? $info['mime'] : 'application/octet-stream' ) );
	header( 'Content-Length: ' . filesize( ani_art_path( $art ) ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( "Content-Security-Policy: default-src 'none'; sandbox" );
	header( 'Cross-Origin-Resource-Policy: same-origin' );
	header( 'X-Robots-Tag: noindex' );
	header( 'Cache-Control: private, max-age=3600' );
	if ( $download ) {
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $download ) . '"' );
	}
	readfile( ani_art_path( $art ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}

function ani_art_url( string $token, string $kind = 'art' ): string {
	return rest_url( "aniphelia/v1/$kind/$token" );
}

add_action(
	'rest_api_init',
	static function (): void {
		// Guests upload too, so there is no login check. The answer holds a secret token, and only its holder can use the file.
		register_rest_route(
			'aniphelia/v1',
			'/art',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ): array|WP_Error {
					$file   = $request->get_file_params()['file'] ?? null;
					$limits = ani_studio_limits();
					$big    = new WP_Error( 'ani_big', sprintf( 'Файлът е над %d MB. Намали го и опитай пак.', $limits['mb'] ), array( 'status' => 413 ) );
					if ( ! is_array( $file ) || ! is_string( $file['tmp_name'] ?? null ) ) {
						return new WP_Error( 'ani_none', 'Файлът не пристигна. Опитай пак.', array( 'status' => 400 ) );
					}
					if ( in_array( $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || $file['size'] > $limits['mb'] * MB_IN_BYTES ) {
						return $big;
					}
					if ( UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
						return new WP_Error( 'ani_none', 'Файлът не пристигна. Опитай пак.', array( 'status' => 400 ) );
					}
					$allowed = ani_art_allowed();
					if ( is_wp_error( $allowed ) ) {
						return $allowed;
					}
					$clean = ani_art_dir() . '/' . bin2hex( random_bytes( 20 ) ) . '.tmp';
					$size  = ani_png_clean( $file['tmp_name'], $clean, $limits['mp'], $limits['min'] );
					if ( is_wp_error( $size ) ) {
						wp_delete_file( $clean );
						return $size;
					}
					$art = ani_art_store( 'art', $clean, (string) $file['name'], ...$size );
					return is_wp_error( $art ) ? $art : array(
						'token'  => $art->token,
						'width'  => $size[0],
						'height' => $size[1],
					);
				},
			)
		);
		foreach ( array( 'art', 'preview' ) as $kind ) {
			register_rest_route(
				'aniphelia/v1',
				"/$kind/(?P<token>[a-f0-9]{48})",
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'callback'            => static function ( WP_REST_Request $request ) use ( $kind ): WP_Error {
						$art = ani_art_by_token( $request['token'], $kind );
						if ( $art ) {
							ani_art_send( $art );
						}
						return new WP_Error( 'ani_gone', 'Файлът вече го няма.', array( 'status' => 404 ) );
					},
				)
			);
		}
	}
);

/**
 * Saves the small picture for the cart. It is drawn again here, so only pixels get through.
 */
function ani_art_preview( mixed $data ): ?object {
	if ( ! is_string( $data ) || strlen( $data ) > 1400000 || ! preg_match( '#^data:image/(?:png|webp);base64,#', $data, $m ) ) {
		return null;
	}
	$raw  = base64_decode( substr( $data, strlen( $m[0] ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	$info = $raw ? @getimagesizefromstring( $raw ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $info || $info[0] > 800 || $info[1] > 800 || ! in_array( $info[2], array( IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) ) {
		return null;
	}
	$image = @imagecreatefromstring( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $image ) {
		return null;
	}
	imagepalettetotruecolor( $image );
	imagealphablending( $image, false );
	imagesavealpha( $image, true );
	$file = ani_art_dir() . '/' . bin2hex( random_bytes( 20 ) ) . '.tmp';
	if ( ! ( function_exists( 'imagewebp' ) ? imagewebp( $image, $file, 84 ) : imagepng( $image, $file, 8 ) ) ) {
		return null;
	}
	$art = ani_art_store( 'preview', $file, '', $info[0], $info[1] );
	return is_wp_error( $art ) ? null : $art;
}

/**
 * Deletes uploads that nobody has used for two weeks. Anything that belongs to an order stays as long as the order.
 */
function ani_art_cleanup(): int {
	global $wpdb;
	// phpcs:disable WordPress.DB
	$old = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT a.* FROM %i a WHERE a.used_at < %s
			AND NOT EXISTS ( SELECT 1 FROM {$wpdb->prefix}woocommerce_order_itemmeta m WHERE m.meta_key = '_ani_art' AND m.meta_value = CAST( a.id AS CHAR ) )
			LIMIT 500",
			ani_art_table(),
			gmdate( 'Y-m-d H:i:s', time() - ANI_ART_KEEP )
		)
	);
	foreach ( $old as $art ) {
		wp_delete_file( ani_art_path( $art ) );
		$wpdb->delete( ani_art_table(), array( 'id' => $art->id ) );
	}
	// phpcs:enable
	foreach ( (array) glob( ani_art_dir() . '/*.tmp' ) as $file ) {
		if ( filemtime( $file ) < time() - HOUR_IN_SECONDS ) {
			wp_delete_file( $file );
		}
	}
	return count( $old );
}
add_action( 'ani_art_cleanup', 'ani_art_cleanup' );
add_action(
	'init',
	static function (): void {
		if ( ! wp_next_scheduled( 'ani_art_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ani_art_cleanup' );
		}
	}
);
