<?php
/**
 * Icons and the drawn garments that stand in for product photos.
 * A product with a real photo never uses the drawing.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Icon from the sprite.
 */
function ani_icon( string $name, int $size = 22 ): string {
	return sprintf( '<svg class="icon" width="%2$d" height="%2$d" aria-hidden="true"><use href="#i-%1$s"/></svg>', esc_attr( $name ), $size );
}

/**
 * Inks for a print on the given fabric: two for dark fabric, two for light.
 */
function ani_inks( string $print, string $fabric ): array {
	$inks = array(
		'moon'    => array( '#b8ff2e', '#ff6fb0', '#2f6b12', '#c2185b' ),
		'compass' => array( '#ffd166', '#ff5a5f', '#14507a', '#d7263d' ),
		'wave'    => array( '#7fd4ff', '#ffd166', '#14507a', '#d7263d' ),
		'star'    => array( '#f2c14e', '#ff6fb0', '#5e2a84', '#d99a00' ),
		'menace'  => array( '#f2c14e', '#c58bff', '#5e2a84', '#d99a00' ),
		'flame'   => array( '#ff5a3c', '#ffd166', '#d7263d', '#f08a24' ),
		'blossom' => array( '#c9a7ff', '#ffd166', '#6d3fc0', '#d7263d' ),
		'wall'    => array( '#e8dcc0', '#ff5a3c', '#6b4f2a', '#d7263d' ),
		'blades'  => array( '#dfe6ee', '#e0a23c', '#3a4048', '#a8641a' ),
		'lantern' => array( '#ff7e93', '#ffd166', '#d93a5e', '#2a2f3d' ),
		'blank'   => array( '#8a93a6', '#8a93a6', '#8a93a6', '#8a93a6' ),
	);
	$set  = $inks[ $print ] ?? $inks['blank'];
	return ani_is_light( $fabric ) ? array( $set[2], $set[3] ) : array( $set[0], $set[1] );
}

/**
 * Whether a hex colour is light.
 */
function ani_is_light( string $hex ): bool {
	list( $r, $g, $b ) = sscanf( $hex, '#%02x%02x%02x' ) + array( 0, 0, 0 );
	return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 150;
}

/**
 * CSS variables that colour a drawing.
 */
function ani_garment_vars( string $print, string $fabric ): string {
	list( $i1, $i2 ) = ani_inks( $print, $fabric );
	return sprintf( '--g:%s;--i1:%s;--i2:%s;--rim:%s', $fabric, $i1, $i2, ani_is_light( $fabric ) ? '#9c98ad' : '#596177' );
}

/**
 * Drawing of a garment. View: front, back or print (close-up).
 */
function ani_garment( string $type, string $print, string $fabric, string $view = 'front', string $label = '', bool $style = true ): string {
	// Print position on each garment: x, y, size.
	$spots = array(
		'tee'    => array( 128, 118, 144 ),
		'long'   => array( 132, 118, 136 ),
		'hoodie' => array( 140, 176, 120 ),
		'pants'  => array( 114, 128, 62 ),
	);
	$spot  = $spots[ $type ] ?? $spots['tee'];
	if ( 'back' === $view ) {
		$spot = 'pants' === $type ? array( 232, 96, 40 ) : array( 180, 'hoodie' === $type ? 150 : 84, 40 );
	}

	return sprintf(
		'<svg class="garment garment--%1$s" viewBox="%2$s"%3$s%4$s><use href="#g-%5$s"/>%6$s<use class="garment__print" href="#p-%7$s" x="%8$d" y="%9$d" width="%10$d" height="%10$d"/></svg>',
		esc_attr( $view ),
		'print' === $view ? sprintf( '%d %d %d %d', $spot[0] - 10, $spot[1] - 20, $spot[2] + 20, $spot[2] * 1.25 + 25 ) : '0 0 400 440',
		$style ? ' style="' . esc_attr( ani_garment_vars( $print, $fabric ) ) . '"' : '',
		$label ? ' role="img" aria-label="' . esc_attr( $label ) . '"' : ' aria-hidden="true"',
		esc_attr( $type ),
		// The back has no hood opening, pocket or drawstrings: cover them with fabric.
		'back' === $view && 'hoodie' === $type ? '<path fill="var(--g)" stroke="var(--rim)" stroke-width="2" d="M126 80C104 38 148 4 200 4C252 4 296 38 274 80C262 128 138 128 126 80Z"/><path fill="var(--g)" d="M104 236H296L298 384H102ZM170 116H232V182H170Z"/>' : '',
		esc_attr( $print ),
		$spot[0],
		$spot[1],
		$spot[2]
	);
}
