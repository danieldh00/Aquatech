#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/snelheid.php with stand-ins for the functions of WordPress and real pictures: which pictures get a copy
# in WebP, and what a page leaves out. Run: bash ops/servertaken/tests/0024-snelheid.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/snelheid.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
if ! php -r 'exit( function_exists( "imagewebp" ) && function_exists( "exif_read_data" ) ? 0 : 1 );'; then echo "SKIP: no GD with WebP or no EXIF here"; exit 0; fi
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
cat >"$WORK/test.php" <<'PHP'
<?php
error_reporting( E_ALL );
set_error_handler( function ( $no, $text, $file, $line ) { if ( error_reporting() & $no ) { fail( "$text ($line)" ); } return true; } );
define( 'ABSPATH', '/' );
$dir = getenv( 'WORK' ) . '/uploads';
mkdir( $dir );
$hooks = array(); $queue = array(); $now = array();
function fail( $text ) { fwrite( STDERR, "FAIL: $text\n" ); exit( 1 ); }
function same( $what, $want, $got ) { if ( $want !== $got ) { fail( "$what: " . var_export( $got, true ) ); } }
function add_action( $hook, $call, $priority = 10 ) { global $hooks; $hooks[ $hook ][ $priority ][] = $call; }
function add_filter( $hook, $call, $priority = 10 ) { add_action( $hook, $call, $priority ); }
function run( $hook, $value = null ) { global $hooks; $list = $hooks[ $hook ] ?? array(); ksort( $list ); foreach ( $list as $calls ) { foreach ( $calls as $call ) { $value = $call( $value ); } } return $value; }
function wp_get_upload_dir() { global $dir; return array( 'basedir' => $dir, 'baseurl' => 'https://shop.example/wp-content/uploads' ); }
function wp_dequeue_script( $name ) { global $queue; unset( $queue[ $name ] ); }
function wp_dequeue_style( $name ) { wp_dequeue_script( $name ); }
function is_front_page() { global $now; return 'home' === $now['page']; }
function is_page() { global $now; return in_array( $now['page'], array( 'home', 'about', 'cart', 'checkout', 'account' ), true ); }
function is_cart() { global $now; return 'cart' === $now['page']; }
function is_checkout() { global $now; return 'checkout' === $now['page']; }
function is_account_page() { global $now; return 'account' === $now['page']; }
function is_woocommerce() { global $now; return in_array( $now['page'], array( 'product', 'shop' ), true ); }
function is_product() { global $now; return 'product' === $now['page']; }
function is_feed() { global $now; return ! empty( $now['feed'] ); }
function wp_is_mobile() { global $now; return ! empty( $now['phone'] ); }
function get_queried_object_id() { return 1; }
class Product { public function is_in_stock() { global $now; return ! empty( $now['stock'] ); } }
function wc_get_product() { return new Product(); }

/** The page as a visitor gets it and the scripts that are left. */
function visit( $page, $html = '' ) {
	global $now, $queue, $hooks;
	$now   = $page;
	$queue = array_fill_keys( array( 'sr7css', 'sr7', 'tp-tools', 'jquery', 'wc_stripe_express_checkout', 'wc-stripe-upe-classic' ), true );
	unset( $hooks['wp_template_enhancement_output_buffer'] );
	run( 'template_redirect' );
	run( 'wp_print_styles' ); run( 'wp_print_scripts' ); run( 'wp_print_footer_scripts' );
	return run( 'wp_template_enhancement_output_buffer', $html );
}
function picture( $name, $make = 'imagepng', $width = 300, $height = 200, $noise = true ) {
	global $dir;
	$image = imagecreatetruecolor( $width, $height );
	mt_srand( 1 );
	for ( $x = 0; $noise && $x < $width; $x += 2 ) { for ( $y = 0; $y < $height; $y += 2 ) { imagesetpixel( $image, $x, $y, mt_rand( 0, 0xffffff ) ); } }
	$make( $image, "$dir/$name" );
}
$url = 'https://shop.example/wp-content/uploads/';
require getenv( 'PLUGIN' );
$product = array( 'page' => 'product', 'stock' => true );

// Which addresses change.
foreach ( array( 'a.png', 'a-100.png', 'lazy.png', 'b c.png' ) as $name ) { picture( $name ); }
picture( 'photo.jpg', function ( $image, $file ) { imagejpeg( $image, $file, 100 ); } );
$page = '<meta property="og:image" content="' . $url . 'a.png"><a href="' . $url . 'a.png"><img src="' . $url . 'a.png" srcset="' . $url . 'a-100.png 100w, ' . $url . 'photo.jpg 300w" data-large_image="' . $url . 'a.png"></a>'
	. '<div data-thumb="' . $url . 'a-100.png" data-thumb-srcset="' . $url . 'a-100.png 100w"></div><img src="loading.gif" data-src="//shop.example/wp-content/uploads/lazy.png"><img src="' . $url . 'b%20c.png">'
	. '<img src="' . $url . 'gone.png"><img src="' . $url . '../a.png"><img src="https://other.example/wp-content/uploads/a.png"><script>{"image":"' . $url . 'a.png"}</script>';
$want = '<meta property="og:image" content="' . $url . 'a.png"><a href="' . $url . 'a.png"><img src="' . $url . 'a.png.webp" srcset="' . $url . 'a-100.png.webp 100w, ' . $url . 'photo.jpg.webp 300w" data-large_image="' . $url . 'a.png.webp"></a>'
	. '<div data-thumb="' . $url . 'a-100.png.webp" data-thumb-srcset="' . $url . 'a-100.png.webp 100w"></div><img src="loading.gif" data-src="//shop.example/wp-content/uploads/lazy.png.webp"><img src="' . $url . 'b%20c.png.webp">'
	. '<img src="' . $url . 'gone.png"><img src="' . $url . '../a.png"><img src="https://other.example/wp-content/uploads/a.png"><script>{"image":"' . $url . 'a.png"}</script>';
same( 'the addresses in a product page', $want, visit( $product, $page ) );
same( 'the home page', $want, visit( array( 'page' => 'home' ), $page ) );
same( 'an ordinary page', $want, visit( array( 'page' => 'about' ), $page ) );
foreach ( array( 'cart', 'checkout', 'account', 'blog' ) as $other ) { same( $other, $page, visit( array( 'page' => $other ), $page ) ); }
same( 'a feed', $page, visit( $product + array( 'feed' => true ), $page ) );
same( 'the copy', IMAGETYPE_WEBP, getimagesize( "$dir/a.png.webp" )[2] );
same( 'nothing left behind', array(), glob( "$dir/*.nieuw" ) );

// Background photos in the stylesheets of Elementor.
mkdir( "$dir/elementor/css", 0777, true );
$link = function ( $post, $media = 'all' ) use ( $url ) { return "<link rel='stylesheet' id='elementor-post-$post-css' href='{$url}elementor/css/post-$post.css?ver=1' media='$media' />"; };
$rule = function ( $photo, $quote = '"' ) use ( $url ) { return ".x{color:red;background-image:url($quote$url$photo$quote);}"; };
file_put_contents( "$dir/elementor/css/post-1.css", $rule( 'a.png' ) . $rule( 'photo.jpg', '' ) . $rule( 'gone.png' ) );
file_put_contents( "$dir/elementor/css/post-2.css", $rule( 'a.png' ) );
file_put_contents( "$dir/elementor/css/post-3.css", '.x{color:red}' );
file_put_contents( "$dir/elementor/css/post-4.css", $rule( 'a.png' ) . '/*</style>*/' );
same( 'the background of the page itself', '<style>' . $rule( 'a.png.webp' ) . $rule( 'photo.jpg.webp', '' ) . $rule( 'gone.png' ) . '</style>', visit( $product, $link( 1 ) ) );
$late = visit( $product, $link( 2 ) );
same( 'the background of the footer', 0, strpos( $late, '<style>.x{color:red;background-image:none;}</style><style media="not all">' . $rule( 'a.png.webp' ) . '</style><script>addEventListener("load"' ) );
foreach ( array( $link( 3 ), $link( 4 ), $link( 5 ), $link( 1, 'print' ) ) as $keep ) { same( "the stylesheet $keep", $keep, visit( $product, $keep ) ); }
same( 'the cart keeps its stylesheets', $link( 1 ), visit( array( 'page' => 'cart' ), $link( 1 ) ) );
echo "ok - background photos of Elementor become WebP, those of the footer wait\n";
echo "ok - pictures in a page of the shop become WebP; links, previews and product data keep the original\n";

// Which pictures keep their original.
$shows = function ( $name ) use ( $url, $product ) { return visit( $product, "<img src=\"$url$name\">" ) === "<img src=\"$url$name.webp\">"; };
picture( 'clear.png', function ( $image, $file ) { imagealphablending( $image, false ); imagesavealpha( $image, true ); imagefilledrectangle( $image, 0, 0, 100, 100, imagecolorallocatealpha( $image, 0, 0, 0, 127 ) ); imagepng( $image, $file ); } );
same( 'a transparent picture', true, $shows( 'clear.png' ) );
same( 'its transparency', 127, imagecolorat( imagecreatefromwebp( "$dir/clear.png.webp" ), 50, 50 ) >> 24 );
picture( 'palette.png', function ( $image, $file ) {
	for ( $x = 0; $x < 300; $x++ ) { for ( $y = 0; $y < 200; $y++ ) { imagesetpixel( $image, $x, $y, imagecolorallocate( $image, (int) ( 127 + 120 * sin( $x / 40 ) ), (int) ( 127 + 120 * cos( $y / 50 ) ), ( $x + $y ) % 256 ) ); } }
	imagetruecolortopalette( $image, true, 255 );
	imagepng( $image, $file );
} );
same( 'a picture with a palette', true, $shows( 'palette.png' ) );
file_put_contents( "$dir/broken.png", 'no picture' );
same( 'a broken file', false, $shows( 'broken.png' ) );
picture( 'big.png', 'imagepng', 3000, 2400, false );
same( 'a picture that takes too much memory', false, $shows( 'big.png' ) );
picture( 'small.png', function ( $image, $file ) { imagetruecolortopalette( $image, false, 255 ); imagepng( $image, $file ); } );
same( 'a picture that does not get smaller', false, $shows( 'small.png' ) );
$jpeg = file_get_contents( "$dir/photo.jpg" );
file_put_contents( "$dir/turned.jpg", substr( $jpeg, 0, 2 ) . "\xff\xe1\x00\x22Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0" . substr( $jpeg, 2 ) );
same( 'the test photo is turned', 6, exif_read_data( "$dir/turned.jpg" )['Orientation'] );
same( 'a turned photo', false, $shows( 'turned.jpg' ) );
foreach ( array( 'broken.png', 'big.png', 'small.png', 'turned.jpg' ) as $name ) { same( "$name is tried once", 0, filesize( "$dir/$name.webp" ) ); }
echo "ok - a picture that cannot be copied well keeps its original\n";

// Later changes.
touch( "$dir/a.png", time() + 5 );
file_put_contents( "$dir/a.png.webp", 'old' );
touch( "$dir/a.png.webp", time() - 5 );
clearstatcache();
same( 'a replaced picture', true, $shows( 'a.png' ) );
same( 'its new copy', IMAGETYPE_WEBP, getimagesize( "$dir/a.png.webp" )[2] );
same( 'the file to remove', "$dir/a.png", run( 'wp_delete_file', "$dir/a.png" ) );
same( 'the copy of a removed picture', false, is_file( "$dir/a.png.webp" ) );
same( 'a removed text', "$dir/a.txt", run( 'wp_delete_file', "$dir/a.txt" ) );
echo "ok - a replaced picture gets a new copy, a removed one takes its copy along\n";

// What a page leaves out.
$left = function ( $page ) { global $queue; visit( $page ); return implode( ' ', array_keys( $queue ) ); };
$stripe = ' wc_stripe_express_checkout wc-stripe-upe-classic';
same( 'a product in stock', "jquery$stripe", $left( $product ) );
same( 'a sold-out product', 'jquery', $left( array( 'page' => 'product' ) ) );
function __return_false() { return false; }
same( 'Stripe on a product page without its button', false, run( 'wc_stripe_load_scripts_on_product_page_when_prbs_disabled', true ) );
same( 'the shop', "jquery$stripe", $left( array( 'page' => 'shop' ) ) );
same( 'the home page', "jquery$stripe", $left( array( 'page' => 'home' ) ) );
same( 'an ordinary page', "jquery$stripe", $left( array( 'page' => 'about' ) ) );
foreach ( array( 'cart', 'checkout', 'account' ) as $other ) { same( $other, "sr7css sr7 tp-tools jquery$stripe", $left( array( 'page' => $other ) ) ); }
$now = array( 'page' => 'product', 'phone' => true );
same( 'the zoom on a phone', false, run( 'woocommerce_single_product_zoom_enabled', true ) );
$now = $product;
same( 'the zoom on a computer', true, run( 'woocommerce_single_product_zoom_enabled', true ) );
echo "ok - no slider in the shop, no Stripe for a sold-out product, no mouse zoom on a phone; cart, checkout and account keep everything\n";
PHP
WORK="$WORK" PLUGIN="$SHOP/wordpress/snelheid.php" php "$WORK/test.php"

# A page that ran out of time keeps the originals and stays out of the page cache. Only a web server shows the headers.
cat >"$WORK/web.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
function add_action() {}
function add_filter() {}
function wp_get_upload_dir() { return array( 'basedir' => getenv( 'WORK' ) . '/uploads', 'baseurl' => 'https://shop.example/wp-content/uploads' ); }
ob_start();
require getenv( 'PLUGIN' );
if ( isset( $_GET['late'] ) ) { ( new ReflectionProperty( $wpshop_webp, 'until' ) )->setValue( $wpshop_webp, 1.0 ); }
echo $wpshop_webp->page( '<img src="https://shop.example/wp-content/uploads/late.png">' );
PHP
cp "$WORK/uploads/lazy.png" "$WORK/uploads/late.png"
PORT=$((20000 + $$ % 20000))
WORK="$WORK" PLUGIN="$SHOP/wordpress/snelheid.php" php -S "127.0.0.1:$PORT" "$WORK/web.php" >/dev/null 2>&1 & SERVER=$!
trap 'kill "$SERVER" 2>/dev/null || true; rm -rf "$WORK"' EXIT
page() { curl -s -i --noproxy 127.0.0.1 --retry 10 --retry-connrefused --retry-delay 1 -m 10 "http://127.0.0.1:$PORT/$1"; }
late="$(page '?late=1')"
grep -qi '^cache-control: private' <<<"$late" && grep -q 'late.png">' <<<"$late" || { echo "FAIL: an unfinished page can end up in the page cache: $late" >&2; exit 1; }
done="$(page '')"
if grep -qi '^cache-control: private' <<<"$done" || ! grep -q 'late.png.webp">' <<<"$done"; then echo "FAIL: a finished page belongs in the page cache: $done" >&2; exit 1; fi
# An empty copy of just now can be a photo that another visitor is still making; an old one says for good: keep the original.
: >"$WORK/uploads/late.png.webp"
busy="$(page '')"
grep -qi '^cache-control: private' <<<"$busy" && grep -q 'late.png">' <<<"$busy" || { echo "FAIL: a page made while a photo is being copied can end up in the page cache: $busy" >&2; exit 1; }
touch -d '2 minutes ago' "$WORK/uploads/late.png"; touch -d '90 seconds ago' "$WORK/uploads/late.png.webp"
kept="$(page '')"
if grep -qi '^cache-control: private' <<<"$kept" || ! grep -q 'late.png">' <<<"$kept"; then echo "FAIL: a page with a photo without a copy belongs in the page cache: $kept" >&2; exit 1; fi
echo "ok - a page that ran out of time stays out of the page cache until its copies are there"
echo "all speed tests passed"
