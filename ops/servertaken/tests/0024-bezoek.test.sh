#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/bezoek.php with stand-ins for the functions of WordPress: no loading screen over the page and room
# for the store notice, and a product card that opens the product. Run: bash ops/servertaken/tests/0024-bezoek.test.sh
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
do_action( 'wp_footer' );
echo "\n";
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
grep -q 'ht-ctc-chat{z-index:99999!important}' "$WORK/out" || fail "the WhatsApp button lies over the cookie banner"
# The card itself: the script runs in Node with a stand-in for the page.
sed -n 's#.*<script id="wpshop-kaart">\(.*\)</script>.*#\1#p' "$WORK/out" >"$WORK/card.js"
[[ -s "$WORK/card.js" ]] || fail "the script of the product card is not in the page"
cat >"$WORK/card.test.js" <<'JS'
const fs = require('fs');
let click, opened = 0, selected = '';
global.document = { addEventListener: (name, call) => { click = call; } };
global.getSelection = () => selected;
eval(fs.readFileSync(process.argv[2], 'utf8'));
const press = (own, name = true, prevented = false) => {
  opened = 0;
  const card = { querySelector: () => (name ? { click: () => { opened++; } } : null) };
  click({ defaultPrevented: prevented, target: { closest: (s) => (s === '.product>.product-wrapper' ? card : own && s.split(',').includes(own) ? {} : null) } });
  return opened;
};
const same = (what, want, got) => { if (want !== got) { console.error(`FAIL: ${what}`); process.exit(1); } };
same('price and stock open the product', 1, press(null));
for (const own of ['a', 'button', 'input', '.quantity', '.product-group-button-meta']) same(`${own} keeps its own click`, 0, press(own));
same('a card without a product', 0, press(null, false));
same('a click that was handled already', 0, press(null, true, true));
selected = 'text';
same('selecting text opens nothing', 0, press(null));
JS
node "$WORK/card.test.js" "$WORK/card.js"
echo "all visit tests passed"
