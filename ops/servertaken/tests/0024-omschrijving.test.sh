#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/omschrijving.php with stand-ins for WordPress: which pages get a meta description, and which text.
# Run: bash ops/servertaken/tests/0024-omschrijving.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/omschrijving.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
cat >"$WORK/test.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
class WP_Term { public $term_id = 1, $taxonomy = 'product_cat', $name = 'Pompen', $description = '', $parent = 0; }
class WP_Post { public $post_type = 'product', $post_status = 'publish', $post_password = '', $post_title = 'Pomp "X"', $post_excerpt = '', $post_content = ''; }
$page = null; $paged = false; $children = array(); $describe = null;
function same( $what, $want, $got ) { if ( $want !== $got ) { fwrite( STDERR, "FAIL: $what: " . var_export( $got, true ) . "\n" ); exit( 1 ); } }
function add_filter( $hook, $call ) { global $describe; same( 'the hook', 'wpseo_metadesc', $hook ); $describe = $call; }
function is_paged() { global $paged; return $paged; }
function is_wp_error( $value ) { return false; }
function get_queried_object() { global $page; return $page; }
function is_singular( $types ) { global $page; return in_array( $page->post_type, $types, true ); }
function get_terms( $args ) { global $children; same( 'only filled subcategories', true, $args['hide_empty'] ); return $children; }
function get_term( $id ) { $term = new WP_Term(); $term->name = 'Pomp &amp; techniek'; return $term; }
function strip_shortcodes( $text ) { return preg_replace( '~\[[^\]]*\]~', '', $text ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( preg_replace( '~<(script|style)\b.*?</\1>~s', '', $text ) ) ); }
require getenv( 'PLUGIN' );
/** The description of a page with these properties. */
function describe( $class, $values = array(), $filled = '' ) {
	global $page, $describe;
	$page = new $class();
	foreach ( $values as $name => $value ) { $page->$name = $value; }
	return $describe( $filled );
}
$long = 'Een soepele slang van 25 mm die tegen vorst en zon kan, met een druk van 10 bar.';

same( 'a filled description', 'Zelf ingevuld.', describe( 'WP_Term', array( 'description' => $long ), 'Zelf ingevuld.' ) );
echo "ok - a filled description stays\n";

same( 'the text of a category', $long, describe( 'WP_Term', array( 'description' => "<h2>Slangen</h2><p>$long</p>" ) ) );
$children = array( 'Bronpompen', 'Pompen &amp; meer' );
same( 'a category with subcategories', 'Pompen koop je online bij Aquatechshop.nl. Bekijk onder andere Bronpompen, Pompen & meer.', describe( 'WP_Term' ) );
$children = array();
same( 'a category under another', 'Pompen uit ons assortiment Pomp & techniek koop je online bij Aquatechshop.nl. Bekijk alle producten.', describe( 'WP_Term', array( 'parent' => 2 ) ) );
same( 'another kind of category', '', describe( 'WP_Term', array( 'taxonomy' => 'ts_logo_cat', 'description' => $long ) ) );
$paged = true;
same( 'page 2', '', describe( 'WP_Term', array( 'description' => $long ) ) );
$paged = false;
echo "ok - a category has a description on its first page\n";

same( 'the short text first', $long, describe( 'WP_Post', array( 'post_excerpt' => $long, 'post_content' => 'x' . $long ) ) );
same( 'the long text', $long, describe( 'WP_Post', array( 'post_excerpt' => 'Kort.', 'post_content' => "[gallery]<style>a{}</style><p>$long</p>" ) ) );
same( 'a product without text', 'Pomp "X" koop je online bij Aquatechshop.nl. Bekijk de prijs en de specificaties.', describe( 'WP_Post' ) );
same( 'a page', 'Contact van Aquatechshop.nl, de webshop voor beregening, pompen, leidingen en toebehoren.', describe( 'WP_Post', array( 'post_type' => 'page', 'post_title' => 'contact', 'post_content' => $long ) ) );
$got = describe( 'WP_Post', array( 'post_content' => str_repeat( 'Één slang, ', 40 ) ) );
same( 'a long text ends after a word', 1, preg_match( '~^(Één slang, )+Één( slang)?…$~u', $got ) );
same( 'a long text is short enough', true, mb_strlen( $got ) <= 156 );
echo "ok - a product, message and page have a description\n";

same( 'a text behind a password', '', describe( 'WP_Post', array( 'post_password' => 'x', 'post_content' => $long ) ) );
same( 'a draft', '', describe( 'WP_Post', array( 'post_status' => 'draft', 'post_content' => $long ) ) );
same( 'a part of the theme', '', describe( 'WP_Post', array( 'post_type' => 'ts_footer_block', 'post_content' => $long ) ) );
$page = null;
same( 'search results', '', $describe( '' ) );
echo "ok - hidden texts stay hidden\n";
PHP
PLUGIN="$SHOP/wordpress/omschrijving.php" php "$WORK/test.php"
echo "all description tests passed"
