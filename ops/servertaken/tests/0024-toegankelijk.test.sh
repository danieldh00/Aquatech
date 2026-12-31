#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/toegankelijk.php with stand-ins for WordPress: zooming, the main part, links, quantity, headings and colours.
# Run: bash ops/servertaken/tests/0024-toegankelijk.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/toegankelijk.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
cat >"$WORK/test.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
$hooks = array(); $feed = false;
function same( $what, $want, $got ) { if ( $want !== $got ) { fwrite( STDERR, "FAIL: $what: " . var_export( $got, true ) . "\n" ); exit( 1 ); } }
function add_action( $hook, $call ) { global $hooks; $hooks[ $hook ][] = $call; }
function add_filter( $hook, $call ) { add_action( $hook, $call ); }
function is_feed() { global $feed; return $feed; }
require getenv( 'PLUGIN' );
/** The page as a visitor gets it. */
function visit( $html ) {
	global $hooks;
	unset( $hooks['wp_template_enhancement_output_buffer'] );
	foreach ( $hooks['template_redirect'] as $call ) { $call(); }
	foreach ( $hooks['wp_template_enhancement_output_buffer'] ?? array() as $call ) { $html = $call( $html ); }
	return $html;
}

// Zooming.
$got = visit( '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1" />' );
same( 'zooming', 0, strpos( $got, '<meta name="viewport" content="width=device-width, initial-scale=1.0" /><style id="wpshop-invulvelden">@supports (-webkit-touch-callout:none){' ) );
$free = '<meta name="viewport" content="width=device-width, initial-scale=1.0" />';
same( 'a page that can zoom already', $free, visit( $free ) );
echo "ok - a visitor can zoom in\n";

// The main part.
same( 'the main part', '<div id="main" role="main" class="wrapper"><div id="main-content">', visit( '<div id="main" class="wrapper"><div id="main-content">' ) );
foreach ( array( '<main><div id="main">', '<section role="main"></section><div id="main">' ) as $page ) {
	same( 'a page that has one', $page, visit( $page ) );
}
echo "ok - there is one main part\n";

// Links without a name.
$skip  = ' aria-hidden="true" tabindex="-1"';
$photo = '<div class="thumbnail-wrapper"> <a%s href="/p/1/"><figure><img src="1.jpg" alt=""></figure></a></div>';
$name  = '<h2><a href="/p/1/">Pomp</a></h2>';
same( 'the photo of a product', sprintf( $photo, $skip ) . $name, visit( sprintf( $photo, '' ) . $name ) );
same( 'a photo without a named link', sprintf( $photo, '' ), visit( sprintf( $photo, '' ) ) );
$told = str_replace( 'alt=""', 'alt="Pomp"', sprintf( $photo, '' ) ) . $name;
same( 'a photo with a name', $told, visit( $told ) );
$badge = str_replace( '</figure>', '</figure><span>Uitverkocht</span>', sprintf( $photo, '' ) ) . $name;
same( 'a photo with text', $badge, visit( $badge ) );
foreach ( array( 'term', 'banner' ) as $kind ) {
	$button = '<a class="button" href="/c/2/">Bekijken</a>';
	same( "the $kind link", "<a$skip class=\"$kind-link\" href=\"/c/2/\"></a>$button", visit( "<a class=\"$kind-link\" href=\"/c/2/\"></a>$button" ) );
	same( "a $kind link with text", "<a class=\"$kind-link\" href=\"/c/2/\"><b>x</b></a>$button", visit( "<a class=\"$kind-link\" href=\"/c/2/\"><b>x</b></a>$button" ) );
}
$other = '<a class="cart" href="/p/1/"></a>' . $name;
same( 'another link', $other, visit( $other ) );
echo "ok - only a double link without a name is skipped\n";

// The quantity.
$label = '<label class="screen-reader-text" for="quantity_6b3f">Slang 16 &quot;x&quot; aantal</label>' . "\n\t";
same( 'the quantity', $label . '<input aria-label="Slang 16 &quot;x&quot; aantal" type="number"' . "\n" . 'id="quantity_6b3f">', visit( $label . '<input type="number"' . "\n" . 'id="quantity_6b3f">' ) );
$named = $label . '<input type="number" id="quantity_6b3f" aria-label="Aantal">';
same( 'a quantity with a name', $named, visit( $named ) );
echo "ok - the quantity has a name\n";

// Headings: level in the page => level a screen reader gets.
foreach ( array(
	'home'        => array( array( 2, 4, 4, 2, 5, 3, 5, 5, 6, 2 ), array( 2, 3, 3, 2, 3, 3, 4, 4, 5, 2 ) ),
	'category'    => array( array( 1, 3, 3, 2 ), array( 1, 2, 2, 2 ) ),
	'no h1 or h2' => array( array( 4, 4, 2 ), array( 2, 2, 2 ) ),
	'no gaps'     => array( array( 1, 2, 3, 2 ), array( 1, 2, 3, 2 ) ),
) as $what => list( $levels, $want ) ) {
	$page = ''; $good = '';
	foreach ( $levels as $i => $level ) {
		$page .= "<h$level class=\"x\">a</h$level>";
		$good .= "<h$level" . ( $want[ $i ] === $level ? '' : " aria-level=\"$want[$i]\"" ) . " class=\"x\">a</h$level>";
	}
	same( "headings $what", $good, visit( $page ) );
}
$code = '<h1>a</h1><script>var t="<h4>x</h4>";</script><!-- <h5>x</h5> --><template><h6>x</h6></template><header>x</header><h2>b</h2>';
same( 'code and comments', $code, visit( $code ) );
echo "ok - headings have levels without gaps\n";

// Links that Google can follow, and texts in Dutch.
$top = '<a class="scroll-button" href="%s" title="%s">%s</a>';
same( 'the link to the top', sprintf( $top, '#page', 'Naar boven', 'Naar boven' ), visit( sprintf( $top, 'javascript:void(0)', 'Back to Top', 'Back to Top' ) ) );
same( 'the filter toggle', '<a class="block-control" href="#main" aria-label="Filter openen of sluiten"></a>', visit( '<a class="block-control" href="javascript:void(0)"></a>' ) );
$script = '<a class="popup" href="javascript:void(0)">Sold out</a>';
same( 'another link with a script', $script, visit( $script ) );
same( 'sold out', '<span class="out-of-stock"><span>Uitverkocht</span></span>', visit( '<span class="out-of-stock"><span>Sold out</span></span>' ) );
echo "ok - no links to a script, and Dutch texts\n";

// Colours: contrast of at least 4.5 with white, or with the grey or dark blue that is behind it.
$light = function ( $hex ) {
	list( $r, $g, $b ) = array_map( function ( $part ) { $c = hexdec( $part ) / 255; return $c <= 0.04045 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4; }, str_split( $hex, 2 ) );
	return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
};
ob_start();
foreach ( $hooks['wp_head'] as $call ) { $call(); }
$style = ob_get_clean();
same( 'the number of colours', 11, preg_match_all( '~([^{}\n]+)\{(?:background(?:-color)?|color):#(\w{6})\b~', $style, $rules, PREG_SET_ORDER ) );
foreach ( $rules as list( , $where, $colour ) ) {
	$both = array( $light( $colour ), $light( false !== strpos( $where, 'image-box' ) ? '1c366e' : ( false !== strpos( $where, 'blockquote' ) ? 'f3f3f3' : ( false !== strpos( $where, 'attributes' ) ? 'ebebeb' : 'ffffff' ) ) ) );
	same( "contrast of #$colour for $where", true, ( max( $both ) + 0.05 ) / ( min( $both ) + 0.05 ) >= 4.5 );
}
foreach ( array( '.home #page .elementor-image-box-title{', 'body:not(.home) #page .product-category .category-name a,' ) as $rule ) {
	same( "only where the background is that colour: $rule", true, false !== strpos( $style, "\n$rule" ) );
}
echo "ok - small text has enough contrast\n";

$feed = true;
same( 'a feed', $name . '<h5>x</h5>', visit( $name . '<h5>x</h5>' ) );
echo "ok - a feed stays as it is\n";
PHP
PLUGIN="$SHOP/wordpress/toegankelijk.php" php "$WORK/test.php"
echo "all accessibility tests passed"
