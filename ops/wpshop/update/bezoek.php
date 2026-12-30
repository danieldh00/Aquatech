<?php
/**
 * Visits the shop from inside its own container, for servertaak 0028: pages, cart, VAT and payment methods at the checkout.
 * From the environment: STAND (the output of stand.php), WINKEL_HOST and WINKEL_CODE (opens the maintenance page). Prints `GOED|FOUT <page>`, and `ZICHT <name> <value>` for what a visitor must see
 * the same before and after. Nothing is ordered.
 */

$paths = array();
foreach ( explode( "\n", (string) getenv( 'STAND' ) ) as $line ) {
	if ( preg_match( '/^PAD (\S+) (.*)$/', $line, $m ) ) {
		$paths[ $m[1] ] = $m[2];
	}
}
$cookies = array();

function visit( $to, $post = null ) {
	global $cookies;
	// The cookies of the shop are only for https, so they are kept here by hand.
	$cookie = '';
	foreach ( $cookies as $name => $value ) {
		$cookie .= "$name=$value; ";
	}
	$curl = curl_init( 'http://127.0.0.1' . $to );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 110,
			CURLOPT_COOKIE         => $cookie,
			CURLOPT_USERAGENT      => 'wpshop-controle',
			CURLOPT_HTTPHEADER     => array( 'Host: ' . getenv( 'WINKEL_HOST' ), 'X-Forwarded-Proto: https', 'X-Wpshop-Controle: ' . getenv( 'WINKEL_CODE' ) ),
			CURLOPT_HEADERFUNCTION => function ( $curl, $line ) use ( &$cookies ) {
				if ( preg_match( '/^set-cookie:\s*([^=]+)=([^;\r\n]*)/i', $line, $m ) ) {
					$cookies[ $m[1] ] = $m[2];
				}
				return strlen( $line );
			},
		)
	);
	if ( null !== $post ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, http_build_query( $post ) );
	}
	$body = (string) curl_exec( $curl );
	return array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), $body );
}
function broken( $answer ) {
	if ( 200 !== $answer[0] ) {
		return 'HTTP ' . $answer[0];
	}
	return preg_match( '/<b>(Fatal|Parse) error<\/b>|critical error on this website|kritieke fout op deze site|wp-die-message/i', $answer[1] ) ? 'foutmelding op de pagina' : '';
}
function check( $name, $problem ) {
	echo ( '' === $problem ? "GOED $name" : "FOUT $name: $problem" ) . "\n";
}
function plain( $html ) {
	return trim( preg_replace( '/\s+/u', ' ', str_replace( "\u{a0}", ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) ) );
}

check( 'home', broken( visit( '/' ) ) );
foreach ( array( 'winkel', 'categorie', 'artikel', 'artikel-met-keuze', 'account' ) as $name ) {
	if ( ! isset( $paths[ $name ] ) ) {
		continue;
	}
	$answer  = visit( $paths[ $name ] );
	$problem = broken( $answer );
	if ( '' === $problem && 'account' !== $name && false === strpos( $answer[1], 'woocommerce-Price-amount' ) ) {
		$problem = 'geen prijzen op de pagina';
	}
	check( $name, $problem );
}

if ( isset( $paths['artikelnummer'] ) ) {
	$answer = visit( '/?wc-ajax=add_to_cart', array( 'product_id' => $paths['artikelnummer'], 'quantity' => 1 ) );
	check( 'in-winkelwagen', 200 === $answer[0] && false !== strpos( $answer[1], '"cart_hash"' ) ? '' : 'artikel komt niet in de winkelwagen (HTTP ' . $answer[0] . ')' );
	check( 'winkelwagen', broken( visit( $paths['winkelwagen'] ) ) );
	$answer  = visit( $paths['afrekenen'] );
	$problem = broken( $answer );
	$nonce   = preg_match( '/"update_order_review_nonce":"([a-f0-9]+)"/', $answer[1], $m ) ? $m[1] : '';
	$order   = preg_match( '/name="woocommerce-process-checkout-nonce" value="([a-f0-9]+)"/', $answer[1], $m ) ? $m[1] : '';
	check( 'afrekenen', '' !== $problem || ( $nonce && $order ) ? $problem : 'het formulier ontbreekt' );

	// What the page itself asks when a visitor fills in the address: shipping, VAT, total and payment methods.
	$address = array( 'country' => 'NL', 'state' => '', 'postcode' => '1012JS', 'city' => 'Amsterdam', 'address' => 'Dam 1', 'address_2' => '' );
	$ask     = array( 'security' => $nonce, 'has_full_address' => 'true', 'post_data' => '' ) + $address;
	foreach ( $address as $key => $value ) {
		$ask[ 's_' . $key ] = $value;
	}
	$answer = visit( '/?wc-ajax=update_order_review', $ask );
	$parts  = json_decode( $answer[1], true )['fragments'] ?? array();
	$review = $parts['.woocommerce-checkout-review-order-table'] ?? '';
	check( 'totaal-bij-afrekenen', $review ? '' : 'geen antwoord (HTTP ' . $answer[0] . ')' );
	preg_match_all( '/woocommerce-Price-amount[^>]*>(.*?)<\/bdi>/s', $review, $m );
	echo 'ZICHT bedragen ' . implode( ' | ', array_map( 'plain', $m[1] ) ) . "\n";
	preg_match_all( '/<input[^>]*name="payment_method"[^>]*>/', $parts['.woocommerce-checkout-payment'] ?? '', $m );
	$methods = array();
	foreach ( $m[0] as $input ) {
		$methods[] = preg_match( '/value="([^"]+)"/', $input, $v ) ? $v[1] : '?';
	}
	sort( $methods );
	echo 'ZICHT betaalmethoden ' . implode( ',', array_unique( $methods ) ) . "\n";
} else {
	check( 'in-winkelwagen', 'geen artikel gevonden om mee te proberen' );
}

echo "EINDE bezoek ok\n";
