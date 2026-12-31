<?php
/**
 * Plugin Name: Snel eerste beeld
 * Description: Toont de pagina en de cookiemelding eerder: eigen lettertypen, en wat het eerste scherm niet nodig heeft komt later.
 *
 * Works on the finished page, so theme and plugins stay as they are. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wpshop_First_View {
	/** Served by nginx (ops/wpshop/edge/lettertypen). The version is in the name, because browsers keep a file for 30 days. */
	const FONTS = '/wp-content/wpshop-lettertypen/';
	const LATIN = 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD';
	const EXTRA = 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C4,U+2113,U+2C60-2C7F,U+A720-A7FF';
	/**
	 * Stylesheets of what is below the first screen or only appears after a click: photo viewer, payment buttons, compare table,
	 * forms, brands, footer, blocks of the editor, WhatsApp button. And icons, whose font comes later anyway. They keep their place
	 * in the page, so the same rule wins in the end. Not the stylesheet of the photo carousel (swiper): the home page jumps without it.
	 */
	const LATER = array( 'wp-block-library', 'font-awesome-5', 'font-linearicons-icon', 'woosc-icons', 'woosc-frontend', 'widgetopts-styles', 'ht_ctc_main_css', 'photoswipe', 'photoswipe-default-skin', 'dpdconnect_checkout_css', 'contact-form-7', 'hint', 'perfect-scrollbar', 'perfect-scrollbar-wpc', 'brands-styles', 'wc_stripe_express_checkout_style', 'wc-stripe-blocks-checkout-style', 'wc-stripe-upe-classic', 'stripelink_styles', 'widget-form', 'wc-blocks-style' );

	/**
	 * The photos of a product. WooCommerce hides them until all scripts are done and then stacks them for a moment, so the page jumps.
	 * This shows the first photo right away and keeps room for the row of small ones. The slider gives every photo its own width when
	 * it is ready; from then on only the last rule still counts. Without scripts all photos stay below each other. The photo viewer
	 * stays closed until its own stylesheet is there.
	 */
	const PHOTOS = <<<'CSS'
.pswp{display:none}
#primary .woocommerce-product-gallery{opacity:1!important}
@media (scripting:enabled){
#primary .woocommerce-product-gallery__image~.woocommerce-product-gallery__image:not([style*="width"]){display:none!important}
#primary .gallery-layout-horizontal .woocommerce-product-gallery>.woocommerce-product-gallery__wrapper:has(>.woocommerce-product-gallery__image~.woocommerce-product-gallery__image){padding-bottom:calc(25% + 5px)!important}
}
#primary .flex-viewport>.woocommerce-product-gallery__wrapper:has(>.woocommerce-product-gallery__image:not([style*="width"])){width:100%!important}
#primary .flex-control-thumbs img{width:100%;aspect-ratio:auto 1}
CSS;

	/** Only on a product page: the style rules for its photos, in the head. */
	public function photos() {
		if ( function_exists( 'is_product' ) && is_product() ) {
			echo '<style id="wpshop-productfoto">' . self::PHOTOS . "</style>\n"; // phpcs:ignore
		}
	}

	/** On every page: the cookie banner and the fonts. */
	public function page( $html ) {
		return $this->fonts( $this->banner( $html ) );
	}

	/**
	 * CookieYes shows its banner only when all scripts of the page are done, and its text is at the end of the page. The text goes to
	 * the start and the banner is shown right there. What CookieYes does stays the same; without this text nothing changes.
	 */
	private function banner( $html ) {
		$script = '~<script\b[^>]*\bid="cookie-law-info-js"[^>]*></script>~';
		if ( ! preg_match( '~<script id="ckyBannerTemplate"[^>]*>.*?</script>~s', $html, $text ) || 1 !== preg_match_all( $script, $html ) || ! preg_match( '~<body\b[^>]*>~', $html, $body ) ) {
			return $html;
		}
		$html = str_replace( $text[0], '', $html );
		$html = preg_replace_callback(
			$script,
			function ( $tag ) {
				return '<script>(function(d,add){d.addEventListener=function(name,call){if(name==="DOMContentLoaded")window.wpshopBanner=call;else add.apply(d,arguments)}})(document,document.addEventListener)</script>'
					. $tag[0] . '<script>delete document.addEventListener</script>';
			},
			$html
		);
		$at = strpos( $html, $body[0] ) + strlen( $body[0] );
		return substr( $html, 0, $at ) . $text[0] . '<script>window.wpshopBanner&&wpshopBanner()</script>' . substr( $html, $at );
	}

	/** The fonts of the theme from this server instead of from Google: no visitor data to Google, and in time for the first text. */
	private function fonts( $html ) {
		$count  = 0;
		$google = '~(?:<link\b[^>]*\brel=(["\'])preload\1[^>]*fonts\.googleapis\.com/css\?family=Outfit:[^>]*>\s*)?<link\b[^>]*fonts\.googleapis\.com/css\?family=Outfit:400,600,700%7CPlayfair%20Display:400italic&[^>]*>(?:\s*<noscript><link\b[^>]*fonts\.googleapis\.com[^>]*></noscript>)?~';
		$result = preg_replace( $google, $this->font_rules(), $html, 1, $count );
		if ( ! $count || null === $result ) {
			return $html;
		}
		$first = '<link rel="preload" as="font" type="font/woff2" crossorigin href="' . self::FONTS . 'outfit-v15-latin.woff2">';
		return preg_replace( array( '~<link\b[^>]*\brel=(["\'])(?:preconnect|dns-prefetch)\1[^>]*fonts\.(?:googleapis|gstatic)\.com[^>]*>\s*~', '~<head\b[^>]*>~' ), array( '', '$0' . $first ), $result );
	}

	private function font_rules() {
		$css = '';
		foreach ( array( 'latin-ext' => self::EXTRA, 'latin' => self::LATIN ) as $part => $range ) {
			// One rule per weight, like Google gives them: text of weight 500 has to stay 400.
			foreach ( array( 400, 600, 700 ) as $weight ) {
				$css .= "@font-face{font-family:Outfit;font-style:normal;font-weight:$weight;font-display:swap;src:url(" . self::FONTS . "outfit-v15-$part.woff2) format('woff2');unicode-range:$range}";
			}
			$css .= '@font-face{font-family:"Playfair Display";font-style:italic;font-weight:400;font-display:swap;src:url(' . self::FONTS . "playfair-display-v40-italic-$part.woff2) format('woff2');unicode-range:$range}";
		}
		return "<style id=\"wpshop-lettertypen\">$css</style>";
	}

	/** Only on the light pages (snelheid.php). */
	public function later( $html ) {
		$result = preg_replace_callback(
			"~<link rel='stylesheet' id='([\\w-]+)-css' href='[^']+' media='all' />~",
			function ( $link ) {
				if ( ! in_array( $link[1], self::LATER, true ) ) {
					return $link[0];
				}
				return str_replace( "media='all'", "media='print' onload=\"this.media='all'\"", $link[0] ) . '<noscript>' . $link[0] . '</noscript>';
			},
			$html
		);
		return null === $result ? $html : $result;
	}
}

$wpshop_first_view = new Wpshop_First_View();
add_action( 'wp_head', array( $wpshop_first_view, 'photos' ), 1 ); // Before the stylesheet of the photo viewer, which opens it.
add_action(
	'template_redirect',
	function () use ( $wpshop_first_view ) {
		if ( is_feed() ) {
			return;
		}
		add_filter( 'wp_template_enhancement_output_buffer', array( $wpshop_first_view, 'page' ) );
		if ( function_exists( 'wpshop_is_light_page' ) && wpshop_is_light_page() ) {
			add_filter( 'wp_template_enhancement_output_buffer', array( $wpshop_first_view, 'later' ) );
		}
	}
);
