#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/beheer.php with stand-ins for the functions of WordPress: only the two slow parts of the admin are
# skipped, whatever else these plugins do goes on. Run: bash ops/servertaken/tests/0024-beheer.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/beheer.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
fail() { echo "FAIL: $*" >&2; exit 1; }
cat >"$WORK/page.php" <<'PHP'
<?php
namespace Automattic\WooCommerce\GoogleListingsAndAds\Menu {
	class NotificationManager { public function display_aggregated_notification_pill() { echo "slow count\n"; } public function other() { echo "google menu\n"; } }
}
namespace {
	define( 'ABSPATH', '/' );
	class WC_Connect_Loader { public function add_sift_js_tracker() { echo "slow tracker\n"; } public function other() { echo "tax script\n"; } }
	class Other { public function add_sift_js_tracker() { echo "same name, other class\n"; } }
	class Hook { public $callbacks = array(); }
	$wp_filter = array(); $current = '';
	function add_action( $hook, $call, $priority = 10 ) { global $wp_filter; $wp_filter[ $hook ] ??= new Hook(); $wp_filter[ $hook ]->callbacks[ $priority ][] = array( 'function' => $call ); }
	function remove_action( $hook, $call, $priority ) { global $wp_filter; foreach ( $wp_filter[ $hook ]->callbacks[ $priority ] as $id => $item ) { if ( $item['function'] === $call ) { unset( $wp_filter[ $hook ]->callbacks[ $priority ][ $id ] ); } } }
	function current_filter() { global $current; return $current; }
	function do_action( $hook ) {
		global $wp_filter, $current; $current = $hook;
		$order = array_keys( $wp_filter[ $hook ]->callbacks ); sort( $order );
		foreach ( $order as $priority ) { foreach ( array_keys( $wp_filter[ $hook ]->callbacks[ $priority ] ) as $id ) { $wp_filter[ $hook ]->callbacks[ $priority ][ $id ]['function'](); } }
	}
	require getenv( 'PLUGIN' );
	if ( ! getenv( 'WITHOUT' ) ) {
		$google = new Automattic\WooCommerce\GoogleListingsAndAds\Menu\NotificationManager(); $tax = new WC_Connect_Loader();
		add_action( 'admin_menu', array( $google, 'display_aggregated_notification_pill' ), 20 ); add_action( 'admin_menu', array( $google, 'other' ), 20 );
		add_action( 'admin_print_footer_scripts', array( $tax, 'add_sift_js_tracker' ) ); add_action( 'admin_print_footer_scripts', array( $tax, 'other' ) );
	}
	add_action( 'admin_menu', function () { echo "menu\n"; } );
	add_action( 'admin_print_footer_scripts', array( new Other(), 'add_sift_js_tracker' ) );
	do_action( 'admin_menu' );
	do_action( 'admin_print_footer_scripts' );
}
PHP
export PLUGIN="$SHOP/wordpress/beheer.php"
out="$(php "$WORK/page.php" 2>&1)"
[ "$out" = $'menu\ngoogle menu\ntax script\nsame name, other class' ] || fail "only the two slow parts go: $out"
out="$(WITHOUT=1 php "$WORK/page.php" 2>&1)"
[ "$out" = $'menu\nsame name, other class' ] || fail "works without these plugins: $out"
echo "all admin tests passed"
