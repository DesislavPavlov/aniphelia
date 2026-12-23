<?php
/**
 * Styles and scripts. Only the shop's own files load, plus WooCommerce's on cart, checkout and account.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Colour themes: slug => name, background, accent. The first is the default.
 */
function ani_themes(): array {
	return array(
		'lime'     => array( 'Лайм', '#0b0d13', '#b8ff2e' ),
		'lavender' => array( 'Лавандула', '#0b0d13', '#a99aff' ),
		'sakura'   => array( 'Сакура', '#0b0d13', '#ff7eb6' ),
		'paper'    => array( 'Хартия', '#f3efe6', '#4b2bd9' ),
	);
}

/**
 * Whether this page needs WooCommerce's own scripts.
 */
function ani_is_woo_form_page(): bool {
	return class_exists( 'WooCommerce' ) && ( is_cart() || is_checkout() || is_account_page() );
}

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		// The file time changes on every deploy, so browsers never keep an old file.
		$style = static function ( string $name, array $deps = array() ): void {
			$path = "/assets/css/$name.css";
			wp_enqueue_style( "ani-$name", get_theme_file_uri( $path ), $deps, (string) filemtime( get_theme_file_path( $path ) ) );
		};
		$script = static function ( string $name, array $deps = array() ): void {
			$path = "/assets/js/$name.js";
			wp_enqueue_script(
				"ani-$name",
				get_theme_file_uri( $path ),
				$deps,
				(string) filemtime( get_theme_file_path( $path ) ),
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		};

		$style( 'main' );
		$script( 'main' );
		wp_add_inline_script(
			'ani-main',
			'window.ANI=' . wp_json_encode(
				array(
					'ajax' => home_url( '/?wc-ajax=' ),
					'rest' => rest_url( 'aniphelia/v1/' ),
					'shop' => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
				)
			) . ';',
			'before'
		);

		if ( is_front_page() ) {
			$style( 'home', array( 'ani-main' ) );
			$script( 'home', array( 'ani-main' ) );
		}
		if ( is_page( 'studio' ) && function_exists( 'ani_studio_products' ) ) {
			$style( 'studio', array( 'ani-main' ) );
			$script( 'studio', array( 'ani-main' ) );
		}
		if ( ani_is_woo_form_page() ) {
			$style( 'forms', array( 'ani-main' ) );
		}
	}
);

add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_dequeue_style( 'wc-blocks-style' );
		wp_dequeue_style( 'classic-theme-styles' );
		wp_dequeue_style( 'global-styles' );
		if ( ! is_singular( 'post' ) ) {
			wp_dequeue_style( 'wp-block-library' );
		}
		if ( ! ani_is_woo_form_page() ) {
			foreach ( array( 'woocommerce', 'wc-add-to-cart', 'wc-cart-fragments', 'wc-add-to-cart-variation', 'wc-single-product', 'wc-order-attribution', 'sourcebuster-js' ) as $handle ) {
				wp_dequeue_script( $handle );
			}
		}
	},
	100
);

remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );

add_action(
	'wp_head',
	static function (): void {
		// Set the saved colour theme before anything is painted.
		$themes = wp_json_encode( array_map( static fn ( array $t ): string => $t[1], ani_themes() ) );
		echo '<meta name="theme-color" content="#0b0d13">' . "\n";
		echo '<script>(function(t){try{var s=localStorage.getItem("ani-theme");if(t[s]){document.documentElement.dataset.theme=s;document.querySelector("meta[name=theme-color]").content=t[s]}}catch(e){}document.documentElement.classList.add("js")})(' . $themes . ')</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		foreach ( array( 'unbounded-cyr', 'unbounded-lat', 'onest-cyr' ) as $font ) {
			printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( get_theme_file_uri( "/assets/fonts/$font.woff2" ) ) );
		}
	},
	1
);

// Garment drawings, prints and icons, used all over the page through <use>.
add_action(
	'wp_body_open',
	static function (): void {
		readfile( get_theme_file_path( '/assets/sprite.svg' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	},
	1
);
