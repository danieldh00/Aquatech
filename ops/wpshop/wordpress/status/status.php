<?php
/**
 * Tells the status monitor of the owner how the shop is doing: /health and /health/logs, contract 1, the same as the Hub and
 * aquatechservice.nl (docs/features/health-api.md; Melding: TAK-0604). Apache leads both addresses here (apache.conf).
 *
 * Outside WordPress on purpose: a plugin that breaks the shop must not break the message about it. The mail part comes from
 * wordpress/mailcontrole.php, ordering from wordpress/bestelcontrole.php, the backup and the token (only its hash) from servertaak 0024.
 *
 * /health/kopie is the door for the copy of the backups at home (servertaak 0029, ADR 0189).
 */

const KEPT      = '/var/lib/wpshop';
const MAIL_FILE = '/var/cache/shop/mail.json';
const COPY_FILE = '/var/cache/shop/kopie.json';
const SITE      = '/var/www/html';
const HOUR      = 3600;

ini_set( 'display_errors', '0' );
header( 'Cache-Control: no-store' );
header( 'X-Robots-Tag: noindex' );

$headers = array_change_key_case( function_exists( 'apache_request_headers' ) ? apache_request_headers() : array() );
$path    = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$copy    = 0 === strpos( $path, '/health/kopie' );
// The VM at home has a token of its own: it opens the encrypted backups and nothing else, and the token of the monitor does not open those.
$hash    = trim( (string) @file_get_contents( KEPT . ( $copy ? '/kopie.sha256' : '/token.sha256' ) ) );
$given   = preg_match( '/^Bearer (\S{32,200})$/D', isset( $headers['authorization'] ) ? $headers['authorization'] : '', $match ) ? $match[1] : '';
if ( ! preg_match( '/^[0-9a-f]{64}$/D', $hash ) || ! hash_equals( $hash, hash( 'sha256', $given ) ) ) {
	// The same answer whatever is wrong, before anything costs time.
	http_response_code( 401 );
	header( 'WWW-Authenticate: Bearer' );
	exit;
}

if ( $copy ) {
	copy_home( $path );
	exit;
}

$mail   = json_decode( (string) @file_get_contents( MAIL_FILE ), true );
$mail   = is_array( $mail ) ? $mail : array();
$answer = '/health/logs' === $path ? logs( $mail ) : health( $mail );
header( 'Content-Type: application/json' );
echo json_encode( $answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
exit;

function logs( $mail ) {
	$levels = array( 'error', 'critical', 'alert', 'emergency' );
	$ask    = function ( $name, $default ) {
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? $_GET[ $name ] : $default;
	};
	$level  = array_search( $ask( 'min_level', 'critical' ), $levels, true );
	$cursor = $ask( 'cursor', '' );
	$since  = strtotime( $ask( 'since_time', '1970-01-01T00:00:00Z' ) );
	$limit  = (int) $ask( 'limit', '100' );
	if ( false === $level || ! preg_match( '/^\d{0,18}$/D', $cursor ) || false === $since || $limit < 1 || $limit > 100 ) {
		http_response_code( 422 );
		return array( 'error' => 'invalid parameter' );
	}
	$found = array();
	foreach ( isset( $mail['entries'] ) ? $mail['entries'] : array() as $entry ) {
		$new = '' !== $cursor ? (int) $entry['id'] > (int) $cursor : strtotime( $entry['time'] ) >= $since;
		if ( $new && array_search( $entry['level'], $levels, true ) >= $level && count( $found ) < $limit ) {
			$found[] = $entry;
		}
	}
	$last = end( $found );
	return array( 'contract' => 1, 'entries' => $found, 'next_cursor' => $last ? $last['id'] : ( '' === $cursor ? null : $cursor ) );
}

function health( $mail ) {
	$checks   = array();
	$database = connect();
	if ( ! $database ) {
		$checks[] = check( 'database', 'down', 'De database geeft geen antwoord. Bezoekers zien alleen nog bewaarde pagina\'s.' );
	} else {
		$checks[] = check( 'database' );
		$checks[] = page( $database );
		$checks[] = tasks( $database, $mail );
	}
	$checks[] = backup();
	if ( is_file( KEPT . '/kopie.sha256' ) ) {
		$checks[] = backup_home();
	}
	$free     = @disk_free_space( SITE );
	// The nightly backup needs about 8 GB more than the shop itself.
	$checks[] = false === $free || $free >= 10e9 ? check( 'schijf' ) : check( 'schijf', $free < 2e9 ? 'down' : 'degraded', 'De schijf van de server is bijna vol: nog ' . round( $free / 1e9, 1 ) . ' GB vrij.' );
	$checks   = array_merge( $checks, orders( $mail ), mails( $mail ) );
	$states   = array_column( $checks, 'status' );
	$worst    = in_array( 'down', $states, true ) ? 'down' : ( in_array( 'degraded', $states, true ) ? 'degraded' : 'ok' );
	return array( 'contract' => 1, 'status' => $worst, 'checks' => $checks );
}

function check( $name, $status = 'ok', $detail = '' ) {
	return array( 'name' => $name, 'status' => $status ) + ( '' === $detail ? array() : array( 'detail' => $detail ) );
}

/** @return array{link: mysqli, prefix: string}|null */
function connect() {
	try {
		mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
		define( 'ABSPATH', __DIR__ . '/' );
		$table_prefix = 'wp_';
		ob_start();
		include SITE . '/wp-config.php';
		ob_end_clean();
		$place = explode( ':', DB_HOST );
		$link  = mysqli_init();
		$link->options( MYSQLI_OPT_CONNECT_TIMEOUT, 2 );
		$link->options( MYSQLI_OPT_READ_TIMEOUT, 2 );
		$link->real_connect( $place[0], DB_USER, DB_PASSWORD, DB_NAME, isset( $place[1] ) ? (int) $place[1] : 3306 );
		$link->query( 'SELECT 1' );
		return array( 'link' => $link, 'prefix' => preg_replace( '/\W/', '', $table_prefix ) );
	} catch ( Throwable $e ) {
		return null;
	}
}

/** The page cache also answers for a shop that is broken, so this asks WordPress itself for the home page. */
function page( $database ) {
	try {
		$home = $database['link']->query( "SELECT option_value FROM {$database['prefix']}options WHERE option_name = 'home'" )->fetch_row();
	} catch ( Throwable $e ) {
		$home = null;
	}
	$ask = curl_init( 'http://127.0.0.1/' );
	curl_setopt_array(
		$ask,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 2,
			// The monitor waits 10 seconds for everything together.
			CURLOPT_TIMEOUT        => 6,
			CURLOPT_HTTPHEADER     => array( 'Host: ' . parse_url( $home ? $home[0] : '', PHP_URL_HOST ), 'X-Forwarded-Proto: https', 'User-Agent: Shop-Status/1' ),
		)
	);
	$html = (string) curl_exec( $ask );
	$code = (int) curl_getinfo( $ask, CURLINFO_RESPONSE_CODE );
	if ( 503 === $code ) {
		return check( 'pagina-opbouw', 'degraded', 'De shop staat in onderhoud.' );
	}
	if ( 200 === $code && false !== stripos( $html, '</html>' ) ) {
		return check( 'pagina-opbouw' );
	}
	return check( 'pagina-opbouw', 'down', $code ? 'WordPress geeft een fout in plaats van de homepagina (HTTP ' . $code . ').' : 'WordPress geeft binnen 6 seconden geen homepagina.' );
}

function tasks( $database, $mail ) {
	// A new token means a new monitor: the first check of the mail is then still on its way.
	$from = max( isset( $mail['at'] ) ? (int) $mail['at'] : 0, (int) @filemtime( KEPT . '/token.sha256' ) );
	// After 3 hours it counts as an outage: the dashboard sends no warning for less, and nobody would hear about failed mails.
	if ( $from < time() - HOUR ) {
		return check( 'achtergrondtaken', $from < time() - 3 * HOUR ? 'down' : 'degraded', 'De achtergrondtaken van WordPress lopen niet meer, dus de mail wordt ook niet gecontroleerd.' );
	}
	try {
		$late = (int) $database['link']->query( "SELECT COUNT(*) FROM {$database['prefix']}actionscheduler_actions WHERE status = 'pending' AND scheduled_date_gmt BETWEEN '2000-01-01' AND UTC_TIMESTAMP() - INTERVAL 3 HOUR" )->fetch_row()[0];
	} catch ( Throwable $e ) {
		$late = 0; // Without WooCommerce there is no such list.
	}
	return $late ? check( 'achtergrondtaken', 'degraded', 'Taken van WooCommerce wachten langer dan 3 uur: ' . $late . '.' ) : check( 'achtergrondtaken' );
}

function backup() {
	$last = DateTimeImmutable::createFromFormat( '!Ymd\THis\Z', trim( (string) @file_get_contents( KEPT . '/back-up' ) ), new DateTimeZone( 'UTC' ) );
	if ( ! $last ) {
		return check( 'back-up', 'degraded', 'Er is nog geen back-up gemaakt.' );
	}
	$when = 'Laatste back-up: ' . $last->setTimezone( new DateTimeZone( 'Europe/Amsterdam' ) )->format( 'd-m-Y H:i' ) . '.';
	$age  = time() - $last->getTimestamp();
	// Two nights missed counts as an outage: the dashboard sends no warning for less.
	return check( 'back-up', $age > 52 * HOUR ? 'down' : ( $age > 28 * HOUR ? 'degraded' : 'ok' ), $when );
}

/** GET /health/kopie/<file> hands out a file of the copy for home; POST /health/kopie keeps how a round of the VM went. */
function copy_home( $path ) {
	if ( 'GET' === $_SERVER['REQUEST_METHOD'] && preg_match( '#^/health/kopie/(lijst|shop-\d{8}T\d{6}Z-(?:gegevens|vol|deel)\.enc)$#D', $path, $match ) ) {
		// nginx sends the file itself, so a download of gigabytes keeps no PHP worker busy.
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Accel-Redirect: /wpshop-uitgifte/' . $match[1] );
		return;
	}
	$report = 'POST' === $_SERVER['REQUEST_METHOD'] && '/health/kopie' === $path ? json_decode( (string) file_get_contents( 'php://input', false, null, 0, 2000 ), true ) : null;
	if ( ! is_array( $report ) || ! isset( $report['state'], $report['newest'], $report['message'] ) || ! in_array( $report['state'], array( 'ok', 'fout' ), true )
		|| ! is_string( $report['newest'] ) || ! preg_match( '/^(\d{8}T\d{6}Z)?$/D', $report['newest'] ) || ! is_string( $report['message'] ) ) {
		http_response_code( is_array( $report ) ? 422 : 404 );
		return;
	}
	$kept = array( 'at' => time(), 'state' => $report['state'], 'newest' => $report['newest'], 'message' => substr( preg_replace( '/[^\x20-\x7e]/', '', $report['message'] ), 0, 130 ) );
	$new  = COPY_FILE . '.nieuw';
	http_response_code( false !== @file_put_contents( $new, json_encode( $kept ) ) && @rename( $new, COPY_FILE ) ? 204 : 500 );
}

/** The copy of the backups at home, with the limits of the backup itself. */
function backup_home() {
	$copy = json_decode( (string) @file_get_contents( COPY_FILE ), true );
	$last = DateTimeImmutable::createFromFormat( '!Ymd\THis\Z', isset( $copy['newest'] ) ? (string) $copy['newest'] : '', new DateTimeZone( 'UTC' ) );
	// Without a copy the time counts from the day this was set up.
	$age  = time() - ( $last ? $last->getTimestamp() : (int) @filemtime( KEPT . '/kopie.sha256' ) );
	$text = $last ? 'Laatste back-up thuis: ' . $last->setTimezone( new DateTimeZone( 'Europe/Amsterdam' ) )->format( 'd-m-Y H:i' ) . '.' : 'Er staat nog geen back-up thuis.';
	if ( isset( $copy['state'], $copy['message'] ) && 'ok' !== $copy['state'] ) {
		$text .= ' ' . $copy['message'];
	}
	return check( 'back-up-thuis', $age > 52 * HOUR ? 'down' : ( $age > 30 * HOUR ? 'degraded' : 'ok' ), $text );
}

/** Whether a customer can order. The warning itself is a line of /health/logs, so this is amber. */
function orders( $mail ) {
	$order = isset( $mail['order'] ) ? $mail['order'] : array();
	if ( isset( $order['at'] ) && $order['at'] < time() - HOUR ) {
		// Like the background tasks: after 3 hours an outage, because the dashboard sends no warning for less.
		$page = check( 'afrekenen', $order['at'] < time() - 3 * HOUR ? 'down' : 'degraded', 'De controle van het afrekenen loopt niet meer, dus een fout daar valt niet op.' );
	} elseif ( isset( $order['ok'], $order['detail'] ) ) {
		$page = check( 'afrekenen', $order['ok'] ? 'ok' : 'degraded', (string) $order['detail'] );
	} else {
		$page = check( 'afrekenen', 'ok', 'Nog niet gecontroleerd.' );
	}
	return array(
		$page,
		counted( 'php-fouten', $mail, 'crashed', 'Bezoekers die een foutpagina kregen' ),
	);
}

/** Times of the last 24 hours. */
function counted( $name, $mail, $part, $what ) {
	$times = array_filter(
		isset( $mail[ $part ] ) ? $mail[ $part ] : array(),
		function ( $time ) {
			return $time > time() - 24 * HOUR;
		}
	);
	if ( ! $times ) {
		return check( $name );
	}
	$last = ( new DateTimeImmutable( '@' . max( $times ) ) )->setTimezone( new DateTimeZone( 'Europe/Amsterdam' ) )->format( 'd-m-Y H:i' );
	return check( $name, 'degraded', $what . ' in de afgelopen 24 uur: ' . count( $times ) . '. De laatste: ' . $last . '.' );
}

/** Whether the shop can mail, what it could not send, and what came back: the last two over 24 hours. */
function mails( $mail ) {
	$login = isset( $mail['login'] ) && is_array( $mail['login'] ) ? $mail['login'] : array();
	if ( ! isset( $login['ok'], $login['detail'] ) ) {
		return array( check( 'mail', 'ok', 'Nog niet gecontroleerd.' ) );
	}
	return array(
		check( 'mail', $login['ok'] ? 'ok' : 'degraded', (string) $login['detail'] ),
		counted( 'mail-verzenden', $mail, 'failed', 'Niet verstuurd' ),
		empty( $mail['bounces_read'] )
			? check( 'mail-teruggekomen', 'ok', 'Niet gecontroleerd: de shop kan dit niet lezen bij de maildienst.' )
			: counted( 'mail-teruggekomen', $mail, 'bounced', 'Niet aangekomen' ),
	);
}
