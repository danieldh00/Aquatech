#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/sitediagnose.php with stand-ins for WordPress: only the false alarms go, they come back when they
# are right, and the shop does not register at WordPress.com again. Run: bash ops/servertaken/tests/0024-sitediagnose.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
fail() { echo "FAIL: $*" >&2; exit 1; }
grep -q 'wordpress/sitediagnose.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || fail "the plugin is not mounted"
grep -q 'add_header X-Shop-Cache \$upstream_cache_status' "$SHOP/edge/nginx.conf" || fail "nginx no longer sends the header that the plugin looks for"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
cat >"$WORK/test.php" <<'PHP'
<?php
namespace Automattic\Jetpack\Connection {
	if ( ! getenv( 'WITHOUT' ) ) { class Manager { public static $connected = false; public function is_connected() { return self::$connected; } } }
}
namespace {
	define( 'ABSPATH', '/' );
	class WP_Error { public $code; public function __construct( $code ) { $this->code = $code; } }
	$filters = array();
	function add_filter( $hook, $call ) { global $filters; $filters[ $hook ] = $call; }
	function same( $what, $want, $got ) { if ( $want !== $got ) { fwrite( STDERR, "FAIL: $what: " . var_export( $got, true ) . "\n" ); exit( 1 ); } }
	require getenv( 'PLUGIN' );

	$all  = array( 'direct' => array( 'php_version' => 1, 'test__connection_token_health' => 2, 'test__wpcom_connection_test' => 3 ), 'async' => array( 'page_cache' => 4 ) );
	$less = $all;
	unset( $less['direct']['test__connection_token_health'] );
	$tests = $filters['site_status_tests'];
	if ( getenv( 'WITHOUT' ) ) {
		same( 'without WooCommerce', $all, $tests( $all ) );
		exit( 0 );
	}
	same( 'no connection', $less, $tests( $all ) );
	Automattic\Jetpack\Connection\Manager::$connected = true;
	same( 'a connection', $all, $tests( $all ) );
	echo "ok - the connection is only left out while there is none\n";

	$answer = $filters['jetpack_pre_register']( null );
	same( 'a new registration', 'wpshop_no_connection', $answer instanceof WP_Error ? $answer->code : $answer );
	$request = $filters['pre_http_request'];
	foreach ( array( 'https://jetpack.wordpress.com/jetpack.register/1/', 'https://jetpack.wordpress.com/jetpack.register/1/?x=1' ) as $url ) {
		$answer = $request( false, array(), $url );
		same( $url, 'wpshop_no_connection', $answer instanceof WP_Error ? $answer->code : $answer );
	}
	foreach ( array( 'https://jetpack.wordpress.com/jetpack.token/1/', 'https://api.stripe.com/v1/payment_intents', 'https://example.com/?u=https://jetpack.wordpress.com/jetpack.register/1/' ) as $url ) {
		same( $url, false, $request( false, array(), $url ) );
	}
	echo "ok - no new registration at WordPress.com\n";

	$all['direct']['wp-consent-api'] = 5;
	same( 'the Consent API without the cookie banner', $all, $tests( $all ) );
	define( 'CLI_VERSION', '3' );
	same( 'the Consent API without toestemming.php', $all, $tests( $all ) );
	eval( 'function wpshop_hold_google() {}' );
	$less = $all;
	unset( $less['direct']['wp-consent-api'] );
	same( 'the Consent API with both', $less, $tests( $all ) );
	echo "ok - the Consent API is only left out while cookies are asked for\n";

	$headers = $filters['site_status_page_cache_supported_cache_headers']( array( 'age' => null ) );
	same( 'the headers', array( 'age', 'x-shop-cache' ), array_keys( $headers ) );
	foreach ( array( 'HIT' => true, 'STALE' => true, 'UPDATING' => true, 'MISS' => false, 'EXPIRED' => false, 'BYPASS' => false ) as $value => $want ) {
		same( $value, $want, $headers['x-shop-cache']( $value ) );
	}
	echo "ok - only a page from the cache counts as a cache\n";
}
PHP
export PLUGIN="$SHOP/wordpress/sitediagnose.php"
php "$WORK/test.php"
WITHOUT=1 php "$WORK/test.php"
echo "all Site Health tests passed"
