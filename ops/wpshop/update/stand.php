<?php
/**
 * What must be the same before and after an update of the shop, for servertaak 0028. Run with `wp eval-file`.
 * One `STAND <name> <value>` per line, and `PAD <name> <value>` for what bezoek.php visits. No names or addresses of customers.
 */

global $wpdb;
$line = function ( $kind, $name, $value ) {
	echo "\n$kind $name " . str_replace( array( "\r", "\n" ), ' ', (string) $value );
};
// The theme can print something before this; a fingerprint needs an order of its own.
$print = function ( $sql ) use ( $wpdb ) {
	$rows = $wpdb->get_results( $sql, ARRAY_N );
	if ( $wpdb->last_error ) {
		return 'fout: ' . $wpdb->last_error;
	}
	return count( $rows ) . ' regels, ' . substr( md5( wp_json_encode( $rows ) ), 0, 12 );
};

$keys = "'_price','_regular_price','_sale_price','_stock','_stock_status','_tax_class','_tax_status','_sku'";
$line( 'STAND', 'artikelen-prijzen-voorraad', $print( "SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type IN ('product','product_variation') AND m.meta_key IN ($keys) ORDER BY m.post_id, m.meta_key, m.meta_value" ) );
$line( 'STAND', 'artikelen-zichtbaar', $print( "SELECT ID, post_type, post_status, post_name FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status <> 'auto-draft' ORDER BY ID" ) );
$line( 'STAND', 'bestellingen', $print( "SELECT id, status, total_amount, tax_amount FROM {$wpdb->prefix}wc_orders WHERE type = 'shop_order' AND status NOT IN ('auto-draft','wc-checkout-draft') ORDER BY id" ) );
// The automatic rates add a line per postcode while people shop, so only the kinds of rates count.
$line( 'STAND', 'btw-tarieven', $print( "SELECT DISTINCT tax_rate_country, ROUND(tax_rate, 4), tax_rate_class, tax_rate_shipping FROM {$wpdb->prefix}woocommerce_tax_rates ORDER BY 1, 2, 3, 4" ) );
$line( 'STAND', 'verzendmethoden', $print( "SELECT zone_id, method_id, is_enabled FROM {$wpdb->prefix}woocommerce_shipping_zone_methods ORDER BY instance_id" ) );

$settings = array();
foreach ( array( 'woocommerce_currency', 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax', 'woocommerce_tax_display_shop', 'woocommerce_tax_display_cart', 'woocommerce_default_country', 'woocommerce_enable_guest_checkout', 'wc_connect_taxes_enabled', 'woocommerce_custom_orders_table_enabled', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_shop_page_id' ) as $name ) {
	$settings[ $name ] = get_option( $name );
}
$line( 'STAND', 'winkelinstellingen', substr( md5( wp_json_encode( $settings ) ), 0, 12 ) );

$on = array();
foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
	if ( 'yes' === $gateway->enabled ) {
		$on[] = $gateway->id;
	}
}
sort( $on );
$line( 'STAND', 'betaalmethoden-aan', implode( ',', array_unique( $on ) ) );
$stripe = (array) get_option( 'woocommerce_stripe_settings', array() );
$line( 'STAND', 'stripe', sprintf( 'aan=%s test=%s direct-afschrijven=%s nieuwe-weergave=%s andere-valuta=%s', $stripe['enabled'] ?? 'no', $stripe['testmode'] ?? 'no', $stripe['capture'] ?? 'no', ! empty( $stripe['optimized_checkout_element'] ) ? $stripe['optimized_checkout_element'] : 'no', ! empty( $stripe['adaptive_pricing'] ) ? $stripe['adaptive_pricing'] : 'no' ) );

$path = function ( $url ) {
	$parts = wp_parse_url( (string) $url );
	return ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
};
$line( 'PAD', 'winkel', $path( wc_get_page_permalink( 'shop' ) ) );
$line( 'PAD', 'winkelwagen', $path( wc_get_cart_url() ) );
$line( 'PAD', 'afrekenen', $path( wc_get_checkout_url() ) );
$line( 'PAD', 'account', $path( wc_get_page_permalink( 'myaccount' ) ) );
$found = array();
foreach ( array( 'simple', 'variable' ) as $type ) {
	foreach ( wc_get_products( array( 'type' => $type, 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 40, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $product ) {
		if ( ! $product->is_visible() || ! $product->is_purchasable() || (float) $product->get_price() <= 0 ) {
			continue;
		}
		$found[ $type ] = $product;
		break;
	}
}
if ( isset( $found['simple'] ) ) {
	$line( 'PAD', 'artikel', $path( $found['simple']->get_permalink() ) );
	$line( 'PAD', 'artikelnummer', $found['simple']->get_id() );
	$terms = get_the_terms( $found['simple']->get_id(), 'product_cat' );
	if ( is_array( $terms ) && $terms ) {
		$line( 'PAD', 'categorie', $path( get_term_link( $terms[0] ) ) );
	}
}
if ( isset( $found['variable'] ) ) {
	$line( 'PAD', 'artikel-met-keuze', $path( $found['variable']->get_permalink() ) );
}
echo "\nEINDE stand ok\n";
