#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/eerstebeeld.php with stand-ins for WordPress and the browser: the cookie banner at the start of the page,
# own fonts, and stylesheets that can wait. Run: bash ops/servertaken/tests/0024-eerstebeeld.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/eerstebeeld.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
cat >"$WORK/test.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
$hooks = array(); $now = array();
function fail( $text ) { fwrite( STDERR, "FAIL: $text\n" ); exit( 1 ); }
function same( $what, $want, $got ) { if ( $want !== $got ) { fail( "$what: " . var_export( $got, true ) ); } }
function add_action( $hook, $call, $priority = 10 ) { global $hooks; $hooks[ $hook ][] = $call; }
function add_filter( $hook, $call, $priority = 10 ) { add_action( $hook, $call ); }
function is_product() { global $now; return ! empty( $now['product'] ); }
function is_feed() { global $now; return ! empty( $now['feed'] ); }
function wpshop_is_light_page() { global $now; return ! empty( $now['light'] ); }
require getenv( 'PLUGIN' );
/** The page as a visitor gets it. */
function visit( $page, $html ) {
	global $now, $hooks;
	$now = $page;
	unset( $hooks['wp_template_enhancement_output_buffer'] );
	foreach ( $hooks['template_redirect'] as $call ) { $call(); }
	foreach ( $hooks['wp_template_enhancement_output_buffer'] ?? array() as $call ) { $html = $call( $html ); }
	return $html;
}
$light = array( 'light' => true );

// The cookie banner.
$text   = '<script id="ckyBannerTemplate" type="text/template"><div class="cky-overlay cky-hide"></div><p>50% $1 \\1 korting</p></script>';
$cookie = '<script id="cookie-law-info-js" src="https://shop.example/script.min.js?ver=3.5.1"></script>';
$page   = '<html><head><script id="cookie-law-info-js-before">x</script>' . $cookie . '</head><body class="home"><p>Shop</p>' . $text . '</body></html>';
foreach ( array( $light, array() ) as $kind ) {
	$got = visit( $kind, $page );
	same( 'the text of the banner is there once', 1, substr_count( $got, $text ) );
	same( 'the start of the page', 1, preg_match( '~<body class="home">' . preg_quote( $text, '~' ) . '<script>([^<]+)</script><p>Shop</p></body>~', $got, $show ) );
	same( 'around the script of CookieYes', 1, preg_match( '~<script>([^<]+)</script>' . preg_quote( $cookie, '~' ) . '<script>([^<]+)</script></head>~', $got, $around ) );
}
file_put_contents( getenv( 'WORK' ) . '/parts.json', json_encode( array( $around[1], $around[2], $show[1] ) ) );
foreach ( array( 'no banner' => str_replace( $text, '', $page ), 'no script' => str_replace( $cookie, '', $page ), 'two scripts' => str_replace( $cookie, $cookie . $cookie, $page ), 'no body' => str_replace( '<body class="home">', '', $page ) ) as $what => $other ) {
	same( $what, $other, visit( $light, $other ) );
}
same( 'a feed', $page, visit( $light + array( 'feed' => true ), $page ) );
echo "ok - the cookie banner is at the start of every page, and a page without it stays as it is\n";

// The fonts.
$google = 'https://fonts.googleapis.com/css?family=Outfit:400,600,700%7CPlayfair%20Display:400italic&#038;subset=latin&#038;display=swap&#038;ver=1';
$sheet  = '<link rel="stylesheet" href="' . $google . '" />';
$links  = '<link rel="preload" as="style" href="' . $google . '" /><link rel="stylesheet" href="' . $google . '" media="print" onload="this.media=\'all\'"><noscript>' . $sheet . '</noscript>';
$early  = "<link rel='dns-prefetch' href='//fonts.googleapis.com' />\n<link rel='preconnect' href='https://fonts.gstatic.com' crossorigin />\n" . '<link rel="preconnect" href="https://fonts.gstatic.com/" crossorigin>';
$other  = "<link rel='dns-prefetch' href='//js.stripe.com' />";
foreach ( array( $links, $sheet ) as $form ) {
	$got = visit( array(), "<html><head lang=\"nl\">$early$other$form<style>a</style></head><body></body></html>" );
	same( 'nothing of Google is left', 0, preg_match( '~fonts\.g(?:oogleapis|static)~', $got ) );
	same( 'the rest of the head', true, false !== strpos( $got, $other ) && false !== strpos( $got, '<style>a</style></head>' ) );
	same( 'the first font is asked for right away', 1, preg_match_all( '~<head lang="nl"><link rel="preload" as="font" type="font/woff2" crossorigin href="[^"]+outfit-v15-latin\.woff2">~', $got ) );
	same( 'the weights of the theme', 6, preg_match_all( '~font-family:Outfit;font-style:normal;font-weight:[467]00;~', $got ) );
	same( 'the rules', 1, substr_count( $got, '<style id="wpshop-lettertypen">' ) );
}
preg_match_all( '~/wp-content/wpshop-lettertypen/([\w.-]+)~', $got, $files );
$files = array_unique( $files[1] );
same( 'the number of fonts', 4, count( $files ) );
foreach ( $files as $file ) {
	$font = getenv( 'SHOP' ) . "/edge/lettertypen/$file";
	same( "the font $file", 'wOF2', is_file( $font ) ? file_get_contents( $font, false, null, 0, 4 ) : null );
}
$changed = '<head>' . $early . str_replace( 'Outfit:400', 'Lato:400', $links ) . '</head>';
same( 'another font chosen in the theme', $changed, visit( $light, $changed ) );
echo "ok - the fonts of the theme come from this server; another choice in the theme keeps working\n";

// Stylesheets that can wait.
$css    = function ( $name, $media = 'all' ) { return "<link rel='stylesheet' id='$name-css' href='https://shop.example/$name.css?ver=1' media='$media' />"; };
$keep   = $css( 'druco-style' ) . $css( 'woocommerce-general' ) . $css( 'photoswipe', 'print' ) . $css( 'photoswipe-x' );
$wait   = $css( 'photoswipe' );
$waited = "<link rel='stylesheet' id='photoswipe-css' href='https://shop.example/photoswipe.css?ver=1' media='print' onload=\"this.media='all'\" /><noscript>$wait</noscript>";
same( 'a page of the shop', $keep . $waited . $keep, visit( $light, $keep . $wait . $keep ) );
foreach ( array( 'wp-block-library', 'font-awesome-5', 'font-linearicons-icon', 'woosc-frontend' ) as $name ) {
	same( "$name waits", 1, substr_count( visit( $light, $css( $name ) ), "media='print'" ) );
}
same( 'the photo carousel does not wait: the home page would jump', $css( 'swiper' ), visit( $light, $css( 'swiper' ) ) );
same( 'cart, checkout and account', $keep . $wait, visit( array(), $keep . $wait ) );
echo "ok - only stylesheets on the list wait, in their own place, and not at the cart or checkout\n";

// The photos of a product.
$head = function ( $page ) { global $now, $hooks; $now = $page; ob_start(); foreach ( $hooks['wp_head'] as $call ) { $call(); } return ob_get_clean(); };
same( 'another page', '', $head( $light ) );
same( 'a product page', 1, preg_match( '~^<style id="wpshop-productfoto">[^<]+</style>\n$~', $head( array( 'product' => true ) ), $style ) );
same( 'the photo viewer, whose stylesheet waits, stays closed', 1, substr_count( $style[0], ">.pswp{display:none}\n" ) );
echo "ok - a product page shows its first photo right away\n";
PHP
WORK="$WORK" SHOP="$SHOP" PLUGIN="$SHOP/wordpress/eerstebeeld.php" php "$WORK/test.php"

cat >"$WORK/test.js" <<'JS'
const [before, after, show] = JSON.parse(require('fs').readFileSync(`${process.argv[2]}/parts.json`, 'utf8'));
const same = (what, want, got) => { if (JSON.stringify(want) !== JSON.stringify(got)) { console.error(`FAIL: ${what}: ${JSON.stringify(got)}`); process.exit(1); } };
const heard = [];
class Page { addEventListener(...all) { heard.push(all); } }
const own = Page.prototype.addEventListener;
global.window = global; global.document = new Page();
let shown = 0;
const run = (code) => (0, eval)(code);
run(show);
same('without CookieYes nothing happens', 0, shown);
run(before);
document.addEventListener('DOMContentLoaded', () => { shown++; });
document.addEventListener('click', 'call', true);
run(after);
same('other listeners', [['click', 'call', true]], heard);
same('the page has its own function again', true, document.addEventListener === own && !Object.hasOwn(document, 'addEventListener'));
same('not before its text is there', 0, shown);
run(show);
same('the banner at the start of the page', 1, shown);
document.addEventListener('DOMContentLoaded', 'later');
same('a script after it', ['DOMContentLoaded', 'later'], heard[1]);
JS
node "$WORK/test.js" "$WORK"
echo "ok - the banner is shown at the start, and other scripts notice nothing"
echo "all first view tests passed"
