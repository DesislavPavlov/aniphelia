<?php
/**
 * Theme setup.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/inc/art.php';
require __DIR__ . '/inc/nav.php';
require __DIR__ . '/inc/assets.php';
if ( class_exists( 'WooCommerce' ) && function_exists( 'ani_active_filters' ) ) {
	require __DIR__ . '/inc/shop.php';
	require __DIR__ . '/inc/checkout.php';
	require __DIR__ . '/inc/club.php';
}

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support(
			'woocommerce',
			array(
				'thumbnail_image_width' => 600,
				'single_image_width'    => 1000,
			)
		);
	}
);

// bin/release.sh writes BUILD. This tag shows which version is live.
add_action(
	'wp_head',
	static function (): void {
		$file = __DIR__ . '/BUILD';
		if ( is_readable( $file ) ) {
			printf( "<meta name=\"aniphelia-theme-build\" content=\"%s\">\n", esc_attr( trim( (string) file_get_contents( $file ) ) ) );
		}
	}
);
