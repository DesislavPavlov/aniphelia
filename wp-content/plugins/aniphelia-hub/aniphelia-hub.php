<?php
/**
 * Plugin Name: Aniphelia Hub
 * Description: Custom shop features for Aniphelia.
 * Version: 0.4.0
 * Requires at least: 7.0
 * Requires PHP: 8.2
 * Author: Aproxian Lab
 * Text Domain: aniphelia-hub
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/includes/catalog.php';
require __DIR__ . '/includes/filters.php';
require __DIR__ . '/includes/search.php';
require __DIR__ . '/includes/cart.php';
require __DIR__ . '/includes/studio/garments.php';
require __DIR__ . '/includes/studio/art.php';
require __DIR__ . '/includes/studio/design.php';
if ( is_admin() ) {
	require __DIR__ . '/includes/studio/admin.php';
}
if ( class_exists( 'WooCommerce' ) || in_array( 'woocommerce/woocommerce.php', (array) get_option( 'active_plugins' ), true ) ) {
	foreach ( array( 'settings', 'ledger', 'orders', 'members', 'reviews', 'designs', 'forum', 'discord', 'discord-bot', 'jobs' ) as $ani_file ) {
		require __DIR__ . "/includes/club/$ani_file.php";
	}
	if ( is_admin() ) {
		require __DIR__ . '/includes/club/admin.php';
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require __DIR__ . '/includes/class-aniphelia-command.php';
	WP_CLI::add_command( 'aniphelia', 'Aniphelia_Command' );
}

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__ );
		}
	}
);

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
