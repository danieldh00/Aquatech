#!/usr/bin/env bash
# Tests the status monitor of the WordPress shop with stand-ins: ops/wpshop/wordpress/status/status.php (who gets an answer, what is in it
# without a database) and mailcontrole.php (login, failed and returned mails, and nothing about a person in the file) and
# bestelcontrole.php (a cart and the checkout page, payment methods, PHP errors). The checks of
# the database and the home page were tested in real containers (docs/features/wordpress-shop-status.md). Run: bash ops/servertaken/tests/0024-status.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
WORK="$(mktemp -d)"; SERVER=""
trap '[ -z "$SERVER" ] || kill "$SERVER" 2>/dev/null || true; rm -rf "$WORK"' EXIT
fail() { echo "FAIL: $*" >&2; exit 1; }
for mount in 'bestelcontrole.php:/var/www/html/wp-content/mu-plugins/wpshop-bestelcontrole.php:ro' 'mailcontrole.php:/var/www/html/wp-content/mu-plugins/wpshop-mailcontrole.php:ro' 'status:/usr/local/share/wpshop:ro'; do
  grep -qF "wordpress/$mount" "$SHOP/compose.yaml" || fail "not mounted: $mount"
done
grep -qF '${SHOP_DIR}/stand:/var/lib/wpshop:ro' "$SHOP/compose.yaml" || fail "the folder with the hash is not mounted read-only"
grep -qF 'AliasMatch "^/health(/logs|/kopie(/[A-Za-z0-9.-]+)?)?$" "/usr/local/share/wpshop/status.php"' "$SHOP/wordpress/apache.conf" || fail "Apache does not lead /health to the monitor"

cat >"$WORK/mail.php" <<'PHP'
<?php
namespace WPMailSMTP { class Options { public static function init() { return new self(); } public function get( $group, $key ) { global $settings; return $settings[ $key ] ?? null; } } }
namespace {
	define( 'ABSPATH', '/' ); define( 'WPSHOP_MAIL_WATCH_TEST', true );
	class WP_Error { public function __construct( private $text ) {} public function get_error_message() { return $this->text; } }
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function wp_strip_all_tags( $x ) { return strip_tags( $x ); }
	function wp_json_encode( $x ) { return json_encode( $x ); }
	function wp_hash( $x ) { return hash_hmac( 'md5', $x, 'salt' ); }
	function wp_date( $format ) { global $day; return $day; }
	function wp_remote_post( $url, $args ) { global $answers, $asked; $path = substr( $url, strlen( 'https://api.smtp2go.com/v3/' ) ); $asked[] = $path; return $answers[ $path ]; }
	function wp_remote_retrieve_response_code( $x ) { return $x[0]; }
	function wp_remote_retrieve_body( $x ) { return $x[1]; }
	require getenv( 'PLUGIN' );
	$file = getenv( 'FILE' ); $day = '2026-12-30'; $asked = array();
	$settings = array( 'mailer' => 'smtp2go', 'api_key' => 'geheim' );
	$good = array( 200, '{"data":{}}' ); $wrong = array( 400, '{"data":{"error":"no such key"}}' ); $none = array( 200, '{"data":{"events":[]}}' );
	$answers = array( 'api_keys/permissions' => $good, 'activity/search' => $none );
	$watch = new Wpshop_Mail_Watch( $file );
	$state = function () use ( $file ) { return json_decode( file_get_contents( $file ), true ); };
	$prints = function () use ( $state ) { return implode( ' ', array_column( $state()['entries'], 'fingerprint' ) ); };
	function same( $what, $want, $got ) { if ( $want !== $got ) { fwrite( STDERR, "FAIL: $what: " . var_export( $got, true ) . "\n" ); exit( 1 ); } }

	$watch->check();
	same( 'a good login', array( true, 0, true, '' ), array( $state()['login']['ok'], $state()['login']['wrong'], $state()['bounces_read'], $prints() ) );
	same( 'never sends a mail to find out', array( 'api_keys/permissions', 'activity/search' ), $asked );
	$answers['api_keys/permissions'] = $wrong; $watch->check();
	same( 'one hiccup is no warning', array( false, '' ), array( $state()['login']['ok'], $prints() ) );
	$watch->check(); $watch->check();
	same( 'one warning a day for a wrong login', 'mail.inlog.2026-12-30', $prints() );
	$day = '2026-12-31'; $watch->check();
	same( 'again the next day', 'mail.inlog.2026-12-30 mail.inlog.2026-12-31', $prints() );
	$answers['api_keys/permissions'] = $good; $watch->check();
	same( 'the login works again', 0, $state()['login']['wrong'] );

	unlink( $file );
	$event = array( 'email_id' => 'a', 'event' => 'hard-bounced', 'recipient' => 'jan@example.com', 'subject' => 'Bestelling van Jan', 'date' => gmdate( 'c', time() - 60 ) );
	$answers['activity/search'] = array( 200, json_encode( array( 'data' => array( 'events' => array( $event, array( 'event' => 'rejected' ) + $event ) ) ) ) );
	$watch->check(); $watch->check();
	same( 'a returned mail is told once', array( 'mail.teruggekomen.2026-12-31', 2 ), array( $prints(), count( $state()['bounced'] ) ) );
	$answers['activity/search'] = array( 503, '' ); $watch->check();
	same( 'no answer says nothing about the right to read', true, $state()['bounces_read'] );
	$answers['activity/search'] = array( 403, '{}' ); $watch->check();
	same( 'a key that may not read returned mails', array( false, true ), array( $state()['bounces_read'], $state()['login']['ok'] ) );

	unlink( $file );
	foreach ( array( 'Invalid address:  (to): Jan Jansen', 'Sender klant@example.com, tel 0612345678 &quot;no&quot;', '', 'key api-0123456789ABCDEF0123456789ABCDEF' ) as $text ) { $watch->failed( new WP_Error( $text ) ); }
	same( 'every failed mail counts', array( 4, 4 ), array( count( $state()['failed'] ), count( $state()['entries'] ) ) );
	$ids = array_map( 'intval', array_column( $state()['entries'], 'id' ) );
	same( 'numbers only go up', 4, count( array_unique( $ids ) ) );
	same( 'the cause stays', true, str_contains( $state()['entries'][0]['message'], 'Oorzaak: Invalid address:' ) );
	same( 'nothing about a person or a key', 0, preg_match( '/Jansen|example|0612|ABCDEF|geheim/', file_get_contents( $file ) ) );
	for ( $i = 0; $i < 150; $i++ ) { $watch->failed( new WP_Error( 'x' ) ); }
	same( 'the list stays short', 100, count( $state()['entries'] ) );

	foreach ( array( array( 'mailer' => 'mail' ), array( 'mailer' => '' ), array( 'mailer' => 'smtp2go', 'do_not_send' => true ) ) as $settings ) { $watch->check(); same( 'a shop that cannot mail', false, $state()['login']['ok'] ); }
	$settings = array( 'mailer' => 'gmail' ); $watch->check(); same( 'a service that cannot be asked', true, $state()['login']['ok'] );
}
PHP
PLUGIN="$SHOP/wordpress/mailcontrole.php" FILE="$WORK/state.json" php "$WORK/mail.php" || fail "mail"
echo "ok - checks the login without a mail, tells failed and returned mails once a day, and keeps nothing about a person"

cat >"$WORK/order.php" <<'PHP'
<?php
define( 'ABSPATH', '/' ); define( 'WPSHOP_MAIL_WATCH_TEST', true );
function wp_json_encode( $x ) { return json_encode( $x ); }
function wp_date( $format ) { return '2026-12-30'; }
function home_url() { return 'https://shop.example'; }
function wc_get_checkout_url() { return 'https://shop.example/afrekenen/'; }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
class Item { public function __construct( public $id, public $sale = true ) {} public function __call( $name, $x ) { return array( 'get_id' => $this->id, 'get_price' => '5', 'is_purchasable' => $this->sale )[ $name ] ?? true; } }
function wc_get_products( $x ) { global $items; return $items; }
function wc_get_product( $id ) { global $sale; return new Item( $id, $sale ); }
class WC_Session_Handler { public function delete_session( $id ) { global $removed; $removed[] = $id; } }
function wp_remote_request( $url, $args ) {
	global $page, $refused, $asked;
	$asked[] = $args['method'] . ' ' . $url . ' ' . ( $args['headers']['Cookie'] ?? '-' );
	if ( $args['body'] ) { return array( 200, in_array( $args['body']['product_id'], $refused, true ) ? '{"error":true}' : '{"cart_hash":"x"}', array( (object) array( 'name' => 'wp_woocommerce_session_1', 'value' => 't_abc|1|2' ) ) ); }
	return array_shift( $page ) + array( 2 => array() );
}
function wp_remote_retrieve_response_code( $x ) { return $x[0]; }
function wp_remote_retrieve_body( $x ) { return $x[1]; }
function wp_remote_retrieve_cookies( $x ) { return $x[2]; }
require getenv( 'SHOP' ) . '/wordpress/mailcontrole.php'; require getenv( 'SHOP' ) . '/wordpress/bestelcontrole.php';
$store = new Wpshop_Mail_Watch( getenv( 'FILE' ) ); $watch = new Wpshop_Order_Watch( $store, 0 );
$pay   = function ( ...$methods ) { return array( 200, '<form name="checkout">' . implode( '', array_map( function ( $m ) { return '<input type="radio" name="payment_method" value="' . $m . '" />'; }, $methods ) ) . '<button id="place_order">' ); };
$kinds = function () use ( $store ) { return implode( ' ', array_map( function ( $e ) { return preg_replace( '/\.\d.*$/', '', $e['fingerprint'] ); }, $store->read( 'entries' ) ) ); };
function same( $what, $want, $got ) { if ( $want !== $got ) { fwrite( STDERR, "FAIL: $what: " . var_export( $got, true ) . "\n" ); exit( 1 ); } }
$items = array( new Item( 1, false ), new Item( 2 ), new Item( 3 ) ); $refused = array( 2 ); $sale = true; $asked = $removed = array();

$page = array( $pay( 'bank', 'ideal' ) ); $watch->check();
same( 'a product that can be ordered, and the checkout with its cart', array( 'POST http://127.0.0.1/?wc-ajax=add_to_cart -', 'POST http://127.0.0.1/?wc-ajax=add_to_cart wp_woocommerce_session_1=t_abc%7C1%7C2', 'GET http://127.0.0.1/afrekenen/ wp_woocommerce_session_1=t_abc%7C1%7C2' ), $asked );
same( 'good, and the cart is gone', array( true, 3, array( 't_abc' ), '' ), array( $store->read( 'order' )['ok'], $store->read( 'order' )['product'], $removed, $kinds() ) );
$page = array( array( 500, '' ), $pay( 'bank', 'ideal' ) ); $watch->check();
same( 'one hiccup is no warning', '', $kinds() );
$page = array_fill( 0, 4, array( 500, '' ) ); $watch->check(); $watch->check();
same( 'one warning while the checkout is broken', array( 'winkel.afrekenen', false ), array( $kinds(), $store->read( 'order' )['ok'] ) );
$page = array( $pay( 'bank' ), $pay( 'bank' ), $pay( 'bank' ) ); $watch->check(); $watch->check();
same( 'a payment method that is gone, told once, also after a fault', 'winkel.afrekenen winkel.betaalmethode.ideal', $kinds() );
unlink( getenv( 'FILE' ) );
$page = array( $pay(), $pay() ); $watch->check();
same( 'no payment method', array( 'winkel.afrekenen', 'Op de afrekenpagina staat geen enkele betaalmethode.' ), array( $kinds(), $store->read( 'order' )['detail'] ) );
$refused = array( 2, 3 ); $watch->check(); same( 'nothing goes into the cart', 'Een artikel gaat niet in het winkelmandje.', $store->read( 'order' )['detail'] );
$items = array( new Item( 1, false ) ); unlink( getenv( 'FILE' ) ); $watch->check(); same( 'never sold anything', true, $store->read( 'order' )['ok'] );
$store->change( function ( $state ) { $state['order']['product'] = 1; return $state; } );
class Hidden extends Item { public function __call( $name, $x ) { return 'is_purchasable' !== $name && parent::__call( $name, $x ); } }
$items = array( new Hidden( 1 ) ); $sale = false; $watch->check(); same( 'nothing in stock can be ordered any more', array( false, 'Geen enkel artikel op voorraad is te bestellen.' ), array( $store->read( 'order' )['ok'], $store->read( 'order' )['detail'] ) );
$sale = true;
class Dies extends Item { public function __call( $name, $x ) { throw new Error( 'plugin' ); } }
$items = array( new Dies( 1 ) ); unlink( getenv( 'FILE' ) );
try { $watch->check(); } catch ( Error $e ) {}
same( 'a check that dies leaves its time', array( 'at' ), array_keys( $store->read( 'order' ) ) );
$store->change( function ( $state ) { $state['order']['at'] = 5; return $state; } ); try { $watch->check(); } catch ( Error $e ) {}
same( 'and that time stays old', 5, $store->read( 'order' )['at'] );
$items = array(); unlink( getenv( 'FILE' ) ); $watch->check(); same( 'nothing in stock is no fault', array( true, '' ), array( $store->read( 'order' )['ok'], $kinds() ) );
PHP
SHOP="$SHOP" FILE="$WORK/order.json" php "$WORK/order.php" || fail "ordering"
echo "ok - fills a cart until the button to pay and removes it, and tells once what stops a customer"

mkdir -p "$WORK/kept" "$WORK/cache" "$WORK/site"
sed "s#'/var/lib/wpshop'#'$WORK/kept'#; s#'/var/cache/shop/mail.json'#'$WORK/cache/mail.json'#; s#'/var/cache/shop/kopie.json'#'$WORK/cache/kopie.json'#; s#'/var/www/html'#'$WORK/site'#" "$SHOP/wordpress/status/status.php" >"$WORK/status.php"
PORT="${PORT:-18931}"
php -S "127.0.0.1:$PORT" "$WORK/status.php" >"$WORK/log" 2>&1 & SERVER=$!
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break; sleep 0.1; done
TOKEN=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef
ask() { curl -s -w ' %{http_code}' -H "$1" "http://127.0.0.1:$PORT/health${2:-}"; }
[ "$(ask "Authorization: Bearer $TOKEN")" = ' 401' ] || fail "without a hash nobody gets an answer"
printf '%s' "$TOKEN" | sha256sum | cut -d' ' -f1 >"$WORK/kept/token.sha256"
for header in 'X: y' 'Authorization: Bearer' 'Authorization: Bearer kort' "Authorization: Bearer ${TOKEN%f}0" "Authorization: Basic $TOKEN" "Authorization: Bearer $(cat "$WORK/kept/token.sha256")"; do
  [ "$(ask "$header")" = ' 401' ] && [ "$(ask "$header" /logs)" = ' 401' ] || fail "answered: $header"
done
echo "ok - the same empty answer for everybody without the right token"

value() { python3 -c 'import json,sys; d=json.loads(sys.stdin.read().rsplit(" ",1)[0]); print(eval(sys.argv[1]))' "$1"; }
now="$(date +%s)"
printf '{"order":{"ok":false,"detail":"Dicht."},"crashed":[%s],"at":%s,"login":{"ok":false,"detail":"Kapot."},"failed":[%s,%s],"bounced":{"a":%s},"bounces_read":true,"entries":[{"id":"5","level":"critical","time":"2026-12-30T10:00:00Z","message":"een","fingerprint":"x"},{"id":"7","level":"critical","time":"2026-12-30T11:00:00Z","message":"twee","fingerprint":"x"}]}' \
 "$now" "$now" "$((now - 90000))" "$((now - 60))" "$((now - 90000))" >"$WORK/cache/mail.json"
date -u -d '-30 hours' +%Y%m%dT%H%M%SZ >"$WORK/kept/back-up"
answer="$(ask "Authorization: Bearer $TOKEN")"
[ "$(value 'd["contract"], d["status"], {c["name"]: c["status"] for c in d["checks"] if c["name"] != "schijf"}' <<<"$answer")" = \
  "(1, 'down', {'database': 'down', 'back-up': 'degraded', 'afrekenen': 'degraded', 'php-fouten': 'degraded', 'mail': 'degraded', 'mail-verzenden': 'degraded', 'mail-teruggekomen': 'ok'})" ] || fail "answer without a database: $answer"
[ "$(value 'all(len(c["name"]) <= 60 and len(c.get("detail", "")) <= 200 for c in d["checks"])' <<<"$answer")" = True ] || fail "longer than the contract allows"
date -u -d '-53 hours' +%Y%m%dT%H%M%SZ >"$WORK/kept/back-up"
[ "$(ask "Authorization: Bearer $TOKEN" | value '[c["status"] for c in d["checks"] if c["name"] == "back-up"]')" = "['down']" ] || fail "two missed backups are an outage"
for age in 60:ok 4000:degraded 11000:down; do
  printf '{"order":{"ok":true,"detail":"","at":%s}}' "$((now - ${age%:*}))" >"$WORK/cache/order.json"; cp "$WORK/cache/mail.json" "$WORK/cache/keep"; mv "$WORK/cache/order.json" "$WORK/cache/mail.json"
  [ "$(ask "Authorization: Bearer $TOKEN" | value '[c["status"] for c in d["checks"] if c["name"] == "afrekenen"]')" = "['${age#*:}']" ] || fail "a check of ordering that stopped, $age"
  mv "$WORK/cache/keep" "$WORK/cache/mail.json"
done
logs() { ask "Authorization: Bearer $TOKEN" "/logs$1" | value '[e["id"] for e in d["entries"]], d["next_cursor"]'; }
[ "$(logs '')" = "(['5', '7'], '7')" ] && [ "$(logs '?limit=1')" = "(['5'], '5')" ] && [ "$(logs '?cursor=5&since_time=2000-01-01T00:00:00Z')" = "(['7'], '7')" ] \
  && [ "$(logs '?cursor=7')" = "([], '7')" ] && [ "$(logs '?since_time=2026-12-30T10:30:00Z')" = "(['7'], '7')" ] && [ "$(logs '?min_level=alert')" = '([], None)' ] || fail "lines since the last time"
for wrong in 'limit=0' 'limit=101' 'cursor=a' 'min_level=debug' 'since_time=gisteren-of-zo' 'cursor[]=1'; do
  case "$(curl -g -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $TOKEN" "http://127.0.0.1:$PORT/health/logs?$wrong")" in 422) ;; 200) [ "$wrong" = 'cursor[]=1' ] || fail "accepted: $wrong" ;; *) fail "error on: $wrong" ;; esac
done
COPY=fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210
copy() { curl -s -o /dev/null -D - "${@:2}" -H "Authorization: Bearer $1" "http://127.0.0.1:$PORT/health/kopie${FILE:-}" | tr -d '\r' | sed -n '1s/^[^ ]* \([0-9]*\).*/\1/p; s/^X-Accel-Redirect: //p' | paste -sd' '; }
home() { ask "Authorization: Bearer $TOKEN" | value '[(c["status"], c["detail"]) for c in d["checks"] if c["name"] == "back-up-thuis"]'; }
FILE=/lijst; [ "$(copy "$COPY")" = 401 ] && [ "$(home)" = '[]' ] || fail "a shop without a copy for home"
printf '%s' "$COPY" | sha256sum | cut -d' ' -f1 >"$WORK/kept/kopie.sha256"
[ "$(copy "$TOKEN")" = 401 ] && [ "$(ask "Authorization: Bearer $COPY")" = ' 401' ] && [ "$(ask "Authorization: Bearer $COPY" /logs)" = ' 401' ] || fail "one token opens the door of the other"
[ "$(copy "$COPY")" = '200 /wpshop-uitgifte/lijst' ] || fail "the list"
FILE=/shop-20261230T015000Z-deel.enc; [ "$(copy "$COPY")" = "200 /wpshop-uitgifte$FILE" ] || fail "a file of the copy"
for FILE in '' / /lijst/ /lijst%0a /stand /shop-1-vol.enc /shop-20261230T015000Z-vol.enc.oud /..%2f..%2fsecrets /shop-20261230T015000Z-vol.enc/x; do [ "$(copy "$COPY" --path-as-is)" = 404 ] || fail "hands out: $FILE"; done
case "$(home)" in "[('ok', 'Er staat nog geen back-up thuis.')]") ;; *) fail "the first day without a copy: $(home)" ;; esac
touch -d '-31 hours' "$WORK/kept/kopie.sha256"; case "$(home)" in "[('degraded',"*) ;; *) fail "no copy after a day" ;; esac
FILE=''
for report in '{}' '[]' '{"state":"goed","newest":"","message":""}' '{"state":"ok","newest":"gisteren","message":""}' '{"state":"ok","newest":["a"],"message":""}' '{"state":"ok","newest":"","message":{"a":1}}' "{\"state\":\"ok\",\"newest\":\"\",\"message\":\"$(printf 'x%.0s' $(seq 2100))\"}"; do
  case "$(copy "$COPY" --data-raw "$report")" in 404 | 422) ;; *) fail "accepted the report $report" ;; esac
done
[ "$(copy "$TOKEN" --data-raw '{"state":"ok","newest":"","message":""}')" = 401 ] && [ ! -e "$WORK/cache/kopie.json" ] || fail "a report without the right token"
for age in 1:ok:ok 31:ok:degraded 53:fout:down 2:fout:ok; do IFS=: read -r hours state want <<<"$age"
  [ "$(copy "$COPY" --data-raw "{\"state\":\"$state\",\"newest\":\"$(date -u -d "-$hours hours" +%Y%m%dT%H%M%SZ)\",\"message\":\"te weinig ruimte <b>\"}")" = 204 ] || fail "report $age"
  case "$(home)" in "[('$want', 'Laatste back-up thuis: "*) ;; *) fail "back-up-thuis $age: $(home)" ;; esac
done
case "$(home)" in *'. te weinig ruimte <b>'*) ;; *) fail "says why it went wrong" ;; esac
echo '{kapot' >"$WORK/cache/kopie.json"; case "$(home)" in *'Er staat nog geen back-up thuis.'*) ;; *) fail "a damaged report" ;; esac
echo "ok - the copy for home has a token of its own, hands out only its own files, and warns when it is late"
echo '{kapot' >"$WORK/cache/mail.json"
[ "$(ask "Authorization: Bearer $TOKEN" | value 'd["checks"][-1]')" = "{'name': 'mail', 'status': 'ok', 'detail': 'Nog niet gecontroleerd.'}" ] || fail "a damaged file"
echo "ok - tells what is wrong without a database, and every line of the log once"
echo "all status tests passed"
