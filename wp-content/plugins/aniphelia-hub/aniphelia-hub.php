<?php
/**
 * Plugin Name: Aniphelia Hub
 * Description: Custom shop features for Aniphelia.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.2
 * Author: Aproxian Lab
 * Text Domain: aniphelia-hub
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

// The deploy writes the commit id to BUILD, and checks for this tag afterwards.
add_action(
	'wp_head',
	static function (): void {
		$file = __DIR__ . '/BUILD';
		if ( is_readable( $file ) ) {
			printf( "<meta name=\"aniphelia-build\" content=\"%s\">\n", esc_attr( trim( (string) file_get_contents( $file ) ) ) );
		}
	}
);
