<?php
/**
 * Plugin Name: Shop meteen klikbaar
 * Description: Zet het laadscherm van het thema uit en de winkelmelding boven de header. Hoort bij de server, niet bij het thema.
 *
 * Two things took the clicks of visitors. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 * - The theme (druco) put a white layer over every page until the images were in: seconds on a slow phone.
 * - The store notice of WooCommerce lay over the logo, cart and menu until it was dismissed. Now it takes its own room.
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
		echo "<style id=\"wpshop-bezoek\">body>.woocommerce-store-notice{position:relative!important;top:auto!important;bottom:auto!important;margin:0!important}</style>\n";
	},
	1000
);
