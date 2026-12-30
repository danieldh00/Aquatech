#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/meting.php (temporary) with stand-ins for the functions of WordPress: it measures only for an
# administrator who asks for it, and shows no query texts or addresses. Run: bash ops/servertaken/tests/0024-meting.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/meting.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
fail() { echo "FAIL: $*" >&2; exit 1; }
cat >"$WORK/page.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
$_GET = getenv( 'ASK' ) ? array( 'wpshop_meting' => '1' ) : array();
$_SERVER['REQUEST_METHOD'] = getenv( 'METHOD' ) ?: 'GET';
$_SERVER['SCRIPT_NAME'] = '/wp-admin/' . ( getenv( 'SCRIPT' ) ?: 'profile.php' );
class Hook { public $callbacks = array(); }
$wp_filter = array(); $current = ''; $done = array();
$wpdb = (object) array( 'queries' => array( array( "SELECT 'KLANTGEGEVEN'", 0.5, "require('/pad/profile.php'), get_option", 0, array() ) ) );
function is_admin() { return ! getenv( 'FRONT' ); }
function current_user_can( $right ) { return 'manage_options' === $right && ! getenv( 'EDITOR_ONLY' ); }
function add_action( $hook, $call, $priority = 10 ) { global $wp_filter; $wp_filter[ $hook ] ??= new Hook(); $wp_filter[ $hook ]->callbacks[ $priority ][ 'k' . spl_object_id( (object) array() ) . count( $wp_filter[ $hook ]->callbacks[ $priority ] ?? array() ) ] = array( 'function' => $call ); }
function add_filter( ...$args ) { add_action( ...$args ); }
function remove_all( $hook, $priority ) { global $wp_filter; unset( $wp_filter[ $hook ]->callbacks[ $priority ] ); }
function current_filter() { global $current; return $current; }
function did_action( $hook ) { global $done; return isset( $done[ $hook ] ); }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
function esc_html( $text ) { return htmlspecialchars( $text ); }
function run_hook( $hook, ...$args ) {
	global $wp_filter, $current, $done;
	$done[ $hook ] = true; $before = $current; $current = $hook;
	$order = array_keys( $wp_filter[ $hook ]->callbacks ?? array() ); sort( $order );
	foreach ( $order as $priority ) { foreach ( array_keys( $wp_filter[ $hook ]->callbacks[ $priority ] ?? array() ) as $id ) { $wp_filter[ $hook ]->callbacks[ $priority ][ $id ]['function']( ...$args ); } }
	$current = $before;
}
require getenv( 'PLUGIN' );
echo 'queries kept: ' . ( defined( 'SAVEQUERIES' ) ? 'yes' : 'no' ) . "\n";
function slow() { usleep( 60000 ); echo "slow ran\n"; }
function outer() { usleep( 20000 ); run_hook( 'admin_head' ); }
add_action( 'admin_init', 'outer' );
add_action( 'admin_head', 'slow' );
add_action( 'admin_head', function () { echo "NOT REMOVED\n"; }, 20 );
add_action( 'admin_head', function () { remove_all( 'admin_head', 20 ); }, 5 );
run_hook( 'admin_init' );
run_hook( 'pre_http_request', false, array(), 'https://dienst.example/pad?sleutel=GEHEIM' );
run_hook( 'http_api_debug', null, 'response', '', array(), 'https://dienst.example/pad?sleutel=GEHEIM' );
run_hook( 'admin_footer' );
run_hook( 'shutdown' );
PHP
page() { env PLUGIN="$SHOP/wordpress/meting.php" "$@" php "$WORK/page.php" >"$WORK/out" 2>&1 || fail "$* stops: $(cat "$WORK/out")"; }

page ASK=1
grep -q 'id="wpshop-meting"' "$WORK/out" || fail "an administrator who asks sees the measurement: $(cat "$WORK/out")"
grep -Eq '^ +500 ms  database \(1 vragen\)' "$WORK/out" || fail "the time of the database"
grep -Eq '^ +[0-9]+ ms  dienst\.example$' "$WORK/out" || fail "the host of a call to another service"
grep -Eq '^ +(6|7|8|9)[0-9] ms  WordPress: slow \(admin_head\)' "$WORK/out" || fail "the time of a function"
grep -Eq '^ +(2|3|4)[0-9] ms  WordPress: outer \(admin_init\)' "$WORK/out" || fail "a function does not count the time of what it calls"
! grep -Eq 'KLANTGEGEVEN|GEHEIM|/pad|NOT REMOVED|Warning|Deprecated' "$WORK/out" || fail "no data, no addresses, and remove_action still works: $(cat "$WORK/out")"
echo "ok - shows where the time goes, without data"

for who in ASK= 'ASK=1 FRONT=1' 'ASK=1 METHOD=POST' 'ASK=1 SCRIPT=admin-ajax.php' 'ASK=1 SCRIPT=admin-post.php'; do
  # shellcheck disable=SC2086 # more than one setting per case
  page $who
  ! grep -q 'wpshop-meting' "$WORK/out" && grep -qx 'queries kept: no' "$WORK/out" || fail "nothing is measured with $who"
done
page ASK=1 EDITOR_ONLY=1
! grep -q 'wpshop-meting' "$WORK/out" || fail "only an administrator sees the measurement"
echo "ok - does nothing for anyone else"
echo "all measurement tests passed"
