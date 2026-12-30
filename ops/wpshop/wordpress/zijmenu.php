<?php
/**
 * Plugin Name: Rustig zijmenu
 * Description: Verbergt in wp-admin de menuonderdelen die zelden nodig zijn. Onderaan het menu staat een knop om alles te tonen. Er gaat niets uit.
 *
 * Only the look of the menu changes: every page keeps working through its address, a search or the full menu. The list names what is
 * hidden, so the menu item of a new plugin always shows. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The ids WordPress gives the items in the menu. An id that is not there does nothing. */
const WPSHOP_HIDDEN_MENU = array(
	// Content of the theme and of the page builder.
	'menu-posts',
	'menu-comments',
	'menu-posts-ts_portfolio',
	'menu-posts-ts_team',
	'menu-posts-ts_testimonial',
	'menu-posts-ts_logo',
	'menu-posts-ts_footer_block',
	'menu-posts-ts_mega_menu',
	'menu-posts-elementor_library',
	'toplevel_page_elementor',
	'toplevel_page_elementor-home',
	'toplevel_page_revslider',
	// Payments of WooPayments (the shop pays through Stripe) and marketing.
	'toplevel_page_wc-admin-path--payments-overview',
	'toplevel_page_wc-admin-path--payments-connect',
	'toplevel_page_admin-page-wc-settings-tab-checkout-from-PAYMENTS_MENU_ITEM',
	'toplevel_page_woocommerce-marketing',
	// Settings of plugins that are set once.
	'toplevel_page_googlesitekit-dashboard',
	'toplevel_page_googlesitekit-splash',
	'toplevel_page_microsoft-clarity',
	'toplevel_page_quick-featured-images-overview',
	'toplevel_page_wpclever',
	'toplevel_page_wpcf7-dashboard',
	'toplevel_page_wpcf7',
	'toplevel_page_cookie-law-info',
	'toplevel_page_yith_plugin_panel',
	'toplevel_page_wpfactory',
	'toplevel_page_wp-mail-smtp',
	'toplevel_page_wpseo_dashboard',
	'toplevel_page_dpdconnect',
	'toplevel_page_click-to-chat',
	// Tools for maintenance.
	'menu-tools',
	'toplevel_page_snippets',
	'toplevel_page_duplicator',
	'toplevel_page_loco',
);

/** WordPress remembers this per user, with the settings it already keeps for its own screens. */
function wpshop_full_menu() {
	return 'alles' === get_user_setting( 'wpshopmenu', '' );
}

add_filter(
	'admin_body_class',
	function ( $classes ) {
		return $classes . ( wpshop_full_menu() ? '' : ' wpshop-rustig ' );
	}
);

add_action(
	'admin_head',
	function () {
		// The item of the page that is open stays, so the menu always shows where you are.
		$closed = ':not(.current):not(.wp-has-current-submenu)';
		$hidden = '.wpshop-rustig #adminmenu > #' . implode( $closed . ',.wpshop-rustig #adminmenu > #', WPSHOP_HIDDEN_MENU ) . $closed;
		echo '<style>' . $hidden . ',.wpshop-rustig #adminmenu > .wp-menu-separator{display:none}</style>' . "\n";
	}
);

/** The button under the menu. */
add_action(
	'adminmenu',
	function () {
		$label = wpshop_full_menu() ? 'Rustig menu' : 'Volledig menu';
		?>
<li id="wpshop-zijmenu" class="menu-top"><a href="#" role="button" class="menu-top"><div class="wp-menu-image dashicons-before dashicons-visibility" aria-hidden="true"><br></div><div class="wp-menu-name"><?php echo $label; ?></div></a></li>
<script>
( function () {
	var button = document.querySelector( '#wpshop-zijmenu a' );
	button.addEventListener( 'click', function ( event ) {
		event.preventDefault();
		var calm = document.body.classList.toggle( 'wpshop-rustig' );
		button.querySelector( '.wp-menu-name' ).textContent = calm ? 'Volledig menu' : 'Rustig menu';
		window.setUserSetting( 'wpshopmenu', calm ? 'rustig' : 'alles' );
		// WordPress works out again whether the menu fits next to the page.
		window.dispatchEvent( new Event( 'resize' ) );
	} );
	button.addEventListener( 'keydown', function ( event ) {
		if ( ' ' === event.key ) {
			event.preventDefault();
			button.click();
		}
	} );
}() );
</script>
		<?php
	}
);
