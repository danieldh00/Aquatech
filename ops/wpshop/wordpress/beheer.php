<?php
/**
 * Plugin Name: Sneller beheer
 * Description: Slaat in wp-admin twee trage onderdelen over: het meldingencijfer van Google for WooCommerce en het volgscript van WooCommerce Tax.
 *
 * Measured on the live shop on 2026-12-30: together 1.2 of the 2.2 seconds of every admin page. The plugins themselves stay on, so
 * the VAT rates and the product feed are not touched. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Takes a method off the hook that is running now. By name, because these plugins do not share their object. */
function wpshop_skip( $class, $method ) {
	global $wp_filter;
	$hook = current_filter();
	foreach ( $wp_filter[ $hook ]->callbacks as $priority => $list ) {
		foreach ( $list as $item ) {
			$call = $item['function'];
			if ( is_array( $call ) && $call[0] instanceof $class && $method === $call[1] ) {
				remove_action( $hook, $call, $priority );
			}
		}
	}
}

add_action(
	'admin_menu',
	function () {
		wpshop_skip( 'Automattic\WooCommerce\GoogleListingsAndAds\Menu\NotificationManager', 'display_aggregated_notification_pill' );
	},
	PHP_INT_MIN
);

add_action(
	'admin_print_footer_scripts',
	function () {
		wpshop_skip( 'WC_Connect_Loader', 'add_sift_js_tracker' );
	},
	PHP_INT_MIN
);
