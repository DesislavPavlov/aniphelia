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

// bin/release.sh writes BUILD. This tag shows which version is live.
add_action(
	'wp_head',
	static function (): void {
		$file = __DIR__ . '/BUILD';
		if ( is_readable( $file ) ) {
			printf( "<meta name=\"aniphelia-plugin-build\" content=\"%s\">\n", esc_attr( trim( (string) file_get_contents( $file ) ) ) );
		}
	}
);
