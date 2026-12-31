#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/aanvragen.php with stand-ins for WordPress and the Hub: a form is kept before it is sent, stays while the
# Hub is away, arrives with the same key, and one that the Hub refuses holds up nothing. Only a connection that works is saved.
# Run: bash ops/servertaken/tests/0024-aanvragen.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/aanvragen.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
cat >"$WORK/test.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
define( 'WPSHOP_HUB_TEST', true );
ini_set( 'error_log', getenv( 'WORK' ) . '/log' );
function same( $what, $want, $got ) { if ( $want !== $got ) { fwrite( STDERR, "FAIL: $what: " . var_export( $got, true ) . "\n" ); exit( 1 ); } }
$options = array(); $asked = array(); $status = 201; $planned = 0; $keys = 0; $warned = array();
function get_option( $name ) { global $options; return $options[ $name ] ?? false; }
function add_option( $name, $value, $old, $autoload ) { global $options; same( 'autoload', false, $autoload ); $options[ $name ] = $value; }
function update_option( $name, $value, $autoload ) { global $options; $options[ $name ] = $value; }
function delete_option( $name ) { global $options; unset( $options[ $name ] ); }
function wp_generate_uuid4() { global $keys; return 'key-' . ++$keys; }
function wp_schedule_single_event() { global $planned; ++$planned; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_safe_remote_post( $address, $args ) {
	global $asked, $status;
	same( 'no redirects', 0, $args['redirection'] );
	$asked[] = array( $address, $args['headers']['Authorization'], json_decode( $args['body'], true ) );
	$code    = is_callable( $status ) ? $status( end( $asked )[2] ) : $status;
	return array( $code, in_array( $code, array( 200, 201 ), true ) ? '{"number":"SH-1001"}' : '{}' );
}
function wp_remote_retrieve_response_code( $answer ) { return $answer[0] ? $answer[0] : ''; }
function wp_remote_retrieve_body( $answer ) { return $answer[1]; }
$wpdb = new class() {
	public $options = 'wp_options';
	public function esc_like( $text ) { return $text; }
	public function prepare( $query, $like ) { return rtrim( $like, '%' ); }
	public function get_col( $start ) { global $options; return array_values( array_filter( array_keys( $options ), fn( $name ) => str_starts_with( $name, $start ) ) ); }
};
class WPCF7_Submission {
	public static $fields = array();
	public static function get_instance() { return new self(); }
	public function get_posted_data() { return self::$fields; }
}
class Wpshop_Mail_Watch {
	public function change( $how ) { $how( array() ); }
	public static function log( $state, $kind, $text, $once ) { global $warned; same( 'once a day', true, $once ); $warned[] = $kind; return $state; }
}
require getenv( 'PLUGIN' );
$hub     = new Wpshop_Hub_Inquiries();
$waiting = fn() => count( $GLOBALS['wpdb']->get_col( Wpshop_Hub_Inquiries::WAITING ) );
$form    = function ( $fields ) use ( $hub ) { WPCF7_Submission::$fields = $fields; $hub->keep(); };
$contact = array( 'your-name' => ' Jan ', 'your-email' => 'jan@example.com', 'your-subject' => 'Pomp', 'your-message' => 'Hallo' );
$address = 'https://hub.example.com' . Wpshop_Hub_Inquiries::PATH;
$token   = str_repeat( 'a', 64 );

$form( $contact );
same( 'nothing is kept without a connection', 0, $waiting() );
foreach ( array( 'http://hub.example.com' . Wpshop_Hub_Inquiries::PATH, 'https://hub.example.com/', 'https://a@hub.example.com' . Wpshop_Hub_Inquiries::PATH, 'https://127.0.0.1' . Wpshop_Hub_Inquiries::PATH ) as $wrong ) {
	same( "address $wrong", 'adres', $hub->connect( 'opslaan', $wrong, $token ) );
}
same( 'half a token', 'token', $hub->connect( 'opslaan', $address, 'abc' ) );
same( 'not asked yet', array(), $asked );
foreach ( array( 401 => 'kent', 0 => 'fout', 200 => 'fout', 404 => 'fout', 500 => 'fout', 302 => 'fout' ) as $status => $note ) {
	same( "the Hub says $status", $note, $hub->connect( 'opslaan', $address, $token ) );
}
same( 'nothing saved', array(), $options );
$status = 422;
same( 'a connection that works', 'aan', $hub->connect( 'opslaan', $address, $token ) );
$asked = array();

$form( $contact );
$form( array( 'bedrijfsnaam' => 'Groen & Zn', 'email' => 'info@example.com', 'telefoon' => '0341', 'bericht' => '' ) );
$form( array( 'iets' => 'anders' ) );
same( 'kept, not sent while the visitor waits', array( 2, 0 ), array( $waiting(), count( $asked ) ) );
foreach ( array( 0, 503, 401, 429 ) as $status ) {
	$hub->send();
	same( "the Hub is away ($status): one question, all kept", array( 2, 1, 'key-1' ), array( $waiting(), count( $asked ), $asked[0][2]['key'] ) );
	$asked = array();
}
same( 'no warning right away', array(), $warned );
$first = Wpshop_Hub_Inquiries::WAITING . 'key-1';
$options[ $first ]['sent_at'] = gmdate( 'Y-m-d\TH:i:s\Z', time() - 7300 );
$status = 503;
$hub->send();
same( 'a warning after two hours', array( 'hub.wacht' ), $warned );
$asked = array(); $status = 201;
$hub->send();
same( 'all sent and removed here', array( 0, 2 ), array( $waiting(), count( $asked ) ) );
same( 'the token', array( $address, "Bearer $token" ), array_slice( $asked[0], 0, 2 ) );
$got = $asked[0][2]; unset( $got['sent_at'] );
same( 'the contact form', array( 'kind' => 'aanvraag', 'name' => 'Jan', 'email' => 'jan@example.com', 'message' => "Onderwerp: Pomp\n\nHallo", 'key' => 'key-1' ), $got );
same( 'the business account', array( 'zakelijk', 'Groen & Zn', 'Vraagt een zakelijk account aan, zonder bericht.' ), array( $asked[1][2]['kind'], $asked[1][2]['name'], $asked[1][2]['message'] ) );

$form( array( 'your-name' => 'Fout' ) + $contact );
$form( $contact );
$status = fn( $inquiry ) => 'Fout' === $inquiry['name'] ? 422 : 201;
$hub->send();
same( 'a refused one holds up nothing', array( 0, 'hub.geweigerd' ), array( $waiting(), end( $warned ) ) );

$form( $contact );
$options[ $GLOBALS['wpdb']->get_col( Wpshop_Hub_Inquiries::WAITING )[0] ]['sent_at'] = '2020-01-01T00:00:00Z';
$asked = array();
$hub->send();
same( 'too old', array( 0, 0 ), array( $waiting(), count( $asked ) ) );

for ( $i = 0; $i < Wpshop_Hub_Inquiries::MOST + 5; $i++ ) { $form( $contact ); }
same( 'a flood has an end', Wpshop_Hub_Inquiries::MOST, $waiting() );
same( 'off', 'uit', $hub->connect( 'uit', '', '' ) );
$hub->send();
same( 'off: nothing sent, what waits stays', array( Wpshop_Hub_Inquiries::MOST, 0 ), array( $waiting(), count( $asked ) ) );
same( 'the log names nobody', false, strpos( (string) file_get_contents( getenv( 'WORK' ) . '/log' ), 'example.com' ) );
PHP
WORK="$WORK" PLUGIN="$SHOP/wordpress/aanvragen.php" php "$WORK/test.php"
echo "OK: aanvragen"
