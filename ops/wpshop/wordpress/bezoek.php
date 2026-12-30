<?php
/**
 * Plugin Name: Shop meteen klikbaar
 * Description: Zet het laadscherm van het thema uit en de winkelmelding boven de header. Hoort bij de server, niet bij het thema.
 *
 * Two things took the clicks of visitors. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 * - The theme (druco) put a white layer over every page until the images were in: seconds on a slow phone.
 * - The store notice of WooCommerce lay over the logo, cart and menu until it was dismissed. Now it takes its own room, from the
 *   first moment: WooCommerce shows it with a script at the end, which pushed the whole page down while it was being read.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The last moment before the scripts are printed, so after the theme whatever priority it uses.
add_action(
	'wp_print_scripts',
	function () {
		wp_dequeue_script( 'druco-loading-screen' );
	},
	1000
);

add_action(
	'wp_head',
	function () {
		echo "<style id=\"wpshop-bezoek\">body>.woocommerce-store-notice{display:block;position:relative!important;top:auto!important;bottom:auto!important;margin:0!important}</style>\n";
	},
	1000
);

// The page comes from the cache for everybody, so the browser looks for the cookie of a visitor who dismissed the notice.
add_filter(
	'woocommerce_demo_store',
	function ( $html ) {
		// Its own stylesheet hides it too; the style above shows it. A dismissed one gets display:none on the element, which wins.
		$shown = str_replace( ' style="display:none;"', '', $html );
		return $shown === $html ? $html : $shown . '<script>(function(n){if(document.cookie.indexOf("store_notice"+n.dataset.noticeId+"=hidden")>-1)n.style.display="none"})(document.currentScript.previousElementSibling)</script>';
	},
	1000
);
