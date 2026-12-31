<?php
/**
 * Plugin Name: Makkelijker bestellen
 * Description: Toont prijzen met en zonder btw, rekent voor een nieuwe bezoeker met Nederland, zet iDEAL bovenaan en haalt weg wat afleidt.
 *
 * Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 * - A new visitor had no country, so WooCommerce counted 0% VAT: the cart showed a total without VAT and shipping, and the real
 *   amount only came at the checkout. The shop sells only in the Netherlands.
 * - The plugin "Tax Switch for WooCommerce" puts both prices in the page and hides the one with VAT. Here that one gets its own line.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Only for who has no country yet: an address that a customer filled in keeps its own.
add_filter(
	'woocommerce_customer_default_location_array',
	function ( $location ) {
		return empty( $location['country'] ) ? array( 'country' => 'NL', 'state' => '' ) : $location;
	},
	1000
);

/**
 * The price with VAT on a line of its own, below the price without. The plugin has hidden the amount and the label incl. VAT inside
 * its own code; the second line is a copy with only those, so a tax switch of that plugin has nothing to turn there. Without a
 * difference (no VAT known) there is no second line.
 */
add_filter(
	'woocommerce_get_price_html',
	function ( $html ) {
		$pair = '~<span class="wts-price-excl wts-active">(.*?)</span><span class="wts-price-incl wts-inactive">(.*?)</span></span>~s';
		if ( ! is_string( $html ) || false !== strpos( $html, 'wpshop-incl' ) || ! preg_match_all( $pair, $html, $found, PREG_SET_ORDER ) ) {
			return $html;
		}
		foreach ( $found as $both ) {
			if ( false !== strpos( $both[1], 'amount' ) && wp_strip_all_tags( $both[1] ) !== wp_strip_all_tags( $both[2] ) ) {
				$incl = preg_replace( $pair, '$2</span>', $html );
				return '<span class="wpshop-prijs">' . $html . '<span class="wpshop-incl">' . $incl . '</span></span>'; // One piece: the theme puts loose parts side by side.
			}
		}
		return $html;
	},
	1000
);

// iDEAL first at the checkout, so it is also the one that is chosen when a customer has not chosen yet. The rest keeps its order.
add_filter(
	'woocommerce_available_payment_gateways',
	function ( $gateways ) {
		return is_array( $gateways ) && isset( $gateways['stripe_ideal'] ) ? array( 'stripe_ideal' => $gateways['stripe_ideal'] ) + $gateways : $gateways;
	},
	1000
);

add_action(
	'wp_head',
	function () {
		echo '<style id="wpshop-verkoop">' . WPSHOP_SALES_STYLE . "</style>\n"; // phpcs:ignore
	},
	1000
);

/*
 * The style, in this order:
 * - The line with the price incl. VAT, not when a tax switch already shows it above, and the stock of a product card below it instead of against it.
 * - No form for a business account below the cart and the checkout. It stays on all other pages.
 * - Home page (Elementor page 1023): no stars on products without a review. "Speciale producten" / "Ontdek ze!" and "Uitverkoop" /
 *   "OP=OP" show only when there are products below them, so they come back by themselves; without both, the first list uses the
 *   full width. The numbers are the columns in Elementor: list and heading of the second and of the third column.
 * - On a phone the cookie button is below the footer text instead of over the page. It has to stay reachable, because a visitor must be
 *   able to change the choice. WhatsApp goes above the bar with the checkout button that sticks to the bottom of the cart.
 * - The arrow to the top stands above the WhatsApp button, which covered it: a tap on the arrow opened WhatsApp.
 */
const WPSHOP_SALES_STYLE = <<<'CSS'
.wpshop-incl{display:block;font-size:max(.8em,13px);line-height:1.4}
.wpshop-prijs:has(.wts-price-incl.wts-active)>.wpshop-incl{display:none}
.product .price>.wpshop-prijs{flex-basis:100%}
body:is(.woocommerce-cart,.woocommerce-checkout,:has(.wp-block-woocommerce-cart)) #colophon .elementor-top-section:has(form.wpcf7-form){display:none}
.home .star-rating:has(>span[style="width:0%"]){display:none}
.elementor-1023 .elementor-element-6830104:not(:has(.product_list_widget)),.elementor-1023:not(:has(.elementor-element-6830104 .product_list_widget)) .elementor-element-fc6c8fd,.elementor-1023 .elementor-element-03b0bc4:not(:has(.product_list_widget)),.elementor-1023:not(:has(.elementor-element-03b0bc4 .product_list_widget)) .elementor-element-5e1b073{display:none}
body:has(.ht-ctc-chat) #to-top{right:20px;bottom:75px}
@media (min-width:768px){
.elementor-1023:not(:has(:is(.elementor-element-6830104,.elementor-element-03b0bc4) .product_list_widget)) :is(.elementor-element-004c7e9,.elementor-element-2127258){width:100%}
.elementor-1023:not(:has(:is(.elementor-element-6830104,.elementor-element-03b0bc4) .product_list_widget)) .elementor-element-2127258 .product_list_widget{display:grid;grid-template-columns:repeat(3,1fr);gap:0 30px}
}
@media (max-width:767px){
body{position:relative}
.cky-btn-revisit-wrapper{position:absolute!important}
#colophon{padding-bottom:75px}
body:has(.wc-block-cart__submit-container--sticky) .ht-ctc-chat{bottom:95px!important}
body:has(.ht-ctc-chat):has(.wc-block-cart__submit-container--sticky) #to-top{bottom:155px}
}
CSS;
