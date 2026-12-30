<?php
/**
 * Visits the shop from inside its own container, for servertaak 0028: pages, cart, VAT and payment methods at the checkout.
 * From the environment: STAND (the output of stand.php), WINKEL_HOST, WINKEL_CODE (opens the maintenance page) and BESTELLEN=1
 * (closed copy only: also places an order). Prints `GOED|FOUT <page>`, and `ZICHT <name> <value>` for what a visitor must see
 * the same before and after. Without BESTELLEN nothing is ordered.
 */

$paths = array();
$admin = '';
foreach ( explode( "\n", (string) getenv( 'STAND' ) ) as $line ) {
	if ( preg_match( '/^PAD (\S+) (.*)$/', $line, $m ) ) {
		$paths[ $m[1] ] = $m[2];
	} elseif ( preg_match( '/^COOKIE beheer (.*)$/', $line, $m ) ) {
		$admin = $m[1];
	}
}
$cookies = array();

function visit( $to, $post = null, $cookie = '' ) {
	global $cookies;
	// The cookies of the shop are only for https, so they are kept here by hand.
	if ( '' === $cookie ) {
		foreach ( $cookies as $name => $value ) {
			$cookie .= "$name=$value; ";
		}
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

/** The words a visitor sees, without scripts and forms' hidden parts. */
function words( $html ) {
	$html = preg_replace( '~<(script|style|noscript|svg|template)\b.*?</\1>|<!--.*?-->|<div class="screen-reader-response">.*?</div>~s', ' ', $html );
	return plain( preg_replace( '~<~', ' <', substr( $html, (int) strpos( $html, '<body' ) ) ) );
}
// The style files Elementor makes per page: a link to one that is gone gives a page without styling, which the text does not show.
$styles = array();
foreach ( $paths as $name => $to ) {
	if ( 0 === strpos( $name, 'pagina-' ) ) {
		$answer = visit( $to );
		check( $name, broken( $answer ) );
		preg_match_all( '~/wp-content/uploads/elementor/css/[\w.-]+\.css~', $answer[1], $m );
		$styles += array_flip( $m[0] );
		$text    = words( $answer[1] );
		echo "TEKST $name $text\n";
		echo "ZICHT $name " . strlen( $text ) . ' tekens, ' . substr( md5( $text ), 0, 12 ) . ', ' . preg_match_all( '/<img\b/', $answer[1] ) . " foto's\n";
	}
}
$gone = array_filter( array_keys( $styles ), fn( $style ) => 200 !== visit( $style )[0] );
sort( $gone );
check( 'opmaak', $gone ? 'deze bestanden ontbreken: ' . implode( ' ', array_map( 'basename', $gone ) ) : '' );
$answer = visit( '/' );
preg_match_all( "/id='([\w-]*(?:consent|cookie-law)[\w-]*-js)'|id=\"([\w-]*(?:consent|cookie-law)[\w-]*-js)\"/", $answer[1], $m );
$consent = array_filter( array_unique( array_merge( $m[1], $m[2] ) ) );
sort( $consent );
echo 'ZICHT toestemming-cookies ' . implode( ',', $consent ) . "\n";
echo 'ZICHT formulier-footer ' . preg_match_all( '/<label[^>]*>\s*(?:Bedrijfsnaam|E-mail|Telefoonnummer|Bericht)[^<]*<\/label>/', $answer[1] ) . " velden\n";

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

	if ( '1' === getenv( 'BESTELLEN' ) ) {
		$fields = array( 'woocommerce-process-checkout-nonce' => $order, 'payment_method' => 'bacs', 'terms' => 1, 'terms-field' => 1, 'billing_first_name' => 'Test', 'billing_last_name' => 'Controle', 'billing_country' => 'NL', 'billing_address_1' => 'Dam 1', 'billing_postcode' => '1012JS', 'billing_city' => 'Amsterdam', 'billing_phone' => '0600000000', 'billing_email' => 'controle@example.test' );
		if ( preg_match_all( '/name="(shipping_method\[\d+\])"[^>]*value="([^"]+)"/', $review, $m ) ) {
			$fields[ $m[1][0] ] = $m[2][0];
		}
		$answer = visit( '/?wc-ajax=checkout', $fields );
		$result = json_decode( $answer[1], true );
		check( 'proefbestelling', 'success' === ( $result['result'] ?? '' ) ? '' : 'HTTP ' . $answer[0] . ' ' . mb_substr( plain( $result['messages'] ?? $answer[1] ), 0, 200 ) );
	}
} else {
	check( 'in-winkelwagen', 'geen artikel gevonden om mee te proberen' );
}

if ( '' !== $admin ) {
	$pages = array(
		'beheer-start'         => 'index.php',
		'beheer-bestellingen'  => 'admin.php?page=wc-orders',
		'beheer-artikelen'     => 'edit.php?post_type=product',
		'beheer-btw'           => 'admin.php?page=wc-settings&tab=tax',
		'beheer-betalen'       => 'admin.php?page=wc-settings&tab=checkout',
		'beheer-verzenden'     => 'admin.php?page=wc-settings&tab=shipping',
		'beheer-status'        => 'admin.php?page=wc-status',
		'beheer-plugins'       => 'plugins.php',
	);
	if ( isset( $paths['bestelling'] ) ) {
		$pages['beheer-bestelling'] = 'admin.php?page=wc-orders&action=edit&id=' . $paths['bestelling'];
	}
	if ( isset( $paths['bewerken'] ) ) {
		$pages['beheer-artikel'] = 'post.php?action=edit&post=' . $paths['bewerken'];
	}
	foreach ( $pages as $name => $page ) {
		$answer  = visit( '/wp-admin/' . $page, null, $admin );
		$problem = broken( $answer );
		check( $name, '' === $problem && false === strpos( $answer[1], 'id="wpfooter"' ) ? 'de pagina is niet compleet' : $problem );
	}
}
echo "EINDE bezoek ok\n";
