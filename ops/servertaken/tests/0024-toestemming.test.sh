#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/toestemming.php with stand-ins for WordPress and the browser: which addresses wait for the cookie banner,
# and that Google gets the choice before the visit. Run: bash ops/servertaken/tests/0024-toestemming.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/toestemming.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
cat >"$WORK/test.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
$hooks = array(); $feed = false; $script = null;
function fail( $text ) { fwrite( STDERR, "FAIL: $text\n" ); exit( 1 ); }
function same( $what, $want, $got ) { if ( $want !== $got ) { fail( "$what: " . var_export( $got, true ) ); } }
function add_action( $hook, $call, $priority = 10 ) { global $hooks; $hooks[ $hook ] = $call; }
function add_filter( $hook, $call, $priority = 10 ) { add_action( $hook, $call ); }
function has_filter( $hook ) { global $hooks; return isset( $hooks[ $hook ] ); }
function is_feed() { global $feed; return $feed; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_add_inline_script( $name, $text, $place ) { global $script; same( 'the place of the script', 'cookie-law-info before', "$name $place" ); $script = $text; }
require getenv( 'PLUGIN' );
$hooks['wp_enqueue_scripts']();
file_put_contents( getenv( 'WORK' ) . '/before.js', $script );

$collect = $hooks['wp_should_output_buffer_template_for_enhancement'];
same( 'nobody listens: the answer of another plugin stands', false, $collect( false ) );
$feed = true;
$hooks['template_redirect']();
same( 'a feed', false, isset( $hooks['wp_template_enhancement_output_buffer'] ) );
$feed = false;
$hooks['template_redirect']();
$page = $hooks['wp_template_enhancement_output_buffer'];
same( 'WordPress collects the page, also when Elementor switched that off', true, $collect( false ) );

$banner = '<script id="cookie-law-info-js" src="https://shop.example/script.min.js"></script>';
$google = '<script id="google_gtagjs-js" src="https://www.googletagmanager.com/gtag/js?id=GT-1&#038;l=x" async></script><script async src="https://www.googletagmanager.com/gtag/js?id=AW-1"></script>';
$rest   = '<script src="https://shop.example/jquery.js"></script><script id="google_gtagjs-js-after">gtag("config","GT-1");</script>';
$early  = "<link rel='dns-prefetch' href='//www.googletagmanager.com' />";
$frame  = '<noscript> <iframe src="https://www.googletagmanager.com/ns.html?id=GTM-1" height="0"></iframe> </noscript>';
same( 'a page without the banner', $google . $rest . $early . $frame, $page( $google . $rest . $early . $frame ) );
$got = $page( $banner . $google . $rest . $early . $frame . '<noscript><img src="a.png"></noscript>' );
same( 'the scripts of the shop and the queue', true, 0 === strpos( $got, $banner ) && false !== strpos( $got, $rest . '<noscript><img src="a.png"></noscript>' ) );
same( 'tags that the browser would fetch right away', 0, preg_match( '~<(?:script|link|iframe)[^>]*googletagmanager~', $got ) );
same( 'the loaders', 2, preg_match_all( '~<script>(\(function\(s\).*?)</script>~', $got, $loaders ) );
file_put_contents( getenv( 'WORK' ) . '/loaders.js', implode( ";\n", $loaders[1] ) );
PHP
WORK="$WORK" PLUGIN="$SHOP/wordpress/toestemming.php" php "$WORK/test.php"

cat >"$WORK/test.js" <<'JS'
const fs = require('fs');
const [before, loaders] = ['before.js', 'loaders.js'].map((name) => fs.readFileSync(`${process.argv[2]}/${name}`, 'utf8'));
const same = (what, want, got) => { if (JSON.stringify(want) !== JSON.stringify(got)) { console.error(`FAIL: ${what}: ${JSON.stringify(got)}`); process.exit(1); } };
const item = (...all) => (function () { return arguments; })(...all);
let accept, added;
/** A page with this cookie; the queue holds what the plugins put there before the choice. */
const open = (cookie, queue) => {
  added = [];
  global.window = { dataLayer: queue };
  global.document = { cookie, addEventListener: (name, call) => { same('the event', 'cookieyes_consent_update', name); accept = (list) => call({ detail: { accepted: list } }); }, createElement: () => ({}), head: { appendChild: (s) => added.push(s.src) } };
  global._ckyConfig = { _providersToBlock: [{ re: 'own' }] };
  eval(before);
  return () => window.dataLayer.map((x) => [x[0], x[1], x[2] && x[2].analytics_storage, x[2] && x[2].ad_storage].filter(Boolean).join(' '));
};
const refused = () => [item('consent', 'update', { analytics_storage: 'denied' }), item('config', 'GT-1')];

let queue = open('', refused());
same('what waits', ['own', 'googletagmanager.com analytics', 'clarity.ms analytics', 'leadinfo.net advertisement'], _ckyConfig._providersToBlock.map((p) => [p.re, ...(p.categories || [])].join(' ')));
same('no choice changes nothing', ['consent update denied', 'config GT-1'], queue());
accept(['necessary', 'analytics', 'advertisement']);
same('accepting', ['consent update granted granted', 'config GT-1'], queue());
queue = open('', refused());
accept(['necessary', 'analytics']);
same('only statistics', ['consent update granted denied', 'config GT-1'], queue());
queue = open('', refused());
window.google_tag_manager = {};
accept(['analytics', 'advertisement']);
same('Google is there already and hears it from the plugins', ['consent update denied', 'config GT-1'], queue());
queue = open('a=1; cookieyes-consent=consentid:x%2Cconsent:yes%2Caction:yes%2Cnecessary:yes%2Canalytics:yes%2Cadvertisement:no; b=2', [item('config', 'GT-1')]);
same('a next page', ['consent update granted denied', 'config GT-1'], queue());
queue = open('cookieyes-consent=consentid:x,consent:,action:,necessary:,analytics:,advertisement:', [item('config', 'GT-1')]);
same('a next page without a choice', ['config GT-1'], queue());
eval(loaders);
same('the addresses of Google', ['https://www.googletagmanager.com/gtag/js?id=GT-1&l=x', 'https://www.googletagmanager.com/gtag/js?id=AW-1'], added);
JS
node "$WORK/test.js" "$WORK"
echo "all consent tests passed"
