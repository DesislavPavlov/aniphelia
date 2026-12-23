<?php
/**
 * Theme setup.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'woocommerce' );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		// The file time changes on every deploy, so browsers never keep an old stylesheet.
		wp_enqueue_style(
			'aniphelia',
			get_stylesheet_uri(),
			array(),
			(string) filemtime( get_stylesheet_directory() . '/style.css' )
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
