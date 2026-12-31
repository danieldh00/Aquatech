#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/formulieren.php with stand-ins for WordPress, the browser and Turnstile: nothing loads before a form is
# used, a form waits for the answer, and it goes through when Cloudflare fails but not when a visitor is refused.
# Run: bash ops/servertaken/tests/0024-formulieren.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/formulieren.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
cat >"$WORK/test.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
ini_set( 'error_log', getenv( 'WORK' ) . '/log' );
$hooks = array(); $queue = array(); $script = null;
function fail( $text ) { fwrite( STDERR, "FAIL: $text\n" ); exit( 1 ); }
function same( $what, $want, $got ) { if ( $want !== $got ) { fail( "$what: " . var_export( $got, true ) ); } }
function add_action( $hook, $call, $priority = 10, $count = 1 ) { global $hooks; $hooks[ $hook ][ $priority ][] = $call; }
function add_filter( $hook, $call, $priority = 10, $count = 1 ) { add_action( $hook, $call, $priority ); }
function run( $hook, ...$args ) { global $hooks; $list = $hooks[ $hook ] ?? array(); ksort( $list ); foreach ( $list as $calls ) { foreach ( $calls as $call ) { $args[0] = $call( ...$args ) ?? $args[0] ?? null; } } return $args[0] ?? null; }
function wp_script_is( $name ) { global $queue; return isset( $queue[ $name ] ); }
function wp_dequeue_script( $name ) { global $queue; unset( $queue[ $name ] ); }
function wp_add_inline_script( $name, $text ) { global $script; same( 'the script it belongs to', 'contact-form-7', $name ); $script = $text; }
function is_wp_error( $value ) { return null === $value; }
function wp_remote_retrieve_response_code( $response ) { return $response[0]; }
function wp_remote_retrieve_body( $response ) { return $response[1]; }
require getenv( 'PLUGIN' );

run( 'wp_enqueue_scripts' );
same( 'without keys', null, $script );
add_action( 'wp_enqueue_scripts', function () { global $queue; $queue['cloudflare-turnstile'] = true; } );
run( 'wp_enqueue_scripts' );
same( 'Turnstile on every page', array(), $queue );
file_put_contents( getenv( 'WORK' ) . '/form.js', $script );

// Contact Form 7 asks Cloudflare in its own check, which it adds at plugins_loaded.
$answer = null; $asks = true; $address = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
add_action( 'plugins_loaded', function () {
	add_filter( 'wpcf7_spam', function ( $spam ) {
		global $answer, $asks, $address;
		if ( $spam || ! $asks ) { return true; }
		run( 'http_api_debug', $answer, 'response', '', array(), $address );
		return ! ( $answer && 200 === $answer[0] && json_decode( $answer[1], true )['success'] );
	}, 9 );
} );
run( 'plugins_loaded' );
$no = fn( $code ) => json_encode( array( 'success' => false, 'error-codes' => array( $code ) ) );
$is_spam = function ( $with ) use ( &$answer ) { $answer = $with; return run( 'wpcf7_spam', false ); };
same( 'a good answer', false, $is_spam( array( 200, '{"success":true}' ) ) );
same( 'a refused visitor', true, $is_spam( array( 200, $no( 'invalid-input-response' ) ) ) );
same( 'an answer used twice', true, $is_spam( array( 200, $no( 'timeout-or-duplicate' ) ) ) );
same( 'the log so far', false, is_file( getenv( 'WORK' ) . '/log' ) );
same( 'no connection', false, $is_spam( null ) );
same( 'an error of Cloudflare', false, $is_spam( array( 503, '' ) ) );
same( 'our key is wrong', false, $is_spam( array( 400, $no( 'invalid-input-secret' ) ) ) );
same( 'the log', 3, count( file( getenv( 'WORK' ) . '/log' ) ) );
$asks = false;
same( 'no answer sent, right after a failure', true, $is_spam( null ) );
$asks = true;
$address = 'https://example.com/';
same( 'a failure of something else', true, $is_spam( null ) );

// Registration and reviews ask through the part of Contact Form 7.
function esc_attr( $text ) { return $text; }
function esc_html( $text ) { return $text; }
function is_user_logged_in() { global $signed_in; return $signed_in; }
function wp_die( $text, $title, $args ) { throw new Exception( (string) $args['response'] ); }
final class WPCF7_Turnstile {
	public static $keys = false;
	public static function get_instance() { return new self(); }
	public function is_active() { return self::$keys; }
	public function get_sitekey() { return 'k'; }
	public function verify( $token ) {
		global $down;
		run( 'http_api_debug', $down ? null : array( 200, '{"success":' . ( 'good' === $token ? 'true' : 'false' ) . '}' ), 'response', '', array(), 'https://challenges.cloudflare.com/turnstile/v0/siteverify' );
		return ! $down && 'good' === $token;
	}
}
final class Problems { public $list = array(); function has_errors() { return (bool) $this->list; } function add( $code ) { $this->list[] = $code; } }
$signed_in = false; $down = false;
$register = function ( $token ) { $_POST = null === $token ? array() : array( '_wpcf7_turnstile_response' => $token ); return run( 'woocommerce_process_registration_errors', new Problems() )->list; };
$review = function ( $token ) { $_POST = null === $token ? array() : array( '_wpcf7_turnstile_response' => $token ); try { run( 'pre_comment_on_post', 1 ); return 'placed'; } catch ( Exception $e ) { return $e->getMessage(); } };
$shown = function ( $hook ) { ob_start(); run( $hook, 1 ); return ob_get_clean(); };
same( 'without keys everything goes on', array( array(), 'placed', '', '' ), array( $register( null ), $review( null ), $shown( 'woocommerce_register_form' ), $shown( 'comment_form' ) ) );
WPCF7_Turnstile::$keys = true;
$box = '<div class="wpcf7-turnstile" data-sitekey="k"></div><style>form.submitting [type=submit]{opacity:.5;cursor:progress}</style>';
same( 'the place in both forms', array( $box, $box ), array( $shown( 'woocommerce_register_form' ), $shown( 'comment_form' ) ) );
same( 'a good answer', array( array(), 'placed' ), array( $register( 'good' ), $review( 'good' ) ) );
foreach ( array( null, '', 'bad', array( 'good' ) ) as $token ) {
	same( 'refused: ' . json_encode( $token ), array( array( 'wpshop_turnstile' ), '403' ), array( $register( $token ), $review( $token ) ) );
}
$down = true;
same( 'Cloudflare is down', array( array(), 'placed' ), array( $register( 'x' ), $review( 'x' ) ) );
same( 'no answer while Cloudflare is down', array( array( 'wpshop_turnstile' ), '403' ), array( $register( null ), $review( null ) ) );
$down = false; $signed_in = true;
same( 'signed in: no check on a review', array( 'placed', '' ), array( $review( null ), $shown( 'comment_form' ) ) );
PHP
WORK="$WORK" PLUGIN="$SHOP/wordpress/formulieren.php" php "$WORK/test.php"

cat >"$WORK/test.js" <<'JS'
const code = require('fs').readFileSync(process.argv[2], 'utf8');
const same = (what, want, got) => { if (JSON.stringify(want) !== JSON.stringify(got)) { console.error(`FAIL: ${what}: ${JSON.stringify(got)}`); process.exit(1); } };
const settle = () => new Promise((done) => setImmediate(done));
let on, timers, scripts, widget, resets;
const later = async (ms) => { const due = timers.filter((t) => t.ms === ms); timers = timers.filter((t) => t.ms !== ms); due.forEach((t) => t.run()); await settle(); };
/** A page with one form; `sent` counts what reaches Contact Form 7. */
const open = () => {
  on = {}; timers = []; scripts = []; resets = 0; widget = null;
  global.window = { addEventListener: (name, call) => { on[name] = call; } };
  global.setTimeout = (call, ms, arg) => { const t = { ms, run: () => call(arg) }; timers.push(t); return t; };
  global.clearTimeout = (t) => { timers = timers.filter((x) => x !== t); };
  global.document = { addEventListener: (name, call) => { on[name] = call; }, createElement: () => ({ remove() {} }), head: { appendChild: (s) => scripts.push(s) } };
  const box = { dataset: { sitekey: 'k' } };
  const busy = new Set();
  const form = { sent: 0, busy, classList: { remove: (c) => busy.delete(c), toggle: (c, yes) => (yes ? busy.add(c) : busy.delete(c)) },
    querySelector: (s) => (s === '.wpcf7-turnstile' ? box : { parentNode: { insertBefore: () => {} } }), requestSubmit: () => form.press() };
  form.press = () => { let stopped = false; on.submit({ target: form, submitter: null, preventDefault() {}, stopImmediatePropagation: () => { stopped = true; } }); if (!stopped) form.sent++; };
  form.touch = () => on.focusin({ target: { closest: () => form } });
  form.done = (status) => on.wpcf7submit({ target: form, detail: { status } });
  (0, eval)(code);
  return form;
};
const arrive = async () => { window.turnstile = { render: (box, options) => { widget = options; return 'w'; }, reset: () => { resets++; } }; scripts.at(-1).onload(); await settle(); };
(async () => {
  let form = open();
  same('nothing loads before the form is used', 0, scripts.length);
  form.touch(); form.touch();
  same('one script', 1, scripts.length);
  await arrive();
  widget.callback();
  form.press();
  same('sent with an answer', 1, form.sent);
  form.done('validation_failed');
  form.press();
  same('the answer still counts after an empty field', [2, 0], [form.sent, resets]);
  form.done('mail_sent');
  form.press();
  same('a second message waits for a new answer', [2, 1, true], [form.sent, resets, form.busy.has('submitting')]);
  widget.callback();
  same('and then goes', [3, false], [form.sent, form.busy.has('submitting')]);

  on.pageshow({ persisted: false });
  same('a new page keeps the answer', 1, resets);
  on.pageshow({ persisted: true });
  form.press();
  same('back from the next page: a new answer first', [3, 2], [form.sent, resets]);

  form = open();
  form.press(); await arrive();
  same('sent right away: waits', 0, form.sent);
  widget['before-interactive-callback']();
  same('no limit and no spinner while the visitor has to click', [0, false], [timers.length, form.busy.has('submitting')]);
  widget['after-interactive-callback'](); widget.callback();
  same('after the click', 1, form.sent);

  form = open();
  form.press(); await arrive(); await later(15000);
  same('no answer: the shop decides', 1, form.sent);

  form = open();
  form.press(); await arrive();
  const [timer] = timers;
  for (let i = 0; i < 3; i++) widget['error-callback']();
  form.press();
  same('failures and pressing again do not make the wait longer', true, timers.length === 1 && timers[0] === timer);
  await later(15000);
  same('Turnstile keeps failing: the shop decides', 1, form.sent);

  form = open();
  form.press(); await arrive();
  widget['before-interactive-callback'](); widget['error-callback'](); await later(15000);
  same('a failure while the visitor has to click', 1, form.sent);

  form = open();
  form.press();
  for (let i = 1; i <= 2; i++) { scripts.at(-1).onerror(); await settle(); same('a failed load does not send the form', 0, form.sent); await later(1000); same('a new try', i + 1, scripts.length); }
  scripts.at(-1).onerror(); for (let i = 0; i < 5; i++) await settle();
  same('three failed loads: the shop decides', 1, form.sent);
  form.touch();
  same('the next touch tries again', 4, scripts.length);
})();
JS
node "$WORK/test.js" "$WORK/form.js"
echo "all form tests passed"
