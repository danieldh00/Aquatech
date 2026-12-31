<?php
/**
 * Plugin Name: Sitediagnose zonder vals alarm
 * Description: Laat Sitediagnose de paginacache van nginx herkennen, verbergt de controle van de WordPress.com-koppeling zolang die er niet is, en houdt een nieuwe koppeling tegen.
 *
 * Both items are wrong for this shop: the page cache is in front of WordPress, and the connection was removed on purpose (2026-12-30).
 * Neither is hidden for good: without a cache, or with a connection that breaks, the item is back. The number in the menu follows,
 * because WordPress counts what this page shows. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** WordPress asks for the home page three times and looks for a header of a cache that it knows; ours is set in edge/nginx.conf. */
add_filter(
	'site_status_page_cache_supported_cache_headers',
	function ( $headers ) {
		$headers['x-shop-cache'] = function ( $value ) {
			return in_array( $value, array( 'HIT', 'STALE', 'UPDATING' ), true );
		};
		return $headers;
	}
);

/** WooCommerce checks the key of the connection also when there is no connection, and then calls it a critical problem. */
add_filter(
	'site_status_tests',
	function ( $tests ) {
		$connection = 'Automattic\Jetpack\Connection\Manager';
		if ( class_exists( $connection ) && ! ( new $connection() )->is_connected() ) {
			unset( $tests['direct']['test__connection_token_health'] );
		}
		return $tests;
	},
	PHP_INT_MAX
);

/**
 * No new connection: the owner chose on 2026-12-30 to depend on no outside party, and on 2026-12-31 the shop was registered again
 * without a user. WooCommerce asks this before every registration, also after a click. To connect on purpose, remove this first.
 */
add_filter(
	'jetpack_pre_register',
	function () {
		return new WP_Error( 'wpshop_no_connection', 'Deze shop is bewust niet gekoppeld aan WordPress.com.' );
	},
	PHP_INT_MAX
);
