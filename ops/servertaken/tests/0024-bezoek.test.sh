#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/bezoek.php with stand-ins for the functions of WordPress: no loading screen over the page and room
# for the store notice. Run: bash ops/servertaken/tests/0024-bezoek.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/bezoek.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
fail() { echo "FAIL: $*" >&2; exit 1; }
PLUGIN="$SHOP/wordpress/bezoek.php" php >"$WORK/out" <<'PHP'
<?php
// The order of WordPress: wp_head runs wp_enqueue_scripts first and prints the scripts right after wp_print_scripts.
define( 'ABSPATH', '/' );
$hooks = array();
$queue = array();
function add_action( $hook, $call, $priority = 10 ) { global $hooks; $hooks[ $hook ][ $priority ][] = $call; }
function do_action( $hook ) { global $hooks; $list = $hooks[ $hook ] ?? array(); ksort( $list ); foreach ( $list as $calls ) { foreach ( $calls as $call ) { $call(); } } }
function wp_enqueue_script( $name ) { global $queue; $queue[ $name ] = true; }
function wp_dequeue_script( $name ) { global $queue; unset( $queue[ $name ] ); }
function add_filter( $hook, $call, $priority = 10 ) { add_action( $hook, $call, $priority ); }
require getenv( 'PLUGIN' );
add_action( 'wp_enqueue_scripts', function () { wp_enqueue_script( 'druco-loading-screen' ); wp_enqueue_script( 'druco-script' ); }, 99999 );
do_action( 'wp_enqueue_scripts' );
do_action( 'wp_print_scripts' );
echo 'scripts: ' . implode( ' ', array_keys( $queue ) ) . "\n";
do_action( 'wp_head' );
$notice = $hooks['woocommerce_demo_store'][1000][0];
echo 'notice: ' . $notice( '<p class="woocommerce-store-notice" data-notice-id="a1" style="display:none;">Text</p>' ) . "\n";
echo 'none: ' . $notice( '' ) . "\n";
PHP
grep -qx 'scripts: druco-script' "$WORK/out" || fail "only the loading screen goes: $(cat "$WORK/out")"
grep -q '<style.*woocommerce-store-notice{[^}]*position:relative!important' "$WORK/out" || fail "the store notice lies over the header"
# The stylesheet of WooCommerce hides the notice as well, so the style has to show it.
grep -q 'woocommerce-store-notice{[^}]*display:block;' "$WORK/out" || fail "the notice pushes the page down later"
grep -q '^notice: <p class="woocommerce-store-notice" data-notice-id="a1">Text</p><script>.*display="none"' "$WORK/out" || fail "the notice is there from the start, and a dismissed one goes at once"
grep -qx 'none: ' "$WORK/out" || fail "no script without a notice"
echo "all visit tests passed"
