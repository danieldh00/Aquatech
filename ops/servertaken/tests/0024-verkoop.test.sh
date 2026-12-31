#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/verkoop.php with stand-ins for WordPress: the Netherlands for a new visitor, a second line with the price
# incl. VAT, iDEAL first, and nothing in the way of price and checkout. Run: bash ops/servertaken/tests/0024-verkoop.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/verkoop.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
PLUGIN="$SHOP/wordpress/verkoop.php" php <<'PHP'
<?php
define( 'ABSPATH', '/' );
$hooks = array();
function add_filter( $hook, $call, $priority = 10 ) { global $hooks; $hooks[ $hook ] = $call; }
function add_action( $hook, $call, $priority = 10 ) { add_filter( $hook, $call ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( $text ) ); }
function same( $what, $want, $got ) { if ( $want !== $got ) { fwrite( STDERR, "FAIL: $what: " . var_export( $got, true ) . "\n" ); exit( 1 ); } }
require getenv( 'PLUGIN' );

$country = $hooks['woocommerce_customer_default_location_array'];
same( 'a new visitor', array( 'country' => 'NL', 'state' => '' ), $country( array( 'country' => '', 'state' => '' ) ) );
same( 'nothing known', array( 'country' => 'NL', 'state' => '' ), $country( array() ) );
same( 'a country that is known stays', array( 'country' => 'BE', 'state' => '' ), $country( array( 'country' => 'BE', 'state' => '' ) ) );

// The markup of Tax Switch for WooCommerce 1.8.5.
function amount( $text ) { return '<span class="woocommerce-Price-amount amount"><bdi>' . $text . '</bdi></span>'; }
function both( $excl, $incl ) { return '<span class="wts-price-wrapper"><span class="wts-price-excl wts-active">' . $excl . '</span><span class="wts-price-incl wts-inactive">' . $incl . '</span></span>'; }
function price( $amounts ) { return '<span class="wts-price-container">' . $amounts . ' ' . both( '<span class="wts-vat-text">Excl. BTW</span>', '<span class="wts-vat-text">Incl. BTW</span>' ) . '</span>'; }
/** What a visitor sees: the style of the plugin hides .wts-inactive. */
function seen( $html ) { return trim( preg_replace( '~\s+~', ' ', strip_tags( preg_replace( '~<span class="wts-price-(?:excl|incl) wts-inactive">(?:<span[^>]*>(?:<bdi>)?[^<]*(?:</bdi>)?</span>)</span>~', '', str_replace( '<span class="wpshop-incl">', ' / ', $html ) ) ) ) ); }

$show = $hooks['woocommerce_get_price_html'];
$one  = price( both( amount( '83,50' ), amount( '101,04' ) ) );
same( 'one price', '83,50 Excl. BTW / 101,04 Incl. BTW', seen( $show( $one ) ) );
same( 'the first line stays as it was', true, false !== strpos( $show( $one ), $one ) );
same( 'a tax switch has nothing to turn in the second line', 0, preg_match( '~wts-price-(?:excl|incl)|wts-(?:in)?active~', strstr( $show( $one ), '<span class="wpshop-incl">' ) ) );
foreach ( array( $one, price( both( amount( '1' ), amount( '2' ) ) . ' - ' . both( amount( '3' ), amount( '4' ) ) ) ) as $html ) { same( 'every span is closed', substr_count( $show( $html ), '<span' ), substr_count( $show( $html ), '</span>' ) ); }
same( 'from and to', '18,39 - 80,36 Excl. BTW / 22,25 - 97,24 Incl. BTW', seen( $show( price( both( amount( '18,39' ), amount( '22,25' ) ) . ' - ' . both( amount( '80,36' ), amount( '97,24' ) ) ) ) ) );
same( 'not twice', $show( $one ), $show( $show( $one ) ) );
$equal = price( both( amount( '83,50' ), amount( '83,50' ) ) );
same( 'no second line without a difference', $equal, $show( $equal ) );
foreach ( array( '', amount( '83,50' ), price( '' ) ) as $other ) { same( 'another price stays', $other, $show( $other ) ); }

$pay = $hooks['woocommerce_available_payment_gateways'];
same( 'iDEAL first', array( 'stripe_ideal' => 2, 'stripe' => 1, 'bacs' => 3 ), $pay( array( 'stripe' => 1, 'stripe_ideal' => 2, 'bacs' => 3 ) ) );
same( 'no iDEAL', array( 'stripe' => 1 ), $pay( array( 'stripe' => 1 ) ) );
same( 'nothing to pay with', array(), $pay( array() ) );

ob_start();
$hooks['wp_head']();
$style = ob_get_clean();
same( 'only on a phone', 1, preg_match( '~@media \(max-width:767px\)\{(.*)\}\s*</style>~s', $style, $phone ) );
same( 'the cookie button does not float', true, false !== strpos( $phone[1], '.cky-btn-revisit-wrapper{position:absolute!important}' ) );
same( 'the cookie button stays reachable', 0, preg_match( '~cky-[^{}]*\{[^}]*display:none~', $style ) );
same( 'the business form goes only at cart and checkout', 1, preg_match( '~^body:is\(\.woocommerce-cart,\.woocommerce-checkout,:has\(\.wp-block-woocommerce-cart\)\) #colophon [^{}]*wpcf7-form\)\{display:none\}$~m', $style ) );
same( 'WhatsApp above the checkout bar', true, false !== strpos( $phone[1], '.wc-block-cart__submit-container--sticky) .ht-ctc-chat{bottom:' ) );
same( 'the arrow to the top above WhatsApp', true, false !== strpos( WPSHOP_SALES_STYLE, 'body:has(.ht-ctc-chat) #to-top{right:20px;bottom:75px}' ) );
same( 'and above it in the cart', true, false !== strpos( $phone[1], '.wc-block-cart__submit-container--sticky) #to-top{bottom:155px}' ) );
PHP
echo "all sales tests passed"
