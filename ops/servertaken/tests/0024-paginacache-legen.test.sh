#!/usr/bin/env bash
# Tests when the page cache of the WordPress shop is emptied (ops/wpshop/wordpress/paginacache.php), with stand-ins for the
# functions of WordPress. Run: bash ops/servertaken/tests/0024-paginacache-legen.test.sh
set -euo pipefail
if ! command -v php >/dev/null; then echo "SKIP: no PHP here"; exit 0; fi
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
PLUGIN="$(cd "$(dirname "$0")/../../wpshop" && pwd)/wordpress/paginacache.php" WORK="$WORK" php <<'PHP'
<?php
define('ABSPATH', '/'); define('WPSHOP_PAGE_CACHE_TEST', true);
$hooks = []; $user = false; $prices = '1-1';
$posts = [1 => ['product', 'publish', '/product/slang/'], 2 => ['product_variation', 'publish', '/product/slang/?maat=2'], 3 => ['shop_order', 'wc-processing', '/x/'], 4 => ['page', 'draft', '/concept/'], 5 => ['product', 'publish', '/product/caf%C3%A9/']];
function add_action($hook, $call) { global $hooks; $hooks[$hook] = $call; }
function get_post_type($id) { return $GLOBALS['posts'][$id][0] ?? false; }
function get_post_status($id) { return $GLOBALS['posts'][$id][1] ?? false; }
function get_permalink($id) { return 'https://shop.example' . $GLOBALS['posts'][$id][2]; }
function wp_get_post_parent_id($id) { return 1; }
function wp_parse_url($url, $part) { return parse_url($url, $part); }
function is_post_type_viewable($type) { return in_array($type, ['product', 'page', 'post'], true); }
function current_user_can($right) { wp_get_current_user(); return $GLOBALS['user']; }
$wpdb = new class { public $postmeta = 'm'; function get_var($sql) { return $GLOBALS['prices']; } };
require getenv('PLUGIN');

$dir = getenv('WORK');
$cache = new Wpshop_Page_Cache($dir);
$cache->hooks();
function fire($hook, ...$args) { global $hooks; $hooks[$hook](...$args); }
$paths = ['/', '/shop/', '/product/slang/', '/product/slang-lang/', '/product/caf%c3%a9/'];
function fill() {
    global $dir, $paths;
    foreach ($paths as $i => $path) foreach (['desktop NL', 'mobile NL', 'desktop '] as $kind) {
        $name = md5($path . $kind); $folder = "$dir/paginas/" . substr($name, -1) . '/' . substr($name, -3, 2);
        @mkdir($folder, 0700, true);
        file_put_contents("$folder/$name", str_repeat("\0", 300) . "\nKEY: shop.example$path $kind\nHTTP/1.1 200 OK\r\n\r\n<a href=\"/shop/\">x</a>");
    }
}
function left() { global $dir; $left = [];
    foreach (glob("$dir/paginas/?/??/*") as $file) { preg_match('/KEY: shop.example(\S+)/', file_get_contents($file), $m); $left[$m[1]] = true; }
    $left = array_keys($left); sort($left); return $left; }
function check($what, $now, $expected) {
    global $cache, $paths; $cache->finish($now);
    $all = $paths; sort($all); $expected = 'all' === $expected ? $all : $expected; sort($expected);
    if (left() !== $expected) { fwrite(STDERR, "FAIL: $what: " . json_encode(left()) . "\n"); exit(1); }
    fill(); }
function quiet() { global $t, $cache; foreach ([3000, 3000, 3000] as $wait) { $t += $wait; $cache->finish($t); } fill(); } // nothing waits any more
$without = fn(...$gone) => array_values(array_diff($paths, $gone));
fill(); $t = 1000000;

// While WordPress still loads the plugins: a fatal error here takes down the whole shop.
$_SERVER['REQUEST_METHOD'] = 'POST'; fire('updated_option', 'iets'); unset($_SERVER['REQUEST_METHOD']);
eval('function wp_get_current_user() {}');

check('a visit without a change', $t, 'all');
fire('updated_post_meta', 1, 1, '_stock'); check('a stock count: only that product', $t + 1, $without('/product/slang/'));
check('nothing in between', $t + 60, 'all');
check('the same page again after 2 minutes', $t + 122, $without('/product/slang/'));
check('and then no more', $t + 300, 'all');
fire('woocommerce_updated_product_stock', 2); check('a variation: the page of its product', $t + 301, $without('/product/slang/'));
fire('wp_update_comment_count', 5); check('a name with an accent', $t + 302, $without('/product/caf%c3%a9/'));
check('both again', $t + 500, $without('/product/slang/', '/product/caf%c3%a9/'));

fire('updated_post_meta', 1, 3, '_price'); fire('updated_post_meta', 1, 4, '_price'); fire('updated_post_meta', 1, 1, 'views'); fire('updated_option', 'cron'); fire('updated_option', 'iets');
check('orders, drafts, counters and settings of the system itself', $t + 501, 'all');

$t += 2000; $prices = '1-1';
fire('updated_post_meta', 1, 1, '_price'); check('the first price: everything, at once', $t, []);
$cleared = 0;
for ($s = 5; $s <= 1700; $s += 5) { fire('updated_post_meta', 1, 1, '_price'); $cache->finish($t + $s); if (left() === []) { $cleared++; fill(); } }
if ($cleared < 5 || $cleared > 7) { fwrite(STDERR, "FAIL: a sync of 28 minutes emptied the cache $cleared times\n"); exit(1); }
$cleared = 0;
for ($s = 1705; $s <= 3600; $s += 5) { $cache->finish($t + $s); if (left() === []) { $cleared++; fill(); } }
if (2 !== $cleared) { fwrite(STDERR, "FAIL: after the last change $cleared times instead of 2\n"); exit(1); }

quiet(); $user = true; $_SERVER['REQUEST_METHOD'] = 'POST';
fire('updated_option', 'plugin_setting'); check('a setting saved by a person', $t, []);
$post = fn(array $change) => (object) array_merge(array_fill_keys(Wpshop_Page_Cache::POST_PARTS, ''), ['post_status' => 'publish'], $change);
fire('post_updated', 1, $post(['post_title' => 'b']), $post([])); check('the next change within 30 seconds waits', $t + 5, 'all');
check('and comes after 30 seconds', $t + 31, []);
quiet(); fire('updated_option', 'a'); $cache->finish($t); fill(); fire('updated_option', 'b'); $cache->finish($t + 5);
$user = false; fire('updated_post_meta', 1, 1, '_price'); check('a person does not wait for a stock sync', $t + 31, []);
$user = true; quiet(); $_REQUEST['action'] = 'heartbeat'; fire('updated_option', 'plugin_setting'); check('the heartbeat of an open tab', $t + 100, 'all');
$_REQUEST = []; $user = false; quiet();
fire('post_updated', 1, $post([]), $post([])); fire('set_object_terms', 1, [], [4, 5], 'product_cat', false, ['5', '4']); check('saved without a change', $t + 1, 'all');
fire('transition_post_status', 'trash', 'publish', (object) ['ID' => 1]); check('a product that is removed', $t + 2, []);
quiet();
fire('set_object_terms', 1, [], [4], 'product_cat', false, [5]); check('another category', $t + 1, []);
quiet(); $prices = '1-2';
check('no comparison yet', $t + 5, 'all');
check('a price written straight into the database', $t + 601, []);
echo "ok - one page for a stock count, everything for what other pages show, and not all the time during a sync\n";
PHP
echo "all tests for emptying the page cache passed"
