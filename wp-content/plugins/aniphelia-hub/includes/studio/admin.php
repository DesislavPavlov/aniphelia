<?php
/**
 * The studio in wp-admin: settings, and the files and measures for printing in each order.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_get_sections_products', static fn ( array $sections ): array => $sections + array( 'ani_studio' => 'Студио за дизайн' ) );
add_filter(
	'woocommerce_get_settings_products',
	static function ( array $settings, string $section ): array {
		if ( 'ani_studio' !== $section ) {
			return $settings;
		}
		$fees = array(
			'front'  => 'Печат отпред',
			'back'   => 'Печат отзад',
			'sleeve' => 'Печат на ръкав',
			'legl'   => 'Печат на ляв крачол',
			'legr'   => 'Печат на десен крачол',
		);
		$out  = array(
			array(
				'type'  => 'title',
				'id'    => 'ani_studio',
				'title' => 'Студио за дизайн',
				'desc'  => 'Цената на печата се добавя към цената на дрехата. Докато е празна, в студиото пише „предстои“ и поръчки с печат се приемат само в тестов режим.',
			),
		);
		foreach ( $fees as $key => $title ) {
			$out[] = array(
				'type'  => 'text',
				'class' => 'wc_input_price',
				'css'   => 'width:100px',
				'id'    => "ani_studio_fee_$key",
				'title' => "$title (" . get_woocommerce_currency_symbol() . ')',
			);
		}
		$number = static fn ( string $id, string $title, int $default, string $desc, int $min = 0 ): array => array(
			'type'              => 'number',
			'css'               => 'width:100px',
			'id'                => $id,
			'title'             => $title,
			'default'           => $default,
			'desc'              => $desc,
			'custom_attributes' => array( 'min' => $min ),
		);
		return array_merge(
			$out,
			array(
				$number( 'ani_studio_dpi_good', 'Добро качество от (DPI)', 150, 'Под тази стойност клиентът вижда предупреждение. Питай печатницата.', 1 ),
				$number( 'ani_studio_dpi_min', 'Не приемай под (DPI)', 50, 'Под тази стойност дизайнът не може да се поръча.' ),
				$number( 'ani_studio_mb', 'Най-голям файл (MB)', 15, 'За един PNG.', 1 ),
				$number( 'ani_studio_space', 'Място за всички дизайни (GB)', 3, 'Когато се запълни, качването спира.', 1 ),
				array(
					'type' => 'sectionend',
					'id'   => 'ani_studio',
				),
			)
		);
	},
	10,
	2
);

/**
 * Where the middle of the art is, in words for the print shop.
 */
function ani_studio_where( array $area ): string {
	$cm    = static fn ( float $n ): string => str_replace( '.', ',', (string) round( abs( $n ), 1 ) ) . ' см ';
	$parts = array();
	if ( abs( $area['x'] ) >= 0.05 ) {
		$parts[] = $cm( $area['x'] ) . ( $area['x'] > 0 ? 'надясно' : 'наляво' );
	}
	if ( abs( $area['y'] ) >= 0.05 ) {
		$parts[] = $cm( $area['y'] ) . ( $area['y'] > 0 ? 'нагоре' : 'надолу' );
	}
	return ( $parts ? implode( ' и ', $parts ) . ' от средата' : 'в средата' ) . ( $area['rot'] ? sprintf( ', завъртян %d° по часовника', $area['rot'] ) : '' );
}

add_action(
	'woocommerce_after_order_itemmeta',
	static function ( int $item_id, WC_Order_Item $item ): void {
		$design = $item instanceof WC_Order_Item_Product ? $item->get_meta( '_ani_design' ) : null;
		if ( ! is_array( $design ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$defs = ani_studio_garments()[ $design['garment'] ] ?? array();
		$link = static fn ( string $area, string $what ): string => wp_nonce_url( admin_url( "admin-post.php?action=ani_art&item=$item_id&area=$area&what=$what" ), "ani_art_$item_id" );
		echo '<div style="display:flex;flex-wrap:wrap;gap:16px;margin-top:12px">';
		foreach ( $design['areas'] as $id => $area ) {
			$def = $defs[ $id ] ?? array( $id, 0, 0 );
			echo '<div style="display:flex;gap:12px;padding:12px;border:1px solid #c3c4c7;border-radius:4px;background:#fff;max-width:420px">';
			if ( ! empty( $area['preview'] ) ) {
				printf( '<img src="%s" alt="" width="110" height="133" style="background:#dcdcde;border-radius:4px">', esc_url( $link( $id, 'preview' ) ) );
			}
			printf(
				'<div><strong>%s</strong><br>Размер: %s<br>Място: %s<br>Поле за печат: %s × %s см<br>Файл: %s, %d × %d px, около %d DPI<br><a class="button" style="margin-top:8px" href="%s">Свали оригинала (PNG)</a></div></div>',
				esc_html( $def[0] ),
				esc_html( ani_studio_size_text( $area ) ),
				esc_html( ani_studio_where( $area ) ),
				esc_html( $def[1] ),
				esc_html( $def[2] ),
				esc_html( $area['name'] ),
				(int) $area['px'][0],
				(int) $area['px'][1],
				(int) $area['dpi'],
				esc_url( $link( $id, 'art' ) )
			);
		}
		echo '</div><p class="description">Картинката е изглед от екрана на клиента. За печат използвай оригинала и размерите.</p>';
	},
	10,
	2
);

add_action(
	'admin_post_ani_art',
	static function (): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line.
		$item_id = absint( $_GET['item'] ?? 0 );
		check_admin_referer( "ani_art_$item_id" );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( 'Нямаш достъп до този файл.', '', array( 'response' => 403 ) );
		}
		$item = WC_Order_Factory::get_order_item( $item_id );
		$area = sanitize_text_field( wp_unslash( $_GET['area'] ?? '' ) );
		$what = 'preview' === ( $_GET['what'] ?? '' ) ? 'preview' : 'art';
		$data = $item ? $item->get_meta( '_ani_design' ) : null;
		$art  = ani_art_by_id( (int) ( $data['areas'][ $area ][ $what ] ?? 0 ) );
		if ( ! $art ) {
			wp_die( 'Файлът не е намерен.', '', array( 'response' => 404 ) );
		}
		ani_art_send( $art, 'art' === $what ? sprintf( 'poruchka-%d-%s.png', $item->get_order_id(), $area ) : '' );
	}
);

// Internal keys: the panel above already shows this in a readable way.
add_filter( 'woocommerce_hidden_order_itemmeta', static fn( array $keys ): array => array_merge( $keys, array( '_ani_art', '_ani_design' ) ) );
