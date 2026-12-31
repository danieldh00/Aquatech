<?php
/**
 * Plugin Name: Sitediagnose zonder vals alarm
 * Description: Laat Sitediagnose de paginacache van nginx herkennen, verbergt de controle van de WordPress.com-koppeling zolang die er niet is en die van de Consent API zolang de cookiebanner werkt, en houdt een nieuwe koppeling tegen.
 *
 * The items are wrong for this shop: the page cache is in front of WordPress, and the connection was removed on purpose (2026-12-30).
 * None is hidden for good: without a cache, or with a connection that breaks, the item is back. The number in the menu follows,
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
		// Lists every plugin that did not register with the Consent API. Here CookieYes with toestemming.php holds back what measures, so
		// it says nothing, as long as both are on.
		if ( defined( 'CLI_VERSION' ) && function_exists( 'wpshop_hold_google' ) ) {
			unset( $tests['direct']['wp-consent-api'] );
		}
		return $tests;
	},
	PHP_INT_MAX
);

/**
 * No new connection: the owner chose on 2026-12-30 to depend on no outside party, and on 2026-12-31 the shop was registered again
 * without a user. WooCommerce asks jetpack_pre_register before most registrations, but not before all of them; the request itself is
 * the same for every one, so that is refused too. To connect on purpose, remove both filters first.
 */
function wpshop_no_connection() {
	return new WP_Error( 'wpshop_no_connection', 'Deze shop is bewust niet gekoppeld aan WordPress.com.' );
}
add_filter( 'jetpack_pre_register', 'wpshop_no_connection', PHP_INT_MAX );
add_filter(
	'pre_http_request',
	function ( $answer, $args, $url ) {
		return preg_match( '~^https?://jetpack\.wordpress\.com/jetpack\.register(?:[/?]|$)~i', $url ) ? wpshop_no_connection() : $answer;
	},
	PHP_INT_MAX,
	3
);
